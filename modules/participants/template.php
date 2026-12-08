<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
requirePermission('participants.manage');

$filename='template_peserta_voucher.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
echo "\xEF\xBB\xBF";
$out=fopen('php://output','w');
fputcsv($out,['Nama Peserta','NIK','Telepon','Email','Organisasi','Alamat','Kode Voucher','Kode Kelas'],',','"','\\');
fputcsv($out,['Peserta Contoh','0000000000001001','081000000001','peserta@example.test','Organisasi Contoh','Alamat sintetis','VOUCHER-CONTOH-001','KELAS-001'],',','"','\\');
fclose($out);
