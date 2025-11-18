<?php
  /*
    請使用UTF-8 without BOM編碼
  */
  include_once('smartyNoHead.inc.php');
  include_once('common.inc.php');
  include_once('auth.inc.php');

  $data = GetInput();

  if(!empty($data['type'])){
    CheckPriv('DTV_Read','DTV_'.$data['type'].'_Write','DTV_'.$data['type'].'_Dev_Switch');
  }else{
    echo 'Error: Syntax error!';
    exit;
  }

  $dbh = GetDBH('CNIS');
  $qrystr = "";
  if($data['act'] == 'query'){
    if(!empty($data['companyno']))
      $qrystr .= "and a.companyno = '".$data['companyno']."'";
    if(!empty($data['s_name']))
      $qrystr .= "and a.dtv_id like '".$data['s_name']."%'";
    if($data['stopyn'] != '')
      $qrystr .= "and a.stopyn = '".$data['stopyn']."'";
    if(!empty($data['maker']))
      $qrystr .= "and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,instr(a.dtv_id,'_',1)+1,4)) = '".$data['maker']."'";
    if(!empty($data['model']))
      $qrystr .="and (select model from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,instr(a.dtv_id,'_',1)+1,4) ) = '".$data['model']."'";

    $sql= "SELECT a.companyno,a.dtv_id,a.ip,a.public_ip,a.remark,a.stopyn,a.type
            ,a.snmp_ro,a.snmp_rw,a.sptsip,a.udp_port,a.speed,a.channel_no,a.channel_name
            ,to_char(a.createtime,'YYYY/MM/DD HH24:MI:SS')createtime
            ,(select username from nms_user where user_id= createuser) createuser
            ,to_char(a.updatetime,'YYYY/MM/DD HH24:MI:SS')updatetime
            ,(select username from nms_user where user_id= updateuser) updateuser
            ,case when a.ch1_status=1 then 'A'
                  when a.ch1_status=2 then 'B'
                  else null
             end ch1_status
            ,case when a.ch2_status=1 then 'A'
                  when a.ch2_status=2 then 'B'
                  else null
             end ch2_status
            ,case when a.ch1_mode=1 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='Tekron' then 'Local'
                  when a.ch1_mode=2 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='Tekron' then 'Remote'
                  when a.ch1_mode=1 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='DEV' then 'Local'
                  when a.ch1_mode=2 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='DEV' then 'Remote'
                  when a.ch1_mode=3 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='DEV' then 'Auto'
                  else null
             end ch1_mode
            ,case when a.ch2_mode=1 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='Tekron' then 'Local'
                  when a.ch2_mode=2 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='Tekron' then 'Remote'
                  when a.ch2_mode=1 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='DEV' then 'Local'
                  when a.ch2_mode=2 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='DEV' then 'Remote'
                  when a.ch2_mode=3 and (select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) ='DEV' then 'Auto'
                  else null
             end ch2_mode
            ,b.shortname so_name
            ,(select s_name FROM site_engine where companyno=a.companyno and s_id=substr(a.dtv_id,0,instr(a.dtv_id,'_')-1)) site_name
            ,(select maker from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) maker
            ,(select model from sys_object where stopyn='N' and ne_id=substr(a.dtv_id,-8,4)) model
            FROM dtv_ne a left join so b on a.companyno = b.companyno
            WHERE a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.type='".$data['type']."' $qrystr order by b.mso,b.companyno,a.stopyn,a.dtv_id";
    //echo "<br><br><br><br><br>$sql;";
    $sth = oci_parse($dbh, $sql);
    oci_execute($sth);
    $dtv_ne_list = array();
    while($row = oci_fetch_assoc($sth)){
      $row = strfilter($row);
      if($_SESSION["Priv"][("DTV_".$data['type']."_Write")] != 1){
        if($row["SNMP_RO"]!=""){
          $row["SNMP_RO"]=substr($row["SNMP_RO"],0,1)."**********".substr($row["SNMP_RO"],-1,1);
        }
        if($row["SNMP_RW"]!=""){
          $row["SNMP_RW"]=substr($row["SNMP_RW"],0,1)."**********".substr($row["SNMP_RW"],-1,1);
        }
      }
      array_push($dtv_ne_list,$row);
    }
  }
  $sql = "SELECT * FROM so a where companyno in (" . $_SESSION['PrivSO']['String'] . ") order by a.mso,a.companyno asc";
  $sth = oci_parse($dbh, $sql);
  oci_execute($sth);
  $so_list = array();
  while($row = oci_fetch_assoc($sth)){
    $row = strfilter($row);
    $so_list[$row["COMPANYNO"]]=$row["SHORTNAME"];
  };

  $sql = "SELECT maker FROM sys_object WHERE stopyn='N' AND ne_id like 'V%' group by maker";
  $sth = oci_parse($dbh, $sql);
  oci_execute($sth);
  $makerAry = array();
  while($row = oci_fetch_assoc($sth)){
    $row = strfilter($row);
    $makerAry[$row["MAKER"]]=$row["MAKER"];
  };
  oci_close($dbh);

  $tpl = new SmartyTemplate();
  $tpl->assign("companyno",$data['companyno']);
  $tpl->assign("stopyn",$data['stopyn']);
  $tpl->assign("s_name",$data['s_name']);
  $tpl->assign("maker",$data['maker']);
  $tpl->assign("model",$data['model']);
  $tpl->assign("type",$data['type']);
  $tpl->assign("so_list",$so_list);
  $tpl->assign("makerAry",$makerAry);
  $tpl->assign("dtv_ne_list",$dtv_ne_list);
  include_once('wwwdisplay.php');$tpl->wwwdisplay("dtv_query.tpl.htm");
?>
