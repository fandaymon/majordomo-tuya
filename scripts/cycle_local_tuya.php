<?php
/**
 * Tuya Cycle
 *
 * Локальный опрос устройств (3.1 / 3.3 / 3.4 / 3.5).
 * Для 3.4/3.5 используются постоянные сессии: TCP-соединение и handshake
 * выполняются один раз, сессия переиспользуется до обрыва связи.
 * Признак доступности устройства - результат TCP-подключения (отдельный ping не используется).
 */

chdir(dirname(__FILE__) . '/../');

include_once('./config.php');
include_once('./lib/loader.php');
include_once('./lib/threads.php');

set_time_limit(0);

include_once('./load_settings.php');
include_once(DIR_MODULES . 'control_modules/control_modules.class.php');

$ctl = new control_modules();

include_once(DIR_MODULES . 'tuya/tuya.class.php');

$tuya_module = new tuya();
$tuya_module->getConfig();

echo date('H:i:s') . ' Running ' . basename(__FILE__) . PHP_EOL;

$latest_check = 0;

$latest_disc = 0;

$cycle_debug = false;

$tuya_local_interval = 5;

if ($tuya_module->config['TUYA_LOCAL_INTERVAL']) {
    $tuya_local_interval = $tuya_module->config['TUYA_LOCAL_INTERVAL'];
}

if ($tuya_module->config['TUYA_CYCLE_DEBUG']) {
    $cycle_debug = $tuya_module->config['TUYA_CYCLE_DEBUG'];
}


echo date('H:i:s') . ' Init Tuya ' . PHP_EOL;
echo date('H:i:s') . " Discover period - '.$tuya_local_interval.' seconds" . PHP_EOL;

$devices = array();
$save_dps = array();
$dps_null = array();
$offline_until = array(); // бэкофф: DEV_IP => время, до которого не трогаем офлайн-IP
$sessions = array(); // постоянные локальные сессии (3.4/3.5): DEV_IP => сессия
                     // (гейтвей и все его Zigbee-дети делят одно соединение)

SQLExec("CREATE TABLE IF NOT EXISTS tuqueue (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, device_id INT UNSIGNED NOT NULL, dps VARCHAR(2048) NOT NULL, cid VARCHAR(128) NOT NULL DEFAULT '', created INT UNSIGNED NOT NULL DEFAULT 0, processed TINYINT NOT NULL DEFAULT 0, KEY(device_id), KEY(processed)) ENGINE=InnoDB DEFAULT CHARSET=utf8");

// Гарантированно закрываем все открытые локальные сессии при ЛЮБОМ завершении скрипта:
// штатный выход, exit, фатальная ошибка. Иначе устройство 3.4/3.5 останется с висящим
// соединением и не примет новое, пока не истечёт его таймаут.
register_shutdown_function(function () {
    global $sessions, $tuya_module;
    if (!is_array($sessions) or empty($sessions) or !is_object($tuya_module)) {
        return;
    }
    foreach ($sessions as $session) {
        $tuya_module->TuyaLocalSessionClose($session);
    }
    $sessions = array();
});

// Обработка состояния устройства (DPS -> свойства), общая для STATUS и push-сообщений
function tuya_local_process_dps($tuya_module, $device, $status, &$save_dps, $cycle_debug) {
    if (!is_object($status) or !isset($status->dps)) return;
    $dps = $status->dps;
    foreach ($dps as $k => $d) {
        if (is_bool($d)) {
            $d = ($d) ? 1 : 0;
        }
        if (!isset($save_dps[$device['ID']][$k]) or $save_dps[$device['ID']][$k] != $d) {
            if ($cycle_debug) {
                debmes(date('H:i:s') . ' Tuya: Saved: ' . $k . '=' . $d);
            }
            $save_dps[$device['ID']][$k] = $d;
            $tuya_module->processCommand($device['ID'], $k, $d);
        }
    }
}

// ALTSTATUS по постоянной сессии 3.3: устройства, отвечающие на 0x0a
// текстом 'json obj data unvalid' (RF-пульты и т.п.), доопросить командой
// 0x0d со списком dps=null в той же сессии. $cid для ребёнка - его MAC
// (как в традиционном пути), строится вызывающим.
function tuya_local_session_altstatus33($tuya_module, &$session, $device, $cid, &$dps_null, $cycle_debug) {
    if (isset($dps_null[$device['DEV_ID']])) {
        $dps = $dps_null[$device['DEV_ID']];
    } else {
        $command = SQLSelect("SELECT TITLE from tucommands WHERE DEVICE_ID='" . $device['ID'] . "' AND ceil(TITLE)!=0 ORDER BY CAST(TITLE AS UNSIGNED)");
        $dps = '';
        if (is_array($command)) {
            foreach ($command as $d) {
                $dps .= ',' . '"' . $d['TITLE'] . '":null';
            }
        }
        $dps = ($dps === '') ? '{}' : '{' . substr($dps, 1) . '}';
        $dps_null[$device['DEV_ID']] = $dps;
    }
    if ($cycle_debug) {
        debmes(date('H:i:s') . ' Tuya: get alt. status (session 3.3)');
    }
    $alt_cid = ($cid !== '') ? $device['MAC'] : '';
    return $tuya_module->TuyaLocalSessionRequest33($session, 'ALTSTATUS', $dps, $alt_cid);
}

// Дренаж очереди команд управления (tuqueue): команды ставит
// propertySetHandle, отправляет их цикл - в ту же постоянную сессию,
// через которую устройство опрашивается. Неотправленные строки остаются
// в очереди (processed=0) и повторятся на следующей итерации.
function tuya_local_drain_queue($tuya_module, &$sessions, &$offline_until, $cycle_debug) {
    $rows = SQLSelect("SELECT * FROM tuqueue WHERE processed=0 ORDER BY id LIMIT 20");
    if (!is_array($rows) or empty($rows)) return;
    foreach ($rows as $row) {
        $qid = (int)$row['id'];
        $target = SQLSelectOne("SELECT * FROM tudevices WHERE ID=" . (int)$row['device_id']);
        if (!is_array($target) or empty($target['ID'])) {
            SQLExec("UPDATE tuqueue SET processed=1 WHERE id=" . $qid); // устройство удалено
            continue;
        }
        $host = $target;
        $cid = isset($row['cid']) ? $row['cid'] : '';
        if (!empty($target['MESH_ID'])) {
            $gw = SQLSelectOne("SELECT * FROM tudevices WHERE DEV_ID='" . DBSafe($target['MESH_ID']) . "'");
            if (!is_array($gw) or empty($gw['ID'])) continue; // шлюз не найден - повтор следующей итерацией
            $host = $gw;
        }
        $ip = $host['DEV_IP'];
        if ($ip == '' or $host['LOCAL_KEY'] == '') {
            SQLExec("UPDATE tuqueue SET processed=1 WHERE id=" . $qid); // управлять нечем
            continue;
        }
        $has_session = isset($sessions[$ip]) and !empty($sessions[$ip]['alive']) and !empty($sessions[$ip]['socket']);
        if (!$has_session and isset($offline_until[$ip]) and time() < $offline_until[$ip]) {
            continue; // бэкофф по IP - подождём
        }
        $ver = $host['TUYA_VER'];
        if ($ver == '3.1') {
            // 3.1 постоянными сессиями не живёт - одноразовый путь
            $tuya_module->TuyaLocalMsg('SET', $host['DEV_ID'], $host['LOCAL_KEY'], $ip, $row['dps'], $cid, '3.1');
            SQLExec("UPDATE tuqueue SET processed=1 WHERE id=" . $qid);
            if ($cycle_debug) {
                debmes(date('H:i:s') . ' Tuya: queue SET sent (one-shot 3.1) to ' . $target['TITLE'] . ': ' . $row['dps']);
            }
            continue;
        }
        if (!$has_session) {
            if (isset($sessions[$ip])) {
                $tuya_module->TuyaLocalSessionClose($sessions[$ip]);
                unset($sessions[$ip]);
            }
            if ($ver == '3.4') {
                $opened = $tuya_module->TuyaLocalSessionOpen34($host['DEV_ID'], $host['LOCAL_KEY'], $ip);
            } elseif ($ver == '3.3') {
                $opened = $tuya_module->TuyaLocalSessionOpen33($host['DEV_ID'], $host['LOCAL_KEY'], $ip);
            } else {
                $opened = $tuya_module->TuyaLocalSessionOpen35($host['DEV_ID'], $host['LOCAL_KEY'], $ip);
            }
            if ($opened === false or empty($opened['alive'])) {
                $offline_until[$ip] = time() + 10; // оставляем в очереди, повтор позже
                continue;
            }
            $sessions[$ip] = $opened;
            if ($cycle_debug) {
                debmes(date('H:i:s') . ' Tuya: session opened for ' . $host['TITLE'] . ' (' . $ip . ')');
            }
        }
        $session = &$sessions[$ip];
        if ($ver == '3.4') {
            $res = $tuya_module->TuyaLocalSessionRequest34($session, 'SET', $row['dps'], $cid);
        } elseif ($ver == '3.3') {
            $res = $tuya_module->TuyaLocalSessionRequest33($session, 'SET', $row['dps'], $cid);
        } else {
            $res = $tuya_module->TuyaLocalSessionRequest35($session, 'SET', $row['dps'], $cid);
        }
        unset($session);
        if ($res === false) {
            if (isset($sessions[$ip])) {
                $dead = $sessions[$ip];
                $tuya_module->TuyaLocalSessionClose($dead);
                unset($sessions[$ip]);
            }
            $offline_until[$ip] = time() + 10;
            continue; // оставляем в очереди
        }
        SQLExec("UPDATE tuqueue SET processed=1 WHERE id=" . $qid);
        if ($cycle_debug) {
            debmes(date('H:i:s') . ' Tuya: queue SET sent to ' . $target['TITLE'] . ': ' . $row['dps'] . ($cid !== '' ? ' cid=' . $cid : ''));
        }
    }
}

// ==== Параллельный батчевый опрос (единый цикл socket_select()) ====
// Всем устройствам без живой сессии одновременно ставятся неблокирующие
// подключения (ext-sockets: socket_create + socket_set_nonblock + socket_connect),
// дальше один цикл socket_select() обрабатывает события по мере поступления
// (конечный автомат CONNECTING -> WRITING -> READING -> DONE).
// Два режима на устройство:
//   'query' - прямые 3.1/3.3: после коннекта отправляется DP_QUERY (0x0a)
//             и читается кадровый статус;
//   'probe' - остальные (3.4/3.5, SEND12, zigbee-дети): только проверка
//             TCP-коннекта; при успехе сокет НЕ закрывается, а возвращается
//             в results[ip]['socket'] для передачи в постоянную сессию.
// Пул ключуется по DEV_IP: один зонд на IP (гейтвей держит лишь ~1
// одновременное соединение; его Zigbee-дети отдельного зонда не получают).
// Офлайн-устройства отвалятся по общему дедлайну (1 сек + одна повторная
// попытка) независимо от их количества.
// ВАЖНО: используется ext-sockets, а не stream-функции: на Windows PHP 7.4
// fclose() сокета с незавершённым коннектом блокируется на ~0.5 сек
// (внутреннее ожидание php_sockop_close), тогда как socket_close() мгновенный.
// Возвращает: [DEV_IP => ['connected' => bool, 'status' => string|false|null,
//            'socket' => ресурс|отсутствует]]
//   status: payload кадра статуса (режим query) или null (режим probe).
//   socket: открыто соединение при успехе probe-режима (иначе ключ отсутствует).
function tuya_local_parallel_poll($tuya_module, $query_devices, $probe_devices, $cycle_debug) {
    $results = array();
    $pool = array(); // ID устройства => элемент пула
    $select_fails = 0;
    $connect_timeout = 1.0; // сек на TCP-коннект
    $read_timeout = 1.5;    // сек на ответ устройства

    $pool_init = function ($dev, $attempt, $mode) use (&$pool, &$results, $connect_timeout) {
        $ip = $dev['DEV_IP'];
        if (isset($pool[$ip])) {
            return; // IP уже в пуле - один зонд на IP
        }
        $sk = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($sk === false) {
            $results[$ip] = array('connected' => false, 'status' => ($mode === 'query' ? false : null));
            return;
        }
        @socket_set_nonblock($sk);
        // false + errno 10035 (WSAEWOULDBLOCK/EWOULDBLOCK) - это нормально:
        // коннект ещё идёт, результат придёт через socket_select или дедлайн
        @socket_connect($sk, $ip, 6668);
        socket_clear_error($sk);
        $pool[$ip] = array(
            'socket'    => $sk,
            'dev'       => $dev,
            'mode'      => $mode,
            'attempt'   => $attempt,
            'state'     => 'CONNECTING',
            'deadline'  => microtime(true) + $connect_timeout,
            'buffer'    => '',
            'frame_len' => 0,
            'write_buf' => '',
            'tcp_ok'    => false,
        );
    };

    foreach ($query_devices as $dev) {
        $pool_init($dev, 1, 'query');
    }
    foreach ($probe_devices as $dev) {
        $pool_init($dev, 1, 'probe');
    }

    while (!empty($pool)) {
        $now = microtime(true);
        $read = array(); $write = array(); $except = array();
        $min_timeout = 1.0;

        foreach ($pool as $id => $item) {
            if ($now >= $item['deadline']) {
                if ($item['state'] === 'CONNECTING' && $item['attempt'] <= 1) {
                    // TCP-коннект ещё не завершился: не пересоздаём сокет (иначе
                    // handshake начинается заново и медленно просыпающееся
                    // устройство не укладывается в два отдельных 1-секундных
                    // окна), а продлеваем дедлайн на том же сокете. Общее окно
                    // ~2 сек; для заведомо офлайн итог не меняется.
                    $pool[$id]['deadline'] = $now + $connect_timeout;
                    $pool[$id]['attempt'] = $item['attempt'] + 1;
                    continue;
                }
                // таймаут этапа: коннект не прошёл или устройство не ответило.
                // socket_close() на pending-коннекте мгновенный (в отличие от fclose)
                @socket_close($item['socket']);
                unset($pool[$id]);
                if ($item['attempt'] <= 1) {
                    $pool_init($item['dev'], $item['attempt'] + 1, $item['mode']);
                } else {
                    $results[$id] = array('connected' => false, 'status' => ($item['mode'] === 'query' ? false : null));
                    if ($cycle_debug) {
                        debmes(date('y-m-d h:i:s') . ' Offline: no response within 2 seconds ' . $item['dev']['DEV_IP']);
                    }
                }
                continue;
            }
            $tl = $item['deadline'] - $now;
            if ($tl < $min_timeout) $min_timeout = $tl;
            if ($item['state'] === 'CONNECTING') {
                $write[] = $item['socket'];
                $except[] = $item['socket']; // ошибка коннекта (отказ/RST) может прийти сюда
            } elseif ($item['state'] === 'WRITING') {
                $write[] = $item['socket'];
            } elseif ($item['state'] === 'READING') {
                $read[] = $item['socket'];
            }
        }
        if (empty($pool)) break;
        if (empty($read) && empty($write)) {
            // на этом проходе в пул добавлены ретраи - в следующий они попадут в select
            continue;
        }

        $sec = (int)$min_timeout;
        $usec = (int)(($min_timeout - $sec) * 1000000);
        if ($usec < 0) $usec = 0;
        $ready = @socket_select($read, $write, $except, $sec, $usec);
        if ($ready === false) {
            $select_fails++;
            if ($select_fails >= 3) {
                // системная ошибка select: оставшиеся считаем офлайн
                foreach ($pool as $id => $item) {
                    @socket_close($item['socket']);
                    $results[$id] = array('connected' => false, 'status' => ($item['mode'] === 'query' ? false : null));
                }
                $pool = array();
                break;
            }
            continue;
        }
        $select_fails = 0;

        // --- готовые к записи: коннект завершился / можно слать запрос ---
        foreach ($pool as $id => $item) {
            $sk = $item['socket'];

            if ($item['state'] === 'CONNECTING') {
                if (in_array($sk, $except, true)) {
                    // коннект отвергнут (RST/refused): устройство недоступно
                    @socket_close($sk);
                    unset($pool[$id]);
                    if ($item['attempt'] <= 1) {
                        $pool_init($item['dev'], $item['attempt'] + 1, $item['mode']);
                    } else {
                        $results[$item['dev']['ID']] = array('connected' => false, 'status' => ($item['mode'] === 'query' ? false : null));
                        if ($cycle_debug) {
                            debmes(date('y-m-d h:i:s') . ' Offline: connection refused ' . $item['dev']['DEV_IP']);
                        }
                    }
                    continue;
                }
                if (!in_array($sk, $write, true)) {
                    continue; // коннект ещё в процессе
                }
                // Windows: сорванный коннект может явиться как "готов к записи" -
                // проверяем SO_ERROR, иначе ложный "успех"
                $so_err = @socket_get_option($sk, SOL_SOCKET, SO_ERROR);
                if ($so_err !== false && $so_err !== 0 && $so_err !== null) {
                    socket_clear_error($sk);
                    @socket_close($sk);
                    unset($pool[$id]);
                    if ($item['attempt'] <= 1) {
                        $pool_init($item['dev'], $item['attempt'] + 1, $item['mode']);
                    } else {
                        $results[$id] = array('connected' => false, 'status' => ($item['mode'] === 'query' ? false : null));
                        if ($cycle_debug) {
                            debmes(date('y-m-d h:i:s') . ' Offline: connect error ' . $so_err . ' ' . $item['dev']['DEV_IP']);
                        }
                    }
                    continue;
                }
                // сокет стал готов к записи = TCP-соединение установлено
                $item['tcp_ok'] = true;
                if ($item['mode'] === 'probe') {
                    // только проверка коннекта: устройство онлайн. Сокет НЕ закрываем -
                    // он передаётся в постоянную сессию 3.4/3.5 (или закрывается
                    // очисткой в конце итерации, если сессия не нужна)
                    $results[$id] = array('connected' => true, 'status' => null, 'socket' => $sk);
                    unset($pool[$id]);
                    continue;
                }
                $item['state'] = 'WRITING';
                $dev = $item['dev'];
                $json = '{"gwId":"' . $dev['DEV_ID'] . '","devId":"' . $dev['DEV_ID'] . '"}';
                $item['write_buf'] = $tuya_module->TuyaLocalEncrypt('0a', $json, $dev['LOCAL_KEY'], $dev['TUYA_VER']);
                $pool[$id] = $item;
            }

            if (isset($pool[$id]) && $pool[$id]['state'] === 'WRITING') {
                $wrote = @socket_send($pool[$id]['socket'], $pool[$id]['write_buf'], strlen($pool[$id]['write_buf']), 0);
                if ($wrote === false) {
                    $err = socket_last_error($pool[$id]['socket']);
                    socket_clear_error($pool[$id]['socket']);
                    if ($err === 10035 || $err === 0) {
                        continue; // буфер отправки полон (EWOULDBLOCK) - повтор на следующем событии записи
                    }
                    // соединение мертво
                    @socket_close($pool[$id]['socket']);
                    $results[$id] = array('connected' => false, 'status' => false);
                    unset($pool[$id]);
                    continue;
                }
                $pool[$id]['write_buf'] = substr($pool[$id]['write_buf'], $wrote);
                if ($pool[$id]['write_buf'] === '') {
                    $pool[$id]['state'] = 'READING';
                    $pool[$id]['deadline'] = microtime(true) + $read_timeout;
                }
            }
        }

        // --- готовые к чтению: входящие кадры, покадровый разбор ---
        foreach ($pool as $id => $item) {
            if ($item['state'] !== 'READING') continue;
            if (!in_array($item['socket'], $read, true)) continue;

            $chunk = @socket_read($item['socket'], 2048);
            if ($chunk === false || $chunk === '') {
                $err = socket_last_error($item['socket']);
                socket_clear_error($item['socket']);
                if ($err === 10035 || $err === 0) {
                    continue; // данных ещё нет (EWOULDBLOCK) - ждём до дедлайна
                }
                // устройство закрыло соединение или ошибка: без полного кадра - статус не получен
                @socket_close($item['socket']);
                $results[$id] = array('connected' => $item['tcp_ok'], 'status' => false);
                unset($pool[$id]);
                continue;
            }
            $pool[$id]['buffer'] .= $chunk;

            $buf = $pool[$id]['buffer'];
            if (strlen($buf) >= 16) {
                // заголовок 16 байт: магия 000055aa, длина кадра в байтах 12-15 (N, big endian)
                if (bin2hex(substr($buf, 0, 4)) !== '000055aa') {
                    @socket_close($item['socket']);
                    $results[$id] = array('connected' => $item['tcp_ok'], 'status' => false);
                    unset($pool[$id]);
                    continue;
                }
                $payload_len = unpack('N', substr($buf, 12, 4))[1];
                if ($payload_len <= 0 || $payload_len > 65536) {
                    @socket_close($item['socket']);
                    $results[$id] = array('connected' => $item['tcp_ok'], 'status' => false);
                    unset($pool[$id]);
                    continue;
                }
                $pool[$id]['frame_len'] = 16 + $payload_len;
                if (strlen($buf) >= $pool[$id]['frame_len']) {
                    // кадр собран полностью
                    $frame = substr($buf, 0, $pool[$id]['frame_len']);
                    @socket_close($item['socket']);
                    $dev = $item['dev'];
                    $result = substr($frame, 20, -8);
                    if ($dev['TUYA_VER'] != '3.1') {
                        $dec = openssl_decrypt($result, 'AES-128-ECB', $dev['LOCAL_KEY'], OPENSSL_RAW_DATA);
                        $result = ($dec === false) ? false : $dec;
                    }
                    $results[$id] = array('connected' => true, 'status' => $result);
                    unset($pool[$id]);
                    continue;
                }
            }
            // кадр ещё не дочитан - продолжаем чтение до дедлайна
        }
    }

    return $results;
}


while (1) {
    // команды управления из tuqueue - в начале КАЖДОГО прохода цикла (~1 с),
    // а не только на интервале опроса: задержка команды - секунды, не интервал
    tuya_local_drain_queue($tuya_module, $sessions, $offline_until, $cycle_debug);

    if ((time() - $latest_disc) >= 5 * 60) {
        $latest_disc = time();
        $devices = SQLSelect("SELECT ID, TITLE, LOCAL_KEY, DEV_ID, DEV_IP, UUID, '' as MAC, 0 as 'ZIGBEE', SEND12, FLAGS12, TUYA_VER FROM tudevices WHERE LOCAL_KEY!='' and DEV_IP!='' and STATUS=1 ORDER BY DEV_ID");
        $gw_devices = SQLSelect("SELECT d.ID, d.TITLE, gw.LOCAL_KEY, d.DEV_ID, gw.DEV_IP, d.UUID, d.MAC, 1 as 'ZIGBEE', d.SEND12, d.FLAGS12, gw.TUYA_VER FROM tudevices d INNER JOIN tudevices gw ON d.MESH_ID = gw.DEV_ID WHERE gw.LOCAL_KEY!='' and gw.DEV_IP!='' and d.STATUS=1");
        $devices = array_merge($devices ,$gw_devices); 

        // закрываем сессии IP, которых больше нет в списке (удалены/выключены)
        $current_ips = array();
        foreach ($devices as $d) {
            $current_ips[$d['DEV_IP']] = true;
        }
        foreach ($sessions as $ip => $session) {
            if (!isset($current_ips[$ip])) {
                $tuya_module->TuyaLocalSessionClose($session);
                unset($sessions[$ip]);
            }
        }

        if ($cycle_debug) {
            debmes(date('H:i:s') . ' Tuya: added ' .count($devices) . ' devices for local monitoring' );
            echo date('H:i:s') . ' Tuya: added ' .count($devices) . ' devices for local monitoring'  . PHP_EOL;

        }     
    }    

    if ((time() - $latest_check) >= $tuya_local_interval) {
        $latest_check = time();
        setGlobal((str_replace('.php', '', basename(__FILE__))) . 'Run', time(), 1);
        if ($cycle_debug) {
            echo 'Запуск проверки статуса ' . date('H:i:s') .  PHP_EOL;
        }

        // ==== Фаза 1: единый параллельный пул для всех устройств без живой сессии ====
        // Один зонд на уникальный DEV_IP: гейтвей держит лишь ~1 одновременное
        // соединение, поэтому его Zigbee-дети отдельного зонда не получают -
        // сессия (и запрос статуса по cid) открывается один раз на IP.
        // Прямые 3.1/3.3 - полный опрос статуса (connect -> 0x0a -> кадровое
        // чтение -> расшифровка); 3.4/3.5 - только коннект, сокет остаётся
        // открытым для передачи в сессию. Офлайн-IP отвалятся по общему
        // дедлайну (1 сек + 1 повтор), суммарное время фазы от их количества
        // НЕ зависит.
        $pre_status = array();   // ID устройства => результат пула (query-режим)
        $reachable = array();    // ID устройства => подтверждён онлайн зондом
        $poll_results = array(); // DEV_IP => результат пула
        $poll_devices = array();
        $probe_devices = array();
        $seen_ids = array();
        $seen_ips = array();
        foreach ($devices as $device) {
            $ip = $device['DEV_IP'];
            if (isset($sessions[$ip]) and !empty($sessions[$ip]['alive']) and !empty($sessions[$ip]['socket'])) {
                continue; // живая сессия обрабатывается отдельно
            }
            // бэкофф: заведомо офлайн-IP не трогаем до истечения окна
            if (isset($offline_until[$ip]) and time() < $offline_until[$ip]) {
                continue;
            }
            // дубль ID из SQL-merge (собственная запись + join с гейтвеем) и
            // повтор одного IP (гейтвей + его дети) - пропускаем
            if (isset($seen_ids[$device['ID']]) or isset($seen_ips[$ip])) {
                continue;
            }
            $seen_ids[$device['ID']] = true;
            $seen_ips[$ip] = true;
            if (($device['TUYA_VER'] == '3.1') and $device['ZIGBEE'] == 0 and !$device['SEND12']) {
                $poll_devices[] = $device;
            } else {
                $probe_devices[] = $device;
            }
        }
        $poll_results = tuya_local_parallel_poll($tuya_module, $poll_devices, $probe_devices, $cycle_debug);

        // раскладка результатов пула по устройствам: query-статус - в pre_status,
        // подтверждение онлайна - в reachable (нужно и probe-устройствам, напр. SEND12)
        foreach ($devices as $device) {
            $ip = $device['DEV_IP'];
            if (!isset($poll_results[$ip])) {
                continue; // устройство пропущено фазой 1 (живая сессия/бэкофф)
            }
            if (!empty($poll_results[$ip]['connected'])) {
                $reachable[$device['ID']] = true;
            }
            if (($device['TUYA_VER'] == '3.1') and $device['ZIGBEE'] == 0 and !$device['SEND12']) {
                $pre_status[$device['ID']] = $poll_results[$ip];
            }
        }

        // бэкофф: IP, провалившему фазу 1, не повторяем попытку сразу на
        // следующей итерации (иначе офлайн-устройства греют цикл)
        foreach ($devices as $device) {
            $ip = $device['DEV_IP'];
            if (isset($sessions[$ip]) and !empty($sessions[$ip]['alive']) and !empty($sessions[$ip]['socket'])) {
                continue;
            }
            if (isset($offline_until[$ip]) and time() < $offline_until[$ip]) {
                continue; // ещё в бэкоффе - не перепрашиваем, окно не продлеваем
            }
            if (isset($poll_results[$ip]) and empty($poll_results[$ip]['connected'])) {
                $offline_until[$ip] = time() + 15;
            } else {
                unset($offline_until[$ip]);
            }
        }

        $session_attempted = array(); // DEV_IP => пытались ли открыть сессию в этой итерации (один раз на IP)
        // Карта UUID => устройство: push-кадры от шлюза приходят с cid, по ней
        // маршрутизируем dps конкретных Zigbee-детей (шлюз шлёт их в открытую
        // сессию сам, поштучный опрос 0x10 с cid шлюз игнорирует)
        $devices_by_uuid = array();
        foreach ($devices as $d) {
            if ($d['ZIGBEE'] != 0 and !empty($d['UUID'])) {
                $devices_by_uuid[$d['UUID']] = $d;
            }
        }
        $seen2 = array();
        foreach ($devices as $device) {
            // дедуп: дубль ID из SQL-merge (собственная запись + join с гейтвеем)
            if (isset($seen2[$device['ID']])) {
                continue;
            }
            $seen2[$device['ID']] = true;
            // бэкофф: заведомо офлайн-IP не трогаем до истечения окна
            $has_live = isset($sessions[$device['DEV_IP']]) and !empty($sessions[$device['DEV_IP']]['alive']) and !empty($sessions[$device['DEV_IP']]['socket']);
            if (!$has_live and isset($offline_until[$device['DEV_IP']]) and time() < $offline_until[$device['DEV_IP']]) {
                continue;
            }

            if ($cycle_debug) {
                debmes(date('H:i:s') . ' Tuya: Get Local Status ' .$device['TITLE'] );
                echo 'Запуск проверки статуса ' . $device['TITLE'].' ' .date('H:i:s') .  PHP_EOL;

            }    

            $local_key = $device['LOCAL_KEY'];
            $dev_id = $device['DEV_ID'];
            $local_ip = $device['DEV_IP'];
            $tuya_ver = $device['TUYA_VER'];

            $cid = ($device['ZIGBEE'] != 0) ? $device['UUID'] : '';
            $dps12 = $device['SEND12'] ? $device['FLAGS12'] : '';

            $connected = false;   // TCP-соединение удалось (замена старого ping)
            $result = false;      // ответ STATUS (string) или false
            $have_result = false;
            $status = null;
            $session_died = false; // сессия оборвалась сама (устройство закрыло её)

            if ($tuya_ver == '3.4' or $tuya_ver == '3.5' or $tuya_ver == '3.3') {
                // ==== постоянная сессия: handshake один раз, переиспользуем до обрыва ====
                // Сессия ключуется по физическому IP хоста: гейтвей и все его
                // Zigbee-дети делят ОДНО соединение (устройство держит ~1)
                $open_m    = ($tuya_ver == '3.4') ? 'TuyaLocalSessionOpen34' : (($tuya_ver == '3.3') ? 'TuyaLocalSessionOpen33' : 'TuyaLocalSessionOpen35');
                $request_m = ($tuya_ver == '3.4') ? 'TuyaLocalSessionRequest34' : (($tuya_ver == '3.3') ? 'TuyaLocalSessionRequest33' : 'TuyaLocalSessionRequest35');
                $ip = $local_ip;

                // забываем мёртвую сессию из реестра
                if (isset($sessions[$ip]) and (empty($sessions[$ip]['alive']) or empty($sessions[$ip]['socket']))) {
                    $tuya_module->TuyaLocalSessionClose($sessions[$ip]);
                    unset($sessions[$ip]);
                }

                // 1) если живая сессия есть - читаем push-сообщения и запрашиваем статус по ней
                if (isset($sessions[$ip])) {
                    // ссылка на элемент реестра: инкременты seqno/dev_seqno внутри
                    // Request*/ReadPush должны сохраняться в $sessions между
                    // итерациями, иначе устройство видит повтор seqno и рвёт сессию
                    $session = &$sessions[$ip];
                    $connected = true;

                    $pushes = $tuya_module->TuyaLocalReadPush($session);
                    foreach ($pushes as $push_raw) {
                        // Некоторые прошивки ставят перед JSON заголовок версии -
                        // обрезаем до первой '{'
                        $pos = strpos($push_raw, '{');
                        if ($pos === false) continue;
                        $push = json_decode(substr($push_raw, $pos));
                        if (!is_object($push) or !isset($push->dps)) continue;
                        if (isset($push->cid) and $push->cid !== '') {
                            // push для Zigbee-ребёнка - маршрутизируем по cid
                            if (isset($devices_by_uuid[$push->cid])) {
                                if ($cycle_debug) {
                                    debmes(date('H:i:s') . ' Tuya: push routed to ' . $devices_by_uuid[$push->cid]['TITLE']);
                                }
                                tuya_local_process_dps($tuya_module, $devices_by_uuid[$push->cid], $push, $save_dps, $cycle_debug);
                            }
                        } else {
                            // push для самого хоста (шлюза)
                            tuya_local_process_dps($tuya_module, $device, $push, $save_dps, $cycle_debug);
                        }
                    }

                    if (empty($session['alive']) or empty($session['socket'])) {
                        // сокет умер при чтении push-сообщений (устройство закрыло
                        // соединение): это НЕ офлайн - онлайн решит зонд следующей
                        // итерации, а до тех пор устройство считаем онлайн
                        $tuya_module->TuyaLocalSessionClose($session);
                        unset($sessions[$ip]);
                        $session_died = true;
                    } elseif ($cid !== '' and $tuya_ver != '3.3') {
                        // Zigbee-ребёнок: статусы приходят push-кадрами (0x08) в
                        // открытой сессии - шлюз шлёт их сам. 0x10 с cid шлюз
                        // игнорирует (на части прошивок рвет сокет), поэтому
                        // поштучных запросов не отправляем; устройство онлайн,
                        // пока жива сессия хоста
                    } else {
                        $result = $tuya_module->$request_m($session, 'STATUS', '{}', $cid, $dps12);
                        if ($result !== false and $tuya_ver == '3.3' and is_string($result) and trim($result) == 'json obj data unvalid') {
                            $result = tuya_local_session_altstatus33($tuya_module, $session, $device, $cid, $dps_null, $cycle_debug);
                        }
                        if ($result === false) {
                            // сессия сломана: закрываем. Переподключение откладываем
                            // на следующую итерацию - второго соединения в этой итерации
                            // на один IP быть не может (устройство держит ~1).
                            // Смерть сессии - не офлайн: онлайн подтвердит зонд
                            // следующей итерации
                            $tuya_module->TuyaLocalSessionClose($session);
                            unset($sessions[$ip]);
                            $session_died = true;
                        } else {
                            $have_result = true;
                            $sessions[$ip]['last_cmd'] = time();
                        }
                    }
                    unset($session); // разорвать ссылку на реестр сессий
                }

                // 2) сессии нет - передаём зонд-сокет фазы 1 прямо в сессию
                // (без повторного connect). Зонд не прошёл - устройство офлайн,
                // не тратим ~21 с на коннект. На один IP - одна попытка за итерацию
                // (иначе каждый Zigbee-ребёнок открыл бы своё соединение).
                if (!$have_result and !isset($session_attempted[$ip]) and isset($poll_results[$ip]) and !empty($poll_results[$ip]['connected'])) {
                    $session_attempted[$ip] = true;
                    usleep(200000); // пауза перед открытием: дать устройству улегться после зонда
                    $probe_socket = $poll_results[$ip]['socket'] ?? null;
                    unset($poll_results[$ip]['socket']); // сокет передан сессии
                    $opened = $tuya_module->$open_m($dev_id, $local_key, $ip, $probe_socket);
                    if ($opened !== false and !empty($opened['alive'])) {
                        $sessions[$ip] = $opened;
                        if ($cycle_debug) {
                            debmes(date('H:i:s') . ' Tuya: session opened for ' . $device['TITLE'] . ' (' . $ip . ')');
                        }
                        $connected = true; // TCP-соединение точно есть
                        if ($cid === '' or $tuya_ver == '3.3') {
                            $result = $tuya_module->$request_m($opened, 'STATUS', '{}', $cid, $dps12);
                                if ($result !== false and $tuya_ver == '3.3' and is_string($result) and trim($result) == 'json obj data unvalid') {
                                    $result = tuya_local_session_altstatus33($tuya_module, $opened, $device, $cid, $dps_null, $cycle_debug);
                                }
                            if ($result === false) {
                                $tuya_module->TuyaLocalSessionClose($opened);
                                unset($sessions[$ip]);
                            } else {
                                $have_result = true;
                                // $opened - локальная копия: возвращаем выросший seqno
                                // в реестр, иначе следующая итерация повторит его
                                if (isset($opened['seqno'])) {
                                    $sessions[$ip]['seqno'] = $opened['seqno'];
                                }
                                if (isset($opened['dev_seqno'])) {
                                    $sessions[$ip]['dev_seqno'] = $opened['dev_seqno'];
                                }
                                if (isset($opened['push_buffer'])) {
                                    $sessions[$ip]['push_buffer'] = $opened['push_buffer'];
                                }
                                $sessions[$ip]['last_cmd'] = time();
                            }
                        }
                        // Zigbee-ребёнку 0x10 с cid не шлём (шлюз его игнорирует):
                        // статус придёт push-кадром, подождём следующей итерации
                    } elseif ($opened !== false) {
                        // TCP есть (зонд подключился), но handshake не завершился:
                        // устройство онлайн, но не спамим переподключениями -
                        // пауза 10 секунд на этот IP (шлюз не любит churn)
                        $offline_until[$ip] = time() + 10;
                        if ($cycle_debug) {
                            debmes(date('H:i:s') . ' Tuya: ' . $device['TITLE'] . ': handshake failed, retry in 10s');
                        }
                    } else {
                        // теоретически возможно, что устройство отвалилось между зондом и handshake
                        debmes(date('y-m-d h:i:s') . ' Session open failed (device went offline?) ' . $ip);
                    }
                }

                // онлайн определяется доступностью, а не состоянием сессии:
                // зонд фазы 1 подключился к IP - устройство онлайн, даже если
                // сессии в этой итерации нет (оборвалась / handshake не удался);
                // сессия оборвалась сама - тоже онлайн, пока зонд следующей
                // итерации не докажет обратное (иначе получались бы ложные
                // офлайны на каждом закрытии сессии устройством)
                if (!$connected and ($session_died or (isset($poll_results[$ip]) and !empty($poll_results[$ip]['connected'])))) {
                    $connected = true;
                }

                $status = $have_result ? json_decode($result) : null;
            } else {
                // ==== 3.1/3.3: соединение на каждый запрос, без сессии ====
                $pool_handled = false;
                if (isset($pre_status[$device['ID']])) {
                    $ps = $pre_status[$device['ID']];
                    if (!empty($ps['connected']) and $ps['status'] !== false and $ps['status'] !== 'json obj data unvalid') {
                        // готовый результат параллельного пула (фаза 1) - переподключение не нужно
                        $connected = true;
                        $result = $ps['status'];
                        $status = json_decode($result);
                        $pool_handled = true;
                        if ($cycle_debug) {
                            debmes(date('H:i:s') . ' Tuya: Status=' . $result);
                        }
                    } elseif (empty($ps['connected'])) {
                        // пул сделал 2 неудачные попытки: устройство офлайн,
                        // традиционный путь пропускаем (не тратим время на коннект)
                        $pool_handled = true;
                    } else {
                        // онлайн, но пул вернул не-статус (например, 'json obj data unvalid'
                        // у RF-пультов) - традиционный путь с alt-статусом 0x0d;
                        // пул подтвердил онлайн, значит коннект будет мгновенным
                        $reachable[$device['ID']] = true;
                    }
                }
                if (!$pool_handled) {
                $hexByte = "0a";
                if ($device['ZIGBEE'] == 0) {
                    $json = '{"gwId":"'.$dev_id.'","devId":"'.$dev_id.'"}';
                } else {
                    $json = '{"cid":"'.$device['UUID'].'"}';
                }

                $payload = $tuya_module->TuyaLocalEncrypt($hexByte, $json, $local_key, $tuya_ver);

                $buf = '';

                if (!isset($reachable[$device['ID']])) {
                    // зонд фазы 1 не прошёл - устройство офлайн
                    debmes(date('y-m-d h:i:s') . ' Offline: no TCP connect within 1 second ' . $local_ip);
                } else {
                    // устройство подтверждённо онлайн (зонд фазы 1) - обычный сокет,
                    // коннект проходит мгновенно
                    $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
                    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
                    socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));
                    if (!socket_connect($socket, $local_ip, 6668)) {
                        // теоретически возможно, что устройство отвалилось между зондом и здесь
                        debmes(date('y-m-d h:i:s') . ' Connect failed (device went offline?) ' . $local_ip);
                        @socket_close($socket);
                    } else {
                        $connected = true;
                    if ($device['SEND12']) {
                        $payload_12 = $tuya_module->TuyaLocalEncrypt('12', $device['FLAGS12'], $local_key, $tuya_ver);
                        $send = socket_send($socket, $payload_12, strlen($payload_12), 0);

                        if ($send != strlen($payload_12)) {
                            debmes('Error sending 12. '.date('y-m-d h:i:s') . ' sended '.$send .' from ' .strlen($payload) . ', ip' . $local_ip );
                        }

                        // Кадровое чтение ответа на 0x12: заголовок 16 байт,
                        // расчёт длины по заголовку, дочитывание остатка кадра
                        $buf = $tuya_module->socket_read_tuya($socket);
                        if ($buf === false) $buf = '';
                        $result = substr($buf, 63, -8);

                        if ($tuya_ver != '3.1') {
                            $result = openssl_decrypt($result, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
                        }
                        if ($cycle_debug) {
                            debmes('12 answer: '.$result);
                        }
                    }
                    $send = @socket_send($socket, $payload, strlen($payload), 0);
                    if ($send === false or $send != strlen($payload)) {
                        debmes('Error sending status. ' . date('y-m-d h:i:s') . ' sended '.$send .' from ' .strlen($payload) . 'ip' . $local_ip);
                    }
                    // Кадровое чтение ответа статуса: заголовок + расчёт длины + остаток кадра
                    $buf = $tuya_module->socket_read_tuya($socket);
                    if ($buf === false) $buf = '';
                    } // connect ok
                } // reachable

                $result = substr($buf, 20, -8);

                if ($tuya_ver != '3.1') {
                    $result = openssl_decrypt($result, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
                }
                //echo $result .  PHP_EOL;

                $status = json_decode($result);
                if ($cycle_debug) {
                    debmes(date('H:i:s') . ' Tuya: Status=' .$result);
                }

                if ($result == 'json obj data unvalid') {
                    if ($cycle_debug) {
                        debmes(date('H:i:s') . ' Tuya: get alt. status');
                    }

                    $hexByte = "0d";

                    if (isset($dps_null[$device['DEV_ID']])) {
                        $dps = $dps_null[$device['DEV_ID']];
                    } else {
                        $sql = "SELECT TITLE from tucommands WHERE DEVICE_ID='" . $device['ID']. "' AND ceil(TITLE)!=0 ORDER BY CAST(TITLE AS UNSIGNED)";
                        $command = SQLSelect($sql);

                        $dps = '';
                        foreach ($command as $d) {
                            $dps .= ','.'"'.$d['TITLE'] .'":null';
                        }
                        $dps = '{'.substr($dps,1).'}';
                        $dps_null[$device['DEV_ID']] = $dps;
                    }

                    if ($cycle_debug) {
                        debmes('Dps:' . $dps);
                    }

                    if ($device['ZIGBEE'] == 0) {
                        $json = '{"devId":"'.$dev_id.'","uid":"","t":"'.time().'","dps": ' . $dps . '}';
                        //$json='{"gwId":"'.$dev_id.'","devId":"'.$dev_id.", "t": '".time().'", "dps": ' . $dps . '}';

                    } else {
                        $json = '{"dps":'.$dps.', "t": "'.time().'","cid":"'.$device['MAC'].'"}';
                    }

                    $payload = $tuya_module->TuyaLocalEncrypt($hexByte, $json, $local_key);

                    $send = @socket_send($socket, $payload, strlen($payload), 0);
                    if ($send === false or $send != strlen($payload)) {
                        debmes('Error sending alt status. ' . date('y-m-d h:i:s') . ' sended '.$send .' from ' .strlen($payload) . 'ip' . $local_ip);
                    }
                    // Кадровое чтение ответа alt-статуса: заголовок + расчёт длины + остаток кадра
                    $buf = $tuya_module->socket_read_tuya($socket);
                    if ($buf === false) $buf = '';

                    $result = substr($buf, 35, -8);
                    $result = openssl_decrypt($result, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);

                    $status = json_decode($result);

                    if ($cycle_debug) {
                        debmes('Result:' . bin2hex($buf));
                        debmes(date('H:i:s') . ' Tuya: alt. status=' . $result);
                    }
                }

                if (isset($socket)) {
                    @socket_close($socket);
                    unset($socket);
                }
                } // !$pool_handled
            }

            // ---- online/offline: по результату подключения (замена старого ping) ----
            if ($connected) {
                $save_dps[$device['ID']]['attempt'] = 0;

                if (!isset($save_dps[$device['ID']]['online']) or $save_dps[$device['ID']]['online'] == 0) {
                    if ($cycle_debug) {
                        debmes('Device '.$device['TITLE'].' online');
                    }
                    $save_dps[$device['ID']]['online'] = 1;
                    $tuya_module->processCommand($device['ID'], 'online', 1);
                }

                tuya_local_process_dps($tuya_module, $device, $status, $save_dps, $cycle_debug);

            } else {

                if (isset($save_dps[$device['ID']]['attempt'])) {
                    $save_dps[$device['ID']]['attempt'] += 1;
                } else {
                    $save_dps[$device['ID']]['attempt'] = 1;
                }
                if ((!isset($save_dps[$device['ID']]['online']) or $save_dps[$device['ID']]['online'] == 1) and $save_dps[$device['ID']]['attempt'] == 5) {
                    if ($cycle_debug) {
                        debmes('Device '.$device['TITLE'].' offline');
                    }
                    $save_dps[$device['ID']]['online'] = 0;
                    $tuya_module->processCommand($device['ID'], 'online', 0);
                }

            }
        }

        // закрываем зонд-сокеты, не переданные в сессию (их быть не должно,
        // но гарантируем, что не остаётся висящих соединений к устройствам)
        foreach ($poll_results as $ip => $r) {
            if (isset($r['socket']) and $r['socket'] !== null) {
                if (is_object($r['socket']) or is_resource($r['socket'])) {
                    @socket_close($r['socket']);
                }
                $poll_results[$ip]['socket'] = null;
            }
        }

        // keepalive-heartbeat (0x09) всем живым сессиям 3.3/3.4 в конце итерации:
        // гейтвей рвёт простаивающие сессии за несколько секунд, и без
        // периодического трафика сессия умирала бы между итерациями (churn
        // переподключений). Heartbeat сбрасывает idle-таймер устройства
        // непосредственно перед sleep. Ответ читается и отбрасывается,
        // чтобы не рассинхронизировать поток кадров
        foreach ($sessions as $hb_ip => $hb_session) {
            if (empty($hb_session['alive']) or empty($hb_session['socket'])) continue;
            if (!isset($hb_session['version'])) continue;
            if ($hb_session['version'] == '3.4') {
                $tuya_module->TuyaLocalSessionHeartbeat34($hb_session);
            } elseif ($hb_session['version'] == '3.3') {
                $tuya_module->TuyaLocalSessionHeartbeat33($hb_session);
            } else {
                continue;
            }
            if (empty($hb_session['alive'])) {
                // отправка не удалась - сокет мёртв: закрываем и забываем
                $tuya_module->TuyaLocalSessionClose($hb_session);
                unset($sessions[$hb_ip]);
            } else {
                // $hb_session - копия из foreach: возвращаем seqno/dev_seqno
                // в реестр, иначе следующий heartbeat/запрос повторит seqno
                if (isset($hb_session['seqno'])) {
                    $sessions[$hb_ip]['seqno'] = $hb_session['seqno'];
                }
                if (isset($hb_session['dev_seqno'])) {
                    $sessions[$hb_ip]['dev_seqno'] = $hb_session['dev_seqno'];
                }
                if (isset($hb_session['push_buffer'])) {
                    $sessions[$hb_ip]['push_buffer'] = $hb_session['push_buffer'];
                }
                $sessions[$hb_ip]['last_cmd'] = time();
            }
        }

    }

    if (file_exists('./reboot') || IsSet($_GET['onetime'])) {
        echo date('H:i:s') . ' Stopping by command REBOOT or ONETIME' . basename(__FILE__) . PHP_EOL;
        // закрываем все открытые локальные сессии
        foreach ($sessions as $session) {
            $tuya_module->TuyaLocalSessionClose($session);
        }
        $sessions = array();
        exit;
    }

    sleep(1);
}

echo date('H:i:s') . ' Unexpected close of cycle' . PHP_EOL;

DebMes('Unexpected close of cycle: ' . basename(__FILE__));
