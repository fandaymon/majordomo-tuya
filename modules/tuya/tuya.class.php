<?php
/**
* Tuya
* @package project
* @author <fandaymon@gmail.com>
* @copyright 2019-2021 (c)
* @version 2021.08.28
*/


Define('TUYA_LOCAL_PORT', 9898);
Define('TUYA_WEB','https://px1.tuyaeu.com');


class tuya extends module
{
   /**
    * tuya
    *
    * Module class constructor
    *
    * @access private
    */
   function __construct()
   {
      $this->name = 'tuya';
      $this->title = 'Tuya smarthome';
      $this->module_category = '<#LANG_SECTION_DEVICES#>';
      $this->checkInstalled();
   }

   /**
    * saveParams
    *
    * Saving module parameters
    *
    * @access public
    */
   function saveParams($data = 0)
   {
      $p = array();
      if (isset($this->id)) {
         $p["id"] = $this->id;
      }
      if (isset($this->view_mode)) {
         $p["view_mode"] = $this->view_mode;
      }
      if (isset($this->edit_mode)) {
         $p["edit_mode"] = $this->edit_mode;
      }
      if (isset($this->data_source)) {
         $p["data_source"] = $this->data_source;
      }
      if (isset($this->tab)) {
         $p["tab"] = $this->tab;
      }
      return parent::saveParams($p);
   }

   /**
    * getParams
    *
    * Getting module parameters from query string
    *
    * @access public
    */
   function getParams()
   {
      global $id;
      global $mode;
      global $view_mode;
      global $edit_mode;
      global $data_source;
      global $tab;

      if (isset($id)) {
         $this->id = $id;
      }
      if (isset($mode)) {
         $this->mode = $mode;
      }
      if (isset($view_mode)) {
         $this->view_mode = $view_mode;
      }
      if (isset($edit_mode)) {
         $this->edit_mode = $edit_mode;
      }
      if (isset($data_source)) {
         $this->data_source = $data_source;
      }
      if (isset($tab)) {
         $this->tab = $tab;
      }
   }

   /**
    * Run
    *
    * Description
    *
    * @access public
    */
   function run()
   {
      global $session;

      $out = array();

      if ($this->action == 'admin') {
         $this->admin($out);
      } else {
         $this->usual($out);
      }

      if (isset($this->owner->action)) {
         $out['PARENT_ACTION'] = $this->owner->action;
      }

      if (isset($this->owner->name)) {
         $out['PARENT_NAME'] = $this->owner->name;
      }

      $out['VIEW_MODE'] = $this->view_mode;
      $out['EDIT_MODE'] = $this->edit_mode;
      $out['MODE'] = $this->mode;
      $out['ACTION'] = $this->action;
      $out['DATA_SOURCE'] = $this->data_source;
      $out['TAB'] = $this->tab;
      $this->data = $out;
      $p = new parser(DIR_TEMPLATES . $this->name . "/" . $this->name . ".html", $this->data, $this);
      $this->result = $p->result;
   }


   function admin(&$out)
   {
      $this->getConfig();

      if ((time() - (int)gg('cycle_tuyaRun')) < (int)$this->config['TUYA_INTERVAL']+30) {
         $out['CYCLERUN'] = 1;
      } else {
         $out['CYCLERUN'] = 0;
      }
      
      if ((time() - (int)gg('cycle_local_tuyaRun')) < 10 * 2) {
         $out['LOCAL_CYCLERUN'] = 1;
      } else {
         $out['LOCAL_CYCLERUN'] = 0;
      }

      if ((time() - (int)gg('cycle_tuya_iotRun')) < 10 * 2) {
         $out['IOT_CYCLERUN'] = 1;
      } else {
         $out['IOT_CYCLERUN'] = 0;
      }


      $out['TUYA_USERNAME'] = $this->config['TUYA_USERNAME'];
      $out['TUYA_PASSWD'] = $this->config['TUYA_PASSWD'];
      $out['TUYA_INTERVAL'] = $this->config['TUYA_INTERVAL'];
      $out['TUYA_LOCAL_INTERVAL'] = $this->config['TUYA_LOCAL_INTERVAL'];
      $out['TUYA_LOCAL_IP'] = $this->config['TUYA_LOCAL_IP'];
      $out['TUYA_BZTYPE'] = $this->config['TUYA_BZTYPE'];
      $out['TUYA_CCODE'] = $this->config['TUYA_CCODE'];
      $out['TUYA_SID'] = $this->config['TUYA_SID'];
      $out['TUYA_WEB'] = $this->config['TUYA_WEB'];
      $out['TUYA_WEB_INTERVAL'] = $this->config['TUYA_WEB_INTERVAL'];
      $out['TUYA_WEB_ENDPOINT'] = $this->config['TUYA_WEB_ENDPOINT'];
      $out['TUYA_CYCLE_DEBUG'] = $this->config['TUYA_CYCLE_DEBUG'];
      $out['TUYA_HA'] = $this->config['TUYA_HA'];
      $out['TUYA_IOT'] = $this->config['TUYA_IOT'];
      $out['TUYA_CLIENT_ID'] = $this->config['TUYA_CLIENT_ID'];
      $out['TUYA_CLIENT_SECRET'] = $this->config['TUYA_CLIENT_SECRET'];
      $out['TUYA_SELECTED_HOME'] = $this->config['TUYA_SELECTED_HOME'];
      $out['TUYA_HOMES'] = array();
      if (!empty($this->config['TUYA_WEB']) && !empty($this->config['TUYA_SID'])) {
         try {
            $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.location.list',
                                                 'requiresSID'=> 1]);
            $result=json_decode($apiResult , true);
            if (is_array($result) && !empty($result['result'])) {
               $out['TUYA_HOMES'] = $result['result'];
            }
         } catch (Throwable $e) {
            debmes('Tuya homes list error: ' . $e->getMessage());
         }
      }
      // Помечаем выбранный дом для шаблона (парсер не умеет сравнивать два поля)
      if (!empty($out['TUYA_HOMES'])) {
         foreach ($out['TUYA_HOMES'] as $hk => $home) {
            $out['TUYA_HOMES'][$hk]['SELECTED'] = (isset($home['groupId']) && $home['groupId'] == $this->config['TUYA_SELECTED_HOME']) ? 1 : 0;
         }
      }

      if ($this->view_mode=='update_settings') {

         global $tuya_username;
         $this->config['TUYA_USERNAME'] = $tuya_username;

         global $tuya_passwd;
         $this->config['TUYA_PASSWD'] = $tuya_passwd;
         
         global $tuya_ha;
         if (isset($tuya_ha) && $tuya_ha) { 
            $this->config['TUYA_HA'] = true;
         } else {
            $this->config['TUYA_HA'] = false;
         }   

         global $tuya_interval;
         $this->config['TUYA_INTERVAL'] = $tuya_interval;
         
         global $tuya_local_interval;
         $this->config['TUYA_LOCAL_INTERVAL'] = $tuya_local_interval;

         global $tuya_local_ip;
         $this->config['TUYA_LOCAL_IP'] = $tuya_local_ip;         

         global $tuya_sid;
         $this->config['TUYA_SID'] = $tuya_sid;

         global $tuya_bztype;
         if (!isset($tuya_bztype) or empty($tuya_bztype)) {
            $tuya_bztype = 'tuya';
         } elseif ($tuya_bztype != 'tuya' and $tuya_bztype != 'smart_life') {
            $tuya_bztype = 'tuya';
         } 
         if ($tuya_bztype != $this->config['TUYA_BZTYPE']) {
            $this->config['TUYA_SID'] = '';
         }    
         $this->config['TUYA_BZTYPE'] = $tuya_bztype;

         global $tuya_ccode;
         $this->config['TUYA_CCODE'] = $tuya_ccode;

         
         global $tuya_web;
         $this->config['TUYA_WEB'] = $tuya_web;
         
         global $tuya_web_interval;
         $this->config['TUYA_WEB_INTERVAL'] = $tuya_web_interval;

         global $tuya_web_endpoint;
         $this->config['TUYA_WEB_ENDPOINT'] = $tuya_web_endpoint;

         global $tuya_iot;
         $this->config['TUYA_IOT'] = $tuya_iot;
         global $tuya_client_id;
         $this->config['TUYA_CLIENT_ID'] = $tuya_client_id;
         global $tuya_client_secret;
         $this->config['TUYA_CLIENT_SECRET'] = $tuya_client_secret;

         
         global $tuya_cycle_debug;
         $this->config['TUYA_CYCLE_DEBUG'] = $tuya_cycle_debug;

         global $tuya_selected_home;
         $this->config['TUYA_SELECTED_HOME'] = $tuya_selected_home;

         if ($this->config['TUYA_HA']) {
            $token=json_decode($this->getToken($tuya_username,$tuya_passwd,$tuya_bztype,$tuya_ccode));
            //debmes($token->responseStatus);
            if (isset($token->responseStatus) && $token->responseStatus === 'error') {
               $message = $token->responseMsg;
               debmes($message);
            }
            $this->config['TUYA_ACCESS_TOKEN']=$token->access_token;
            $this->config['TUYA_REFRESH_TOKEN']=$token->refresh_token;
            $this->config['TUYA_TIME']=time()+$token->expires_in;
            $this->Tuya_Discovery_Devices($token->access_token);      


         }
         $this->saveConfig();
         
         if ($this->config['TUYA_WEB']) {
            if (is_null($this->config['TUYA_WEB_ENDPOINT']) or $this->config['TUYA_WEB_ENDPOINT']=='' or $this->config['TUYA_WEB_ENDPOINT']!='https://a1.tuyaeu.com/api.json') {
               $this->config['TUYA_WEB_ENDPOINT']='https://a1.tuyaeu.com/api.json';
               $this->saveConfig();
            }
            if ($this->config['TUYA_SID']==NULL || $this->config['TUYA_SID']=='') {
               $result=$this->Tuya_Web_Login();
            }
            $this->Tuya_Web_Discovery_Devices();
         }         

         setGlobal('cycle_tuyaControl', 'restart');
         setGlobal('cycle_local_tuyaControl', 'restart');
         setGlobal('cycle_tuya_iotControl', 'restart');


         $this->redirect('?');
      }
      if (isset($this->data_source) && !$_GET['data_source'] && !$_POST['data_source']) {
         $out['SET_DATASOURCE'] = 1;
      }

      if ($this->data_source == 'tudevices' || $this->data_source == '') {
         if ($this->view_mode == '' || $this->view_mode == 'search_tudevices') {
            if (isset($this->tab) and $this->tab == 'scene') $this->getScenes();

            $this->search_tudevices($out);
         }
         if ($this->view_mode == 'edit_tudevices') {
            $this->edit_tudevices($out, $this->id);
         }
         if ($this->view_mode == 'delete_tudevices') {
            $this->delete_tudevices($this->id);
            $this->redirect("?data_source=tudevices&tab=". $this->tab);
         }
         if ($this->view_mode == 'refresh_tudevices') {
            $this->refresh_tudevices($this->id);
            $this->redirect("?data_source=tudevices&tab=". $this->tab);
         }         
      }


      if ($this->data_source == 'tucommands') {
         if ($this->view_mode == '' || $this->view_mode == 'search_tucommands') {
            $this->search_tucommands($out);
         }
         if ($this->view_mode == 'edit_tucommands') {
            $this->edit_tucommands($out, $this->id);
         }
      }
   }

   /**
    * FrontEnd
    *
    * Module frontend
    *
    * @access public
    */
   function usual(&$out)
   {
      if ($this->ajax) {
         global $op;
            if ($op == 'scan') {
               $this->scanDevices();
               exit;
            }
            if ($op == 'run_scene') {
               global $dev_id;
               tuyaScene($dev_id);
               exit;
            }
            if ($op == 'info_scene') {
               global $dev_id;
               $this->infoScene($dev_id);
               exit;
            }
    
            if ($op == 'run_ir') {
               global $dev_id;
               global $id;
               
               $rec = SQLSelectOne("SELECT TITLE FROM tuircommand WHERE ID=" .$id);
               TuyaIR($dev_id, $rec['TITLE']);
               exit;
            }    

 //        if ($op == 'process') {
 //           global $message;
 //           global $ip;
 //           global $log_debmes;
 //           global $log_gw_heartbeat;

//            $this->processMessage($message, $ip, $log_debmes, $log_gw_heartbeat);
 //        }
      }
      $this->admin($out);
   }

   /**
    * tudevices search
    *
    * @access public
    */
   function search_tudevices(&$out)
   {
      require(DIR_MODULES . $this->name . '/tuya_search.inc.php');
   }

   /**
    * tudevices edit/add
    *
    * @access public
    */
   function edit_tudevices(&$out, $id)
   {
      require(DIR_MODULES . $this->name . '/tuya_edit.inc.php');
   }

   /**
    * tudevices delete record
    *
    * @access public
    */
   function delete_tudevices($id)
   {
    	$rec = SQLSelectOne("SELECT * FROM tudevices WHERE ID=" . (int)$id);
       
    	if ($rec['IR_FLAG'] ) {
        	SQLExec("DELETE FROM tuircommand WHERE DEVICE_ID='" . $rec['ID'] . "'");
    	}   

		SQLExec("DELETE FROM tuvalues WHERE ID IN (SELECT ID FROM tucommands WHERE DEVICE_ID='" . $rec['ID'] . "')");
    	SQLExec("DELETE FROM tucommands WHERE DEVICE_ID='" . $rec['ID'] . "'");
		SQLExec("DELETE FROM tudevices WHERE ID='" . $rec['ID'] . "'");
   }

   function refresh_tudevices($id)
   {
       $rec = SQLSelectOne("SELECT * FROM tudevices WHERE ID=" . (int)$id);
       
       if ($rec['IR_FLAG'] ) {
         SQLExec("DELETE FROM tuircommand WHERE DEVICE_ID='" . $rec['ID'] . "'");
       }   

   }   

   /**
    * tucommands search
    *
    * @access public
    */
   function search_tucommands(&$out)
   {
      require(DIR_MODULES . $this->name . '/tucommands_search.inc.php');
   }

   /**
    * tucommands edit/add
    *
    * @access public
    */
   function edit_tucommands(&$out, $id)
   {
      require(DIR_MODULES . $this->name . '/tucommands_edit.inc.php');
   }

 
   function scanDevices() {

      $udp_key_v31 = hex2bin(md5('yGAdlopoPVldABfn'));
      $udp_key_v33_34 = hex2bin(md5('yGAdlopoPVldABfn')); // Для совместимости, может быть одинаковым
      $udp_key_v35 = md5('yGAdlopoPVldABfn', true); // Binary MD5 для AES ключа
  
      $devices = array();
      $found_devices = array(); // Для отслеживания уникальных ID устройств
  
      // Получаем локальный IP-адрес один раз
      $local_ip = $this->getLocalIPAddress();
      $broadcast_address = '255.255.255.255'; // Обычно так

  
      // Сокет для протокола 3.1 (порт 6666)
      $socket_v31 = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
      socket_bind($socket_v31, "0.0.0.0", 6666);
      socket_set_option($socket_v31, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 2, "usec" => 0));
  
      // Сокет для протоколов 3.3 и 3.4 (порт 6667)
      $socket_v33_34 = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
      socket_bind($socket_v33_34, "0.0.0.0", 6667);
      socket_set_option($socket_v33_34, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 2, "usec" => 0));
  
      // Сокет для протокола 3.5 (порт 7000)
      $socket_v35 = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
      socket_bind($socket_v35, $local_ip, 7000);
      socket_set_option($socket_v35, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 2, "usec" => 0));
      socket_set_option($socket_v35, SOL_SOCKET, SO_BROADCAST, 1); // Включаем широковещание
  
      echo '<H4>В локальной сети найдены следующие устройства:</H2>';
      echo '<table>';
  
      $start_time = time();
      $scan_duration = 10; // Общая продолжительность сканирования в секундах
      $seq_v35 = 0;
  
      while ((time() - $start_time) < $scan_duration) {
          $read_sockets = array($socket_v31, $socket_v33_34, $socket_v35);
          $write = null;
          $except = null;
          $num_changed_sockets = socket_select($read_sockets, $write, $except, 0, 500000); // 0.5 секунды таймаут
  
          if ($num_changed_sockets > 0) {
              foreach ($read_sockets as $socket) {
                  $from = null;
                  $port = null;
                  $buf = '';
                  socket_recvfrom($socket, $buf, 2048, 0, $from, $port);
  
                  if ($buf) {
                     $prefix = bin2hex(substr($buf, 0, 4));
  
                     if ($prefix == '000055aa') {
                        // Обработка пакетов протоколов 3.3, 3.4
                        $data = substr($buf, 20, -8);
                        $udp_key = ($port == 6666) ? $udp_key_v31 : $udp_key_v33_34;
                        $result_json = openssl_decrypt($data, 'AES-128-ECB', $udp_key, OPENSSL_RAW_DATA);
                        $result = json_decode($result_json, true);
                        if ($result && isset($result['gwId']) && !in_array($result['gwId'], $found_devices)) {
                        $this->displayDeviceInfo($result, $from, ($port == 6666) ? 'v3.1' : 'v3.3/v3.4');
                           $found_devices[] = $result['gwId'];
                        }

                     } elseif ($prefix == '00006699') {
                          // Обработка пакетов протокола 3.5

                        if ($from != $local_ip) {
                           $packet = $buf;
                           $lenBytes = substr($packet, 14, 4);
                           $totalLen = unpack("N", $lenBytes)[1]; // big-endian
                        
                           // Расчёт длины payload
                           $payloadLen = $totalLen - 12 - 16; // - IV - tag
                           if ($payloadLen <= 0) return null;
                           
                           $aad = substr($packet, 4, 14);
                           
                           $iv = substr($packet, 18, 12);
                           $payload = substr($packet, 30, $payloadLen);
                           $tag = substr($packet, 30 + $payloadLen, 16);
                        
                           // Расшифровка
                           $key = md5("yGAdlopoPVldABfn", true);
                           $decrypted = openssl_decrypt($payload, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
 
                           if ($decrypted !== false) {
                              // Проверка на префикс кода возврата (4 байта)
                              if (strlen($decrypted) > 4) {
                                 $return_code_hex = bin2hex(substr($decrypted, 0, 4));
                                 $v35_payload_json = substr($decrypted, 4);
                                 $v35_result = json_decode($v35_payload_json, true);
                                 if ($v35_result && isset($v35_result['gwId']) && !in_array($v35_result['gwId'], $found_devices)) {
                                    $this->displayDeviceInfo($v35_result, $from, 'v3.5');
                                    $found_devices[] = $v35_result['gwId'];
                                 }

                              } else {
                                 $v35_result = json_decode($decrypted, true);
                                 if ($v35_result && isset($v35_result['gwId']) && !in_array($v35_result['gwId'], $found_devices)) {
                                    $this->displayDeviceInfo($v35_result, $from, 'v3.5');
                                       $found_devices[] = $v35_result['gwId'];
                                 }
                              }
                           }
                        }
                     }
                  }
              }
          }
  
          // Отправка широковещательного запроса для v3.5 периодически
          if ($local_ip) {

            $discovery_payload = json_encode(["from" => "app", "ip" => $local_ip]);
			   $v35_packet = $this->encodeMessage35($discovery_payload, $udp_key_v35, 37, 0);
            socket_sendto($socket_v35, $v35_packet, strlen($v35_packet), 0, $broadcast_address, 7000);

          }
          usleep(250000); // 0.25 секунды задержка между широковещательными запросами
      }
  
      echo '</table>';
      socket_close($socket_v31);
      socket_close($socket_v33_34);
      socket_close($socket_v35);




   }
   function getLocalIPAddress() {
      $this->getConfig();
      if (!empty($this->config['TUYA_LOCAL_IP'])) {
         return $this->config['TUYA_LOCAL_IP'];
      }
      if (function_exists('net_get_interfaces')) {
         $interfaces = net_get_interfaces();
         foreach ($interfaces as $info) {
            if (empty($info['unicast'])) { continue; }
            foreach ($info['unicast'] as $address) {
               if (!empty($address['address'])) {
                  $addr = $address['address'];
                  if ($addr !== '::1' && strpos($addr, '127.') !== 0 && strpos($addr, ':') === false) {
                     return $addr;
                  }
               }
            }
         }
      }
      $hostname = gethostname();
      $ip = ($hostname !== false) ? gethostbyname($hostname) : '';
      if ($ip === false || $ip === $hostname || strpos($ip, '127.') === 0 || $ip === '::1') {
         $ip = '';
      }
      if ($ip === '') {
         // Фолбэк: вывод hostname -I
         $ipOut = trim((string)exec('hostname -I'));
         if ($ipOut !== '') {
            $ips = explode(' ', $ipOut);
            $ip = $ips[0];
         }
      }
      return ($ip !== '' && $ip !== '127.0.0.1') ? $ip : '';
    
   }


   function displayDeviceInfo($result, $ip, $protocol) {

      $dev_id = (isset($result['devId'])) ? $result['devId'] : (isset($result['gwId']) ? $result['gwId'] : null);
  
      $protocol = (isset($result['version']) ? $result['version'] : '');
  
      if ($dev_id) {
          echo '<tr>';
  
          $rec = SQLSelectOne("SELECT * FROM tudevices WHERE DEV_ID='" . $dev_id . "'");
          if (isset($rec['ID']) && ($rec['DEV_IP'] != $ip || ( $rec['TUYA_VER'] != $protocol))) {
              $rec['DEV_IP'] = $ip;
              $rec['TUYA_VER'] = $protocol;
              SQLUpdate('tudevices', $rec);
          } elseif (!isset($rec['ID'])) {
              $new_device = array(
                  'DEV_ID' => $dev_id,
                  'DEV_IP' => $ip,
                  'TUYA_VER' => $protocol,
                  'TITLE' => 'Новое Tuya устройство (' . $dev_id . ')'
              );
              SQLInsert('tudevices', $new_device);
          }
          //$rec = SQLSelectOne("SELECT * FROM tudevices WHERE DEV_ID='" . $dev_id . "'");
  
          echo '<td><b>' . (isset($rec['TITLE']) ? $rec['TITLE'] : '') . '</b></td>';
          echo '<td>' . $dev_id . '</td>';
          echo '<td> (' . $protocol  . ') </td>';
          echo '<td>' . $ip . '</td>';
          echo '</tr>';
      }
  }   
   
   function getScenes() {
      $this->getConfig();
      if ($this->config['TUYA_WEB']) {
         $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.location.list',
                                          'requiresSID'=> 1]);

         $result=json_decode($apiResult , true);
         $gid= $result['result'][0] ['groupId'];


         $action = "tuya.m.linkage.rule.query";

         $apiResult = $this->TuyaWebRequest(['action'=>$action,
                                                   'gid'=>$gid,
                                                   'requiresSID'=> 1]);
         $result=json_decode($apiResult , true);
         
         if ($result['result']) {
            foreach($result['result'] as $scene) {
               $rec = SQLSelectOne("SELECT * FROM tudevices WHERe DEV_ID='" . $scene['id'] . "' AND TYPE='scene';");
               if ($rec) {
                  if ($rec['TITLE'] != $scene['name']) {
                     $rec['TITLE'] = $scene['name'];
                     SQLUpdate('tudevices', $rec);
                  }   
               } else {
                  $rec = array();
                  $rec['DEV_ID'] = $scene['id'];
                  $rec['TITLE'] = $scene['name'];
                  $rec['TYPE'] = 'scene';
                  SQLInsert('tudevices', $rec);
               }
            }   
         }   
      }   
   }

   function infoScene($dev_id) {
      debmes('Info Scene running');
      $this->getConfig();
      if ($this->config['TUYA_WEB']) {
         $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.location.list',
                                          'requiresSID'=> 1]);

         $result=json_decode($apiResult , true);
         $gid= $result['result'][0] ['groupId'];


         $action = "tuya.m.linkage.rule.query";

         $apiResult = $this->TuyaWebRequest(['action'=>$action,
                                                   'gid'=>$gid,
                                                   'requiresSID'=> 1]);
         $result=json_decode($apiResult , true);
         
         if ($result['result']) {
            foreach($result['result'] as $scene) {
               debmes('Scene: ' . $scene['id']);
               if ($scene['id'] == $dev_id) {
                  foreach($scene['actions'] as $action) {
                     echo var_dump($action);
                     echo '<BR>------------------<BR>';
                  }
               }
            }
            exit;   
         }   
      }   
   }

   function getToken($username,$passwd,$bztype,$ccode) {
    $sURL = 'https://px1.tuyaeu.com/homeassistant/auth.do';
    $sPD = "userName=".$username."&password=".$passwd."&countryCode=".$ccode."&bizType=".$bztype."&from=tuya"; 
    $aHTTP = array(
	  'http' => 
	    array(
	    'method'  => 'POST', 
	    'header'  => 'Content-type: application/x-www-form-urlencoded',
	    'content' => $sPD
	  )
     );
     $context = stream_context_create($aHTTP);
     $contents = file_get_contents($sURL, false, $context);
     
     return $contents;
   }

   function RefreshToken(){
     $this->getConfig();

     if (time()>$this->config['TUYA_TIME']) {
      $sURL = 'https://px1.tuyaeu.com/';
      $sPD = "grant_type=refresh_token&refresh_token=".$this->config['TUYA_REFRESH_TOKEN'];


      $aHTTP = array(
	  'http' => 
	    array(
	    'method'  => 'GET', 
	    'header'  => 'Content-type: application/x-www-form-urlencoded',
	    'content' => $sPD
	  )
      );
      $context = stream_context_create($aHTTP);
      $contents = file_get_contents($sURL, false, $context);
        
      $token=json_decode($contents);
      
      if ($token->access_token) {
         $this->config['TUYA_ACCESS_TOKEN'] = $token->access_token;
         $this->config['TUYA_REFRESH_TOKEN'] = $token->refresh_token;
         $this->config['TUYA_TIME'] = time() + $token->expires_in;

         $this->saveConfig();
       } else {
         $tuya_username = $this->config['TUYA_USERNAME'];
         $tuya_passwd = $this->config['TUYA_PASSWD'];
         $tuya_interval = $this->config['TUYA_INTERVAL'];
         $tuya_bztype = $this->config['TUYA_BZTYPE'] ;
         $tuya_ccode = $this->config['TUYA_CCODE'];
	      
         $token=json_decode($this->getToken($tuya_username,$tuya_passwd,$tuya_bztype,$tuya_ccode));
         //debmes($token->responseStatus);
         if (isset($token->responseStatus) && $token->responseStatus === 'error') {
            $message = $token->responseMsg;
            debmes("Can't get tooken: ". $message);
         }
         $this->config['TUYA_ACCESS_TOKEN']=$token->access_token;
         $this->config['TUYA_REFRESH_TOKEN']=$token->refresh_token;
         $this->config['TUYA_TIME']=time()+$token->expires_in;
         $this->Tuya_Discovery_Devices($token->access_token);      

         $this->saveConfig();
       }
      }

     return $this->config['TUYA_ACCESS_TOKEN'];
   }

  function TuyaLocalEncrypt($command, $json, $local_key, $tuya_ver='3.3') {
   $prefix="000055aa00000000000000";
   $suffix="000000000000aa55";
   if ($tuya_ver == '3.1') {
      $json_payload=$json;
   } else {   
      $json_payload=openssl_encrypt($json, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
   }
   if ($command != "0a" and $command != "12" and $tuya_ver != "3.1") {
    $json_payload = hex2bin("332E33000000000000000000000000" . bin2hex($json_payload));
   }


   $postfix_payload = hex2bin(bin2hex($json_payload) . $suffix);
   $postfix_payload_hex_len = dechex(strlen($postfix_payload));

   if (strlen($postfix_payload_hex_len)>2) {
    $buffer = hex2bin($prefix . $command . '00000' . $postfix_payload_hex_len ) . $postfix_payload;

   } else { 
    $buffer = hex2bin($prefix . $command . '000000' . $postfix_payload_hex_len ) . $postfix_payload;
   }

   $buffer=bin2hex($buffer);
   $buffer1=strtoupper(substr($buffer,0,-16));

   $hex_crc = dechex(crc32(hex2bin($buffer1)));
   $hex_crc=str_pad($hex_crc,8,"0",STR_PAD_LEFT);
   $buffer=substr($buffer,0,-16) .($hex_crc).substr($buffer,-8);
   return hex2bin($buffer);
  }
  
       
  function TuyaLocalMsg($command,$dev_id,$local_key,$local_ip,$data='',$cid='',$tuya_ver='3.3') {

   if ($tuya_ver == '3.4') {

      return $this->TuyaLocalMsg34($command,$dev_id,$local_key,$local_ip,$data,$cid);
   } else if ($tuya_ver == '3.5') {
      return $this->tuyaLocalMsg35($command,$dev_id,$local_key,$local_ip,$data,$cid);
   }

   $prefix="000055aa00000000000000";
   $suffix="000000000000aa55";
   
   if ($tuya_ver == '3.1') {
      $gw_name='uid';
   } else {
      $gw_name='gwId';
   }

   if ($command=='STATUS') {
    $hexByte="0a";
    $json='{"'.$gw_name.'":"'.$dev_id.'","devId":"'.$dev_id.'"}';

   } else {
    $hexByte="07";
    if ($cid=='') {
      $dps=$data;
      $json='{"'.$gw_name.'":"'.$dev_id.'","devId":"'.$dev_id.'", "t": "'.time().'", "dps": ' . $dps . '}';
    } else {
      $json='{"dps":'.$data.',"cid":"'.$cid.'","t":'.time().'}';
    }     
   }

   if ($tuya_ver == '3.1') {
      if ($command != 'STATUS') {
       $json_payload = base64_encode(openssl_encrypt($json, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA));
       
       $preMd5String = 'data=' . $json_payload . '||lpv=' .   hex2bin("332E31") . '||' . $local_key;

       $hexdigest = md5($preMd5String );
       $json_payload = hex2bin("332E31") . substr($hexdigest,8,16) . $json_payload;
      } else {
       $json_payload = $json;
      }   
   } else {   
    $json_payload=openssl_encrypt($json, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
    if ($command != 'STATUS') {
     $json_payload = hex2bin("332E33000000000000000000000000" . bin2hex($json_payload));
    }

   }
   
   

   $postfix_payload = hex2bin(bin2hex($json_payload) . $suffix);
   $postfix_payload_hex_len = dechex(strlen($postfix_payload));


   if (strlen($postfix_payload_hex_len)>2) {
      $buffer = hex2bin($prefix . $hexByte . '00000' . $postfix_payload_hex_len ) . $postfix_payload;

   } else { 
      $buffer = hex2bin($prefix . $hexByte . '000000' . $postfix_payload_hex_len ) . $postfix_payload;
   }
   $buffer=bin2hex($buffer);
   $buffer1=strtoupper(substr($buffer,0,-16));

   $hex_crc = dechex(crc32(hex2bin($buffer1)));
   $hex_crc=str_pad($hex_crc,8,"0",STR_PAD_LEFT);
   $buffer=substr($buffer,0,-16) .($hex_crc).substr($buffer,-8);
   $data=$this->Tuya_send_receive(hex2bin($buffer),$local_ip);
   $result = substr($data,20,-8);
   
   if (mb_substr($result,0,1) == '{' ) {
    return $result;
   } else if ($tuya_ver == '3.1') {
      $result = openssl_decrypt(base64_decode($result), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
   } else {       
      $result = openssl_decrypt($result, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
   } 
   return $result;
  
  }

  function requestLocalStatus(){
   $devices = SQLSelect("SELECT * FROM tudevices WHERE LOCAL_KEY!='' and DEV_IP!='' ORDER BY DEV_ID");
   foreach($devices as $device) {
    $mdev=strpos($device['DEV_ID'],'_');
    if ($mdev>0 and substr($device['DEV_ID'],$mdev+1)==1) {
       $dev_id=substr($device['DEV_ID'],0,$mdev);
       $status='';
       $status=$this->TuyaLocalMsg('STATUS',$dev_id,$device['LOCAL_KEY'],$device['DEV_IP'],'','',$device['TUYA_VER']);
       
       if ($status!='') { 
       // debmes('Status: '.$status.' '.$device['DEV_IP']);
        $status=json_decode($status);
        $dps=$status->dps;
        foreach ($dps as $k=>$d){
         if (is_bool($d)) {
          $d=($d)?1:0;
         } 
         if ($k=='1'){
          $k='state';
          $this->processCommand($device['ID'],$k,$d);
         } elseif ($k<8) {
          $dev_k=SQLSelectOne('SELECT ID FROM tudevices WHERE DEV_ID="' . $dev_id .'_' .$k.'"');
          $k='state';
          $this->processCommand($dev_k['ID'],$k,$d);
         } else {
          $this->processCommand($device['ID'],$k,$d);

         }
         
       }
       $dps=json_encode($dps);
       $data=$dps;     
       $this->processCommand($device['ID'],'report',$data);
      }


  
    } else {
     $status=$this->TuyaLocalMsg('STATUS',$device['DEV_ID'],$device['LOCAL_KEY'],$device['DEV_IP'],'','',$device['TUYA_VER']);
     if ($status!='') { 
      //debmes('Status: '.$status.' '.$device['DEV_IP']);
      $status=json_decode($status);
      $dps=$status->dps;
      foreach ($dps as $k=>$d){
       if (is_bool($d)) {
        $d=($d)?1:0;
       } 
       if ($k=='1'){
        $k='state';
       }
       $this->processCommand($device['ID'],$k,$d);
      }
      $dps=json_encode($dps);
      $data=$dps;     
      $this->processCommand($device['ID'],'report',$data);
     }

    }
   }
  }


  // ==== Сессионный транспорт Tuya Local (3.4 / 3.5) ====
  // Сессия = живое TCP-соединение + согласованный session key.
  // Открывается один раз (handshake), переиспользуется при опросе,
  // перевыполняется только при обрыве связи.

  // ==== SeqNo сессии (3.4/3.5, защита от replay) ====
  // Устройство запоминает последний принятый seqno клиента: пакет с
  // seqno <= последнего - повтор/атака, сессия рвётся (RST). Поэтому seqno
  // строго растёт на КАЖДЫЙ отправленный пакет (0x09/0x0d/0x10/0x12):
  // handshake использовал 1 и 2, дальше - 3,4,5,...
  // Дополнительно запоминаем seqno, который присылает само устройство
  // (dev_seqno, в т.ч. из push-кадров): следующий исходящий не должен быть
  // меньше него.
  function tuyaSessionNextSeq(&$session) {
   $base = isset($session['seqno']) ? (int)$session['seqno'] : 2;
   if (isset($session['dev_seqno']) and (int)$session['dev_seqno'] > $base) {
      $base = (int)$session['dev_seqno'];
   }
   $session['seqno'] = $base + 1;
   return $session['seqno'];
  }

  // Запомнить seqno из входящего кадра (3.4: байты 4-7 заголовка;
  // 3.5: байты 6-9 - после magic и return-code)
  function tuyaSessionObserveSeq(&$session, $buf) {
   if (!is_array($session) or !is_string($buf) or $buf === '') return;
   $seq = 0;
   if (isset($session['version']) and $session['version'] == '3.5') {
      if (strlen($buf) >= 10) $seq = unpack('N', substr($buf, 6, 4))[1];
   } else {
      if (strlen($buf) >= 8) $seq = unpack('N', substr($buf, 4, 4))[1];
   }
   if ($seq > 0 and (!isset($session['dev_seqno']) or $seq > (int)$session['dev_seqno'])) {
      $session['dev_seqno'] = $seq;
   }
  }

  // Закрыть сессию (любой версии)
  function TuyaLocalSessionClose(&$session) {
   if (!is_array($session) || empty($session['socket'])) return;
   // PHP 8: socket_create() возвращает объект Socket, PHP 7 - resource
   if (is_object($session['socket']) or is_resource($session['socket'])) {
      @socket_close($session['socket']);
   }
   $session['socket'] = null;
   $session['alive'] = false;
  }

  // Прочитать отложенные push-сообщения устройства (неблокирующе).
  // Возвращает массив расшифрованных открыток (возможно пустой).
  function TuyaLocalReadPush(&$session) {
   if (!is_array($session) || empty($session['version'])) return array();
   if ($session['version'] == '3.4') return $this->TuyaLocalSessionPush34($session);
   if ($session['version'] == '3.5') return $this->TuyaLocalSessionPush35($session);
   if ($session['version'] == '3.3') return $this->TuyaLocalSessionPush33($session);
   return array();
  }

  // Push-кадры 3.4 (неблокирующий poll + кадр за кадром)
  function TuyaLocalSessionPush34(&$session) {
   $result = array();
   if (!is_array($session) || empty($session['alive']) || empty($session['socket'])) {
      return $result;
   }
   $socket = $session['socket'];
   $guard = 0;
   while ($guard++ < 8) {
      $read = array($socket);
      $write = array();
      $except = array();
      $n = @socket_select($read, $write, $except, 0, 0);
      if ($n === false || $n === 0) break;
      $buf = $this->socket_read_tuya($socket);
      if ($buf === false || $buf === '') {
         $session['alive'] = false;
         break;
      }
      $this->tuyaSessionObserveSeq($session, $buf);
      $dec = openssl_decrypt(substr($buf, 20, -36), 'AES-128-ECB', $session['key'], OPENSSL_RAW_DATA);
      if ($dec !== false && $dec !== '') {
         $result[] = $dec;
      }
   }
   return $result;
  }

  // Push-кадры 3.5 (неблокирующий poll + кадр за кадром)
  function TuyaLocalSessionPush35(&$session) {
   $result = array();
   if (!is_array($session) || empty($session['alive']) || empty($session['socket'])) {
      return $result;
   }
   $sock = $session['socket'];
   $guard = 0;
   while ($guard++ < 8) {
      $read = array($sock);
      $write = array();
      $except = array();
      $n = @socket_select($read, $write, $except, 0, 0);
      if ($n === false || $n === 0) break;
      $frame = $this->socket_read_tuya35($sock);
      if ($frame === false) {
         $session['alive'] = false;
         break;
      }
      $this->tuyaSessionObserveSeq($session, $frame);
      $dec = $this->decodeMessage35($frame, $session['key']);
      if ($dec === false || $dec === null) continue;
      $result[] = str_replace("\x00", "", $dec);
   }
   return $result;
  }

  // Push-кадры 3.3 (неблокирующий poll + кадр за кадром). Сначала отдаём
  // буфер push-кадров, встретившихся при чтении ответов на команды
  // (push может прийти между запросом и ответом). Payload push-кадра
  // 3.3 расшифровывается со смещением 35 (заголовок 16 + префикс "3.3\0.."
  // 15 + 4 служебных байта), обычный ответ статуса - со смещения 20.
  function TuyaLocalSessionPush33(&$session) {
   $result = array();
   if (!is_array($session) || empty($session['alive']) || empty($session['socket'])) {
      return $result;
   }
   if (!empty($session['push_buffer']) and is_array($session['push_buffer'])) {
      $result = $session['push_buffer'];
      $session['push_buffer'] = array();
   }
   $socket = $session['socket'];
   $guard = 0;
   while ($guard++ < 8) {
      $read = array($socket);
      $write = array();
      $except = array();
      $n = @socket_select($read, $write, $except, 0, 0);
      if ($n === false || $n === 0) break;
      $buf = $this->socket_read_tuya($socket);
      if ($buf === false || $buf === '') {
         $session['alive'] = false;
         break;
      }
      $this->tuyaSessionObserveSeq($session, $buf);
      $cmd = (strlen($buf) >= 12) ? unpack('N', substr($buf, 8, 4))[1] : 0;
      $dec = openssl_decrypt(substr($buf, ($cmd == 8) ? 35 : 20, -8), 'AES-128-ECB', $session['key'], OPENSSL_RAW_DATA);
      if ($dec !== false && $dec !== '') {
         $result[] = $dec;
      }
   }
   return $result;
  }

  // Открыть постоянную сессию 3.3. Handshake у 3.3 нет: сессия - это просто
  // открытое TCP-соединение, ключ сессии = LOCAL_KEY устройства. Команды
  // STATUS (0x0a) / SET (0x07) / ALTSTATUS (0x0d) / HEART_BEAT (0x09) идут
  // в это же соединение с растущим seqno (устройство эхо-подтверждает seqno
  // в ответах, тупиковые повторы не нужны и вредны - см. tuyaSessionNextSeq).
  // $existing_socket - уже подключённый сокет из пула проб.
  // Возвращает false, если устройство недоступно; массив сессии иначе.
  function TuyaLocalSessionOpen33($dev_id, $local_key, $local_ip, $existing_socket = null) {
   $given = ($existing_socket !== null) && (is_object($existing_socket) || is_resource($existing_socket));
   if ($given) {
      // ВАЖНО: без второго аргумента (socket_set_block($sk, true) на Win/PHP7.4
      // возвращает NULL и НЕ переключает режим)
      @socket_set_block($existing_socket);
      @socket_set_option($existing_socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
      @socket_set_option($existing_socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));
      $socket = $existing_socket;
   } else {
      $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
      if ($socket === false) {
         DebMes('Device '.$dev_id.'. 3.3: socket_create failed');
         return false;
      }
      @socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
      @socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));
      if (!@socket_connect($socket, $local_ip, 6668)) {
         $err = socket_last_error($socket);
         DebMes(date('y-m-d h:i:s') .' ' .socket_strerror($err) . ' '. $local_ip);
         @socket_close($socket);
         return false; // устройство офлайн
      }
   }
   return array(
      'version'   => '3.3',
      'socket'    => $socket,
      'key'       => $local_key,
      'real_key'  => $local_key,
      'dev_id'    => $dev_id,
      'ip'        => $local_ip,
      'alive'     => true,
      'seqno'     => -1, // первый пакет сессии 3.3 уходит с seqno=0 (проверено зондом: с 1 устройство не отвечает)
      'dev_seqno' => -1,
      'last_cmd'  => time(),
      'push_buffer' => array(),
   );
  }

  // Открыть постоянную сессию 3.4: TCP connect + handshake (SESS_KEY_NEG).
  // $existing_socket - уже подключённый сокет (из пула проб); в этом случае
  // connect не выполняется, а при ЛЮБОМ неуспехе сокет закрывается здесь.
  // Возвращает false, если устройство недоступно (сокет не создаётся/не подключается);
  // массив с alive=false, если соединение есть, но handshake не завершён.
  function TuyaLocalSessionOpen34($dev_id, $local_key, $local_ip, $existing_socket = null) {
   $t0 = microtime(true);
   $real_local_key = $local_key;

   $given = ($existing_socket !== null) && (is_object($existing_socket) || is_resource($existing_socket));
   if ($given) {
      // Готовый сокет из пула проб: переводим в блокирующий режим и ставим
      // те же таймауты, что и для собственного сокета, - handshake от этого зависит.
      // ВАЖНО: без второго аргумента! socket_set_block($sk, true) на Win/PHP7.4
      // возвращает NULL и НЕ переключает режим (сокет остаётся неблокирующим)
      $sb = @socket_set_block($existing_socket);
      $ro = @socket_set_option($existing_socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
      $so = @socket_set_option($existing_socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));
      
      $socket = $existing_socket;
   } else {
      $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
      if ($socket === false) {
         DebMes('Device '.$dev_id.'. 3.4: socket_create failed');
         return false;
      }
      @socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
      @socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));

      if (!@socket_connect($socket, $local_ip, 6668)) {
         $err = socket_last_error($socket);
         DebMes(date('y-m-d h:i:s') .' ' .socket_strerror($err) . ' '. $local_ip);
         @socket_close($socket);
         return false; // устройство офлайн
      }
   }

   
   $session = array(
      'version'  => '3.4',
      'socket'   => $socket,
      'key'      => '',
      'real_key' => $real_local_key,
      'dev_id'   => $dev_id,
      'ip'       => $local_ip,
      'alive'    => false,
      'seqno'    => 2, // handshake использовал seqno 1 (0x03) и 2 (0x05)
      'dev_seqno' => 0,
      'last_cmd' => 0,
   );

   $hexByte = "03";
   $local_nonce = '0123456789abcdef';
   $json = '0123456789abcdef';

   $payload = $this->encode_message($json, $local_key, $hexByte, 1);

   $buf = '';
   for ($i = 0; $i < 3; $i++) {
      $send = @socket_send($socket, $payload, strlen($payload), 0);
      $serrno = socket_last_error($socket);
      socket_clear_error($socket);
      $buf = $this->socket_read_tuya($socket);
      $rerrno = socket_last_error($socket);
      socket_clear_error($socket);
      
      if ($buf !== '' && $buf !== false) break;
      // соединение уже мертво (RST/abort): повторять 0x05 бессмысленно,
      // не тратим 2 секунды на sleep между заведомо обречёнными попытками
      if ($send === false or $serrno == 10053 or $serrno == 10054 or $serrno == 10061 or $serrno == 104 or $serrno == 32 or $serrno == 111 or $rerrno == 10053 or $rerrno == 10054 or $rerrno == 10061 or $rerrno == 104 or $rerrno == 32 or $rerrno == 111) {
         break;
      }
      sleep(1);
   }

   if ($buf === '' || $buf === false) {
      DebMes('Device '.$dev_id.'. 3.4 handshake: no response');
      @socket_close($socket);
      $session['socket'] = null;
      return $session; // онлайн, но сессии нет
   }

   
   $data = bin2hex($buf);

   $payload_offset = (16+4) * 2;
   $payload_len = hexdec((substr($data, 28, 4))) - 4;
   $payload = substr($data, $payload_offset, $payload_len*2);
   $crc = substr($payload, strlen($payload)-8-64, 64);
   $suffix = substr($payload, strlen($payload)-8, 8);
   $payload = substr($payload, 0, strlen($payload)-8-64);

   // CRC check
   $have_crc = hash_hmac('sha256', hex2bin(substr($data, 0, strlen($data)-8-64)), $local_key);
   if ($have_crc != $crc) {
      DebMes('Device '.$dev_id.'. Wrong CRC');
   }

   $dec = openssl_decrypt(hex2bin($payload), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
   if ($dec === false) {
      DebMes('Device '.$dev_id.'. 3.4 handshake: decrypt failed');
      @socket_close($socket);
      $session['socket'] = null;
      return $session;
   }
   $remote_nonce = substr(bin2hex($dec), 0, 32);
   $hmac_check = hash_hmac('sha256', ($local_nonce), $local_key);
   $have_hmac = bin2hex(substr($dec, 16, 32));
   if ($hmac_check != $have_hmac) {
      DebMes('Device '.$dev_id.'. Wrong HMAC');
   }

   // Encrypt remote_nonce and send SESS_KEY_NEG_FINISH
   $rkey_hmac = hash_hmac('sha256', hex2bin($remote_nonce), ($local_key));

   $hexByte = "05";
   $payload = $this->encode_message(hex2bin($rkey_hmac), $local_key, $hexByte, 2);

   $send = @socket_send($socket, $payload, strlen($payload), 0);
   if ($send === false or $send != strlen($payload)) {
      // Соединение уже мертво (устройство сбросило его после 0x03): продолжать
      // с мёртвым сокетом нельзя - каждая такая сессия оплачивалась таймаутами
      // чтения на STATUS/heartbeat и замедляла весь цикл. Закрываем сразу.
      $serr = socket_last_error($socket);
      socket_clear_error($socket);
      DebMes(date('y-m-d h:i:s') . ' Device '.$dev_id.'. 3.4 handshake: SESS_KEY_NEG_FINISH send failed, sended '.var_export($send, true).' from '.strlen($payload).' errno='.$serr.' ip'.$local_ip);
      @socket_close($socket);
      $session['socket'] = null;
      return $session; // alive=false: онлайн по TCP, но сессии нет
   }

   $remote_nonce = hex2bin($remote_nonce);

   $hex_ary = array();
   for ($i = 0; $i < strlen($local_nonce); $i++) {
      $hex_ary[] = sprintf("%02X", ord(substr($local_nonce, $i, 1)) ^ ord(substr($remote_nonce, $i, 1)));
   }

   $session_key = implode('', $hex_ary);
   $session_key = openssl_encrypt(hex2bin($session_key), 'AES-128-ECB', $real_local_key, OPENSSL_RAW_DATA);
   $session_key = substr($session_key, 0, 16);

   $session['key'] = $session_key;
   $session['alive'] = true;
   $session['last_cmd'] = time();
   return $session;
  }

   // Отправка/приём команды в уже открытой сессии 3.4.
   // Возвращает: статус (string) для STATUS | true для SET | false при ошибке/мёртвой сессии.
   function TuyaLocalSessionRequest34(&$session, $command, $dps, $cid, $dps12='') {
    if (!is_array($session) or empty($session['alive']) or empty($session['socket'])) {
       return false;
    }
    $socket = $session['socket'];
    $local_key = $session['key'];

    if ($command == 'STATUS') {
       if ($dps12 != '') {
          $payload_12 = $this->encode_message($dps12, $local_key, "12", $this->tuyaSessionNextSeq($session));
          $send = @socket_send($socket, $payload_12, strlen($payload_12), 0);
          if ($send === false or $send != strlen($payload_12)) {
             $session['alive'] = false;
             return false;
          }
          // Читаем ответ на 0x12 (кадрово, без MSG_WAITALL) и отбрасываем,
          // как в оригинале; его отсутствие не рвёт сессию - идём дальше к STATUS
          $buf1 = $this->socket_read_tuya($socket);
          $this->tuyaSessionObserveSeq($session, $buf1);
       }

       if ($cid == '') {
          $json = '{}';
       } else {
          $json = '{"cid":"'.$cid.'"}';
       }

       $hexByte = "10";
       $payload = $this->encode_message($json, $local_key, $hexByte, $this->tuyaSessionNextSeq($session));
       $send = @socket_send($socket, $payload, strlen($payload), 0);
       if ($send === false or $send != strlen($payload)) {
          $session['alive'] = false;
          return false;
       }

       // Читаем кадр статуса. Если кадр не расшифровался - возможно, перед
       // ответом пришёл push-кадр или мусор: дочитываем ещё до 2 кадров,
       // прежде чем объявлять сессию мёртвой (иначе push рвал бы сессию)
       $dec = false;
       $frame_tries = 0;
       while ($frame_tries++ < 3) {
          $buf = $this->socket_read_tuya($socket);
          if ($buf === false or $buf === '') break; // сокет мёртв - дальнейшее чтение бессмысленно
          $this->tuyaSessionObserveSeq($session, $buf);
          $dec = openssl_decrypt(substr($buf, 20, -36), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
          if ($dec !== false) break;
       }
       if ($dec === false) {
          $session['alive'] = false;
          return false;
       }
       // Некоторые прошивки 3.4 ставят перед JSON 15-байтный заголовок версии
       // "3.4\0\0..." - обрезаем до первой '{'
       $pos = strpos($dec, '{');
       if ($pos !== false && $pos > 0) {
          $dec = substr($dec, $pos);
       }
       return $dec;

    } else {

       if ($cid == '') {
          $json = '3.4'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.'}}';
       } else {
          $json = '3.4'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.',"cid":"'.$cid.'"}}';
       }
       $hexByte = "0d";

       $payload = $this->encode_message($json, $local_key, $hexByte, $this->tuyaSessionNextSeq($session));
       $send = @socket_send($socket, $payload, strlen($payload), 0);
       if ($send === false or $send != strlen($payload)) {
          $session['alive'] = false;
          return false;
       }

       // Читаем и отбрасываем ответ устройства на команду (кадрово)
       $buf = $this->socket_read_tuya($socket);
       if ($buf === false or $buf === '') {
          $session['alive'] = false;
          return false;
       }
       return true;
    }
   }

   // Heartbeat 3.4 (команда 0x09, пустой payload): держит сессию живой без
   // полного опроса статуса. Ответ читается и отбрасывается, чтобы не
   // рассинхронизировать поток кадров. Таймаут чтения не считается смертью
   // сессии - устройство может не отвечать на heartbeat.
   // Возвращает true, если отправка прошла (сессия жива).
   function TuyaLocalSessionHeartbeat34(&$session) {
      if (!is_array($session) or empty($session['alive']) or empty($session['socket'])) {
         return false;
      }
      $socket = $session['socket'];
      $payload = $this->encode_message('', $session['key'], '09', $this->tuyaSessionNextSeq($session));
      $send = @socket_send($socket, $payload, strlen($payload), 0);
      if ($send === false or $send != strlen($payload)) {
         $session['alive'] = false;
         return false;
      }
      $buf = $this->socket_read_tuya($socket);
      $this->tuyaSessionObserveSeq($session, $buf);
      if ($buf === false or $buf === '') {
         // Нет ответа (таймаут или устройство не отвечает на heartbeat) -
         // это НЕ смерть сессии: живость сокет проверит следующая реальная
         // команда (ReadPush/Request). Убивать сессию здесь нельзя: коды
         // таймаута разные на Win (10060) и Linux (EAGAIN), легко ошибиться
         return true;
      }
      $session['last_cmd'] = time();
      return true;
   }

   // Открыть постоянную сессию 3.5: TCP connect + handshake (negotiateSessionKey).
   // Возвращает false, если устройство недоступно (сокет не создаётся/не подключается);
   // массив с alive=false, если соединение есть, но handshake не завершён.
   // $existing_socket - уже подключённый сокет (из пула проб): connect пропускается,
   // при любом неуспехе handshake сокет закрывается здесь.
   function TuyaLocalSessionOpen35($dev_id, $local_key, $local_ip, $existing_socket = null) {
    $given = ($existing_socket !== null) && (is_object($existing_socket) || is_resource($existing_socket));
    if ($given) {
       // Готовый сокет из пула проб: блокирующий режим + таймауты, как для своего сокета.
       // ВАЖНО: без второго аргумента (socket_set_block($sk, true) на Win/PHP7.4
       // возвращает NULL и не переключает режим)
       @socket_set_block($existing_socket);
       @socket_set_option($existing_socket, SOL_SOCKET, SO_RCVTIMEO, ["sec" => 2, "usec" => 0]);
       @socket_set_option($existing_socket, SOL_SOCKET, SO_SNDTIMEO, ["sec" => 2, "usec" => 0]);
       $sock = $existing_socket;
    } else {
       $sock = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
       if ($sock === false) {
          DebMes('Device '.$dev_id.'. 3.5: socket_create failed');
          return false;
       }
       @socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ["sec" => 2, "usec" => 0]);
       @socket_set_option($sock, SOL_SOCKET, SO_SNDTIMEO, ["sec" => 2, "usec" => 0]);

       if (!@socket_connect($sock, $local_ip, 6668)) {
          $err = socket_last_error($sock);
          DebMes(date('y-m-d h:i:s') .' ' .socket_strerror($err) . ' '. $local_ip);
          @socket_close($sock);
          return false; // устройство офлайн
       }
    }

    $session = array(
       'version'  => '3.5',
       'socket'   => $sock,
       'key'      => '',
       'real_key' => $local_key,
       'dev_id'   => $dev_id,
       'ip'       => $local_ip,
       'alive'    => false,
       'seqno'    => 2, // handshake (negotiateSessionKey) использовал seqno 1 и 2
       'dev_seqno' => 0,
       'last_cmd' => 0,
    );

    $sessionKey = $this->negotiateSessionKey($local_key, $dev_id, $sock);
    if (!$sessionKey) {
       debmes("Handshake failed. Dev ID=" . $dev_id);
       @socket_close($sock);
       $session['socket'] = null;
       return $session; // онлайн, но сессии нет
    }

    $session['key'] = $sessionKey;
    $session['alive'] = true;
    $session['last_cmd'] = time();
    return $session;
   }

   // Отправка/приём команды в уже открытой сессии 3.5.
   // Возвращает: статус (string) для STATUS | true для SET | false при ошибке/мёртвой сессии.
   function TuyaLocalSessionRequest35(&$session, $command, $dps, $cid, $dps12='') {
    if (!is_array($session) or empty($session['alive']) or empty($session['socket'])) {
       return false;
    }
    $sock = $session['socket'];
    $sessionKey = $session['key'];

    if ($command == 'STATUS') {
       if ($dps12 != '') {
          $payload_12 = $this->encodeMessage35($dps12, $sessionKey, 0X12, $this->tuyaSessionNextSeq($session));
          $send = @socket_send($sock, $payload_12, strlen($payload_12), 0);
          if ($send === false or $send != strlen($payload_12)) {
             $session['alive'] = false;
             return false;
          }
          // Читаем ответ на 0x12 (кадрово, без MSG_WAITALL) и отбрасываем,
          // как в оригинале; его отсутствие не рвёт сессию - идём дальше к STATUS
          $buf1 = $this->socket_read_tuya35($sock);
          $this->tuyaSessionObserveSeq($session, $buf1);
       }

       if ($cid == '') {
          $json = '{}';
       } else {
          $json = '{"cid":"'.$cid.'"}';
       }

       $hexByte = 0X10;
       $payload = $this->encodeMessage35($json, $sessionKey, $hexByte, $this->tuyaSessionNextSeq($session));
       $send = @socket_send($sock, $payload, strlen($payload), 0);
       if ($send === false or $send != strlen($payload)) {
          $session['alive'] = false;
          return false;
       }

       // Аналогично 3.4: при неудачной расшифровке кадра (push/мусор перед
       // ответом) дочитываем ещё до 2 кадров, прежде чем убивать сессию
       $result = false;
       $frame_tries = 0;
       while ($frame_tries++ < 3) {
          $buf = $this->socket_read_tuya35($sock);
          if ($buf === false) break; // сокет мёртв
          $this->tuyaSessionObserveSeq($session, $buf);
          $result = $this->decodeMessage35($buf, $sessionKey);
          if ($result !== false and $result !== null) break;
       }
       if ($result === false or $result === null) {
          $session['alive'] = false;
          return false;
       }

       $res = str_replace("\x00", "", $result);
       // Некоторые прошивки 3.5 ставят перед JSON 15-байтный заголовок версии
       // "3.5\0\0..." - после удаления nulls обрезаем до первой '{'
       $pos = strpos($res, '{');
       if ($pos !== false && $pos > 0) {
          $res = substr($res, $pos);
       }
       return $res;

    } else {

       if ($cid == '') {
          $json = '3.5'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.'}}';
       } else {
          $json = '3.5'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.',"cid":"'.$cid.'"}}';
       }
       $hexByte = 0x0D;

       $payload = $this->encodeMessage35($json, $sessionKey, $hexByte, $this->tuyaSessionNextSeq($session));
       $send = @socket_send($sock, $payload, strlen($payload), 0);
       if ($send === false or $send != strlen($payload)) {
          $session['alive'] = false;
          return false;
       }

       // Читаем и отбрасываем ответ устройства на команду (кадрово)
       $buf = $this->socket_read_tuya35($sock);
       if ($buf === false) {
          $session['alive'] = false;
          return false;
       }
       return true;
    }
   }

    // Отправка/приём команды в постоянной сессии 3.3.
  // STATUS: 0x0a (при dps12 сначала 0x12, как в сессиях 3.4/3.5);
  // ALTSTATUS: 0x0d - повторный запрос null-dps для устройств, отвечающих
  // на 0x0a текстом 'json obj data unvalid' (RF-пульты и т.п.), $dps - JSON
  // объекта dps со значениями null, $cid для ребёнка - его MAC;
  // SET: 0x07, $dps - JSON объекта dps.
  // Возвращает: статус (string) для STATUS/ALTSTATUS | true для SET |
  // false при ошибке отправки/мёртвой сессии.
  // Push-кадры (cmd 0x08), встретившиеся перед ответом, расшифровываются
  // (offset 35) и складываются в $session['push_buffer'] для ReadPush.
  function TuyaLocalSessionRequest33(&$session, $command, $dps, $cid, $dps12='') {
   if (!is_array($session) or empty($session['alive']) or empty($session['socket'])) {
      return false;
   }
   $socket = $session['socket'];
   $local_key = $session['key'];
   $dev_id = isset($session['dev_id']) ? $session['dev_id'] : '';

   if ($command == 'STATUS') {
      if ($dps12 != '') {
         $payload_12 = $this->encode_message33($dps12, $local_key, '12', $this->tuyaSessionNextSeq($session), false);
         $send = @socket_send($socket, $payload_12, strlen($payload_12), 0);
         if ($send === false or $send != strlen($payload_12)) {
            $session['alive'] = false;
            return false;
         }
         $buf1 = $this->socket_read_tuya($socket);
         $this->tuyaSessionObserveSeq($session, $buf1);
      }

      if ($cid == '') {
         $json = '{"gwId":"'.$dev_id.'","devId":"'.$dev_id.'"}';
      } else {
         $json = '{"cid":"'.$cid.'"}';
      }
      $payload = $this->encode_message33($json, $local_key, '0a', $this->tuyaSessionNextSeq($session), false);
      $send = @socket_send($socket, $payload, strlen($payload), 0);
      if ($send === false or $send != strlen($payload)) {
         $session['alive'] = false;
         return false;
      }

      $dec = false;
      $frame_tries = 0;
      while ($frame_tries++ < 3) {
         $buf = $this->socket_read_tuya($socket);
         if ($buf === false or $buf === '') break; // сокет мёртв
         $this->tuyaSessionObserveSeq($session, $buf);
         $cmd = (strlen($buf) >= 12) ? unpack('N', substr($buf, 8, 4))[1] : 0;
         if ($cmd == 8) {
            $push_dec = openssl_decrypt(substr($buf, 35, -8), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
            if ($push_dec !== false && $push_dec !== '') {
               if (!isset($session['push_buffer']) or !is_array($session['push_buffer'])) $session['push_buffer'] = array();
               $session['push_buffer'][] = $push_dec;
            }
            continue; // это push, а не ответ на STATUS - читаем дальше
         }
         $dec = openssl_decrypt(substr($buf, 20, -8), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
         if ($dec !== false) break;
      }
      if ($dec === false) {
         $session['alive'] = false;
         return false;
      }
      $pos = strpos($dec, '{');
      if ($pos !== false && $pos > 0) {
         $dec = substr($dec, $pos);
      }
      return $dec;

   } elseif ($command == 'ALTSTATUS') {
      if ($cid == '') {
         $json = '{"devId":"'.$dev_id.'","uid":"","t":"'.time().'","dps":'.$dps.'}';
      } else {
         $json = '{"dps":'.$dps.',"t":"'.time().'","cid":"'.$cid.'"}';
      }
      $payload = $this->encode_message33($json, $local_key, '0d', $this->tuyaSessionNextSeq($session), true);
      $send = @socket_send($socket, $payload, strlen($payload), 0);
      if ($send === false or $send != strlen($payload)) {
         $session['alive'] = false;
         return false;
      }
      $dec = false;
      $frame_tries = 0;
      while ($frame_tries++ < 3) {
         $buf = $this->socket_read_tuya($socket);
         if ($buf === false or $buf === '') break;
         $this->tuyaSessionObserveSeq($session, $buf);
         $cmd = (strlen($buf) >= 12) ? unpack('N', substr($buf, 8, 4))[1] : 0;
         if ($cmd == 8) {
            $push_dec = openssl_decrypt(substr($buf, 35, -8), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
            if ($push_dec !== false && $push_dec !== '') {
               if (!isset($session['push_buffer']) or !is_array($session['push_buffer'])) $session['push_buffer'] = array();
               $session['push_buffer'][] = $push_dec;
            }
            continue;
         }
         // ответ на 0x0d идёт с префиксом "3.3\0.." - payload со смещения 35.
         // Часть устройств (RF-пульты) отвечает коротким пустым ACK (28 байт,
         // без dps) - это успешный пустой результат, а не смерть сессии
         if (strlen($buf) < 43) {
            $dec = '';
            break;
         }
         $dec = openssl_decrypt(substr($buf, 35, -8), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
         if ($dec !== false) break;
      }
      if ($dec === false) {
         $session['alive'] = false;
         return false;
      }
      return $dec;

   } else {
      // SET (0x07)
      if ($cid == '') {
         $json = '{"gwId":"'.$dev_id.'","devId":"'.$dev_id.'", "t": "'.time().'", "dps": '.$dps.'}';
      } else {
         $json = '{"dps":'.$dps.',"cid":"'.$cid.'","t":'.time().'}';
      }
      $payload = $this->encode_message33($json, $local_key, '07', $this->tuyaSessionNextSeq($session), true);
      $send = @socket_send($socket, $payload, strlen($payload), 0);
      if ($send === false or $send != strlen($payload)) {
         $session['alive'] = false;
         return false;
      }
      // Читаем кадр-подтверждение (cmd 0x07, пустой payload); устройство
      // может и не отвечать - отсутствие ACK не ошибка, команда отправлена
      $buf = $this->socket_read_tuya($socket);
      $this->tuyaSessionObserveSeq($session, $buf);
      if ($buf !== false && $buf !== '' && strlen($buf) >= 12 && unpack('N', substr($buf, 8, 4))[1] == 8) {
         $push_dec = openssl_decrypt(substr($buf, 35, -8), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
         if ($push_dec !== false && $push_dec !== '') {
            if (!isset($session['push_buffer']) or !is_array($session['push_buffer'])) $session['push_buffer'] = array();
            $session['push_buffer'][] = $push_dec;
         }
      }
      $session['last_cmd'] = time();
      return true;
   }
  }

  // Heartbeat 3.3 (команда 0x09, пустой payload, без префикса "3.3\0.."):
  // держит постоянное соединение с устройством 3.3 живым между опросами.
  // Ответ (cmd 0x09) читается и отбрасывается; его отсутствие (таймаут)
  // не считается смертью сессии - живость проверит следующая команда.
  function TuyaLocalSessionHeartbeat33(&$session) {
   if (!is_array($session) or empty($session['alive']) or empty($session['socket'])) {
      return false;
   }
   $socket = $session['socket'];
   $payload = $this->encode_message33('', $session['key'], '09', $this->tuyaSessionNextSeq($session), false);
   $send = @socket_send($socket, $payload, strlen($payload), 0);
   if ($send === false or $send != strlen($payload)) {
      $session['alive'] = false;
      return false;
   }
   $buf = $this->socket_read_tuya($socket);
   $this->tuyaSessionObserveSeq($session, $buf);
   if ($buf !== false && $buf !== '' && strlen($buf) >= 12 && unpack('N', substr($buf, 8, 4))[1] == 8) {
      $push_dec = openssl_decrypt(substr($buf, 35, -8), 'AES-128-ECB', $session['key'], OPENSSL_RAW_DATA);
      if ($push_dec !== false && $push_dec !== '') {
         if (!isset($session['push_buffer']) or !is_array($session['push_buffer'])) $session['push_buffer'] = array();
         $session['push_buffer'][] = $push_dec;
      }
   }
   $session['last_cmd'] = time();
   return true;
  }

   function TuyaLocalMsg34($command, $dev_id, $local_key, $local_ip, $dps, $cid, $dps12='') {
   $real_local_key = $local_key;

   $hexByte="03";
   $local_nonce = '0123456789abcdef';
   $json = '0123456789abcdef';
   
   // Запрос на ключ
   
   $payload = $this->encode_message($json, $local_key, $hexByte, 1);
   
   
   $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
   socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
   socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));
   $buf='';
   
   
   if (socket_connect($socket, $local_ip, 6668)) {
      for ($i=0;$i<3;$i++) {
         $send=socket_send($socket, $payload, strlen($payload), 0);
         if ($send!=strlen($payload)) {
            //debmes( date('y-m-d h:i:s') . ' sended '.$send .' from ' .strlen($payload) . 'ip' . $local_ip);
         }
         //$reciv=socket_recv ( $socket , $buf , 2048 ,0);
         $buf = $this->socket_read_tuya($socket);
         //debmes( date('y-m-d h:i:s') . ' recived '.strlen($buf));
         if ($buf!='') break;
         sleep(1);
      }
   
   } else {  
      $err = socket_last_error($socket); 
      echo date('y-m-d h:i:s') .' ' .socket_strerror($err) . ' '. $local_ip ."\n";
   }
   
   
   $data = $buf;
   $data = bin2hex($data);
   
   $payload_offset = (16+4) * 2;
   $payload_len = hexdec((substr($data, 28, 4))) - 4;
   $payload = substr($data, $payload_offset ,$payload_len*2);
   $crc =  substr($payload, strlen($payload)-8-64, 64);
   $suffix = substr($payload, strlen($payload)-8, 8);
   $payload = substr($payload, 0, strlen($payload)-8-64);
   
   
   // CRC check
   
   $have_crc = hash_hmac('sha256', hex2bin(substr($data, 0, strlen($data)-8-64)), $local_key);
   
   if ($have_crc != $crc) {
    DebMes('Device '.$dev_id.'. Wrong CRC');
   } 
   
   $payload = openssl_decrypt(hex2bin($payload), 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA );
   $remote_nonce = substr(bin2hex($payload), 0, 32);
   $hmac_check = hash_hmac('sha256', ($local_nonce),$local_key);
   $have_hmac =  bin2hex(substr($payload, 16, 32));
   
   if ($hmac_check != $have_hmac) {
      DebMes('Device '.$dev_id.'. Wrong HMAC');
   } 
   
   // Encrypt remote_nonce and send SESS_KEY_NEG_FINISH
   $rkey_hmac = hash_hmac('sha256', hex2bin($remote_nonce),($local_key));
   
   // send command=5
   //MessagePayload(SESS_KEY_NEG_FINISH, rkey_hmac)
   
   $hexByte="05";
   $prefix="000055aa00000002000000";
   $payload = $this->encode_message(hex2bin($rkey_hmac), $local_key, $hexByte, 2);
   
   
   $send=socket_send($socket, $payload, strlen($payload), 0);

   if ($send === false or $send!=strlen($payload)) {
      // соединение мертво - дальше продолжать нечего, не платим таймаутами чтения
      DebMes ( date('y-m-d h:i:s') . ' Device '.$dev_id.'. 3.4 handshake: SESS_KEY_NEG_FINISH send failed, sended '.var_export($send, true).' from ' .strlen($payload) . ' ip' . $local_ip);
      @socket_close($socket);
      return false;
   }
      
   
   $remote_nonce = hex2bin($remote_nonce);
   
   for ($i=0; $i < strlen($local_nonce); $i++) {
      $hex_ary[] = sprintf("%02X", ord(substr($local_nonce, $i, 1)) ^ ord(substr($remote_nonce, $i, 1))  );
   }
   
   $local_key = implode('',$hex_ary);
   $local_key = openssl_encrypt(hex2bin($local_key), 'AES-128-ECB', $real_local_key,  OPENSSL_RAW_DATA );
   $local_key = substr($local_key, 0, 16);


   if ($command == 'STATUS') {

      $sequenceN = 3; 

      if ($dps12 != '') {  
         $payload_12 = $this->encode_message($dps12, $local_key, "12", $sequenceN);   
         $send=socket_send($socket, $payload_12, strlen($payload_12), 0); 
         $buf1 = '';
         $buf1 = $this->socket_read_tuya($socket); 
         $result = substr($buf1, 20, -36);
         $result = openssl_decrypt($result, 'AES-128-ECB', ($local_key), OPENSSL_RAW_DATA);
         //debmes('3.4 12 add receiv '.$result);
         $sequenceN=4; 
      } 

      
      if ($cid == '') {
         $json = '{}';
      } else {
         $json = '{"cid":"'.$cid.'"}';
      }

      $hexByte="10";

      $buf = '';
      
      $payload = $this->encode_message($json, $local_key, $hexByte, $sequenceN);
      
      $send=socket_send($socket, $payload, strlen($payload), 0);
         
      //$reciv=socket_recv ( $socket , $buf , 2048 ,MSG_WAITALL);

      $buf = $this->socket_read_tuya($socket);
      
      $data = $buf;

      $result = substr($data, 20, -36);

      socket_close($socket);

        
      return openssl_decrypt($result, 'AES-128-ECB', ($local_key), OPENSSL_RAW_DATA);

   } else {   

      if ($cid == '') {
         $json = '3.4'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.'}}';
      } else {
         $json = '3.4'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.',"cid":"'.$cid.'"}}';
      }
      $hexByte="0d";


      $payload = $this->encode_message($json, ($local_key), $hexByte, 3);

      $send=socket_send($socket, $payload, strlen($payload), 0);

      $buf = $this->socket_read_tuya($socket);

   } 

   socket_close($socket);

  }

  // Приём кадра протоколов 3.1/3.3/3.4 (полное кадрирование):
  // 1) читаем заголовок 16 байт (префикс 000055aa + команда + длина в байтах 12-15),
  // 2) высчитываем длину кадра по заголовку,
  // 3) дочитываем остаток кадра (payload + CRC/HMAC + suffix).
  // Возвращает полный кадр или false при таймауте/обрыве/повреждённом кадре.
  function socket_read_tuya($socket) {
   // 1. Читаем заголовок (16 байт), дожидаясь полной шапки
   $header = '';
   while (strlen($header) < 16) {
      $chunk = @socket_read($socket, 16 - strlen($header));
      if ($chunk === false || $chunk === '') return false; // таймаут или обрыв
      $header .= $chunk;
   }

   // 2. Проверка префикса 0x000055aa и расчёт длины кадра
   // (байты 12-15, формат N - unsigned long 32 bit, big endian)
   if (bin2hex(substr($header, 0, 4)) != "000055aa") return false; // поток рассинхронизирован
   $payload_len = unpack("N", substr($header, 12, 4))[1];
   if ($payload_len <= 0 || $payload_len > 65536) return false; // повреждённый кадр

   // 3. Читаем остаток кадра (payload + CRC/HMAC + suffix), дожидаясь всех байт
   $body = "";
   while (strlen($body) < $payload_len) {
      $chunk = @socket_read($socket, $payload_len - strlen($body));
      if ($chunk === false || $chunk === '') return false; // недочитали кадр - сессия мертва
      $body .= $chunk;
   }

   return $header . $body;
  }

  // Приём кадра протокола 3.5: заголовок 18 байт, длина в байтах 14-17,
  // затем дочитываем остаток кадра (iv + ciphertext + tag + suffix)
  function socket_read_tuya35($socket) {
   // 1. Заголовок (18 байт)
   $header = '';
   while (strlen($header) < 18) {
      $chunk = @socket_read($socket, 18 - strlen($header));
      if ($chunk === false || $chunk === '') return false;
      $header .= $chunk;
   }

   // 2. Магия 0x00006699 и длина кадра
   $magic = unpack('N', substr($header, 0, 4))[1];
   if ($magic != 26265) return false; // 0x00006699
   $len = unpack('N', substr($header, 14, 4))[1];
   if ($len < 28 || $len > 65536) return false; // повреждённый кадр

   // 3. Полный кадр = len + 22 байт, заголовок прочитан (18), остаток = len + 4
   $rest = $len + 4;
   $body = '';
   while (strlen($body) < $rest) {
      $chunk = @socket_read($socket, $rest - strlen($body));
      if ($chunk === false || $chunk === '') return false;
      $body .= $chunk;
   }

   return $header . $body;
  }

  // Ожидание кадра 3.5 с таймаутом: сначала select, затем чтение кадра.
  // Возвращает: кадр (string) | false (таймаут, данных нет) | null (ошибка сокета/обрыв)
  function tuyaWaitFrame35($socket, $timeout) {
   $read = array($socket);
   $write = array();
   $except = array();
   $sec = (int)$timeout;
   $usec = (int)(($timeout - $sec) * 1000000);
   $n = @socket_select($read, $write, $except, $sec, $usec);
   if ($n === false) return null; // ошибка select
   if ($n === 0) return false;    // таймаут - данных нет
   $frame = $this->socket_read_tuya35($socket);
   if ($frame === false) return null; // обрыв или повреждённый кадр
   return $frame;
  }


  function tuyaLocalMsg35($command, $dev_id, $local_key, $local_ip, $dps, $cid, $dps12='') {

   $sock = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
   socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ["sec" => 2, "usec" => 0]);
   socket_set_option($sock, SOL_SOCKET, SO_SNDTIMEO, ["sec" => 2, "usec" => 0]);
   socket_connect($sock, $local_ip, 6668);

   // Handshake
   $sessionKey = $this->negotiateSessionKey($local_key, $dev_id, $sock);
   if (!$sessionKey) {
       debmes("Handshake failed. Dev ID=" . $dev_id);
   }

   if ($command == 'STATUS') {

      $sequenceN = 3; 

      if ($dps12 != '') {  
         $payload_12 = $this->encodeMessage35($dps12, $sessionKey, 0X12, $sequenceN);   
         $send = socket_send($sock, $payload_12, strlen($payload_12), 0); 
         $buf1 = '';
         $buf1 = $this->socket_read_tuya35($sock); 
         $result = $this->decodeMessage35($buf1, $sessionKey);
         $sequenceN=4; 
      } 

      if ($cid == '') {
         $json = '{}';
      } else {
         $json = '{"cid":"'.$cid.'"}';
      }


      $hexByte = 0X10;
      
      
      $buf = '';
      
      $payload = $this->encodeMessage35($json, $sessionKey, $hexByte, $sequenceN);
      
      $send=socket_send($sock, $payload, strlen($payload), 0);
         
      $buf = $this->socket_read_tuya35($sock);
      
      $result = $this->decodeMessage35($buf, $sessionKey);

      $result = str_replace("\x00", "", $result);

      socket_close($sock);
        
      return $result;

   } else {   

      if ($cid == '') {
         $json = '3.5'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.'}}';
      } else {
         $json = '3.5'."\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00".'{"protocol":5,"t":'.time().',"data":{"dps":'.$dps.',"cid":"'.$cid.'"}}';
      }
      $hexByte = 0x0D;

      $payload = $this->encodeMessage35($json, $sessionKey, $hexByte, 3);   

      $send = socket_send($sock, $payload, strlen($payload), 0);

      $buf = $this->socket_read_tuya35($sock);

   } 

   socket_close($sock);

  }

  function negotiateSessionKey($local_key, $dev_id, $sock) {
   // Шаг 1: отправка local_nonce
   $localNonce = '0123456789abcdef';
   $seq = 1;
   $iv = str_pad(substr((string)(time() * 1000), 0, 12), 12, "\0", STR_PAD_RIGHT);
   $msg_len = strlen($localNonce) + 28;
   $header = pack("N", 0x00006699) . pack("n", 0x0000) . pack("N", $seq) . pack("N", 0x03) . pack("N", $msg_len);
   $aad = substr($header, 4);
   $encrypted = openssl_encrypt($localNonce, 'aes-128-gcm', $local_key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
   $packet = $header . $iv . $encrypted . $tag . pack("N", 0x00009966);
   $send1 = @socket_send($sock, $packet, strlen($packet), 0);
   if ($send1 === false or $send1 != strlen($packet)) {
      debmes("Handshake send failed. Dev ID = " . $dev_id);
      return '';
   }

   // Шаг 2: получение remote_nonce + HMAC
   $buf = '';
   $buf = $this->socket_read_tuya35($sock);
   $decrypted = $this->decodeMessage35($buf, $local_key);
   
   socket_clear_error($sock);
   if ($decrypted === false or $decrypted === null) {
      debmes("Handshake decrypt failed. Dev ID = " . $dev_id);
      return '';
   }
   $remoteNonce = substr($decrypted, 4, 16);
   $hmacReceived = substr($decrypted, 20, 32);
   $hmacExpected = hash_hmac('sha256', $localNonce, $local_key, true);

   if ($hmacExpected !== $hmacReceived) {
      debmes("HMAC mismatch. Dev ID = " . $dev_id);
      return '';
   }

   // Шаг 3: отправка HMAC(remote_nonce)
   $seq = 2;
   $rkeyHmac = hash_hmac('sha256', $remoteNonce, $local_key, true);
   $iv3 = str_pad(substr((string)(time() * 1000), 0, 12), 12, "\0", STR_PAD_RIGHT);
   $msg_len3 = strlen($rkeyHmac) + 28;
   $header3 = pack("N", 0x00006699) . pack("n", 0x0000) . pack("N", $seq) . pack("N", 0x05) . pack("N", $msg_len3);
   $aad3 = substr($header3, 4);
   $encrypted3 = openssl_encrypt($rkeyHmac, 'aes-128-gcm', $local_key, OPENSSL_RAW_DATA, $iv3, $tag3, $aad3, 16);
   $packet3 = $header3 . $iv3 . $encrypted3 . $tag3 . pack("N", 0x00009966);
   $send3 = @socket_send($sock, $packet3, strlen($packet3), 0);
   if ($send3 === false or $send3 != strlen($packet3)) {
      // сокет мёртв: не помечаем сессию живой, иначе STATUS/heartbeat
      // оплатятся таймаутами чтения на каждом цикле
      debmes("Handshake finish send failed. Dev ID = " . $dev_id);
      return '';
   }

   // Генерация sessionKey
   $xored = '';
   for ($i = 0; $i < 16; $i++) {
       $xored .= chr(ord($localNonce[$i]) ^ ord($remoteNonce[$i]));
   }
   $ivFinal = substr($localNonce, 0, 12);
   $encryptedFinal = openssl_encrypt($xored, 'aes-128-gcm', $local_key, OPENSSL_RAW_DATA, $ivFinal, $tagFinal, '', 16);

   return substr($encryptedFinal, 0, 16);
}


  function encode_message($json, $local_key, $hexByte, $seqno) {
   $suffix="0000aa55";
   
      
   $json_payload=openssl_encrypt($json, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
   
   $payload_len = strlen($json_payload) + 36; // payload + 32 байта HMAC + 4 байта suffix
   
   
   // 16-байтовый заголовок собираем бинарно через pack('N', ...): seqno
   // корректен при ЛЮБЫХ значениях (старая hex-склейка ломалась уже при >=10)
   $header = pack('N', 0x000055aa) . pack('N', (int)$seqno) . pack('N', hexdec($hexByte)) . pack('N', $payload_len);
   $buffer = $header . $json_payload;
   $buffer=bin2hex($buffer);

   $buffer1=strtoupper(($buffer));
   
   $hex_crc=(hash_hmac('sha256',hex2bin($buffer1),$local_key));
      
   $hex_crc=str_pad($hex_crc,8,"0",STR_PAD_LEFT);
   
   $buffer = $buffer1.$hex_crc.$suffix;
   
   return hex2bin($buffer);


 }

     // Кадр 3.3 для постоянной сессии: заголовок 16 байт собирается через
   // pack('N',...) с настоящим seqno (в одноразовом TuyaLocalEncrypt поле
   // seqno всегда нулевое), CRC32 вместо HMAC, suffix 0000aa55.
   // $with_prefix=true добавляет 15-байтный префикс "3.3\0.." перед
   // шифрованным payload (нужен командам SET 0x07 и ALTSTATUS 0x0d,
   // не нужен STATUS 0x0a, 0x12 и HEART_BEAT 0x09).
   function encode_message33($json, $local_key, $hexByte, $seqno, $with_prefix=false) {
    $json_payload = openssl_encrypt($json, 'AES-128-ECB', $local_key, OPENSSL_RAW_DATA);
    if ($with_prefix) {
       $json_payload = hex2bin("332E33" . str_repeat("00", 12)) . $json_payload;
    }
    $payload_len = strlen($json_payload) + 8; // crc32(4) + suffix(4)
    $header = pack('N', 0x000055aa) . pack('N', (int)$seqno) . pack('N', hexdec($hexByte)) . pack('N', $payload_len);
    $hex_crc = str_pad(dechex(crc32($header . $json_payload)), 8, "0", STR_PAD_LEFT);
    return $header . $json_payload . hex2bin(substr($hex_crc, -8)) . pack('N', 0x0000aa55);
   }

   function encodeMessage35($json, $key, $cmd, $seq) {

      //$iv = str_pad(substr((string)(time() * 1000), 0, 12), 12, "\0", STR_PAD_RIGHT);
      $iv = hex2bin('31373539393636363737312e');
      $msg_len = strlen($json) + 28;
      $header = pack("N", 0x00006699) . pack("n", 0x0000) . pack("N", $seq) . pack("N", $cmd) . pack("N", $msg_len);
      $aad = substr($header, 4);
      $encrypted = openssl_encrypt($json, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
      $packet = $header . $iv . $encrypted . $tag . pack("N", 0x00009966);
      return $packet;
 }

  function decodeMessage35($packet, $key) {
   if (substr($packet, 0, 4) !== pack("N", 0x00006699)) return null;
   $len = unpack("N", substr($packet, 14, 4))[1];
   $aad = substr($packet, 4, 14);
   $iv = substr($packet, 18, 12);
   $encrypted = substr($packet, 30, $len - 28);
   $tag = substr($packet, 18 + $len - 16, 16);
   return openssl_decrypt($encrypted, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
}  


  function Tuya_send_receive( $payload,$local_ip) {
   $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
   socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array("sec" => 1, "usec" => 0));
   socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array("sec" => 2, "usec" => 0));
   //socket_set_option($socket, SOL_SOCKET, TCP_NODELAY, 1);

   $buf='';

   if (socket_connect($socket, $local_ip, 6668)) {
    $send=socket_send($socket, $payload, strlen($payload), 0);
    if ($send!=strlen($payload)) {
      //debmes( date('y-m-d h:i:s') . ' sended '.$send .' from ' .strlen($payload) . 'ip' . $local_ip);
    }
    // Кадровое чтение ответа: заголовок 16 байт, расчёт длины по заголовку,
    // затем дочитывание остатка кадра. Никаких socket_recv(2048) и sleep().
    $buf = $this->socket_read_tuya($socket);
    if ($buf === false) $buf = '';
    //debmes( date('y-m-d h:i:s') . ' recived '.strlen($buf));

   } else {
    $err = socket_last_error($socket);
    echo date('y-m-d h:i:s') .' ' .socket_strerror($err) . ' '. $local_ip ."\n";
   }

   socket_close($socket);
   return $buf;
  }

  function Tuya_Discovery_Devices($token){
   return;  
   $sURL = 'https://px1.tuyaeu.com/homeassistant/skill';

   $header = [
            'name'           => 'Discovery',
            'namespace'      => 'discovery',
            'payloadVersion' => 1,
        ];

    $payload['accessToken'] = $token;

    $data = [
            'header'  => $header,
            'payload' => $payload,
        ];
 

   $aHTTP = array(
   'http' => 
    array(
    'method'  => 'POST', 
    'header'  => 'Content-Type: application/json',
    'content' => json_encode($data, JSON_FORCE_OBJECT)
    )
   );
   $context = stream_context_create($aHTTP);
   $contents = file_get_contents($sURL, false, $context);
   $result=json_decode($contents);
   if ($result->header->code != 'SUCCESS') {
    debmes('Tuya HA Web Error:'.$result->header->msg);
    return;
   } 
   foreach ($result->payload->devices as $device) {
    
      $rec=SQLSelectOne('select * from tudevices where DEV_ID="'.$device->id.'"');

      if ($rec==NULL) {
         $rec['TITLE']=$device->name;
         $rec['DEV_ICON']= $device->icon;
         $rec['DEV_ID']= $device->id;
         $rec['TYPE']=$device->dev_type;
         $rec['SEND12'] = 0;
         $rec['VER_3_1'] = 0;   
         $rec['IR_FLAG'] = 0;

         $rec['ID']=SQLInsert('tudevices',$rec);
      }

      $data='';
      if ($rec['STATUS']==5) {
         foreach($device->data as $key => $value) {
            if (is_bool($value)) {
               $value=(($value) ? 1:0);
               $data.=$key.':'.(($value) ? 1:0).' ';
            } else if ($value=='true') {
               $value=1;
               $data.=$key.':'.$value.' ';
            } else if ($value=='false') {

               $value=0;
               $data.=$key.':'.$value.' ';
            } else {
               $data.=$key.':'.$value.' ';
            }
            $this->processCommand($rec['ID'], $key, $value);
         }
      }
    
   }
  }
   
    function TuyaWebRequest($options, $v='1.0') {
     
      $this->getConfig();  
      $sid=$this->config['TUYA_SID'];
      $endpoint = $this->config['TUYA_WEB_ENDPOINT'];
      $d = time();

      if ($this->config['TUYA_BZTYPE'] == 'tuya') {
         $key = '3fjrekuxank9eaej3gcx';
         $secret ='aq7xvqcyqcnegvew793pqjmhv77rneqc';
         $secret2='vay9g59g9g99qf3rtqptmc3emhkanwkx';
         $certSign='93:21:9F:C2:73:E2:20:0F:4A:DE:E5:F7:19:1D:C6:56:BA:2A:2D:7B:2F:F5:D2:4C:D5:5C:4B:61:55:00:1E:40';
      } else {
         $key = 'ekmnwp9f5pnh3trdtpgy';
         $secret ='r3me7ghmxjevrvnpemwmhw3fxtacphyg';
         $secret2='jfg5rs5kkmrj5mxahugvucrsvw43t48x';
         $certSign='0F:C3:61:99:9C:C0:C3:5B:A8:AC:A5:7D:AA:55:93:A2:0C:F5:57:27:70:2E:A8:5A:D7:B3:22:89:49:F8:88:FE';
      }    

      $keyHmac = $certSign . '_' . $secret2 . '_' . $secret;

      if (isset($options['deviceID'])) {
         $deviceID=$options['deviceID'];
      } else {  
         $permitted_chars = '0123456789abcdefghijklmnopqrstuvwxyz0123456789abcdefghijklmnopqrstuvwxyz0123456789abcdefghijklmnopqrstuvwxyz';
         $deviceID = substr(str_shuffle($permitted_chars), 0, 44);
      }    

      $pairs = ['a' => $options['action'],
                  'deviceId'=> $deviceID,
                  'os'=> 'Linux',
                  'lang' => 'en',
                  'v' => $v,
                  'clientId' => $key,
                  'time' => $d];

      if (isset($options['data'])) {
         $pairs['postData'] = json_encode($options['data']);
      }
      
      if (isset($options['gid'])) {
         $pairs['gid'] = $options['gid'];
      }


      $pairs['et'] = '0.0.1';
      $pairs['ttid'] = $this->config['TUYA_BZTYPE'];
      $pairs['appVersion'] = '3.8.5';


      if ($options['requiresSID']==1) {
         $pairs['sid'] = $sid;
      }

      // Generate signature for request
      $valuesToSign = ['a', 'v', 'lat', 'lon', 'lang', 'deviceId', 'imei',
                           'imsi', 'appVersion', 'ttid', 'isH5', 'h5Token', 'os',
                           'clientId', 'postData', 'time', 'requestId', 'n4h5', 'sid',
                           'sp', 'et'];

      $sorted_pairs = $pairs;
      ksort($sorted_pairs );
      $strToSign = '';

      // Create string to sign
      foreach ($sorted_pairs as $key => $value) {
         if (!in_array($key,$valuesToSign) || empty($sorted_pairs [$key])) {
            continue;
         } else if ($key === 'postData') {

            if ($strToSign) {
               $strToSign .= '||';
            }
            $strToSign .= $key;
            $strToSign .= '=';
            $strToSign .= $this->Tuya_mobileHash($pairs[$key]);
         } else {

            if ($strToSign) {
               $strToSign .= '||';
            }

            $strToSign .= $key;
            $strToSign .= '=';
            $strToSign .= $pairs[$key];
         }
      }


      $pairs['sign'] = hash_hmac('sha256',$strToSign,$keyHmac);
      $result='';

      $result = $this->TuyaHttpGet($endpoint . '?' . http_build_query($pairs), $options['action']);

      return $result;

   }
   

   // Retry only if the request was not sent, otherwise a command could run twice
   function TuyaHttpGet($url, $action) {
      $curl_options = [
         CURLOPT_RETURNTRANSFER => true,
         CURLOPT_CONNECTTIMEOUT => 4,
         CURLOPT_TIMEOUT        => 15,
         CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
      ];
      if (defined('USE_PROXY') && USE_PROXY != '') {
         $curl_options[CURLOPT_PROXY] = USE_PROXY;
         if (defined('USE_PROXY_AUTH') && USE_PROXY_AUTH != '') {
            $curl_options[CURLOPT_PROXYUSERPWD] = USE_PROXY_AUTH;
         }
      }

      for ($i = 1; $i <= 3; $i++) {
         $ch = curl_init($url);
         curl_setopt_array($ch, $curl_options);
         $res   = curl_exec($ch);
         $error = curl_error($ch);
         $sent  = curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) > 0;
         curl_close($ch);
         if ($res !== false) return $res;
         if ($sent || $i == 3) break;
         usleep(500000);
      }
      DebMes("$action: $error, attempts: $i", 'tuya_error');
      return '';
   }

   function Tuya_mobileHash($hash) {
    $preHash = md5($hash);

    return substr($preHash,8, 8) .substr($preHash,0, 8) . substr($preHash,24, 8) . substr($preHash,16, 8);
   }
   
   function Tuya_Web_Login() {
     $this->getConfig();
     $region='EU';  
     $email=$this->config['TUYA_USERNAME'];
     $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.user.email.token.create',
                                          'data'=>['countryCode'=>$region,
                                          'email'=>$email],
                                          'requiresSID'=> 0]);

     $result=json_decode($apiResult , true);
     if (!$result['success']) {
         debmes('Ошибка получения PublicKey:' . $result['errorCode']);
         return;
     }    
     $n= $result["result"]["publicKey"];
     $e = $result["result"]["exponent"];
     $token = $result["result"]["token"];

     $data=md5($this->config['TUYA_PASSWD']);
      require_once(DIR_MODULES . 'tuya/lib/tuya_rsa.class.php');
      try {
       $encryptedPass = TuyaRsa::powMod($n, $e, $data);
      } catch (Exception $ex) {
       DebMes('Tuya RSA error: ' . $ex->getMessage(), 'tuya_error');
       return;
      }
     $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.user.email.password.login',
                                          'data'=> ['countryCode'=> $region,
                                                 'email'=>$email,
                                                 'passwd'=> $encryptedPass,
                                                 'ifencrypt'=> 1,
                                                 'options'=> ['group'=> 1],
                                                 'token'=> $token],
                                          'requiresSID'=> 0],'2.0');
     $result=json_decode($apiResult , true); 
     if (!$result['success']) {
         debmes('Не смог получить СИД. Ошибка:' . $result['errorCode']);
      } else {  
         $this->config['TUYA_SID'] = $result['result']['sid'];
         $this->config['TUYA_UID'] = $result['result']['uid'];
         $this->config['TUYA_ECODE'] = $result['result']['ecode'];
         $this->config['TUYA_PUBKEY']=$n;
         $this->config['TUYA_WEB_ENDPOINT'] = $result['result'] ['domain']['mobileApiUrl'] . '/api.json';
         $this->saveConfig();
      }
     return $result;
   }   
   
   function Tuya_Web_Scheme($gid) {
    $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.device.ref.info.my.list',
                                          'gid'=>$gid,
                                          'requiresSID'=> 1]);  
    $result=json_decode($apiResult , true);

    $sc=array();

    if (empty($result['result'])) return $sc;

    foreach ($result['result'] as $scheme) {
         foreach (json_decode($scheme['schemaInfo']['schema'], true) as $dp) {
            if (!isset($dp['mode'])) $dp['mode'] = '';
            if (!isset($dp['code'])) $dp['code'] = '';
            if (!isset($dp['property']['min'])) $dp['property']['min'] = '';
            if (!isset($dp['property']['max'])) $dp['property']['max'] = '';
            if (!isset($dp['property']['scale'])) $dp['property']['scale'] = '';
            if (!isset($dp['property']['unit'])) $dp['property']['unit'] = '';
            if (!isset($dp['property']['type'])) $dp['property']['type'] = '';            


            $sc[$scheme['id']][$dp['id']]['mode']=$dp['mode'];
            $sc[$scheme['id']][$dp['id']]['code']=$dp['code'];
            $sc[$scheme['id']][$dp['id']]['min']=$dp['property']['min'];
            $sc[$scheme['id']][$dp['id']]['max']=$dp['property']['max'];
            $sc[$scheme['id']][$dp['id']]['scale']=$dp['property']['scale'];
            $sc[$scheme['id']][$dp['id']]['unit']=$dp['property']['unit'];
            $sc[$scheme['id']][$dp['id']]['type']=$dp['property']['type'];
            
            if (isset($dp['property']['range'])) {
               foreach ($dp['property']['range'] as $key => $value) {
                  $sc[$scheme['id']][$dp['id']]['range'][$key]=$value;
               }
            }
         }
    }
    
    return $sc;
  
   }
   

   function bchexdec($hex) {
        if(strlen($hex) == 1) {
            return hexdec($hex);
        } else {
            $remain = substr($hex, 0, -1);
            $last = substr($hex, -1);
            return bcadd(bcmul(16, $this->bchexdec($remain)), hexdec($last));
        }
   }


   function bytes_to_int($bytes) {
      $result = '0';
      for ($i = 0; $i < strlen($bytes); $i++) {
        $b=strval(ord($bytes[$i]));
        $result = bcadd(bcmul($result ,256) ,$b);
      }
      return $result;
   }
   
   
   function bcdechex($dec) {
        $last = bcmod($dec, 16);
        $remain = bcdiv(bcsub($dec, $last), 16);

        if($remain == 0) {
            return dechex($last);
        } else {
            return $this->bcdechex($remain).dechex($last);
        }
   }
   
   function Tuya_Web_Status() {
      $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.location.list',
                                          'requiresSID'=> 1]);
      $result=json_decode($apiResult , true);

      if(empty($result['result'])) return;

      foreach ($result['result'] as $home) {
         $gid= $home['groupId'];
         
         $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.my.group.device.list',
                                             'gid'=>$gid,
                                             'requiresSID'=> 1]);
	  
         $result=json_decode($apiResult , true);

         if (empty($result['result'])) continue;

         foreach ($result['result'] as $device) {
	  
            $rec=SQLSelectOne('select * from tudevices where DEV_ID="'.$device['devId'].'"');
	  
            if (isset($device['moduleMap']['infrared'])) {
               $ir_flag = 1;
            } else {
               $ir_flag = 0;
            }   
	  
            if (!isset($device['meshId'])) {
               $device['meshId'] = '';
            }
	  
	  
            if (empty($rec)) {
	  
               $rec['IR_FLAG'] = $ir_flag;
               $rec['TITLE'] = $device['name'] ;
               $rec['DEV_ICON'] = $device['iconUrl'];
               $rec['DEV_ID'] = $device['devId'];
               $rec['TYPE'] = $device['category'];
               $rec['LOCAL_KEY'] = $device['localKey'];
               $rec['PRODUCT_ID'] = $device['productId'];
               $rec['GID_ID'] = $gid;
               $rec['MESH_ID'] = $device['meshId'];
               $rec['MAC'] = $device['mac'];
               $rec['SEND12'] = 0;
               $rec['VER_3_1'] = 0;
               $rec['TUYA_VER'] = '3.3';
               $rec['STATUS'] = 0;
               $rec['CONTROL'] = 0;      
               $rec['UPDATED']=date('y-m-d H:i:s',time());    
               $rec['DSP_FILLED'] = 0; 
	           $rec['UUID'] = isset($device['nodeId']) ? $device['nodeId'] : $device['uuid'];
               $rec['ID'] = SQLInsert('tudevices',$rec);
            } else {
               if (is_null($rec['MAC'])) $rec['MAC'] = ''; 
               if (is_null($rec['LOCAL_KEY'])) $rec['LOCAL_KEY'] = ''; 
               if (is_null($rec['MESH_ID'])) $rec['MESH_ID'] = '';
               if (is_null($rec['IR_FLAG'])) $rec['IR_FLAG'] = 0;
	           if (is_null($rec['UUID'])) $rec['UUID'] = '';

			   $uuid = isset($device['nodeId']) ? $device['nodeId'] : $device['uuid'];
               
               if ($rec['IR_FLAG'] != $ir_flag or $rec['MAC'] != $device['mac'] or $rec['LOCAL_KEY']!=$device['localKey'] or $rec['PRODUCT_ID']!=$device['productId'] or $rec['GID_ID']!=$gid or $rec['MESH_ID']!=$device['meshId'] or $rec['UUID']!=$uuid ) {
                  $rec['LOCAL_KEY'] = $device['localKey'];
                  $rec['PRODUCT_ID'] = $device['productId'];
                  $rec['GID_ID'] = $gid;
                  $rec['MESH_ID'] = $device['meshId'];
                  $rec['MAC'] = $device['mac'];
                  $rec['IR_FLAG'] = $ir_flag;
                  $rec['UUID'] = $uuid;
                  $rec['UPDATED'] = date('y-m-d H:i:s',time());
                  
                  $rec['ID'] = SQLUpdate('tudevices',$rec);
               }
	  
            }
	  
            $data='';
            if (substr($device['categoryCode'],0,3)=='wf_') {
               if ($rec['STATUS']==0) {
                  if ($device['moduleMap']['wifi']['isOnline'] ) {
                     $this->processCommand($rec['ID'], 'online', 1);
                  } else {
                     $this->processCommand($rec['ID'], 'online', 0);
                  }
               }
            } else if (substr($device['categoryCode'],0,4)=='zig_') {
               if ($device['moduleMap']['zigbee']['isOnline'] ) {
                  $this->processCommand($rec['ID'], 'online', 1);
               } else {
                  $this->processCommand($rec['ID'], 'online', 0);
               }
            } else if (substr($device['categoryCode'],0,4)=='sub_') {
               if ($device['moduleMap']['subpieces']['isOnline'] ) {
                  $this->processCommand($rec['ID'], 'online', 1);
               } else {
                  $this->processCommand($rec['ID'], 'online', 0);
               }
            }  else if (substr($device['categoryCode'],0,4)=='sig_') {
               if ($device['moduleMap']['bluetooth']['isOnline'] ) {
                  $this->processCommand($rec['ID'], 'online', 1);
               } else {
                  $this->processCommand($rec['ID'], 'online', 0);
               }
            }                
         
            if ($rec['STATUS']==0) {
               foreach($device['dps'] as $key => $value) {
	  
                  if (is_bool($value)) {
                     $value=(($value) ? 1:0);
                     $data.=$key.':'.(($value) ? 1:0).' ';
                  } else if ($value=='true') {
                     $value=1;
                     $data.=$key.':'.$value.' ';
                  } else if ($value=='false') {
	  
                     $value=0;
                     $data.=$key.':'.$value.' ';
                  } else {
                     $data.=$key.':'.$value.' ';
                  }
                  $this->processCommand($rec['ID'], $key, $value);
               }
      
            }
	  
         }
	  }
   } 
   
   function Tuya_Web_Discovery_Devices() {
      $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.location.list',
                                          'requiresSID'=> 1]);
      $result=json_decode($apiResult , true);

      if (empty($result['result'])) return;

      foreach ( $result['result'] as $home) {
         $gid= $home['groupId'];
         $sc=$this ->Tuya_Web_Scheme($gid);
         $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.my.group.device.list',
                                             'gid'=>$gid,
                                             'requiresSID'=> 1]);

         $result=json_decode($apiResult , true);
         if (empty($result['result'])) continue;

         foreach ( $result['result'] as $device) {

            $rec=SQLSelectOne('select * from tudevices where DEV_ID="'.$device['devId'].'"');

            if (isset($device['moduleMap']['infrared'])) {
               $ir_flag = 1;
            } else {
               $ir_flag = 0;
            }  
            
            if (!isset($device['meshId'])) {
               $device['meshId'] = '';
            }

            if ($rec==NULL) {
   
               $rec['IR_FLAG'] = $ir_flag;
               $rec['TITLE']=$device['name'] ;
               $rec['DEV_ICON']= $device['iconUrl'];
               $rec['DEV_ID']= $device['devId'];
               $rec['TYPE']=$device['category'];
               $rec['LOCAL_KEY']=$device['localKey'];
               $rec['PRODUCT_ID']=$device['productId'];
               $rec['GID_ID']=$gid;
               $rec['MESH_ID']=$device['meshId']; 
               $rec['MAC'] = $device['mac']; 
               $rec['SEND12'] = '0';
               $rec['VER_3_1'] = '0';
               $rec['TUYA_VER'] = '3.3';
               $rec['STATUS'] = 0;
               $rec['CONTROL'] = 0;
               $rec['UUID'] = isset($device['nodeId']) ? $device['nodeId'] : $device['uuid'];
               $rec['UPDATED'] = date('y-m-d H:i:s',time()); 
               $rec['DSP_FILLED'] = 0; 

               $rec['ID'] = SQLInsert('tudevices', $rec);
               $dsp_filled = '0';
            } else {

               if (is_null($rec['MAC'])) $rec['MAC'] =''; 
               if (is_null($rec['LOCAL_KEY'])) $rec['LOCAL_KEY'] =''; 
               if (is_null($rec['MESH_ID'])) $rec['MESH_ID'] =''; 
               if (is_null($rec['IR_FLAG'])) $rec['IR_FLAG'] = 0;
               if (is_null($rec['UUID'])) $rec['UUID'] = '';

			   $uuid = isset($device['nodeId']) ? $device['nodeId'] : $device['uuid'];

               if ($rec['UUID'] != $uuid or $rec['IR_FLAG'] != $ir_flag or $rec['MAC'] != $device['mac'] or $rec['LOCAL_KEY']!=$device['localKey'] or $rec['PRODUCT_ID']!=$device['productId'] or $rec['GID_ID']!=$gid or $rec['MESH_ID']!=$device['meshId']) {
	               $rec['LOCAL_KEY'] = $device['localKey'];
	               $rec['PRODUCT_ID'] = $device['productId'];
	               $rec['GID_ID'] = $gid;
	               $rec['MESH_ID'] = $device['meshId'];
	               $rec['MAC'] = $device['mac'];
	               $rec['IR_FLAG'] = $ir_flag;
	               $rec['UUID'] = $uuid;  
	               $rec['UPDATED']=date('y-m-d H:i:s',time());
	
	               $rec['ID'] = SQLUpdate('tudevices',$rec);
               }
			   $dsp_filled = (int)$rec['DSP_FILLED'];
            }

            $data='';
            if (substr($device['categoryCode'],0,3)=='wf_') {
               if ($device['moduleMap']['wifi']['isOnline'] ) {
                  $this->processCommand($rec['ID'], 'online', 1);
               } else {
                  $this->processCommand($rec['ID'], 'online', 0);
               }
            } else if (substr($device['categoryCode'],0,4)=='zig_') {
               if ($device['moduleMap']['zigbee']['isOnline'] ) {
                  $this->processCommand($rec['ID'], 'online', 1);
               } else {
                  $this->processCommand($rec['ID'], 'online', 0);
               }
            }  
            
        
            if ($dsp_filled == 0)  {
               foreach($device['dps'] as $key => $value) {
                  $cmd_rec = SQLSelectOne("SELECT * FROM tucommands WHERE DEVICE_ID=".(int)$rec['ID']." AND TITLE LIKE '".DBSafe($key)."'");
               
                  if (empty($cmd_rec)) {
                     $cmd_rec = array();
                     $cmd_rec['TITLE'] = $key;
                     $cmd_rec['VALUE_MIN'] = $sc[$device['productId']][$key]['min'];
                     $cmd_rec['MODE'] = $sc[$device['productId']][$key]['mode'];
                     $cmd_rec['ALIAS'] = $sc[$device['productId']][$key]['code'];
                     $cmd_rec['VALUE_UNIT'] = $sc[$device['productId']][$key]['unit'];
                     $cmd_rec['VALUE_TYPE'] = $sc[$device['productId']][$key]['type'];

                     $cmd_rec['VALUE_MAX'] = $sc[$device['productId']][$key]['max'];
                     $cmd_rec['VALUE_SCALE'] = $sc[$device['productId']][$key]['scale'];
                     if ($cmd_rec['VALUE_SCALE'] == '') $cmd_rec['VALUE_SCALE']=0;
                     $cmd_rec['DIVIDEDBY2'] = 0;
                     $cmd_rec['DIVIDEDBY10'] = 0;
                     $cmd_rec['DIVIDEDBY100'] = 0;
                     $cmd_rec['POWER_METER'] = 0;      
                     $cmd_rec['DECODE'] = 0;      
                     $cmd_rec['SPLIT'] = 0;  
                     
                     $cmd_rec['DEVICE_ID'] = $rec['ID'];

                     $cmd_rec['ID'] = SQLInsert('tucommands', $cmd_rec);
                     $dsp_filled = 1;
                  } else if ($cmd_rec['ALIAS'] == '') {
                     $cmd_rec['VALUE_MIN'] = $sc[$device['productId']][$key]['min'];
                     $cmd_rec['MODE'] = $sc[$device['productId']][$key]['mode'];
                     $cmd_rec['ALIAS'] = $sc[$device['productId']][$key]['code'];

                     $cmd_rec['VALUE_UNIT'] = $sc[$device['productId']][$key]['unit'];
                     $cmd_rec['VALUE_MAX'] = $sc[$device['productId']][$key]['max'];

                     if ($cmd_rec['DIVIDEDBY2'] == 0 and $cmd_rec['DIVIDEDBY10'] == 0 and $cmd_rec['DIVIDEDBY100'] == 0) {
                        $cmd_rec['VALUE_SCALE'] = $sc[$device['productId']][$key]['scale'];
                     } 

					      if($cmd_rec['VALUE_SCALE'] == '') $cmd_rec['VALUE_SCALE']=0;
                     $cmd_rec['VALUE_TYPE'] = $sc[$device['productId']][$key]['type'];
                     $cmd_rec['ID'] = SQLUpdate('tucommands', $cmd_rec);
                     $dsp_filled = 1;
                  } else {
                     $dsp_filled = 0;
                  }
                  
                  if (isset($sc[$device['productId']][$key]['range']) and $sc[$device['productId']][$key]['range']) { 
                     foreach ($sc[$device['productId']][$key]['range'] as  $range_key => $range_value) {	   
                        $rng_rec = SQLSelectOne("SELECT * FROM  turange WHERE COMMAND_ID=".(int)$cmd_rec['ID']." AND RANGE_VALUE='" . $range_key . "'");
                        if (!$rng_rec['ID']) {
                           $rng_rec = array();
                           $rng_rec['COMMAND_ID']=$cmd_rec['ID'];
                           $rng_rec['RANGE_VALUE']=$range_key;
                           $rng_rec['RANGE_DESCRIPTION']=$range_value;
                  
                           $rng_rec['ID'] = SQLInsert('turange', $rng_rec);
                        }
                     }
                  }

                  if (is_bool($value)) {
                     $value=(($value) ? 1:0);
                     $data.=$key.':'.(($value) ? 1:0).' ';
                  } else if ($value=='true') {
                     $value=1;
                     $data.=$key.':'.$value.' ';
                  } else if ($value=='false') {
      
                     $value=0;
                     $data.=$key.':'.$value.' ';
                  } else {
                     $data.=$key.':'.$value.' ';
                  }
                  $this->processCommand($rec['ID'], $key, $value);
                                    


               }

               if ($dsp_filled == 1) {
                  $rec['DSP_FILLED'] = 1;
                  $rec['ID'] = SQLUpdate('tudevices',$rec);
               }   
            }



         }
	   }
   } 
   
   function Tuya_Web_DP($device_id, $value, $dps_name, $gid, $gw_id) {
      if (is_null($gw_id) or $gw_id=='') {
         $gw_id=$device_id;
      } 
      
 
      $rec=SQLSelectOne("select VALUE_TYPE from tucommands tc inner join tudevices td ON tc.DEVICE_ID=td.ID where tc.TITLE='" . $dps_name . "' and td.DEV_ID='" . $device_id ."'");
      
      if ($rec['VALUE_TYPE']=='bool') {
         $value=(($value==1)?'true':'false'); 
      } else if ($rec['VALUE_TYPE']=='value') {
         $value=(int)$value;
      } else if ($rec['VALUE_TYPE']=='string' or $rec['VALUE_TYPE']=='enum' or !is_numeric($value)) { 
         $value="'$value'";
      } 


      $dps='{'.$dps_name.':'.$value.'}';

      $apiResult = $this->TuyaWebRequest(['action'=> 'tuya.m.device.dp.publish',
                                         'gid'=>$gid,
                                         'data'=> ['devId'=> $device_id,
                                                 'gwId'=> $gw_id,
                                                 'dps'=> $dps ],
                                          'requiresSID'=> 1]);
                                          
      $result=json_decode($apiResult , true);
      if (!$result['success']) {
         debmes('Ошибка изменения статуса:' . $result['errorCode'], 'tuya');
      
      }   
      
      return $apiResult;
   } 
   
   function TuyaRemoteMsg($dev_id,$value,$mode){
      $token=$this->RefreshToken();
      $sURL = 'https://px1.tuyaeu.com/homeassistant/skill';

         $header = [
               'name'           => $mode,
               'namespace'      => 'control',
               'payloadVersion' => 1,
         ];
         $payload['value']=$value;
         $payload['accessToken'] = $token;
         $payload['devId']=$dev_id;

         $data = [
               'header'  => $header,
               'payload' => $payload,
         ];
   

      $aHTTP = array(
      'http' => 
      array(
      'method'  => 'POST', 
      'header'  => 'Content-Type: application/json',
      'content' => json_encode($data, JSON_FORCE_OBJECT)
      )
      );
      $context = stream_context_create($aHTTP);  
      $contents = file_get_contents($sURL, false, $context);
      $result=json_decode($contents);
      return $result;
   }
   
   function RGB_to_Tuya ($RGB, $color_v2 = false) {
      
      $RGB = strtoupper(ltrim(trim($RGB), '#'));
      
      $R=hexdec(substr($RGB,0,2));
      $G=hexdec(substr($RGB,2,2));
      $B=hexdec(substr($RGB,4,2));

      $HSL = array();

      $var_R = ($R / 255);
      $var_G = ($G / 255);
      $var_B = ($B / 255);

      $var_Min = min($var_R, $var_G, $var_B);
      $var_Max = max($var_R, $var_G, $var_B);
      $del_Max = $var_Max - $var_Min;

      $V = $var_Max;

      if ($del_Max == 0) {
         $H = 0;
         $S = 0;
      } else {
         $S = $del_Max / $var_Max;

         $del_R = ( ( ( $var_Max - $var_R ) / 6 ) + ( $del_Max / 2 ) ) / $del_Max;
         $del_G = ( ( ( $var_Max - $var_G ) / 6 ) + ( $del_Max / 2 ) ) / $del_Max;
         $del_B = ( ( ( $var_Max - $var_B ) / 6 ) + ( $del_Max / 2 ) ) / $del_Max;

         if      ($var_R == $var_Max) $H = $del_B - $del_G;
         else if ($var_G == $var_Max) $H = ( 1 / 3 ) + $del_R - $del_B;
         else if ($var_B == $var_Max) $H = ( 2 / 3 ) + $del_G - $del_R;

         if ($H<0) $H++;
         if ($H>1) $H--;
      }


      if (!$color_v2) {
         $HSL['H'] = dechex((int)($H*360));
         $HSL['S'] = dechex((int)($S*255));
         $HSL['V'] = dechex((int)($V*255));

         $Tuya_Color=$RGB.'00';
         if (strlen($HSL['H'])==1) {
          $Tuya_Color .= '0'. $HSL['H'];
         } else {
          $Tuya_Color .= $HSL['H'];    
         }

         if (strlen($HSL['S'])==1) {
          $Tuya_Color .= '0'. $HSL['S'];
         } else {
          $Tuya_Color .= $HSL['S'];    
         }

         if (strlen($HSL['V'])==1) {
          $Tuya_Color .= '0'. $HSL['V'];
         } else {
          $Tuya_Color .= $HSL['V'];    
         }

         return $Tuya_Color;
      } else {
         $HSL['H'] = dechex((int)($H*360));
         $HSL['S'] = dechex((int)($S*1000));
         $HSL['V'] = dechex((int)($V*1000));

         return str_pad($HSL['H'],4, '0', STR_PAD_LEFT) . str_pad($HSL['S'],4, '0', STR_PAD_LEFT) . str_pad($HSL['V'],4, '0', STR_PAD_LEFT);          
         
      }   
   }
   
   function Tuya_to_RGB($tuya_color) { 
      if (strlen($tuya_color) > 12) {
         return substr($tuya_color,0,6); 
      } else {
         $hue=hexdec(substr($tuya_color,0,4));
         $sat=hexdec(substr($tuya_color,4,4));
         $val=hexdec(substr($tuya_color,8,4));

         $sat = $sat/10;
         $val = $val/10;  
         
         $rgb = array(0,0,0);
         //calc rgb for 100% SV, go +1 for BR-range
         for($i=0;$i<4;$i++) {
            if (abs($hue - $i*120)<120) {
              $distance = max(60,abs($hue - $i*120));
              $rgb[$i % 3] = 1 - (($distance-60) / 60);
         }
         }
         //desaturate by increasing lower levels
         $max = max($rgb);
         $factor = 255 * ($val/100);
         for($i=0;$i<3;$i++) {
            //use distance between 0 and max (1) and multiply with value
            $rgb[$i] = round(($rgb[$i] + ($max - $rgb[$i]) * (1 - $sat/100)) * $factor);
         }
         $rgb = sprintf('%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);                
         
         return $rgb;
      }   
   }    
   
   function Tuya_IOT_Login() {
      $this->getConfig();
      
      $this->config['TUYA_ACCESS_TOKEN'] = '';
      $this->saveConfig();
      $this->getConfig();
      
      $result = $this->Tuya_IOT_GET('/v1.0/token?grant_type=1', True);

      if (!$result->success) {
          debmes("Can't login to IOT cloud.".$result->msg);
          return;
      }
      
      $access_token = $result->result->access_token;
      $this->config['TUYA_ACCESS_TOKEN'] = $access_token;
      $this->config['TUYA_REFRESH_TOKEN'] = $result->result->refresh_token;
      $this->config['TUYA_TOKEN_EXPIRE_TIME'] = $result->result->expire_time + time();
      $this->config['TUYA_IOT_UID'] = $result->result->uid;

      $this->saveConfig();
      
      return;
      
      $password = hash('sha256', $this->config['TUYA_PASSWD']);
      $username = $this->config['TUYA_USERNAME'];

      $data = 	    array(
                'username' => $username,
                'password' => $password
             );

      $url = '/v1.0/iot-03/users/login';
      $url = '/v1.0/token?grant_type=1';
      $token = $this->Tuya_IOT_POST($url, $data, true);
      $access_token = $token->result->access_token;
      $this->config['TUYA_ACCESS_TOKEN'] = $access_token;
      $this->config['TUYA_REFRESH_TOKEN'] = $token->result->refresh_token;
      $this->config['TUYA_TOKEN_EXPIRE_TIME'] = $token->result->expire_time + time();
      $this->config['TUYA_IOT_UID'] = $token->result->uid;

      $this->saveConfig();
      return $token;   
   }
   
   function Tuya_IOT_Refresh() {
      $this->getConfig();
      $this->config['TUYA_ACCESS_TOKEN'] = '';
      $this->saveConfig();
      $refresh_token = $this->config['TUYA_REFRESH_TOKEN'];
      $url = '/v1.0/iot-03/users/token/'.$refresh_token;
      $url = '/v1.0/token/'.$refresh_token;
      
      $token =  $this->Tuya_IOT_GET($url, '', true);
      
      if (!$token->success) {
         debmes("Can't refresh token for IOT ".$token->msg);
         $token = $this->Tuya_IOT_Login();
      } else {   
         $this->config['TUYA_ACCESS_TOKEN'] = $token->result->access_token;
         $this->config['TUYA_REFRESH_TOKEN'] = $token->result->refresh_token;
         $this->config['TUYA_TOKEN_EXPIRE_TIME'] = $token->result->expire_time + time();
         $this->saveConfig();
      }   
      return $token;
   }   
   
   function Tuya_IOT_POST($url, $data, $token_managment=false){
      $base = 'https://openapi.tuyaeu.com';
      $this->getConfig();
      if (!$token_managment and (time()>($this->config['TUYA_TOKEN_EXPIRE_TIME']-60))) {
         $result = $this->Tuya_IOT_Refresh();
         $this->getConfig();
      }   
      $client_id = $this->config['TUYA_CLIENT_ID'];
      $secret = $this->config['TUYA_CLIENT_SECRET'];
      $access_token = $this->config['TUYA_ACCESS_TOKEN'];

      $data = json_encode($data);
      $sha256 = hash('sha256', $data);
      $stringToSign = 'POST'."\n".$sha256."\n"."\n".$url;

      $t = round(microtime(true)*1000,0);

      $sign = $client_id;
      if (!$token_managment) {
       $sign .= $access_token;
      }
      $sign .= $t.$stringToSign;
      $sign = hash_hmac('sha256',$sign,$secret);
      $sign = strtoupper($sign);

      $headers = ['client_id: ' . $client_id,
               'access_token: '.$access_token,
                 'sign: ' . $sign,
                 't: '.  $t,
                 'sign_method: HMAC-SHA256',
                "Content-Type: application/json"
              ];

      $aHTTP = array(
                     'http' => 
                              array(
                                   'method'  => 'POST', 
                                   'header'  => $headers,
                                   'content' => $data
                                   )
                     );


      $context = stream_context_create($aHTTP);
      $contents = file_get_contents($base.$url, false, $context);
      $result=json_decode($contents);
      return $result;

   }

   function Tuya_IOT_GET($url, $token_managment=false) {
      $base = 'https://openapi.tuyaeu.com';
      $this->getConfig();
  
      $client_id = $this->config['TUYA_CLIENT_ID'];
      $secret = $this->config['TUYA_CLIENT_SECRET'];
      $access_token = $this->config['TUYA_ACCESS_TOKEN'];

      $data = '';
      $sha256 = hash('sha256', $data);
      $stringToSign = 'GET'."\n".$sha256."\n"."\n".$url;

      $t = round(microtime(true)*1000,0);

      $sign = $client_id;
      if (!$token_managment) {
       $sign .= $access_token;
      }
      $sign .= $t.$stringToSign;
      $sign = hash_hmac('sha256',$sign,$secret);
      $sign = strtoupper($sign);

      $headers = ['client_id: ' . $client_id,
                  'access_token: '.$access_token,
                  'sign: ' . $sign,
                  't: '.  $t,
                  'sign_method: HMAC-SHA256',
                "Content-Type: application/json"
              ];

      $aHTTP = array(
                     'http' => 
                              array(
                                   'method'  => 'GET', 
                                   'header'  => $headers,
                                   'content' => $data
                                   )
                     );


      $context = stream_context_create($aHTTP);
      $contents = file_get_contents($base.$url, false, $context);
      $result=json_decode($contents);
      return $result;



   }
   

   function processCommand($device_id, $command, $value, $params = 0, $checkOld = true) {

      $cmd_rec = SQLSelectOne("SELECT * FROM tucommands WHERE DEVICE_ID=".(int)$device_id." AND TITLE LIKE '".DBSafe($command)."'");
         
      if (!$cmd_rec['ID']) {
        $device = SQLSelectOne("SELECT * FROM tudevices WHERE ID=".(int)$device_id);
        $cmd_rec = array();
        $cmd_rec['TITLE'] = $command;
        $cmd_rec['DEVICE_ID'] = $device_id;
             if ($device['TYPE']=='switch') {
               if ($command=='4') {
                 $cmd_rec['ALIAS']='mA';
               } elseif($command=='5'){
                 $cmd_rec['ALIAS']='W';
                 $cmd_rec['DIVIDEDBY10']=1;
               } elseif($command=='6'){
                 $cmd_rec['ALIAS']='V';
                 $cmd_rec['DIVIDEDBY10']=1;
               } elseif ($command=='18') {
                 $cmd_rec['ALIAS']='mA';
               } elseif($command=='19'){
                 $cmd_rec['ALIAS']='W';
                 $cmd_rec['DIVIDEDBY10']=1;
               } elseif($command=='20'){
                 $cmd_rec['ALIAS']='V';
                 $cmd_rec['DIVIDEDBY10']=1;
               } 
             } elseif ($device['TYPE']=='climate') {
               if ($command=='current_temperature') {
                 $cmd_rec['DIVIDEDBY2']=1;
               } elseif($command=='3'){
                 $cmd_rec['ALIAS']='current_temperature';
                 $cmd_rec['DIVIDEDBY2']=1;
               } elseif($command=='2'){
                 $cmd_rec['ALIAS']='temperature';
                 $cmd_rec['DIVIDEDBY2']=1;
               } elseif ($command=='102') {
                 $cmd_rec['DIVIDEDBY2']=1;
               } 
             }

         

        $cmd_rec['ID'] = SQLInsert('tucommands', $cmd_rec);
      }
      
      if  ($cmd_rec['VALUE_SCALE']==NULL || $cmd_rec['VALUE_SCALE']==0) {    
         if ($cmd_rec['DIVIDEDBY10']) $value=$value/10;
         if ($cmd_rec['DIVIDEDBY2']) $value=$value/2;
         if ($cmd_rec['DIVIDEDBY100']) $value=$value/100;
      } else {
         $value = $value / (10** $cmd_rec['VALUE_SCALE']);
      } 
      
      if ($cmd_rec['COLOR_CONVERT']) {
         $value = $this->Tuya_to_RGB($value);
      }  
      
      if ($cmd_rec['DECODE']) {
         $value = base64_decode($value);
      }


      if ($cmd_rec['SPLIT']) {
         $json = json_decode($value);
         foreach ($json as $k=>$d){
            if (is_bool($d)) {
              $d=($d)?1:0;
            } 

            $this->processCommand($device_id, $k, $d);
         }         
      }
      


      if ($cmd_rec['POWER_METER']) {

         $v = base64_decode($value);


         $v6 = unpack("n",substr($v,0,2))[1]/10;
         $a6 = unpack("N",hex2bin('00').substr($v,2,3))[1]/1000;
         $w6 = unpack("N",hex2bin('00').substr($v,5,3))[1];

         $this->processCommand($device_id, $command.'_v', $v6, $params , $checkOld);
         $this->processCommand($device_id, $command.'_a', $a6, $params , $checkOld);
         $this->processCommand($device_id, $command.'_w', $w6, $params , $checkOld);

      }      
      
      if (gettype($value) == 'string' and strlen($value) > 255) {
         $value = substr($value, 0, 255);
      }


      if (is_null($value)) $value='';

      
      $old_rec = SQLSelectOne('SELECT * FROM tuvalues WHERE ID='.$cmd_rec['ID'].';');

     if ($old_rec) {

	      $old_value = $old_rec['VALUE'];
        if (is_null($old_value)) $old_value='';

        $old_rec['VALUE'] = $value;
        $old_rec['UPDATED'] = date('Y-m-d H:i:s');         

        SQLUpdate('tuvalues', $old_rec);
	      if ($checkOld and $old_value == $value) return;
         
      } else {
         $old_rec = array();
         $old_rec['ID'] = $cmd_rec['ID'];
         $old_rec['VALUE'] = $value;
         $old_rec['UPDATED'] = date('Y-m-d H:i:s');   
         
         SQLInsert('tuvalues', $old_rec);         
      }   


      //$cmd_rec['VALUE'] = $value;
      //$cmd_rec['UPDATED'] = date('Y-m-d H:i:s');
      //SQLUpdate('tucommands', $cmd_rec);

      if ($command=='state' or $command=='switch_1' or $command=='power' or $command=='Power' or $command=='switch_on') processSubscriptions('TUSTATUS', array('FIELD' => 'STATE','VALUE' => $value,'ID' =>$device_id));
      if ($command=='online') processSubscriptions('TUSTATUS', array('FIELD' => 'ONLINE','VALUE' => $value,'ID' =>$device_id));

      if ($cmd_rec['LINKED_OBJECT'] && $cmd_rec['LINKED_PROPERTY']) {
         if  ($cmd_rec['COLOR_CONVERT']==1) {   
            $value = substr($value,0,6);
         }
         
         if ($cmd_rec['REPLACE_LIST'] != '') {
            $list = explode(',', $cmd_rec['REPLACE_LIST']);
            foreach ($list as $pair) {
                $pair = trim($pair);
                list($new, $old) = explode('=', $pair);
                if ($value == $new) {
                    $value = $old;
                    break;
                }
            }
         }  
         setGlobal($cmd_rec['LINKED_OBJECT'] . '.' . $cmd_rec['LINKED_PROPERTY'], $value, array($this->name=>1), $this->name );
      }
         
      if ($cmd_rec['LINKED_OBJECT'] && $cmd_rec['LINKED_METHOD']) {
        if (!is_array($params)) {
          $params = array();
        }
        $params['VALUE'] = $value;
        callMethodSafe($cmd_rec['LINKED_OBJECT'] . '.' . $cmd_rec['LINKED_METHOD'], $params);
      }

   }


   // Очередь локальных команд управления (tuqueue): propertySetHandle только
   // ставит команду в очередь, а отправляет её цикл cycle_local_tuya - в ту же
   // постоянную сессию, которой устройство опрашивается (статус и управление
   // в одном соединении, без второго TCP-коннекта на каждую команду).
   // Возвращает true при успешной постановке в очередь.
   function TuyaQueueEnqueue($device_id, $dps, $cid='') {
      static $ready = false;
      if (!$ready) {
         SQLExec("CREATE TABLE IF NOT EXISTS tuqueue (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, device_id INT UNSIGNED NOT NULL, dps VARCHAR(2048) NOT NULL, cid VARCHAR(128) NOT NULL DEFAULT '', created INT UNSIGNED NOT NULL DEFAULT 0, processed TINYINT NOT NULL DEFAULT 0, KEY(device_id), KEY(processed)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
         $ready = true;
      }
      $rec = array(
         'device_id' => (int)$device_id,
         'dps'       => $dps,
         'cid'       => $cid,
         'created'   => time(),
         'processed' => 0,
      );
      $res = SQLInsert('tuqueue', $rec);
      return !empty($res);
   }

   function propertySetHandle($object, $property, $value) {

    $properties = SQLSelect("SELECT tucommands.*, tudevices.TUYA_VER, tudevices.DEV_ID,tudevices.CONTROL,tudevices.STATUS, tudevices.LOCAL_KEY,tudevices.DEV_IP,tudevices.TYPE,tudevices.MESH_ID,tudevices.GID_ID,tudevices.MAC,tudevices.UUID FROM tucommands LEFT JOIN tudevices ON tudevices.ID=tucommands.DEVICE_ID WHERE tucommands.LINKED_OBJECT LIKE '".DBSafe($object)."' AND tucommands.LINKED_PROPERTY LIKE '".DBSafe($property)."'");

    if ($properties) {
       
      if ($properties[0]['REPLACE_LIST'] != '') {
         $list = explode(',', $properties[0]['REPLACE_LIST']);
         foreach ($list as $pair) {
             $pair = trim($pair);
             list($new, $old) = explode('=', $pair);
             if ($value == $old) {
                 $value = $new;
                 break;
             }
         }
     }  
     $dps_name = $properties[0]['TITLE'];
     
     if ($properties[0]['COLOR_CONVERT']) {
      $value = $this->RGB_to_Tuya($value, $properties[0]['COLOR_V2']);
      //debmes('New color value:' . $value);
     }   

     if ($properties[0]['DIVIDEDBY2']) {
      $value = $value*2;
     }   

     if ($properties[0]['DIVIDEDBY10']) {
      $value = $value*10;
     }   

     if ($properties[0]['DIVIDEDBY100']) {
      $value = $value*100;
     } 
     
     if ($properties[0]['VALUE_SCALE'] >0) {
      $value = $value * (10** $properties[0]['VALUE_SCALE']);
     }    

     if (((strlen($properties[0]['LOCAL_KEY'])==0 or strlen($properties[0]['DEV_IP'])==0) and (strlen($properties[0]['MAC'])==0 or strlen($properties[0]['MESH_ID'])==0)) or $properties[0]['CONTROL']==0) {

      if ($dps_name=='state') {
         if ($properties[0]['CONTROL']==0) {
            $this->Tuya_Web_DP($properties[0]['DEV_ID'],$value,'1',$properties[0]['GID_ID'],$properties[0]['MESH_ID']);
         } else {    
            $this->TuyaRemoteMsg($properties[0]['DEV_ID'],$value,'turnOnOff');
         }
      } else  if ($dps_name=='brightness') {
         $this->TuyaRemoteMsg($properties[0]['DEV_ID'],$value,'brightnessSet');
      } else  if ($dps_name=='color_temp') {
         $this->TuyaRemoteMsg($properties[0]['DEV_ID'],$value,'colorTemperatureSet');
      } else  if ($dps_name=='color_mode') {
         $this->TuyaRemoteMsg($properties[0]['DEV_ID'],$value,'colorModeSet');
      } else  if ($dps_name=='temperature') {
         $this->TuyaRemoteMsg($properties[0]['DEV_ID'],$value,'temperatureSet');
      } else if ($properties[0]['CONTROL']==0) {
         $this->Tuya_Web_DP($properties[0]['DEV_ID'],$value,$dps_name,$properties[0]['GID_ID'],$properties[0]['MESH_ID']);
	   }  
     } else {
      $mdev=strpos($properties[0]['DEV_ID'],'_');
      if ($mdev>0) {
       $dev_id=substr($properties[0]['DEV_ID'],0,$mdev);
       if ($properties[0]['TITLE']=='state') $dps_name=substr($properties[0]['DEV_ID'],$mdev+1);
      } else {
       if ($properties[0]['TITLE']=='state') $dps_name='1';
       $dev_id=$properties[0]['DEV_ID'];
      }

      if ($properties[0]['VALUE_TYPE']=='bool' or $properties[0]['TITLE']=='state') {
         $dps='{"'.$dps_name.'":'.(($value==1)?'true':'false').'}';
      } else if ($properties[0]['VALUE_TYPE']=='value') {
       $dps='{"'.$dps_name.'":'.$value.'}';
      } else {    
       $dps='{"'.$dps_name.'":"'.$value.'"}';
      }
      
      if (strlen($properties[0]['MESH_ID'])==0) {
         //debmes('Tuya: dps=' .$dps);
         // в очередь цикла: отправит постоянная сессия устройства
          if (!$this->TuyaQueueEnqueue((int)$properties[0]['DEVICE_ID'], $dps, '')) {
             $this->TuyaLocalMsg('SET',$dev_id,$properties[0]['LOCAL_KEY'],$properties[0]['DEV_IP'],$dps,'', $properties[0]['TUYA_VER']);
          }
      } else {
         $gw=SQLSelectOne("SELECT * FROM tudevices WHERE DEV_ID='" .$properties[0]['MESH_ID']."'");
         if ($gw['TUYA_VER'] == '3.3') {
            $cid = $properties[0]['MAC'];
         } else {
            $cid = $properties[0]['UUID'];
            $dev_id = $gw["DEV_ID"];
         }
         // в очередь цикла: отправит постоянная сессия шлюза
          if (!$this->TuyaQueueEnqueue((int)$properties[0]['DEVICE_ID'], $dps, $cid)) {
             $this->TuyaLocalMsg('SET',$dev_id,$gw['LOCAL_KEY'],$gw['DEV_IP'],$dps,$cid,$gw['TUYA_VER']);
          }
      }
     }
     
     $rec = SQLSelectOne("SELECT * FROM tuvalues WHERE ID=".$properties[0]['ID'].';');
     $rec['value']=$value;
     SQLUpdate('tuvalues',$rec);
    
    }
   }

   /**
    * Install
    *
    * Module installation routine
    *
    * @access private
    */
   function install($data = '')
   {
      $rec = SQLSelectOne("SHOW TABLES LIKE 'tudevices';" );
      if ($rec) {
         $table='tudevices';
         $fields = SQLSelect("SHOW FIELDS FROM `$table`;");
         $fields = array_column($fields, 'Field');
         if (!in_array('CONTROL', $fields)) {
            SQLExec("ALTER TABLE tudevices ADD CONTROL int(10) unsigned NOT NULL DEFAULT 0;");
            SQLExec("ALTER TABLE tudevices ADD STATUS int(10) unsigned NOT NULL DEFAULT 0;");
            SQLExec("UPDATE tudevices SET CONTROL=1, STATUS=1 WHERE ONLY_LOCAL=1");
         }   
         
      } 
	   
      SQLExec("CREATE TABLE IF NOT EXISTS tuqueue (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, device_id INT UNSIGNED NOT NULL, dps VARCHAR(2048) NOT NULL, cid VARCHAR(128) NOT NULL DEFAULT '', created INT UNSIGNED NOT NULL DEFAULT 0, processed TINYINT NOT NULL DEFAULT 0, KEY(device_id), KEY(processed)) ENGINE=InnoDB DEFAULT CHARSET=utf8");

       $rec = SQLSelectOne("SHOW TABLES LIKE 'tucommands';" );
      if ($rec) {
         $table='tucommands';
         $fields = SQLSelect("SHOW FIELDS FROM `$table`;");
         $fields = array_column($fields, 'Field');
         if (in_array('VALUE', $fields)) {
            SQLExec("ALTER TABLE tucommands DROP COLUMN VALUE;");
         }   
         if (in_array('UPDATED', $fields)) {
            SQLExec("ALTER TABLE tucommands DROP COLUMN UPDATED;");
         }   
      } 	   

      $rec = SQLSelectOne("SHOW TABLES LIKE 'tuvalues';");
      if (!$rec) {
         $sql = "CREATE TABLE tuvalues (ID INT, VALUE VARCHAR(255), UPDATED datetime, INDEX USING HASH (ID)) ENGINE = MEMORY;";
         SQLExec($sql);
      }
      
      $rec = SQLSelectOne("SHOW TABLES LIKE 'tuircommand';" );
      if ($rec) {
         $rec = SQLSelect("SHOW COLUMNS FROM tuircommand;" );

         foreach($rec as $field) {
            if ($field['Field'] == 'CPULSE_ALT') {
               if ($field['Type'] !=  "varchar(800)") {
                  SQLExec("ALTER TABLE tuircommand MODIFY CPULSE_ALT varchar(800) NOT NULL DEFAULT '';");
               }
            } elseif ($field['Field'] == 'COMPRESSPULSE') {
               if ($field['Type'] !=  "varchar(300)") {
                  SQLExec("ALTER TABLE tuircommand MODIFY COMPRESSPULSE varchar(300) NOT NULL DEFAULT '';");
               }
               
            }
         }  
      }
      parent::install();
      
      setGlobal('cycle_tuyaControl', 'restart');
      setGlobal('cycle_local_tuyaControl', 'restart');
      setGlobal('cycle_tuya_iotControl', 'restart');

   }

   /**
    * Uninstall
    *
    * Module uninstall routine
    *
    * @access public
    */
   function uninstall()
   {
      $req = SQLSelect("SELECT * FROM tucommands WHERE LINKED_OBJECT != '' AND LINKED_PROPERTY != ''");

      foreach ($req as $prop) {
          removeLinkedProperty($prop['LINKED_OBJECT'], $prop['LINKED_PROPERTY'], $this->name);
      }
      SQLExec('DROP TABLE IF EXISTS tudevices');
      SQLExec('DROP TABLE IF EXISTS tucommands');
      SQLExec('DROP TABLE IF EXISTS turange');
      SQLExec('DROP TABLE IF EXISTS tuircommand');
      SQLExec('DROP TABLE IF EXISTS tuvalues');

      parent::uninstall();
   }

   /**
    * dbInstall
    *
    * Database installation routine
    *
    * @access private
    */
   function dbInstall($data = '')
   {

      $data = <<<EOD
 tudevices: ID int(10) unsigned NOT NULL auto_increment
 tudevices: TITLE varchar(100) NOT NULL DEFAULT ''
 tudevices: TYPE varchar(100) NOT NULL DEFAULT ''
 tudevices: DEV_ICON varchar(100) NOT NULL DEFAULT ''
 tudevices: DEV_ID varchar(255) NOT NULL DEFAULT ''
 tudevices: LOCAL_KEY varchar(255) NOT NULL DEFAULT ''
 tudevices: DEV_IP varchar(255) NOT NULL DEFAULT ''
 tudevices: BUSY boolean NOT NULL DEFAULT 0
 tudevices: UPDATED datetime
 tudevices: REMOTE_CONTROL boolean NOT NULL DEFAULT 0
 tudevices: ONLY_LOCAL boolean NOT NULL DEFAULT 0
 tudevices: PRODUCT_ID varchar(30) DEFAULT ''
 tudevices: GID_ID varchar(30) DEFAULT '' 
 tudevices: REMOTE_CONTROL_2 boolean NOT NULL DEFAULT 0
 tudevices: MESH_ID varchar(30) DEFAULT ''
 tudevices: MAC varchar(30) DEFAULT ''
 tudevices: SEND12 boolean NOT NULL DEFAULT 0
 tudevices: FLAGS12 varchar(30) DEFAULT ''
 tudevices: VER_3_1 boolean NOT NULL DEFAULT 0
 tudevices: IR_FLAG boolean NOT NULL DEFAULT 0
 tudevices: CONTROL int(10) unsigned NOT NULL DEFAULT 0
 tudevices: STATUS int(10) unsigned NOT NULL DEFAULT 0
 tudevices: UUID varchar(30) NOT NULL DEFAULT ''
 tudevices: TUYA_VER varchar(5) DEFAULT '3.3'
 tudevices: DSP_FILLED boolean NOT NULL DEFAULT 0
  
 
 tucommands: ID int(10) unsigned NOT NULL auto_increment
 tucommands: TITLE varchar(100) NOT NULL DEFAULT ''
 tucommands: ALIAS varchar(255) NOT NULL DEFAULT ''
 tucommands: SDEVICE_TYPE varchar(255) NOT NULL DEFAULT ''
 tucommands: DEVICE_ID int(10) NOT NULL DEFAULT '0'
 tucommands: LINKED_OBJECT varchar(100) NOT NULL DEFAULT ''
 tucommands: LINKED_PROPERTY varchar(100) NOT NULL DEFAULT ''
 tucommands: LINKED_METHOD varchar(100) NOT NULL DEFAULT ''
 tucommands: DIVIDEDBY10 boolean NOT NULL DEFAULT 0
 tucommands: DIVIDEDBY2 boolean NOT NULL DEFAULT 0
 tucommands: DIVIDEDBY100 boolean DEFAULT 0
 tucommands: MODE varchar(10) DEFAULT ''
 tucommands: VALUE_TYPE varchar(10) DEFAULT ''
 tucommands: VALUE_MIN varchar(10) DEFAULT '0'
 tucommands: VALUE_MAX varchar(10) DEFAULT '0'
 tucommands: VALUE_SCALE int(10) DEFAULT 0
 tucommands: VALUE_UNIT varchar(10) DEFAULT ''
 tucommands: COLOR_CONVERT boolean DEFAULT 0
 tucommands: REPLACE_LIST varchar(255) DEFAULT ''
 tucommands: COLOR_V2 boolean DEFAULT 0
 tucommands: POWER_METER boolean DEFAULT 0
 tucommands: DECODE boolean DEFAULT 0
 tucommands: SPLIT boolean DEFAULT 0
 

 
 

 turange: ID int(10) unsigned NOT NULL auto_increment
 turange: COMMAND_ID int(10) unsigned NOT NULL 
 turange: RANGE_VALUE varchar(10) NOT NULL DEFAULT ''
 turange: RANGE_DESCRIPTION varchar(50) NOT NULL DEFAULT ''

 tuircommand: ID int(10) unsigned NOT NULL auto_increment
 tuircommand: DEVICE_ID int(10) unsigned NOT NULL 
 tuircommand: TITLE varchar(20) NOT NULL DEFAULT ''
 tuircommand: COMPRESSPULSE varchar(300) NOT NULL DEFAULT ''
 tuircommand: EXTS varchar(150) NOT NULL DEFAULT ''
 tuircommand: CPULSE_ALT varchar(800) NOT NULL DEFAULT ''
 tuircommand: CPULSE_ALT_FLAG boolean DEFAULT 0
 tuircommand: RF_FLAG boolean DEFAULT 0

EOD;

      parent::dbInstall($data);
   }
// --------------------------------------------------------------------
}
/*
*
* 
*
*/

