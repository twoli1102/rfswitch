<?
  /*
    請使用UTF-8 without BOM編碼
  */
  include_once('smarty.inc.php');
  include_once('common.inc.php');
  include_once('auth.inc.php');

  $data = GetInput();

  if(!empty($data['type'])){
    CheckPriv('DTV_'.$data['type'].'_Write');
  }else{
    echo 'Error: Syntax error!';
    exit;
  }

  $tpl = new SmartyTemplate();
  $dbh = GetDBH('CNIS');

  if($data['act'] == 'update'){
    $sql = "UPDATE dtv_ne SET public_ip='{$data['public_ip']}',ip='".$data['ip']."',remark='".$data['remark']."',stopyn='".$data['stopyn']."',updateuser='".$_SESSION['USER']['USER_ID']."',updatetime=sysdate
            ,snmp_ro='".$data['snmp_ro']."',snmp_rw='".$data['snmp_rw']."',sptsip='".$data['sptsip']."',udp_port='".$data['udp_port']."',speed='".$data['speed']."',channel_no='".$data['channel_no']."',channel_name='".$data['channel_name']."'
            WHERE dtv_id='".$data['dtv_id']."' and companyno='".$data['companyno']."' and type='".$data["type"]."'";
    $sth = oci_parse($dbh, $sql);
    if(oci_execute($sth)){
      $tpl->assign('update','OK');
    }else{
      $tpl->assign('update','Error');
    }
  }else{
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
            WHERE a.companyno in (" . $_SESSION['PrivSO']['String'] . ") and a.companyno='".$data['companyno']."' and a.type='".$data['type']."' and dtv_id='".$data['dtv_id']."'";
    $sth = oci_parse($dbh, $sql);
    oci_execute($sth);
    $dtv_ne_data = array();
    while($rowdata = oci_fetch_assoc($sth)){
      $rowdata = strfilter($rowdata);
      array_push($dtv_ne_data,$rowdata);
    }
  }
  oci_close($dbh);

  $tpl->assign("dtv_id",$data['dtv_id']);
  $tpl->assign("companyno",$data['companyno']);
  $tpl->assign("type",$data['type']);
  $tpl->assign("dtv_ne_data",$dtv_ne_data);
  $tpl->nomenudisplay("dtv_update.tpl.htm");
?>

