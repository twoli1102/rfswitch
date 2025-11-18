<?
  /*
    請使用UTF-8 without BOM編碼
  */
  include_once('common.inc.php');
  include_once('auth.inc.php');

  $data = GetInput();

   function logf($s) {
    $outf = fopen('/ap/www/log/dtv/' . basename(__FILE__,'.php') . '_' . date('Ym') . '_' . date('W') . '.log','a+');
    if (flock($outf, LOCK_EX)) {
      fprintf($outf, "[%s,%s,%s] %s\n", date('Y/m/d H:i:s'), getenv("UNIQUE_ID"), getenv("REMOTE_ADDR"), $s);
      flock($outf, LOCK_UN);
    }
    fclose($outf);
   }

  if(!empty($data['type'])){
    CheckPriv('DTV_Read','DTV_'.$data['type'].'_Write','DTV_'.$data['type'].'_Dev_Switch');
  }else{
    echo 'Error: Syntax error!';
    exit;
  }

  $dbh = GetDBH('CNIS');
  $htmlstr = null;
  $item = $data['item'];
  if($item == 'site_query'){
    $htmlstr = "<option value=''>請選擇</option>";
    if($data['companyno'] != '0'){
      $sql = "SELECT * FROM site_engine WHERE companyno in (" . $_SESSION['PrivSO']['String'] . ") and companyno='".$data['companyno']."' and stopyn='N' and site_type in ('00','10') order by s_name asc";
      $sth = oci_parse($dbh,$sql);
      oci_execute($sth);

      while($row = oci_fetch_assoc($sth)){
        $row = strfilter($row);
        $s_name= $row['S_NAME'];
        $s_id = $row['S_ID'];
        if($data['sid'] == $s_id)
          $htmlstr.="<option value='$s_id' selected>$s_name($s_id)</option>";
        else
          $htmlstr.="<option value='$s_id'>$s_name($s_id)</option>";
      }
    }
    echo $htmlstr;
  }else if ($item == 'model_query'){
    $htmlstr = "<option value=''>請選擇</option>";
    $sql = "SELECT * FROM sys_object WHERE maker='".$data['maker']."' and stopyn='N' and ne_id like 'V%'";
    $sth = oci_parse($dbh,$sql);
    oci_execute($sth);

    while($row = oci_fetch_assoc($sth)){
      $row = strfilter($row);
      $model= $row['MODEL'];
      if($data['model'] == $model)
        $htmlstr.="<option value='$model' selected>$model</option>";
      else
        $htmlstr.="<option value='$model'>$model</option>";
    }
    echo $htmlstr;
  }else if ($item == 'get_ch_DEV'){
    CheckPriv('DTV_RF_Dev_Switch');
    $ch=$data['ch'];
    $dtv_id=$data['ne_id'];
    $new_status=array("1"=>"2","2"=>"1");
    $status_data=array("1"=>"A","2"=>"B");
    if(empty($ch) || empty($dtv_id)){
      $htmlstr="參數錯誤!";
    }else{
      $sql="select ip,snmp_ro from dtv_ne a where a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and a.type='RF' and a.dtv_id='".$dtv_id."'";
      $sth = oci_parse($dbh,$sql);
      oci_execute($sth);
      if($row = oci_fetch_assoc($sth)){
        $row = strfilter($row);
        $ip=$row["IP"];
        $community=$row["SNMP_RO"];
        if(empty($ip) || empty($community)){
          $htmlstr="資料錯誤!($ip,$community)";
        }else{
          unset($result);
          exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.$ch", $result);
          if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp)) {
            if(isset($new_status[$tmp[2]])){
              $htmlstr="ok;".$new_status[$tmp[2]].";是否確定 ".$status_data[$tmp[2]]." to ".$status_data[$new_status[$tmp[2]]]." ?";
            }else{
              $htmlstr="snmpget return error!";
            }
          }else{
            $htmlstr="snmpget error!";
          }
        }
      }else{
        $htmlstr="查無資料!";
      }
    }
    echo $htmlstr;
  }else if ($item == 'set_ch_DEV'){
    CheckPriv('DTV_RF_Dev_Switch');
    $ch=$data['ch'];
    $companyno=$data['companyno'];
    $dtv_id=$data['ne_id'];
    $status=$data['status'];
    $maker=$data['maker'];
    $new_status=array("1"=>"2","2"=>"1");
    $status_data=array("1"=>"A","2"=>"B");
    $err="";
    if(empty($status) || empty($ch) || empty($dtv_id) || empty($companyno)){
      $htmlstr=$err="參數錯誤!";
    }else{
      $sql="select ip,snmp_rw from dtv_ne a where a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and a.type='RF' and a.dtv_id='".$dtv_id."'";
      $sth = oci_parse($dbh,$sql);
      oci_execute($sth);
      if($row = oci_fetch_assoc($sth)){
        $row = strfilter($row);
        $ip=$row["IP"];
        $community=$row["SNMP_RW"];
        if(empty($ip) || empty($community)){
          $htmlstr=$err="資料錯誤!($ip,$community)";
        }else{
          unset($result);
          exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.$ch", $result);
          logf("A:/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.".$ch);
          if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp)) {
            if(isset($new_status[$tmp[2]])){
              $ostatus=$tmp[2];
              if($ostatus==$status){
                $htmlstr=$status_data[$status];
              }else{
                unset($result);
                exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.1.0 i 2", $result);
                logf("B:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.1.0 i 2");
                if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0])){
                  unset($result);
                  exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.$ch i ".$status, $result);
                  logf("C:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.".$ch." i ".$status);
                  if(!preg_match("/^([0-9\.]+) (.+)$/i", $result[0])){
                    //unset($result);
                    //exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.1.0 i 1", $result);
                    //logf("D:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.1.0 i 1");
                    //if(!preg_match("/^([0-9\.]+) (.+)$/i", $result[0])){
                     // $htmlstr=$err="snmpset [UNLOCK] error!";
                    //}
                    //logf("OK");
                    //$htmlstr=$err = "成功 ";
                    $htmlstr=$err="snmpset [CHANGE Channel] error!";
                  }
                }else{
                  $htmlstr=$err="snmpset [LOCK] error!";
                }
                if(empty($err)){
                  sleep(2);
                  unset($result);
                  exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.$ch", $result);
                  if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp)) {
                    if($tmp[2]==$status){
                      $htmlstr=$status_data[$status];
                      $sql1="update dtv_ne set ch".$ch."_status='".$status."',synctime=sysdate where companyno='$companyno' and dtv_id='".$dtv_id."' and type='".$data['type']."'";
                      //$htmlstr.="\n$sql1";
                      $sth1 = oci_parse($dbh,$sql1);
                      oci_execute($sth1);
                      $err="成功 ";
                    }else{
                      $htmlstr="設定失敗,請再試一次";
                      //$htmlstr.="\n/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.21035.41.2.7.1.4.$ch";
                      //$htmlstr.="\n".$tmp[2]."==$status";
                      $err="失敗";
                    }
                  }else{
                    $htmlstr=$err="confirm error!";
                  }
                }
              }
            }else{
              $htmlstr=$err="snmpget return error!";
            }
          }else{
            $htmlstr=$err="snmpget error!";
          }
        }
      }else{
        $htmlstr=$err="查無資料!";
      }
      $sql1="insert into action_log (companyno,ne_id,ifdescr,type,remark,updateuser,updatetime)
             values ('$companyno','".$dtv_id."','$ch','DTV_RF_".$maker."_Switch','CH".$ch."_STATUS: ".$status_data[$ostatus]." to ".$status_data[$status]." $err','".$_SESSION['USER']['USER_ID']."',sysdate)
      ";
      //$htmlstr.="\n$sql1";
      $sth1 = oci_parse($dbh,$sql1);
      oci_execute($sth1);
    }
    echo $htmlstr;
  }else if ($item == 'get_ch_Tekron'){
    CheckPriv('DTV_RF_Dev_Switch');
    $ch=$data['ch'];
    $dtv_id=$data['ne_id'];
    $new_status=array("1"=>"2","2"=>"1");
    $status_data=array("1"=>"A","2"=>"B");
    if(empty($ch) || empty($dtv_id)){
      $htmlstr="參數錯誤!";
    }else{
      $sql="select ip,snmp_ro from dtv_ne a where a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and a.type='RF' and a.dtv_id='".$dtv_id."'";
      $sth = oci_parse($dbh,$sql);
      oci_execute($sth);
      if($row = oci_fetch_assoc($sth)){
        $row = strfilter($row);
        $ip=$row["IP"];
        $community=$row["SNMP_RO"];
        if(empty($ip) || empty($community)){
          $htmlstr="資料錯誤!($ip,$community)";
        }else{
          unset($result);
          exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3), $result);
          logf("A:/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3));
          
          unset($result1);
          exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+4), $result1);
          logf("B:/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+4));
          if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp) && preg_match("/^([0-9\.]+) (.+)$/i", $result1[0], $tmp1)){
            if($tmp[2]=="1" && $tmp1[2]=="2"){
              $htmlstr="RSS-2T SW".$ch."已切至手動模式.請通知現場確認!";
            }else{
              unset($result);
              exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3), $result);
              logf("C:/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3));
              if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp)) {
                if(isset($new_status[$tmp[2]])){
                  $htmlstr="ok;".$new_status[$tmp[2]].";是否確定 ".$status_data[$tmp[2]]." to ".$status_data[$new_status[$tmp[2]]]." ?";
                }else{
                  $htmlstr="snmpget return error!";
                }
              }else{
                $htmlstr="snmpget error!";
              }
            }
          }else{
            $htmlstr="snmpget error!";
          }
        }
      }else{
        $htmlstr="查無資料!";
      }
    }
    echo $htmlstr;
  }else if ($item == 'set_ch_Tekron'){
    CheckPriv('DTV_RF_Dev_Switch');
    $ch=$data['ch'];
    $companyno=$data['companyno'];
    $dtv_id=$data['ne_id'];
    $status=$data['status'];
    $maker=$data['maker'];
    $new_status=array("1"=>"2","2"=>"1");
    $status_data=array("1"=>"A","2"=>"B");
    $err="";
    if(empty($status) || empty($ch) || empty($dtv_id) || empty($companyno)){
      $htmlstr=$err="參數錯誤!";
    }else{
      $sql="select ip,snmp_rw from dtv_ne a where a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and a.type='RF' and a.dtv_id='".$dtv_id."'";
      $sth = oci_parse($dbh,$sql);
      oci_execute($sth);
      if($row = oci_fetch_assoc($sth)){
        $row = strfilter($row);
        $ip=$row["IP"];
        $community=$row["SNMP_RW"];
        if(empty($ip) || empty($community)){
          $htmlstr=$err="資料錯誤!($ip,$community)";
        }else{
          unset($result);
          exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3), $result);
          logf("D:/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3));
          if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp)) {
            if(isset($new_status[$tmp[2]])){
              $ostatus=$tmp[2];
              if($ostatus==$status){
                $htmlstr=$status_data[$status];
              }else{
              	if ($status == "2"){
                	unset($result);
                	exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.2.1.2.1.".(($ch-1)*4+1)." i 2", $result);
                	logf("E:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.2.1.2.1.".(($ch-1)*4+1)." i 2");
              	}
                if((preg_match("/^([0-9\.]+) (.+)$/i", $result[0]) && $status == "2") || $status == "1" ){
                  unset($result);
                  exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.2.1.2.1.".(($ch-1)*4+2)." i ".$status, $result);
                  logf("F:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.2.1.2.1.".(($ch-1)*4+2)." i ".$status);
                  if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0])){
                    if($status=="1"){
                      unset($result);
                      exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.2.1.2.1.".(($ch-1)*4+1)." i 1", $result);
                      logf("G:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.2.1.2.1.".(($ch-1)*4+1)." i 1");
                      if(!preg_match("/^([0-9\.]+) (.+)$/i", $result[0])){
                        $htmlstr=$err="snmpset [UNLOCK] error!";
                      }
                    }
                  }else{
                    $htmlstr=$err="snmpset [CHANGE Channel] error!";
                  }
                }else{
                  $htmlstr=$err="snmpset [LOCK] error!";
                }
                if(empty($err)){
                  sleep(2);
                  unset($result);
                  exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c$community $ip .1.3.6.1.4.1.16691.1.3.1.3.1.2.".(($ch-1)*4+3), $result);
                  if(preg_match("/^([0-9\.]+) (.+)$/i", $result[0], $tmp)) {
                    if($tmp[2]==$status){
                      $htmlstr=$status_data[$status];
                      $sql1="update dtv_ne set ch".$ch."_status='".$status."',synctime=sysdate where companyno='$companyno' and dtv_id='".$dtv_id."' and type='".$data['type']."'";
                      //$htmlstr.="\n$sql1";
                      $sth1 = oci_parse($dbh,$sql1);
                      oci_execute($sth1);
                      $err="成功 ";
                    }else{
                      $htmlstr="設定失敗,請再試一次";
                      $err="失敗";
                    }
                  }else{
                    $htmlstr=$err="confirm error!";
                  }
                }
              }
            }else{
              $htmlstr=$err="snmpget return error!";
            }
          }else{
            $htmlstr=$err="snmpget error!";
          }
        }
      }else{
        $htmlstr=$err="查無資料!";
      }
      $sql1="insert into action_log (companyno,ne_id,ifdescr,type,remark,updateuser,updatetime)
             values ('$companyno','".$dtv_id."','$ch','DTV_RF_".$maker."_Switch','CH".$ch."_STATUS: ".$status_data[$ostatus]." to ".$status_data[$status]." $err','".$_SESSION['USER']['USER_ID']."',sysdate)
      ";
      //$htmlstr.="\n$sql1";
      $sth1 = oci_parse($dbh,$sql1);
      oci_execute($sth1);
    }
    echo $htmlstr;
  }else if ($item == 'get_ch_ATX'){
      CheckPriv('DTV_RF_Dev_Switch');
      $ch     = $data['ch'];
      $dtv_id = $data['ne_id'];
      if( empty($ch)||empty($dtv_id) )
      {
          $htmlstr="參數錯誤!";
      }else{
          $sql = "select ip,snmp_ro from dtv_ne a where a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and a.type='RF' and a.dtv_id='".$dtv_id."'";
          $sth = oci_parse($dbh,$sql);
          oci_execute($sth);
          if( $row=oci_fetch_assoc($sth) )
          {
              $row = strfilter($row);
              $ip        = $row["IP"];
              $community = $row["SNMP_RO"];
              if( empty($ip)||empty($community) )
              {
                  $htmlstr="資料錯誤!($ip,$community)";
              }else{
                  $result = array();
                  exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29", $result);
                  logf("C:/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29");
                  if( preg_match("/^([0-9\.]+) (.+)$/i", $result[0],$tmp) )
                  {
                      if( $tmp[2]=='1' )
                      {
                          $htmlstr="ok;2;是否確定 A to B ?";
                      }elseif( $tmp[2]=='2' ){
                          $htmlstr="ok;1;是否確定 B to A ?";
                      }else{
                          $htmlstr="snmpget return error!";
                      }
                  }else{  
                      $htmlstr="snmpget return error!";
                  }
              }
          }else{
              $htmlstr="查無資料!";
          }
      }
      echo $htmlstr;
  }else if ($item == 'set_ch_ATX'){
      CheckPriv('DTV_RF_Dev_Switch');
      $ch        = $data['ch'];
      $companyno = $data['companyno'];
      $dtv_id    = $data['ne_id'];
      $status    = $data['status'];
      $maker     = $data['maker'];
      $err       = "";
      if( empty($status) || empty($ch) || empty($dtv_id) || empty($companyno) )
      {
          $htmlstr=$err="參數錯誤!";
      }else{
          $sql = "select ip,snmp_rw from dtv_ne a where a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and a.type='RF' and a.dtv_id='".$dtv_id."'";
          $sth = oci_parse($dbh,$sql);
          oci_execute($sth);
          if( $row=oci_fetch_assoc($sth) )
          {
              $row       = strfilter($row);
              $ip        = $row["IP"];
              $community = $row["SNMP_RW"];
              if( empty($ip) || empty($community) )
              {
                  $htmlstr=$err="資料錯誤!($ip,$community)";
              }else{
                  if( $status=="2" )
                  {
                      # 設定為 B 路
                      $result = array();
                      exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29 i 2",$result);
                      logf("C:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29 i 2");
                  }elseif( $status=="1" ){
                      # 設定為 A 路
                      $result = array();
                      exec("/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29 i 1",$result);
                      logf("C:/usr/local/bin/snmpset -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29 i 1");
                  }else{
                      $htmlstr=$err="snmpset [CHANGE Channel] error!";
                  }
                  if( !preg_match("/^([0-9\.]+) (.+)$/i", $result[0]) )
                  {
                      $htmlstr=$err="snmpset [UNLOCK] error!";
                  }
              }
              # 更新資料庫
              if( empty($err) )
              {
                  sleep(2);
                  $result = array();
                  exec("/usr/local/bin/snmpget -Onq -r3 -t1 -v1 -c{$community} {$ip} .1.3.6.1.4.1.5591.1.11.4.2.1.1.1.1.2.29", $result);
                  if( preg_match("/^([0-9\.]+) (.+)$/i", $result[0],$tmp) )
                  {
                      if( $tmp[2]==$status )
                      {
                          $sql1 = "update dtv_ne set ch".$ch."_status='".$status."',synctime=sysdate where companyno='$companyno' and dtv_id='".$dtv_id."' and type='".$data['type']."'";
                          $sth1 = oci_parse($dbh,$sql1);
                          oci_execute($sth1);
                          $status_data = array("1"=>"A","2"=>"B");
                          $htmlstr     = $status_data[$status];
                          $err         = "成功 ";
                      }else{
                          $htmlstr="設定失敗,請再試一次";
                          $err="失敗";
                      }
                  }else{
                      $htmlstr=$err="confirm error!";
                  }
              }
          }else{
              $htmlstr=$err="查無資料!";
          }
          $sql1=
          "
              insert into action_log (companyno,ne_id,ifdescr,type,remark,updateuser,updatetime)
                              values ('$companyno','".$dtv_id."','$ch','DTV_RF_".$maker."_Switch','CH".$ch."_STATUS: ".$status_data[$ostatus]." to ".$status_data[$status]." $err','".$_SESSION['USER']['USER_ID']."',sysdate)
          ";
          $sth1 = oci_parse($dbh,$sql1);
          oci_execute($sth1);
      }
      echo $htmlstr;
  }elseif($item == 'query_by_id'){
    $sql = "SELECT a.companyno,a.dtv_id,a.ip,a.public_ip,a.remark,a.stopyn,a.type
            ,a.snmp_ro,a.snmp_rw,a.sptsip,a.udp_port,a.speed,a.channel_no,a.channel_name
            ,to_char(a.createtime,'YYYY/MM/DD HH24:MI:SS')createtime
            ,(select username from nms_user where user_id= createuser) createuser
            ,to_char(a.updatetime,'YYYY/MM/DD HH24:MI:SS')updatetime
            ,(select username from nms_user where user_id= updateuser) updateuser
            ,b.shortname so_name
            ,(select s_name FROM site_engine where companyno=a.companyno and s_id=substr(a.dtv_id,0,instr(a.dtv_id,'_')-1)) site_name
            ,(select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) maker
            ,(select model from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) model
            FROM dtv_ne a left join so b on a.companyno = b.companyno
            WHERE a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' and dtv_id='".$data['id']."'";
    $sth = oci_parse($dbh,$sql);
    oci_execute($sth);
    if($row = oci_fetch_assoc($sth)){
      $row = strfilter($row);
      echo json_encode($row);
    }
  }
  oci_close($dbh);
?>