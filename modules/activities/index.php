<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
requirePermission('activities.manage');

$pdo = databaseConnection();
$action = (string) ($_GET['action'] ?? 'list');
$recordId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$tab = (string) ($_GET['tab'] ?? 'summary');
$error = flash('error');
$success = flash('success');
$statuses = ['Draft','Terjadwal','Berlangsung','Selesai','Administrasi Selesai','Dibatalkan'];

function activityConflicts(PDO $pdo, int $personId, string $start, string $end, ?int $excludeId = null): array
{
    $sql = 'SELECT DISTINCT a.id,a.activity_code,a.activity_name,a.start_date,a.end_date
      FROM activities a
      WHERE a.start_date <= ? AND a.end_date >= ?
      AND (
        EXISTS (SELECT 1 FROM activity_pics p WHERE p.activity_id=a.id AND p.person_id=?)
        OR EXISTS (SELECT 1 FROM activity_committees c WHERE c.activity_id=a.id AND c.person_id=?)
        OR EXISTS (SELECT 1 FROM activity_instructors i WHERE i.activity_id=a.id AND i.person_id=?)
      )';
    $params = [$end,$start,$personId,$personId,$personId];
    if ($excludeId) {
        $sql .= ' AND a.id <> ?';
        $params[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $postAction = (string) ($_POST['action'] ?? '');
    try {
        $pdo->beginTransaction();
        if ($postAction === 'save') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $programId = filter_input(INPUT_POST, 'program_id', FILTER_VALIDATE_INT);
            $code = trim((string) ($_POST['activity_code'] ?? ''));
            $name = trim((string) ($_POST['activity_name'] ?? ''));
            $start = (string) ($_POST['start_date'] ?? '');
            $end = (string) ($_POST['end_date'] ?? '');
            $status = (string) ($_POST['status'] ?? 'Draft');
            if (!$programId || $code === '' || $name === '' || $start === '' || $end === '') {
                throw new InvalidArgumentException('Program, kode, nama, dan tanggal wajib diisi.');
            }
            foreach ([$start,$end] as $date) {
                $d = DateTime::createFromFormat('Y-m-d',$date);
                if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Format tanggal tidak valid.');
            }
            if ($end < $start) throw new InvalidArgumentException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
            if (!in_array($status,$statuses,true)) throw new InvalidArgumentException('Status tidak valid.');
            $jp = trim((string) ($_POST['jp'] ?? ''));
            $target = filter_input(INPUT_POST,'participant_target',FILTER_VALIDATE_INT);
            if ($jp !== '' && (!is_numeric($jp) || (float) $jp < 0)) throw new InvalidArgumentException('JP harus angka tidak negatif.');
            $stmt = $pdo->prepare('SELECT id FROM activities WHERE activity_code=? AND id<>?');
            $stmt->execute([$code,(int) ($id ?: 0)]);
            if ($stmt->fetch()) throw new InvalidArgumentException('Kode kegiatan sudah digunakan.');
            $data = [
                'program_id'=>$programId,'activity_code'=>$code,'stage'=>trim((string) ($_POST['stage'] ?? '')) ?: null,
                'activity_name'=>$name,'jp'=>$jp === '' ? null : $jp,'mak_code'=>trim((string) ($_POST['mak_code'] ?? '')) ?: null,
                'organization_id'=>filter_input(INPUT_POST,'organization_id',FILTER_VALIDATE_INT) ?: null,
                'location_id'=>filter_input(INPUT_POST,'location_id',FILTER_VALIDATE_INT) ?: null,
                'participant_target'=>$target ?: null,'start_date'=>$start,'end_date'=>$end,
                'notes'=>trim((string) ($_POST['notes'] ?? '')) ?: null,'status'=>$status,
            ];
            if ($id) {
                $stmt = $pdo->prepare('SELECT * FROM activities WHERE id=?');
                $stmt->execute([$id]);
                $old = $stmt->fetch();
                if (!$old) throw new InvalidArgumentException('Kegiatan tidak ditemukan.');
                $sets = implode(', ',array_map(fn($c) => $c.'=?',array_keys($data)));
                $params = [...array_values($data),$id];
                $pdo->prepare('UPDATE activities SET '.$sets.' WHERE id=?')->execute($params);
                auditLog($pdo,currentUser()['id'] ?? null,'update','activity',(string)$id,$old,$data);
            } else {
                $columns = array_keys($data);
                $pdo->prepare('INSERT INTO activities ('.implode(',',$columns).',created_by) VALUES ('.
                    implode(',',array_fill(0,count($columns),'?')).',?)')->execute([...array_values($data),currentUser()['id'] ?? null]);
                $id = (int) $pdo->lastInsertId();
                auditLog($pdo,currentUser()['id'] ?? null,'create','activity',(string)$id,[],$data);
            }
            $pdo->commit();
            flash('success','Kegiatan berhasil disimpan.');
            redirect(baseUrl('modules/activities/index.php?action=view&id='.$id));
        }
        if ($postAction === 'status') {
            $id = filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');
            if (!$id || !in_array($status,$statuses,true)) throw new InvalidArgumentException('Status atau kegiatan tidak valid.');
            $stmt = $pdo->prepare('SELECT * FROM activities WHERE id=?');
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if (!$old) throw new InvalidArgumentException('Kegiatan tidak ditemukan.');
            $pdo->prepare('UPDATE activities SET status=? WHERE id=?')->execute([$status,$id]);
            auditLog($pdo,currentUser()['id'] ?? null,'change_status','activity',(string)$id,['status'=>$old['status']],['status'=>$status]);
            $pdo->commit();
            flash('success','Status kegiatan diperbarui.');
            redirect(baseUrl('modules/activities/index.php?action=view&id='.$id));
        }
        if (str_starts_with($postAction,'assignment_')) {
            $id = filter_input(INPUT_POST,'activity_id',FILTER_VALIDATE_INT);
            $personId = filter_input(INPUT_POST,'person_id',FILTER_VALIDATE_INT);
            if (!$id || !$personId) throw new InvalidArgumentException('Kegiatan atau person tidak valid.');
            $stmt = $pdo->prepare('SELECT * FROM activities WHERE id=?');
            $stmt->execute([$id]);
            $activity = $stmt->fetch();
            if (!$activity) throw new InvalidArgumentException('Kegiatan tidak ditemukan.');
            $conflicts = activityConflicts($pdo,$personId,$activity['start_date'],$activity['end_date'],$id);
            if ($conflicts && empty($_POST['confirm_conflict'])) {
                $pdo->rollBack();
                $codes = implode(', ',array_map(fn($r) => $r['activity_code'],$conflicts));
                flash('error','Potensi bentrok jadwal dengan: '.$codes.'. Konfirmasi untuk tetap menyimpan.');
                redirect(baseUrl('modules/activities/index.php?action=view&id='.$id.'&tab=assignments'));
            }
            if ($postAction === 'assignment_pic') {
                $notes = trim((string) ($_POST['assignment_notes'] ?? '')) ?: null;
                $pdo->prepare('INSERT IGNORE INTO activity_pics(activity_id,person_id,assignment_notes) VALUES(?,?,?)')->execute([$id,$personId,$notes]);
                auditLog($pdo,currentUser()['id'] ?? null,'assign_pic','activity',(string)$id,[],['person_id'=>$personId]);
            } elseif ($postAction === 'assignment_committee') {
                $role = trim((string) ($_POST['role_title'] ?? '')) ?: null;
                $jp = trim((string) ($_POST['jp'] ?? '')) ?: null;
                $quantity = trim((string) ($_POST['quantity'] ?? '')) ?: null;
                $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
                $pdo->prepare('INSERT IGNORE INTO activity_committees(activity_id,person_id,role_title,jp,quantity,notes) VALUES(?,?,?,?,?,?)')
                    ->execute([$id,$personId,$role,$jp,$quantity,$notes]);
                auditLog($pdo,currentUser()['id'] ?? null,'assign_committee','activity',(string)$id,[],['person_id'=>$personId,'role_title'=>$role]);
            } else {
                $jp = trim((string) ($_POST['jp'] ?? '')) ?: null;
                $start = (string) ($_POST['start_date'] ?? $activity['start_date']);
                $end = (string) ($_POST['end_date'] ?? $activity['end_date']);
                if ($end < $start) throw new InvalidArgumentException('Tanggal selesai instruktur tidak boleh sebelum tanggal mulai.');
                $quantity = trim((string) ($_POST['quantity'] ?? '')) ?: null;
                $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
                $org = filter_input(INPUT_POST,'organization_id',FILTER_VALIDATE_INT) ?: null;
                $pdo->prepare('INSERT INTO activity_instructors(activity_id,person_id,jp,start_date,end_date,organization_id,quantity,notes) VALUES(?,?,?,?,?,?,?,?)')
                    ->execute([$id,$personId,$jp,$start,$end,$org,$quantity,$notes]);
                auditLog($pdo,currentUser()['id'] ?? null,'assign_instructor','activity',(string)$id,[],['person_id'=>$personId]);
            }
            $pdo->commit();
            flash('success','Penugasan berhasil disimpan.');
            redirect(baseUrl('modules/activities/index.php?action=view&id='.$id.'&tab=assignments'));
        }
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logServerError($e);
        $error = 'Data tidak dapat disimpan karena duplikasi atau relasi tidak valid.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logServerError($e);
        $error = 'Terjadi kesalahan. Silakan coba lagi.';
    }
}

$programs = $pdo->query('SELECT id,code,name FROM programs WHERE is_active=1 ORDER BY name')->fetchAll();
$organizations = $pdo->query('SELECT id,name FROM organizations WHERE is_active=1 ORDER BY name')->fetchAll();
$locations = $pdo->query('SELECT id,name FROM locations WHERE is_active=1 ORDER BY name')->fetchAll();
$people = $pdo->query('SELECT id,full_name FROM people WHERE is_active=1 ORDER BY full_name')->fetchAll();

$row = null;
if ($recordId && in_array($action,['view','edit'],true)) {
    $stmt = $pdo->prepare('SELECT a.*,p.name AS program_name,o.name AS organization_name,l.name AS location_name
      FROM activities a JOIN programs p ON p.id=a.program_id
      LEFT JOIN organizations o ON o.id=a.organization_id
      LEFT JOIN locations l ON l.id=a.location_id WHERE a.id=?');
    $stmt->execute([$recordId]);
    $row = $stmt->fetch();
    if (!$row) { http_response_code(404); exit; }
}

$q = trim((string) ($_GET['q'] ?? ''));
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$programFilter = filter_input(INPUT_GET,'program_id',FILTER_VALIDATE_INT) ?: null;
$stageFilter = trim((string) ($_GET['stage'] ?? ''));
$organizationFilter = filter_input(INPUT_GET,'organization_id',FILTER_VALIDATE_INT) ?: null;
$locationFilter = filter_input(INPUT_GET,'location_id',FILTER_VALIDATE_INT) ?: null;

if ($action === 'list') {
    $where=[];$params=[];
    if ($q !== '') {$where[]='(a.activity_code LIKE ? OR a.activity_name LIKE ? OR a.stage LIKE ?)';$params[]='%'.$q.'%';$params[]='%'.$q.'%';$params[]='%'.$q.'%';}
    if ($from !== '') {$where[]='a.end_date>=?';$params[]=$from;}
    if ($to !== '') {$where[]='a.start_date<=?';$params[]=$to;}
    if ($statusFilter !== '') {$where[]='a.status=?';$params[]=$statusFilter;}
    if ($programFilter) {$where[]='a.program_id=?';$params[]=$programFilter;}
    if ($stageFilter !== '') {$where[]='a.stage=?';$params[]=$stageFilter;}
    if ($organizationFilter) {$where[]='a.organization_id=?';$params[]=$organizationFilter;}
    if ($locationFilter) {$where[]='a.location_id=?';$params[]=$locationFilter;}
    $whereSql=$where?' WHERE '.implode(' AND ',$where):'';
    $page=max(1,(int)($_GET['page']??1));$perPage=15;
    $count=$pdo->prepare('SELECT COUNT(*) FROM activities a'.$whereSql);$count->execute($params);$total=(int)$count->fetchColumn();
    $pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);
    $sql='SELECT a.*,p.name AS program_name,o.name AS organization_name,l.name AS location_name
      FROM activities a JOIN programs p ON p.id=a.program_id
      LEFT JOIN organizations o ON o.id=a.organization_id LEFT JOIN locations l ON l.id=a.location_id'.$whereSql.'
      ORDER BY a.start_date DESC,a.activity_code LIMIT ? OFFSET ?';
    $params[]=$perPage;$params[]=($page-1)*$perPage;
    $stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
}

$pageTitle='Kegiatan';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<?php if ($action === 'list'): ?>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center"><h2>Kegiatan</h2><a class="button" href="?action=create">Tambah Kegiatan</a></div>
  <form method="get">
    <div style="display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:10px">
      <input name="q" value="<?= e($q) ?>" placeholder="Cari kode/nama/tahap">
      <input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>">
      <select name="status"><option value="">Semua Status</option><?php foreach($statuses as $s): ?><option value="<?=e($s)?>"<?=$statusFilter===$s?' selected':''?>><?=e($s)?></option><?php endforeach;?></select>
      <select name="program_id"><option value="">Semua Program</option><?php foreach($programs as $p): ?><option value="<?=$p['id']?>"<?=$programFilter==(int)$p['id']?' selected':''?>><?=e($p['name'])?></option><?php endforeach;?></select>
      <input name="stage" value="<?=e($stageFilter)?>" placeholder="Tahap">
      <select name="organization_id"><option value="">Semua Organisasi</option><?php foreach($organizations as $o): ?><option value="<?=$o['id']?>"<?=$organizationFilter==(int)$o['id']?' selected':''?>><?=e($o['name'])?></option><?php endforeach;?></select>
      <select name="location_id"><option value="">Semua Lokasi</option><?php foreach($locations as $l): ?><option value="<?=$l['id']?>"<?=$locationFilter==(int)$l['id']?' selected':''?>><?=e($l['name'])?></option><?php endforeach;?></select>
    </div><button type="submit">Terapkan Filter</button>
  </form>
</div>
<div class="card"><table><thead><tr><th>Periode</th><th>Kode</th><th>Kegiatan</th><th>Program</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><td><?=e($r['start_date'])?> s.d. <?=e($r['end_date'])?></td><td><?=e($r['activity_code'])?></td><td><?=e($r['activity_name'])?><br><small><?=e($r['stage'])?></small></td><td><?=e($r['program_name'])?></td><td><?=e($r['status'])?></td><td><a class="button" href="?action=view&id=<?=$r['id']?>">Detail</a> <a class="button" href="?action=edit&id=<?=$r['id']?>">Edit</a></td></tr><?php endforeach;?>
<?php if(!$rows): ?><tr><td colspan="6">Tidak ada kegiatan.</td></tr><?php endif;?>
</tbody></table><p>Halaman <?=$page?> dari <?=$pages?> (<?=$total?> record)</p></div>

<?php elseif ($action === 'create' || $action === 'edit'): ?>
<div class="card"><h2><?=$action==='edit'?'Edit':'Tambah'?> Kegiatan</h2>
<form method="post"><?=csrfField()?> <input type="hidden" name="action" value="save"><?php if($action==='edit'): ?><input type="hidden" name="id" value="<?=e($row['id'])?>"><?php endif;?>
<label>Kode Kegiatan</label><input name="activity_code" required maxlength="50" value="<?=e($row['activity_code']??'')?>">
<label>Program</label><select name="program_id" required><option value="">Pilih Program</option><?php foreach($programs as $p): ?><option value="<?=$p['id']?>"<?=(int)($row['program_id']??0)===(int)$p['id']?' selected':''?>><?=e($p['name'])?></option><?php endforeach;?></select>
<label>Tahap</label><input name="stage" value="<?=e($row['stage']??'')?>"><label>Nama Kegiatan / Kelas</label><input name="activity_name" required value="<?=e($row['activity_name']??'')?>">
<label>JP</label><input type="number" step="0.01" min="0" name="jp" value="<?=e($row['jp']??'')?>"><label>Kode MAK</label><input name="mak_code" value="<?=e($row['mak_code']??'')?>">
<label>Organisasi</label><select name="organization_id"><option value="">Pilih Organisasi</option><?php foreach($organizations as $o): ?><option value="<?=$o['id']?>"<?=(int)($row['organization_id']??0)===(int)$o['id']?' selected':''?>><?=e($o['name'])?></option><?php endforeach;?></select>
<label>Lokasi</label><select name="location_id"><option value="">Pilih Lokasi</option><?php foreach($locations as $l): ?><option value="<?=$l['id']?>"<?=(int)($row['location_id']??0)===(int)$l['id']?' selected':''?>><?=e($l['name'])?></option><?php endforeach;?></select>
<label>Target Peserta</label><input type="number" min="0" name="participant_target" value="<?=e($row['participant_target']??'')?>">
<label>Tanggal Mulai</label><input type="date" name="start_date" required value="<?=e($row['start_date']??'')?>"><label>Tanggal Selesai</label><input type="date" name="end_date" required value="<?=e($row['end_date']??'')?>">
<label>Status</label><select name="status"><?php foreach($statuses as $s): ?><option<?php echo ($row['status']??'Draft')==$s?' selected':''; ?>><?=e($s)?></option><?php endforeach;?></select>
<label>Catatan</label><textarea name="notes"><?=e($row['notes']??'')?></textarea><button type="submit">Simpan</button> <a class="button" href="?">Batal</a>
</form></div>

<?php elseif ($action === 'view'): ?>
<div class="card"><h2><?=e($row['activity_code'])?> - <?=e($row['activity_name'])?></h2>
<?php foreach(['summary'=>'Ringkasan','schedule'=>'Jadwal','assignments'=>'Penugasan','participants'=>'Peserta','documents'=>'Dokumen'] as $key=>$label): ?>
<a class="button" href="?action=view&id=<?=$row['id']?>&tab=<?=$key?>"><?=$label?></a><?php endforeach;?>
</div>
<?php if($tab==='summary'): ?>
<div class="card"><p><strong>Program:</strong> <?=e($row['program_name'])?></p><p><strong>Tahap:</strong> <?=e($row['stage']?:'-')?></p><p><strong>JP:</strong> <?=e($row['jp']?:'-')?></p><p><strong>MAK:</strong> <?=e($row['mak_code']?:'-')?></p><p><strong>Organisasi:</strong> <?=e($row['organization_name']?:'-')?></p><p><strong>Lokasi:</strong> <?=e($row['location_name']?:'-')?></p><p><strong>Target:</strong> <?=e($row['participant_target']?:'-')?></p><p><strong>Status:</strong> <?=e($row['status'])?></p>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=$row['id']?>"><label>Ubah Status</label><select name="status"><?php foreach($statuses as $s): ?><option<?php echo $row['status']===$s?' selected':''; ?>><?=e($s)?></option><?php endforeach;?></select><button type="submit">Simpan Status</button></form></div>
<?php elseif($tab==='schedule'): ?><div class="card"><h3>Jadwal</h3><p><?=e($row['start_date'])?> s.d. <?=e($row['end_date'])?></p></div>
<?php elseif($tab==='participants'): ?><div class="card"><h3>Peserta</h3><p><a class="button" href="<?=e(baseUrl('modules/participants/index.php'))?>?activity_id=<?=$row['id']?>">Kelola Peserta Kegiatan</a></p></div>
<?php elseif($tab==='documents'):
$actDocs=$pdo->prepare('SELECT title,document_type,url FROM activity_documents WHERE activity_id=? ORDER BY created_at DESC');$actDocs->execute([$row['id']]);
$actCerts=$pdo->prepare('SELECT certificate_url,certificate_date FROM activity_certificates WHERE activity_id=? ORDER BY created_at DESC');$actCerts->execute([$row['id']]);
?>
<div class="card"><h3>Dokumen &amp; Sertifikat</h3>
<p><strong>Dokumen:</strong></p><ul><?php foreach($actDocs as $d):?><li><?=e($d['title'])?> (<?=e($d['document_type'])?>) — <a href="<?=e($d['url'])?>" target="_blank" rel="noopener noreferrer"><?=e($d['url'])?></a></li><?php endforeach;?><?php if(!$actDocs->rowCount()):?><li>Belum ada dokumen.</li><?php endif;?></ul>
<p><strong>Sertifikat:</strong></p><ul><?php foreach($actCerts as $c):?><li><a href="<?=e($c['certificate_url'])?>" target="_blank" rel="noopener noreferrer"><?=e($c['certificate_url'])?></a> (<?=e($c['certificate_date']?:'-')?>)</li><?php endforeach;?><?php if(!$actCerts->rowCount()):?><li>Belum ada sertifikat.</li><?php endif;?></ul>
<?php if(hasPermission('documents.view')||hasPermission('documents.manage')): ?><a class="button" href="<?=e(baseUrl('modules/documents/index.php'))?>?activity_id=<?=$row['id']?>">Kelola Dokumen &amp; Sertifikat</a><?php endif; ?>
</div>
<?php else: ?>
<?php if(hasPermission('honorarium.view') || hasPermission('honorarium.manage')): ?><div class="card"><a class="button" href="<?=e(baseUrl('modules/honorarium/index.php'))?>?activity_id=<?=$row['id']?>">Lihat / Generate Honorarium Kegiatan</a></div><?php endif; ?>
<?php
$pics=$pdo->prepare('SELECT p.full_name,x.assignment_notes FROM activity_pics x JOIN people p ON p.id=x.person_id WHERE x.activity_id=?');$pics->execute([$row['id']]);
$comm=$pdo->prepare('SELECT p.full_name,c.role_title FROM activity_committees c JOIN people p ON p.id=c.person_id WHERE c.activity_id=?');$comm->execute([$row['id']]);
$ins=$pdo->prepare('SELECT p.full_name,i.start_date,i.end_date FROM activity_instructors i JOIN people p ON p.id=i.person_id WHERE i.activity_id=?');$ins->execute([$row['id']]);?>
<div class="card"><h3>PIC</h3><ul><?php foreach($pics as $x):?><li><?=e($x['full_name'])?> - <?=e($x['assignment_notes']?:'-')?></li><?php endforeach;?><?php if(!$pics->rowCount()):?><li>Belum ada PIC.</li><?php endif;?></ul>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="assignment_pic"><input type="hidden" name="activity_id" value="<?=$row['id']?>"><label>Person</label><select name="person_id"><?php foreach($people as $p):?><option value="<?=$p['id']?>"><?=e($p['full_name'])?></option><?php endforeach;?></select><label>Catatan</label><input name="assignment_notes"><label><input type="checkbox" name="confirm_conflict" value="1" style="width:auto;margin:0 6px 0 0">Konfirmasi potensi bentrok</label><button type="submit">Tambah PIC</button></form></div>
<div class="card"><h3>Panitia</h3><ul><?php foreach($comm as $x):?><li><?=e($x['full_name'])?> - <?=e($x['role_title']?:'-')?></li><?php endforeach;?><?php if(!$comm->rowCount()):?><li>Belum ada panitia.</li><?php endif;?></ul>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="assignment_committee"><input type="hidden" name="activity_id" value="<?=$row['id']?>"><label>Person</label><select name="person_id"><?php foreach($people as $p):?><option value="<?=$p['id']?>"><?=e($p['full_name'])?></option><?php endforeach;?></select><label>Peran</label><input name="role_title"><label>JP</label><input type="number" step="0.01" name="jp"><label>Quantity</label><input type="number" step="0.01" name="quantity"><label>Catatan</label><textarea name="notes"></textarea><label><input type="checkbox" name="confirm_conflict" value="1" style="width:auto;margin:0 6px 0 0">Konfirmasi potensi bentrok</label><button type="submit">Tambah Panitia</button></form></div>
<div class="card"><h3>Instruktur</h3><ul><?php foreach($ins as $x):?><li><?=e($x['full_name'])?> - <?=e($x['start_date'])?> s.d. <?=e($x['end_date'])?></li><?php endforeach;?><?php if(!$ins->rowCount()):?><li>Belum ada instruktur.</li><?php endif;?></ul>
<form method="post"><?=csrfField()?><input type="hidden" name="action" value="assignment_instructor"><input type="hidden" name="activity_id" value="<?=$row['id']?>"><label>Person</label><select name="person_id"><?php foreach($people as $p):?><option value="<?=$p['id']?>"><?=e($p['full_name'])?></option><?php endforeach;?></select><label>JP</label><input type="number" step="0.01" name="jp"><label>Tanggal Mulai</label><input type="date" name="start_date" value="<?=e($row['start_date'])?>"><label>Tanggal Selesai</label><input type="date" name="end_date" value="<?=e($row['end_date'])?>"><label>Organisasi</label><select name="organization_id"><option value="">Pilih</option><?php foreach($organizations as $o):?><option value="<?=$o['id']?>"><?=e($o['name'])?></option><?php endforeach;?></select><label>Quantity</label><input type="number" step="0.01" name="quantity"><label>Catatan</label><textarea name="notes"></textarea><label><input type="checkbox" name="confirm_conflict" value="1" style="width:auto;margin:0 6px 0 0">Konfirmasi potensi bentrok</label><button type="submit">Tambah Instruktur</button></form></div>
<?php endif; ?>
<?php endif; ?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
