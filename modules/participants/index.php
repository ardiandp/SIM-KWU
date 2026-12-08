<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
requirePermission('participants.manage');

$pdo = databaseConnection();
$action = (string) ($_GET['action'] ?? 'list');
$recordId = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: null;
$activityFilter = filter_input(INPUT_GET,'activity_id',FILTER_VALIDATE_INT) ?: null;
$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$orgFilter = filter_input(INPUT_GET,'organization_id',FILTER_VALIDATE_INT) ?: null;
$voucherQ = trim((string) ($_GET['voucher'] ?? ''));
$error = flash('error');
$success = flash('success');
$participantStatuses = ['Terdaftar','Mengikuti','Selesai','Dibatalkan'];
$voucherStatuses = ['Tersedia','Terpakai','Dibatalkan'];

$activities = $pdo->query(
    "SELECT id,activity_code,activity_name FROM activities WHERE status<>'Dibatalkan' ORDER BY start_date DESC,activity_code"
)->fetchAll();
$organizations = $pdo->query('SELECT id,name FROM organizations WHERE is_active=1 ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $postAction = (string) ($_POST['action'] ?? '');
    try {
        $pdo->beginTransaction();
        if ($postAction === 'participant_save') {
            $id = filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);
            $activityId = filter_input(INPUT_POST,'activity_id',FILTER_VALIDATE_INT);
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $nik = trim((string) ($_POST['nik'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $organizationId = filter_input(INPUT_POST,'organization_id',FILTER_VALIDATE_INT) ?: null;
            $organizationSnapshot = trim((string) ($_POST['organization_name_snapshot'] ?? '')) ?: null;
            $address = trim((string) ($_POST['address'] ?? '')) ?: null;
            $status = (string) ($_POST['status'] ?? 'Terdaftar');
            $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
            if (!$activityId || $fullName === '') throw new InvalidArgumentException('Kegiatan dan nama peserta wajib diisi.');
            if ($email !== '' && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Email peserta tidak valid.');
            if ($nik !== '' && !preg_match('/^[0-9]{1,20}$/',$nik)) throw new InvalidArgumentException('NIK harus berupa teks angka maksimal 20 digit.');
            if (!in_array($status,$participantStatuses,true)) throw new InvalidArgumentException('Status peserta tidak valid.');
            if ($nik !== '') {
                $stmt = $pdo->prepare('SELECT id,full_name FROM participants WHERE activity_id=? AND nik=? AND id<>?');
                $stmt->execute([$activityId,$nik,(int) ($id ?: 0)]);
                if ($duplicate = $stmt->fetch()) throw new InvalidArgumentException('NIK sudah digunakan peserta: '.$duplicate['full_name']);
            } else {
                $stmt = $pdo->prepare('SELECT id,full_name FROM participants WHERE activity_id=? AND full_name=? AND phone=? AND id<>?');
                $stmt->execute([$activityId,$fullName,$phone,(int) ($id ?: 0)]);
                if ($duplicate = $stmt->fetch()) throw new InvalidArgumentException('Duplikasi peserta berdasarkan nama dan telepon perlu ditinjau. Gunakan NIK bila tersedia.');
            }
            $data = [
                'activity_id'=>$activityId,'full_name'=>$fullName,'nik'=>$nik ?: null,'phone'=>$phone ?: null,
                'email'=>$email ?: null,'organization_id'=>$organizationId,
                'organization_name_snapshot'=>$organizationSnapshot,'address'=>$address,'status'=>$status,'notes'=>$notes,
            ];
            if ($id) {
                $stmt = $pdo->prepare('SELECT * FROM participants WHERE id=?');
                $stmt->execute([$id]);$old=$stmt->fetch();
                if (!$old) throw new InvalidArgumentException('Peserta tidak ditemukan.');
                $sets=implode(', ',array_map(fn($c)=>$c.'=?',array_keys($data)));
                $pdo->prepare('UPDATE participants SET '.$sets.' WHERE id=?')->execute([...array_values($data),$id]);
                auditLog($pdo,currentUser()['id']??null,'update','participant',(string)$id,$old,$data);
            } else {
                $columns=array_keys($data);
                $pdo->prepare('INSERT INTO participants ('.implode(',',$columns).') VALUES ('.
                    implode(',',array_fill(0,count($columns),'?')).')')->execute(array_values($data));
                $id=(int)$pdo->lastInsertId();
                auditLog($pdo,currentUser()['id']??null,'create','participant',(string)$id,[],$data);
            }
            $pdo->commit();
            flash('success','Peserta berhasil disimpan.');
            redirect(baseUrl('modules/participants/index.php?action=view&id='.$id));
        }
        if ($postAction === 'voucher_generate') {
            $activityId = filter_input(INPUT_POST,'activity_id',FILTER_VALIDATE_INT);
            $count = filter_input(INPUT_POST,'count',FILTER_VALIDATE_INT);
            $classCode = trim((string) ($_POST['class_code'] ?? '')) ?: null;
            if (!$activityId || !$count || $count < 1 || $count > 500) throw new InvalidArgumentException('Kegiatan dan jumlah voucher (1-500) wajib valid.');
            $stmt=$pdo->prepare('SELECT activity_code FROM activities WHERE id=?');$stmt->execute([$activityId]);$activity=$stmt->fetch();
            if (!$activity) throw new InvalidArgumentException('Kegiatan tidak ditemukan.');
            for ($i=0;$i<$count;$i++) {
                do {
                    $code=strtoupper($activity['activity_code']).'-'.str_pad((string) random_int(0,99999999),8,'0',STR_PAD_LEFT);
                    $check=$pdo->prepare('SELECT id FROM vouchers WHERE voucher_code=?');
                    $check->execute([$code]);
                } while ($check->fetch());
                $pdo->prepare('INSERT INTO vouchers(activity_id,voucher_code,class_code,status) VALUES(?,?,?,?)')
                    ->execute([$activityId,$code,$classCode,'Tersedia']);
            }
            $pdo->commit();
            auditLog($pdo,currentUser()['id']??null,'generate_vouchers','activity',(string)$activityId,[],['count'=>$count]);
            flash('success',$count.' voucher berhasil digenerate.');
            redirect(baseUrl('modules/participants/index.php?voucher='));
        }
        if ($postAction === 'voucher_assign') {
            $voucherId=filter_input(INPUT_POST,'voucher_id',FILTER_VALIDATE_INT);
            $participantId=filter_input(INPUT_POST,'participant_id',FILTER_VALIDATE_INT) ?: null;
            if (!$voucherId) throw new InvalidArgumentException('Voucher tidak valid.');
            $stmt=$pdo->prepare('SELECT * FROM vouchers WHERE id=?');$stmt->execute([$voucherId]);$old=$stmt->fetch();
            if (!$old) throw new InvalidArgumentException('Voucher tidak ditemukan.');
            if ($participantId) {
                $stmt=$pdo->prepare('SELECT id,activity_id FROM participants WHERE id=?');$stmt->execute([$participantId]);$participant=$stmt->fetch();
                if (!$participant || (int)$participant['activity_id'] !== (int)$old['activity_id']) throw new InvalidArgumentException('Peserta harus berada pada kegiatan voucher yang sama.');
            }
            $status=$participantId?'Terpakai':'Tersedia';
            $pdo->prepare('UPDATE vouchers SET participant_id=?,status=? WHERE id=?')->execute([$participantId,$status,$voucherId]);
            auditLog($pdo,currentUser()['id']??null,'assign_voucher','voucher',(string)$voucherId,$old,['participant_id'=>$participantId,'status'=>$status]);
            $pdo->commit();
            flash('success','Voucher berhasil diperbarui.');
            redirect(baseUrl('modules/participants/index.php?voucher='));
        }
        if ($postAction === 'voucher_cancel') {
            $voucherId=filter_input(INPUT_POST,'voucher_id',FILTER_VALIDATE_INT);
            if (!$voucherId) throw new InvalidArgumentException('Voucher tidak valid.');
            $stmt=$pdo->prepare('SELECT * FROM vouchers WHERE id=?');$stmt->execute([$voucherId]);$old=$stmt->fetch();
            if (!$old) throw new InvalidArgumentException('Voucher tidak ditemukan.');
            $pdo->prepare('UPDATE vouchers SET status="Dibatalkan",participant_id=NULL WHERE id=?')->execute([$voucherId]);
            auditLog($pdo,currentUser()['id']??null,'cancel_voucher','voucher',(string)$voucherId,$old,['status'=>'Dibatalkan','participant_id'=>null]);
            $pdo->commit();
            flash('success','Voucher dibatalkan.');
            redirect(baseUrl('modules/participants/index.php?voucher='));
        }
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();$error=$e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();logServerError($e);$error='Duplikasi atau relasi data tidak valid.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();logServerError($e);$error='Terjadi kesalahan. Silakan coba lagi.';
    }
}

$row=null;
if ($recordId && in_array($action,['view','edit'],true)) {
    $stmt=$pdo->prepare('SELECT p.*,a.activity_code,a.activity_name,o.name AS organization_name
      FROM participants p JOIN activities a ON a.id=p.activity_id
      LEFT JOIN organizations o ON o.id=p.organization_id WHERE p.id=?');
    $stmt->execute([$recordId]);$row=$stmt->fetch();
    if (!$row) {http_response_code(404);exit;}
}

$page=max(1,(int)($_GET['page']??1));$perPage=15;
if ($action==='list') {
    $where=[];$params=[];
    if ($activityFilter) {$where[]='p.activity_id=?';$params[]=$activityFilter;}
    if ($orgFilter) {$where[]='p.organization_id=?';$params[]=$orgFilter;}
    if ($statusFilter!=='') {$where[]='p.status=?';$params[]=$statusFilter;}
    if ($q!=='') {$where[]='(p.full_name LIKE ? OR p.nik LIKE ? OR p.phone LIKE ?)';$params[]='%'.$q.'%';$params[]='%'.$q.'%';$params[]='%'.$q.'%';}
    if ($voucherQ!=='') {$where[]='EXISTS (SELECT 1 FROM vouchers v WHERE v.participant_id=p.id AND v.voucher_code LIKE ?)';$params[]='%'.$voucherQ.'%';}
    $whereSql=$where?' WHERE '.implode(' AND ',$where):'';
    $count=$pdo->prepare('SELECT COUNT(*) FROM participants p'.$whereSql);$count->execute($params);$total=(int)$count->fetchColumn();
    $pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);
    $sql='SELECT p.*,a.activity_code,a.activity_name,o.name AS organization_name,
      (SELECT voucher_code FROM vouchers v WHERE v.participant_id=p.id ORDER BY v.id LIMIT 1) AS voucher_code
      FROM participants p JOIN activities a ON a.id=p.activity_id
      LEFT JOIN organizations o ON o.id=p.organization_id'.$whereSql.'
      ORDER BY p.full_name LIMIT ? OFFSET ?';
    $params[]=$perPage;$params[]=($page-1)*$perPage;
    $stmt=$pdo->prepare($sql);$stmt->execute($params);$participantRows=$stmt->fetchAll();
}

$pageTitle='Peserta & Voucher';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<?php if($success):?><div class="alert alert-success"><?=e($success)?></div><?php endif;?>

<?php if($action==='list'): ?>
<div class="card"><div style="display:flex;justify-content:space-between;align-items:center"><h2>Peserta</h2><a class="button" href="?action=create">Tambah Peserta</a></div>
<form method="get"><div style="display:grid;grid-template-columns:repeat(5,minmax(120px,1fr));gap:10px">
<input name="q" value="<?=e($q)?>" placeholder="Nama/NIK/telepon"><input name="voucher" value="<?=e($voucherQ)?>" placeholder="Kode voucher">
<select name="activity_id"><option value="">Semua Kegiatan</option><?php foreach($activities as $a):?><option value="<?=$a['id']?>"<?=$activityFilter==(int)$a['id']?' selected':''?>><?=e($a['activity_name'])?></option><?php endforeach;?></select>
<select name="organization_id"><option value="">Semua Organisasi</option><?php foreach($organizations as $o):?><option value="<?=$o['id']?>"<?=$orgFilter==(int)$o['id']?' selected':''?>><?=e($o['name'])?></option><?php endforeach;?></select>
<select name="status"><option value="">Semua Status</option><?php foreach($participantStatuses as $s):?><option<?=$statusFilter==$s?' selected':''?>><?=e($s)?></option><?php endforeach;?></select>
</div><button type="submit">Cari</button></form></div>
<div class="card"><table><thead><tr><th>Nama</th><th>NIK</th><th>Kegiatan</th><th>Voucher</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($participantRows as $r):?><tr><td><?=e($r['full_name'])?></td><td><?=e($r['nik']?:'-')?></td><td><?=e($r['activity_name'])?></td><td><?=e($r['voucher_code']?:'-')?></td><td><?=e($r['status'])?></td><td><a class="button" href="?action=view&id=<?=$r['id']?>">Detail</a> <a class="button" href="?action=edit&id=<?=$r['id']?>">Edit</a></td></tr><?php endforeach;?>
<?php if(!$participantRows):?><tr><td colspan="6">Tidak ada peserta.</td></tr><?php endif;?>
</tbody></table><p>Halaman <?=$page?> dari <?=$pages?> (<?=$total?> record)</p>
<a class="button" href="export.php?type=participants">Export Peserta CSV</a> <a class="button" href="import.php">Import Peserta/Voucher</a></div>

<div class="card"><h2>Voucher</h2>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="voucher_generate"><label>Kegiatan</label><select name="activity_id" required><?php foreach($activities as $a):?><option value="<?=$a['id']?>"><?=e($a['activity_name'])?></option><?php endforeach;?></select><label>Kode Kelas</label><input name="class_code"><label>Jumlah Voucher</label><input type="number" name="count" min="1" max="500" value="10" required><button type="submit">Generate Voucher</button></form>
<table><thead><tr><th>Kode Voucher</th><th>Kelas</th><th>Kegiatan</th><th>Peserta</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php
$voucherSql='SELECT v.*,a.activity_name,p.full_name AS participant_name
FROM vouchers v JOIN activities a ON a.id=v.activity_id
LEFT JOIN participants p ON p.id=v.participant_id
ORDER BY v.created_at DESC LIMIT 100';
$voucherRows=$pdo->query($voucherSql)->fetchAll();
foreach($voucherRows as $v):?>
<tr><td><?=e($v['voucher_code'])?></td><td><?=e($v['class_code']?:'-')?></td><td><?=e($v['activity_name'])?></td><td><?=e($v['participant_name']?:'-')?></td><td><?=e($v['status'])?></td><td>
<form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="voucher_assign"><input type="hidden" name="voucher_id" value="<?=$v['id']?>"><input type="number" name="participant_id" placeholder="ID peserta" style="width:110px;display:inline"><button type="submit">Hubungkan</button></form>
<?php if($v['status']!== 'Dibatalkan'):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="voucher_cancel"><input type="hidden" name="voucher_id" value="<?=$v['id']?>"><button type="submit" onclick="return confirm(\'Batalkan voucher ini?\')">Batalkan</button></form><?php endif;?>
</td></tr><?php endforeach;?>
</tbody></table><a class="button" href="export.php?type=vouchers">Export Voucher CSV</a></div>

<?php elseif($action==='create'||$action==='edit'): ?>
<div class="card"><h2><?=$action==='edit'?'Edit':'Tambah'?> Peserta</h2><form method="post"><?=csrfField()?><input type="hidden" name="action" value="participant_save"><?php if($action==='edit'):?><input type="hidden" name="id" value="<?=$row['id']?>"><?php endif;?>
<label>Kegiatan</label><select name="activity_id" required><?php foreach($activities as $a):?><option value="<?=$a['id']?>"<?=(int)($row['activity_id']??$activityFilter??0)===(int)$a['id']?' selected':''?>><?=e($a['activity_name'])?></option><?php endforeach;?></select>
<label>Nama Lengkap</label><input name="full_name" required maxlength="150" value="<?=e($row['full_name']??'')?>"><label>NIK (teks)</label><input name="nik" maxlength="20" value="<?=e($row['nik']??'')?>"><label>Telepon</label><input name="phone" maxlength="30" value="<?=e($row['phone']??'')?>"><label>Email</label><input type="email" name="email" maxlength="150" value="<?=e($row['email']??'')?>">
<label>Organisasi</label><select name="organization_id"><option value="">Pilih Organisasi</option><?php foreach($organizations as $o):?><option value="<?=$o['id']?>"<?=(int)($row['organization_id']??0)===(int)$o['id']?' selected':''?>><?=e($o['name'])?></option><?php endforeach;?></select>
<label>Nama Organisasi (snapshot/import)</label><input name="organization_name_snapshot" maxlength="150" value="<?=e($row['organization_name_snapshot']??'')?>"><label>Alamat</label><textarea name="address"><?=e($row['address']??'')?></textarea>
<label>Status</label><select name="status"><?php foreach($participantStatuses as $s):?><option<?php echo ($row['status']??'Terdaftar')==$s?' selected':'';?>><?=e($s)?></option><?php endforeach;?></select><label>Catatan</label><textarea name="notes"><?=e($row['notes']??'')?></textarea>
<button type="submit">Simpan Peserta</button> <a class="button" href="?">Batal</a></form></div>

<?php elseif($action==='view'): ?>
<div class="card"><h2><?=e($row['full_name'])?></h2><p><strong>Kegiatan:</strong> <?=e($row['activity_name'])?> (<?=e($row['activity_code'])?>)</p><p><strong>NIK:</strong> <?=e($row['nik']?:'-')?></p><p><strong>Telepon:</strong> <?=e($row['phone']?:'-')?></p><p><strong>Email:</strong> <?=e($row['email']?:'-')?></p><p><strong>Organisasi:</strong> <?=e($row['organization_name']?:$row['organization_name_snapshot']?:'-')?></p><p><strong>Alamat:</strong> <?=e($row['address']?:'-')?></p><p><strong>Status:</strong> <?=e($row['status'])?></p><p><strong>Catatan:</strong> <?=e($row['notes']?:'-')?></p><a class="button" href="?action=edit&id=<?=$row['id']?>">Edit</a></div>
<?php endif;?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
