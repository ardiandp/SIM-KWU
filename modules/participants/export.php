<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
requirePermission('participants.manage');

$pdo=databaseConnection();
$type=(string)($_GET['type']??'participants');
header('Content-Type: text/csv; charset=UTF-8');
$filename=$type==='vouchers'?'voucher.csv':'peserta.csv';
header('Content-Disposition: attachment; filename="'.$filename.'"');
echo "\xEF\xBB\xBF";
$out=fopen('php://output','w');

if($type==='vouchers') {
    fputcsv($out,['Kode Voucher','Kode Kelas','Nama Peserta','Kegiatan','Status'],',','"','\\');
    $rows=$pdo->query('SELECT v.voucher_code,v.class_code,p.full_name,a.activity_name,v.status
      FROM vouchers v JOIN activities a ON a.id=v.activity_id
      LEFT JOIN participants p ON p.id=v.participant_id ORDER BY v.voucher_code');
    foreach($rows as$r) fputcsv($out,[$r['voucher_code'],$r['class_code'],$r['full_name'],$r['activity_name'],$r['status']],',','"','\\');
} else {
    fputcsv($out,['Nama Peserta','NIK','Telepon','Email','Organisasi','Alamat','Kegiatan','Status'],',','"','\\');
    $rows=$pdo->query('SELECT p.full_name,p.nik,p.phone,p.email,
      COALESCE(o.name,p.organization_name_snapshot) AS organization,p.address,a.activity_name,p.status
      FROM participants p JOIN activities a ON a.id=p.activity_id
      LEFT JOIN organizations o ON o.id=p.organization_id ORDER BY p.full_name');
    foreach($rows as$r) fputcsv($out,[$r['full_name'],$r['nik'],$r['phone'],$r['email'],$r['organization'],$r['address'],$r['activity_name'],$r['status']],',','"','\\');
}
fclose($out);
