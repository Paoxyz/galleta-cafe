<?php
require '../config/app.php';
require_role(['admin']);
if($_SERVER['REQUEST_METHOD']!=='POST'){
  go('admin/settings.php');
}
check_csrf();

$pdo=db();
$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$filename='galleta-backup-'.date('Ymd-His').'.sql';

log_act('database backup downloaded');
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');

echo "-- Galleta Cafe SQL Backup\n";
echo "-- Generated: ".date('Y-m-d H:i:s')."\n";
echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

foreach($tables as $t){
  $safeTable='`'.str_replace('`','``',$t).'`';
  $create=$pdo->query("SHOW CREATE TABLE $safeTable")->fetch(PDO::FETCH_NUM);
  echo "DROP TABLE IF EXISTS $safeTable;\n";
  echo $create[1].";\n\n";

  $rows=$pdo->query("SELECT * FROM $safeTable")->fetchAll(PDO::FETCH_ASSOC);
  if($rows){
    $cols=array_map(fn($c)=>'`'.str_replace('`','``',$c).'`', array_keys($rows[0]));
    $colList=implode(',', $cols);
    foreach($rows as $r){
      $vals=[];
      foreach($r as $v){
        $vals[]=$v===null ? 'NULL' : $pdo->quote((string)$v);
      }
      echo "INSERT INTO $safeTable ($colList) VALUES (".implode(',', $vals).");\n";
    }
    echo "\n";
  }
}

echo "SET FOREIGN_KEY_CHECKS=1;\n";
exit;
