<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
requirePermission('participants.manage');

$pdo = databaseConnection();
$action = (string) ($_GET['action'] ?? 'upload');
$batchId = filter_input(INPUT_GET,'batch_id',FILTER_VALIDATE_INT) ?: null;
$error = flash('error');
$success = flash('success');

function detectCsvDelimiter(string $header): string
{
    $counts = [','=>substr_count($header,','),';'=>substr_count($header,';'),"\t"=>substr_count($header,"\t")];
    arsort($counts);
    return (string) array_key_first($counts);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $postAction = (string) ($_POST['action'] ?? '');
    try {
        if ($postAction === 'upload') {
            $activityId = filter_input(INPUT_POST,'activity_id',FILTER_VALIDATE_INT);
            $moduleType = (string) ($_POST['module_type'] ?? 'participants');
            if (!$activityId) throw new InvalidArgumentException('Kegiatan wajib dipilih.');
            if (!in_array($moduleType,['participants','vouchers'],true)) throw new InvalidArgumentException('Jenis import tidak valid.');
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) throw new InvalidArgumentException('File CSV wajib dipilih.');
            $name = (string) $_FILES['file']['name'];
            $ext = strtolower(pathinfo($name,PATHINFO_EXTENSION));
            if ($ext !== 'csv') throw new InvalidArgumentException('Fase awal mendukung format CSV. File XLSX belum didukung.');
            if ((int) $_FILES['file']['size'] > 2*1024*1024) throw new InvalidArgumentException('Ukuran file maksimal 2 MB.');

            $uploadDir = ROOT_PATH.'/uploads';
            if (!is_dir($uploadDir)) mkdir($uploadDir,0700,true);
            $safeName = bin2hex(random_bytes(8)).'.csv';
            $uploadPath = $uploadDir.'/'.$safeName;
            if (!move_uploaded_file($_FILES['file']['tmp_name'],$uploadPath)) throw new RuntimeException('File tidak dapat disimpan.');

            $handle=fopen($uploadPath,'rb');
            if (!$handle) throw new RuntimeException('File tidak dapat dibaca.');
            $first=fgets($handle); rewind($handle);
            $delimiter=detectCsvDelimiter((string)$first);
            $headers=fgetcsv($handle,0,$delimiter,'"','\\');
            if (!$headers) throw new InvalidArgumentException('Header CSV tidak ditemukan.');
            $headers=array_map(fn($h)=>trim((string)$h),$headers);

            $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO import_batches(source_filename,module_type,uploaded_by,status,total_rows) VALUES(?,?,?,?,0)');
            $stmt->execute([$name,$moduleType,currentUser()['id']??null,'Draft']);
            $batchId=(int)$pdo->lastInsertId();
            $_SESSION['import_activity'][$batchId]=$activityId;

            $total=0;
            while (($row=fgetcsv($handle,0,$delimiter,'"','\\'))!==false) {
                if (count($row)===1 && trim((string)$row[0])==='') continue;
                $total++;
                $raw=array_combine(range(0,count($headers)-1),array_pad($row,count($headers),''));
                $json=json_encode(array_values($raw),JSON_UNESCAPED_UNICODE);
                $pdo->prepare('INSERT INTO import_staging_rows(batch_id,`row_number`,raw_data_json,validation_status) VALUES(?,?,?,?)')
                    ->execute([$batchId,$total+1,$json,'Pending']);
            }
            fclose($handle);
            @unlink($uploadPath);
            $pdo->prepare('UPDATE import_batches SET status="Staging",total_rows=? WHERE id=?')->execute([$total,$batchId]);
            $pdo->commit();
            $_SESSION['import_headers'][$batchId]=$headers;
            flash('success','File berhasil di-staging. Pilih pemetaan kolom sebelum commit.');
            redirect(baseUrl('modules/participants/import.php?action=map&batch_id='.$batchId));
        }

        if ($postAction === 'save_mapping') {
            $batchId=filter_input(INPUT_POST,'batch_id',FILTER_VALIDATE_INT);
            $name=trim((string) ($_POST['template_name'] ?? ''));
            $mapping=$_POST['mapping']??[];
            if (!$batchId || !is_array($mapping)) throw new InvalidArgumentException('Batch pemetaan tidak valid.');
            $stmt=$pdo->prepare('SELECT module_type FROM import_batches WHERE id=?');$stmt->execute([$batchId]);$batch=$stmt->fetch();
            if (!$batch) throw new InvalidArgumentException('Batch tidak ditemukan.');
            if ($name !== '') {
                $pdo->prepare('INSERT INTO import_mapping_templates(name,module_type,mapping_json,created_by)
                    VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE mapping_json=VALUES(mapping_json),created_by=VALUES(created_by)')
                    ->execute([$name,$batch['module_type'],json_encode($mapping,JSON_UNESCAPED_UNICODE),currentUser()['id']??null]);
            }
        }

        if ($postAction === 'preview') {
            $batchId=filter_input(INPUT_POST,'batch_id',FILTER_VALIDATE_INT);
            $activityId=filter_input(INPUT_POST,'activity_id',FILTER_VALIDATE_INT);
            $mapping=$_POST['mapping']??[];
            $fillMerged=!empty($_POST['fill_merged']);
            $templateName=trim((string) ($_POST['template_name'] ?? ''));
            if (!$batchId || !$activityId || !is_array($mapping)) throw new InvalidArgumentException('Batch, kegiatan, atau pemetaan tidak valid.');
            $stmt=$pdo->prepare('SELECT module_type,total_rows FROM import_batches WHERE id=?');$stmt->execute([$batchId]);$batch=$stmt->fetch();
            if (!$batch) throw new InvalidArgumentException('Batch tidak ditemukan.');
            $pdo->beginTransaction();
            if ($templateName !== '') {
                $pdo->prepare('INSERT INTO import_mapping_templates(name,module_type,mapping_json,created_by)
                    VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE mapping_json=VALUES(mapping_json),created_by=VALUES(created_by)')
                    ->execute([$templateName,$batch['module_type'],json_encode($mapping,JSON_UNESCAPED_UNICODE),currentUser()['id']??null]);
            }
            $pdo->prepare('DELETE FROM import_row_errors WHERE batch_id=?')->execute([$batchId]);
            $rows=$pdo->prepare('SELECT * FROM import_staging_rows WHERE batch_id=? ORDER BY `row_number`');
            $rows->execute([$batchId]);$staging=$rows->fetchAll();
            $valid=0;$errors=0;$previous=[];
            foreach ($staging as $row) {
                $raw=json_decode((string)$row['raw_data_json'],true);
                if (!is_array($raw)) $raw=[];
                $mapped=[];$message=[];$status='Valid';
                foreach ($mapping as $field=>$index) {
                    $index=(int)$index;
                    $value=$index>=0&&isset($raw[$index])?trim((string)$raw[$index]):'';
                    if ($fillMerged && $value==='' && isset($previous[$field]) && $previous[$field]!=='' ) $value=$previous[$field];
                    $mapped[$field]=$value;
                }
                if ($batch['module_type']==='participants') {
                    if (($mapped['full_name']??'')==='') {$status='Error';$message[]='Nama peserta wajib diisi.';}
                    if (($mapped['nik']??'')!==''&&!preg_match('/^[0-9]{1,20}$/',$mapped['nik'])) {$status='Error';$message[]='NIK harus berupa teks angka.';}
                    if (($mapped['email']??'')!==''&&!filter_var($mapped['email'],FILTER_VALIDATE_EMAIL)) {$status='Error';$message[]='Email tidak valid.';}
                    $nik=$mapped['nik']??'';
                    if ($nik!=='') {
                        $check=$pdo->prepare('SELECT id FROM participants WHERE activity_id=? AND nik=?');
                        $check->execute([$activityId,$nik]);
                        if ($check->fetch()) {$status='Error';$message[]='NIK sudah ada pada kegiatan ini.';}
                    } else {
                        $name=$mapped['full_name']??'';$phone=$mapped['phone']??'';
                        $check=$pdo->prepare('SELECT id FROM participants WHERE activity_id=? AND full_name=? AND phone=?');
                        $check->execute([$activityId,$name,$phone]);
                        if ($check->fetch()) {$status='Warning';$message[]='Duplikasi ambigu berdasarkan nama dan telepon.';}
                    }
                } else {
                    if (($mapped['voucher_code']??'')==='') {$status='Error';$message[]='Kode voucher wajib diisi.';}
                    elseif (strlen($mapped['voucher_code'])>100) {$status='Error';$message[]='Kode voucher terlalu panjang.';}
                    else {
                        $check=$pdo->prepare('SELECT id FROM vouchers WHERE voucher_code=?');
                        $check->execute([$mapped['voucher_code']]);
                        if ($check->fetch()) {$status='Error';$message[]='Kode voucher sudah digunakan secara global.';}
                    }
                }
                if ($status==='Valid'||$status==='Warning') $valid++; else $errors++;
                $pdo->prepare('UPDATE import_staging_rows SET mapped_data_json=?,validation_status=?,validation_message=? WHERE id=?')
                    ->execute([json_encode($mapped,JSON_UNESCAPED_UNICODE),$status,implode(' ',$message)?:null,$row['id']]);
                if ($status==='Error'||$status==='Warning') {
                    $pdo->prepare('INSERT INTO import_row_errors(batch_id,`row_number`,field_name,error_message,raw_data_json) VALUES(?,?,?,?,?)')
                        ->execute([$batchId,$row['row_number'],$status=== 'Warning'?'duplicate':'data',implode(' ',$message),$row['raw_data_json']]);
                }
                $previous=$mapped;
            }
            $pdo->prepare('UPDATE import_batches SET status="Preview",valid_rows=?,error_rows=? WHERE id=?')->execute([$valid,$errors,$batchId]);
            $_SESSION['import_activity'][$batchId]=$activityId;
            $pdo->commit();
            flash('success','Preview validasi selesai.');
            redirect(baseUrl('modules/participants/import.php?action=preview&batch_id='.$batchId));
        }

        if ($postAction === 'commit') {
            $batchId=filter_input(INPUT_POST,'batch_id',FILTER_VALIDATE_INT);
            $partial=!empty($_POST['partial']);
            $confirmAmbiguous=!empty($_POST['confirm_ambiguous']);
            if (!$batchId) throw new InvalidArgumentException('Batch tidak valid.');
            $stmt=$pdo->prepare('SELECT * FROM import_batches WHERE id=?');$stmt->execute([$batchId]);$batch=$stmt->fetch();
            if (!$batch) throw new InvalidArgumentException('Batch tidak ditemukan.');
            if (!isset($_SESSION['import_activity'][$batchId])) throw new InvalidArgumentException('Kegiatan import tidak tersedia.');
            $activityId=(int)$_SESSION['import_activity'][$batchId];
            $rows=$pdo->prepare('SELECT * FROM import_staging_rows WHERE batch_id=? ORDER BY `row_number`');
            $rows->execute([$batchId]);$staging=$rows->fetchAll();
            $hasError=false;$hasWarning=false;
            foreach($staging as $row) {
                if($row['validation_status']==='Error') $hasError=true;
                if($row['validation_status']==='Warning') $hasWarning=true;
            }
            if ($hasError&&!$partial) throw new InvalidArgumentException('Ada error kritis. Perbaiki mapping/data atau pilih import parsial.');
            if ($hasWarning&&!$confirmAmbiguous) throw new InvalidArgumentException('Ada duplikasi ambigu. Pilih konfirmasi duplikasi untuk melanjutkan.');
            $pdo->beginTransaction();
            foreach ($staging as $row) {
                if ($row['validation_status']==='Error'&&!$partial) continue;
                $mapped=json_decode((string)$row['mapped_data_json'],true);
                if (!is_array($mapped)) continue;
                if ($batch['module_type']==='participants') {
                    if ($row['validation_status']==='Error') continue;
                    $stmt=$pdo->prepare('INSERT INTO participants(activity_id,full_name,nik,phone,email,organization_name_snapshot,address,status,imported_batch_id)
                        VALUES(?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$activityId,$mapped['full_name']??'',($mapped['nik']??'')?:null,($mapped['phone']??'')?:null,
                        ($mapped['email']??'')?:null,($mapped['organization']??'')?:null,($mapped['address']??'')?:null,'Terdaftar',$batchId]);
                } else {
                    $participantId=null;
                    $name=trim((string)($mapped['full_name']??''));
                    $nik=trim((string)($mapped['nik']??''));
                    if ($name!==''||$nik!=='') {
                        if ($nik!=='') {
                            $q=$pdo->prepare('SELECT id FROM participants WHERE activity_id=? AND nik=?');$q->execute([$activityId,$nik]);$existing=$q->fetch();
                        } else {
                            $q=$pdo->prepare('SELECT id FROM participants WHERE activity_id=? AND full_name=? LIMIT 1');$q->execute([$activityId,$name]);$existing=$q->fetch();
                        }
                        if (!$existing&&$name!=='') {
                            $q=$pdo->prepare('INSERT INTO participants(activity_id,full_name,nik,phone,email,organization_name_snapshot,address,status,imported_batch_id) VALUES(?,?,?,?,?,?,?,?,?)');
                            $q->execute([$activityId,$name,$nik?:null,($mapped['phone']??'')?:null,($mapped['email']??'')?:null,($mapped['organization']??'')?:null,($mapped['address']??'')?:null,'Terdaftar',$batchId]);
                            $participantId=(int)$pdo->lastInsertId();
                        } elseif ($existing) $participantId=(int)$existing['id'];
                    }
                    $pdo->prepare('INSERT IGNORE INTO vouchers(activity_id,voucher_code,class_code,participant_id,status,imported_batch_id)
                        VALUES(?,?,?,?,?,?)')->execute([$activityId,$mapped['voucher_code'],$mapped['class_code']??null,$participantId,$participantId?'Terpakai':'Tersedia',$batchId]);
                }
            }
            $pdo->prepare('UPDATE import_batches SET status="Committed",committed_at=NOW() WHERE id=?')->execute([$batchId]);
            auditLog($pdo,currentUser()['id']??null,'commit_import','import_batch',(string)$batchId,[],['module_type'=>$batch['module_type'],'partial'=>$partial?'yes':'no']);
            $pdo->commit();
            flash('success','Import dikonfirmasi dan disimpan.');
            redirect(baseUrl('modules/participants/index.php'));
        }
    } catch (InvalidArgumentException $e) {
        if (isset($pdo)&&$pdo->inTransaction()) $pdo->rollBack();$error=$e->getMessage();
    } catch (Throwable $e) {
        if (isset($pdo)&&$pdo->inTransaction()) $pdo->rollBack();logServerError($e);$error='Terjadi kesalahan. Silakan coba lagi.';
    }
}

$batch=null;$headers=[];$previewRows=[];$batchErrors=[];
if ($batchId) {
    $stmt=$pdo->prepare('SELECT * FROM import_batches WHERE id=?');$stmt->execute([$batchId]);$batch=$stmt->fetch();
    if (!$batch) {http_response_code(404);exit;}
    $headers=$_SESSION['import_headers'][$batchId]??[];
    if (!$headers) {
        $q=$pdo->prepare('SELECT raw_data_json FROM import_staging_rows WHERE batch_id=? ORDER BY `row_number` LIMIT 1');
        $q->execute([$batchId]);$first=$q->fetchColumn();
        if ($first) $headers=[];
    }
    $q=$pdo->prepare('SELECT * FROM import_staging_rows WHERE batch_id=? ORDER BY `row_number` LIMIT 50');
    $q->execute([$batchId]);$previewRows=$q->fetchAll();
    $q=$pdo->prepare('SELECT * FROM import_row_errors WHERE batch_id=? ORDER BY `row_number`,`id`');
    $q->execute([$batchId]);$batchErrors=$q->fetchAll();
}
$activities=$pdo->query("SELECT id,activity_code,activity_name FROM activities WHERE status<>'Dibatalkan' ORDER BY start_date DESC")->fetchAll();
$pageTitle='Import Peserta / Voucher';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?><?php if($success):?><div class="alert alert-success"><?=e($success)?></div><?php endif;?>

<?php if($action==='upload'):?>
<div class="card"><h2>Import Peserta / Voucher</h2><p>Mendukung CSV UTF-8. XLSX memerlukan PhpSpreadsheet yang belum disetujui untuk dependensi.</p>
<a class="button" href="template.php">Unduh Template CSV</a>
<form method="post" enctype="multipart/form-data"><?=csrfField()?><input type="hidden" name="action" value="upload">
<label>Kegiatan</label><select name="activity_id" required><?php foreach($activities as$a):?><option value="<?=$a['id']?>"><?=e($a['activity_name'])?></option><?php endforeach;?></select>
<label>Jenis Import</label><select name="module_type"><option value="participants">Peserta</option><option value="vouchers">Voucher</option></select>
<label>File CSV (maks. 2 MB)</label><input type="file" name="file" accept=".csv,text/csv" required><button type="submit">Upload & Staging</button></form></div>

<?php elseif($action==='map'&&$batch):?>
<div class="card"><h2>Mapping Kolom - <?=e($batch['source_filename'])?></h2><p>Gunakan pilihan kolom eksplisit. Baris merged tidak diisi otomatis kecuali opsi "Isi ulang nilai atas" dipilih.</p>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="preview"><input type="hidden" name="batch_id" value="<?=$batch['id']?>">
<label>Kegiatan Tujuan</label><select name="activity_id" required><?php foreach($activities as$a):?><option value="<?=$a['id']?>"<?=(int)($_SESSION['import_activity'][$batch['id']]??0)===(int)$a['id']?' selected':''?>><?=e($a['activity_name'])?></option><?php endforeach;?></select>
<label>Simpan Template (opsional)</label><input name="template_name" maxlength="150" placeholder="Kosongkan bila tidak disimpan">
<?php $fields=$batch['module_type']==='participants'
?['full_name'=>'Nama Peserta','nik'=>'NIK','phone'=>'Telepon','email'=>'Email','organization'=>'Organisasi','address'=>'Alamat']
:['voucher_code'=>'Kode Voucher','class_code'=>'Kode Kelas','full_name'=>'Nama Peserta','nik'=>'NIK','phone'=>'Telepon','email'=>'Email','organization'=>'Organisasi','address'=>'Alamat'];
foreach($fields as$field=>$label):?><label><?=e($label)?></label><select name="mapping[<?=e($field)?>]"><option value="-1">Tidak dipetakan</option><?php foreach($headers as$i=>$h):?><option value="<?=$i?>"><?=e($h)?></option><?php endforeach;?></select><?php endforeach;?>
<label><input type="checkbox" name="fill_merged" value="1" style="width:auto;margin:0 6px 0 0">Isi sel kosong dari nilai baris atas (hanya setelah admin mengonfirmasi aturan ini)</label>
<button type="submit">Lakukan Preview</button></form></div>

<?php elseif($action==='preview'&&$batch):?>
<div class="card"><h2>Preview Validasi</h2><p>Total: <?=e($batch['total_rows'])?> | Valid: <?=e($batch['valid_rows'])?> | Error/Warning: <?=e($batch['error_rows'])?></p>
<table><thead><tr><th>Baris</th><th>Status</th><th>Pesan</th><th>Data Terpetakan</th></tr></thead><tbody>
<?php foreach($previewRows as$r):?><tr><td><?=$r['row_number']?></td><td><?=e($r['validation_status'])?></td><td><?=e($r['validation_message']?:'-')?></td><td><code><?=e($r['mapped_data_json']?:'-')?></code></td></tr><?php endforeach;?>
</tbody></table>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="commit"><input type="hidden" name="batch_id" value="<?=$batch['id']?>">
<label><input type="checkbox" name="partial" value="1" style="width:auto;margin:0 6px 0 0">Import parsial, simpan baris valid dan lewati error (opsional)</label>
<label><input type="checkbox" name="confirm_ambiguous" value="1" style="width:auto;margin:0 6px 0 0">Konfirmasi duplikasi ambigu berdasarkan nama/telepon</label>
<button type="submit">Konfirmasi & Commit</button></form>
<h3>Detail Error</h3><ul><?php foreach($batchErrors as$x):?><li>Baris <?=$x['row_number']?>: <?=e($x['error_message'])?></li><?php endforeach;?><?php if(!$batchErrors):?><li>Tidak ada error.</li><?php endif;?></ul></div>
<?php endif;?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
