<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';

if (!hasPermission('documents.manage') && !hasPermission('documents.view')) {
    requirePermission('documents.view');
}

$pdo = databaseConnection();
$canManage = hasPermission('documents.manage');
$error = flash('error');
$success = flash('success');
$tab = (string) ($_GET['tab'] ?? 'documents');
$activityFilter = filter_input(INPUT_GET, 'activity_id', FILTER_VALIDATE_INT) ?: null;

$activities = $pdo->query(
    "SELECT id,activity_code,activity_name FROM activities
     WHERE status <> 'Dibatalkan' ORDER BY start_date DESC,activity_code"
)->fetchAll();
$organizations = $pdo->query('SELECT id,name FROM organizations WHERE is_active=1 ORDER BY name')->fetchAll();
$documentTypes = [
    'certificate' => 'Sertifikat',
    'report' => 'Laporan',
    'participants' => 'Data Peserta',
    'photo' => 'Dokumentasi Foto',
    'other' => 'Dokumen Lain',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePermission('documents.manage');
    requireValidCsrf();
    $postAction = (string) ($_POST['action'] ?? '');
    try {
        $pdo->beginTransaction();
        if ($postAction === 'document_save') {
            $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
            $documentType = (string) ($_POST['document_type'] ?? '');
            $title = trim((string) ($_POST['title'] ?? ''));
            $url = trim((string) ($_POST['url'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? '')) ?: null;
            if (!$activityId || $title === '' || $url === '' || !isset($documentTypes[$documentType])) {
                throw new InvalidArgumentException('Kegiatan, jenis, judul, dan URL wajib diisi.');
            }
            $parts = parse_url($url);
            if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http','https'], true) || empty($parts['host'])) {
                throw new InvalidArgumentException('URL harus diawali http:// atau https:// dan memiliki host.');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO activity_documents(activity_id,document_type,title,url,description,uploaded_by)
                 VALUES(?,?,?,?,?,?)'
            );
            $stmt->execute([$activityId,$documentType,$title,$url,$description,currentUser()['id'] ?? null]);
            $id = (int) $pdo->lastInsertId();
            auditLog($pdo,currentUser()['id'] ?? null,'create','activity_document',(string)$id,[],[
                'activity_id'=>$activityId,'document_type'=>$documentType,'title'=>$title,'url'=>$url,
            ]);
            $pdo->commit();
            flash('success','Tautan dokumen berhasil disimpan.');
            redirect(baseUrl('modules/documents/index.php?tab=documents&activity_id='.$activityId));
        }
        if ($postAction === 'certificate_save') {
            $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
            $organizationId = filter_input(INPUT_POST, 'organization_id', FILTER_VALIDATE_INT) ?: null;
            $url = trim((string) ($_POST['certificate_url'] ?? ''));
            $date = trim((string) ($_POST['certificate_date'] ?? '')) ?: null;
            $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
            if (!$activityId || $url === '') throw new InvalidArgumentException('Kegiatan dan URL sertifikat wajib diisi.');
            $parts = parse_url($url);
            if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http','https'], true) || empty($parts['host'])) {
                throw new InvalidArgumentException('URL sertifikat harus diawali http:// atau https:// dan memiliki host.');
            }
            if ($date !== null) {
                $d = DateTime::createFromFormat('Y-m-d',$date);
                if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Tanggal sertifikat tidak valid.');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO activity_certificates(activity_id,organization_id,certificate_url,certificate_date,notes,created_by)
                 VALUES(?,?,?,?,?,?)'
            );
            $stmt->execute([$activityId,$organizationId,$url,$date,$notes,currentUser()['id'] ?? null]);
            $id = (int) $pdo->lastInsertId();
            auditLog($pdo,currentUser()['id'] ?? null,'create','activity_certificate',(string)$id,[],[
                'activity_id'=>$activityId,'organization_id'=>$organizationId,'certificate_url'=>$url,
            ]);
            $pdo->commit();
            flash('success','Tautan sertifikat berhasil disimpan.');
            redirect(baseUrl('modules/documents/index.php?tab=certificates&activity_id='.$activityId));
        }
        if ($postAction === 'document_delete' || $postAction === 'certificate_delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) throw new InvalidArgumentException('Record tidak valid.');
            $table = $postAction === 'document_delete' ? 'activity_documents' : 'activity_certificates';
            $entity = $postAction === 'document_delete' ? 'activity_document' : 'activity_certificate';
            $stmt = $pdo->prepare('SELECT * FROM '.$table.' WHERE id=?');
            $stmt->execute([$id]);$old=$stmt->fetch();
            if (!$old) throw new InvalidArgumentException('Tautan tidak ditemukan.');
            $pdo->prepare('DELETE FROM '.$table.' WHERE id=?')->execute([$id]);
            auditLog($pdo,currentUser()['id'] ?? null,'delete',$entity,(string)$id,$old,[]);
            $pdo->commit();
            flash('success','Tautan berhasil dihapus.');
            redirect(baseUrl('modules/documents/index.php?tab='.($postAction==='document_delete'?'documents':'certificates')));
        }
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error=$e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logServerError($e);
        $error='Terjadi kesalahan. Silakan coba lagi.';
    }
}

$pageTitle='Dokumen & Sertifikat';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<?php if($success):?><div class="alert alert-success"><?=e($success)?></div><?php endif;?>

<div class="card">
  <h2>Dokumen & Sertifikat</h2>
  <a class="button" href="?tab=documents<?= $activityFilter?'&activity_id='.(int)$activityFilter:'' ?>">Dokumen</a>
  <a class="button" href="?tab=certificates<?= $activityFilter?'&activity_id='.(int)$activityFilter:'' ?>">Sertifikat</a>
  <form method="get" style="margin-top:12px">
    <input type="hidden" name="tab" value="<?=e($tab)?>">
    <select name="activity_id"><option value="">Semua Kegiatan</option><?php foreach($activities as$a):?><option value="<?=$a['id']?>"<?=$activityFilter==(int)$a['id']?' selected':''?>><?=e($a['activity_name'])?></option><?php endforeach;?></select>
    <button type="submit">Filter</button>
  </form>
</div>

<?php if($tab==='certificates'): ?>
<div class="card">
  <h3>Daftar Sertifikat</h3>
  <table><thead><tr><th>Kegiatan</th><th>Organisasi</th><th>URL</th><th>Tanggal</th><th>Aksi</th></tr></thead><tbody>
  <?php
  $sql='SELECT c.*,a.activity_name,o.name AS organization_name
        FROM activity_certificates c JOIN activities a ON a.id=c.activity_id
        LEFT JOIN organizations o ON o.id=c.organization_id';
  $params=[];if($activityFilter){$sql.=' WHERE c.activity_id=?';$params[]=$activityFilter;}
  $sql.=' ORDER BY c.created_at DESC';
  $stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
  foreach($rows as$r):?>
  <tr><td><?=e($r['activity_name'])?></td><td><?=e($r['organization_name']?:'-')?></td><td><a href="<?=e($r['certificate_url'])?>" target="_blank" rel="noopener noreferrer"><?=e($r['certificate_url'])?></a></td><td><?=e($r['certificate_date']?:'-')?></td><td>
  <?php if($canManage):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="certificate_delete"><input type="hidden" name="id" value="<?=$r['id']?>"><button type="submit" onclick="return confirm('Hapus tautan sertifikat ini?')">Hapus</button></form><?php endif;?>
  </td></tr><?php endforeach;?>
  <?php if(!$rows):?><tr><td colspan="5">Belum ada sertifikat.</td></tr><?php endif;?>
  </tbody></table>
</div>
<?php if($canManage): ?>
<div class="card"><h3>Tambah Sertifikat</h3><form method="post"><?=csrfField()?><input type="hidden" name="action" value="certificate_save">
<label>Kegiatan</label><select name="activity_id" required><?php foreach($activities as$a):?><option value="<?=$a['id']?>"<?=$activityFilter==(int)$a['id']?' selected':''?>><?=e($a['activity_name'])?></option><?php endforeach;?></select>
<label>Organisasi (opsional)</label><select name="organization_id"><option value="">Tanpa Organisasi</option><?php foreach($organizations as$o):?><option value="<?=$o['id']?>"><?=e($o['name'])?></option><?php endforeach;?></select>
<label>URL Sertifikat</label><input type="url" name="certificate_url" required maxlength="1000"><label>Tanggal Sertifikat</label><input type="date" name="certificate_date"><label>Catatan</label><textarea name="notes"></textarea><button type="submit">Simpan Sertifikat</button></form></div>
<?php endif; ?>

<?php else: ?>
<div class="card">
  <h3>Daftar Dokumen</h3>
  <table><thead><tr><th>Kegiatan</th><th>Jenis</th><th>Judul</th><th>URL</th><th>Aksi</th></tr></thead><tbody>
  <?php
  $sql='SELECT d.*,a.activity_name
        FROM activity_documents d JOIN activities a ON a.id=d.activity_id';
  $params=[];if($activityFilter){$sql.=' WHERE d.activity_id=?';$params[]=$activityFilter;}
  $sql.=' ORDER BY d.created_at DESC';
  $stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
  foreach($rows as$r):?>
  <tr><td><?=e($r['activity_name'])?></td><td><?=e($documentTypes[$r['document_type']]??$r['document_type'])?></td><td><?=e($r['title'])?></td><td><a href="<?=e($r['url'])?>" target="_blank" rel="noopener noreferrer"><?=e($r['url'])?></a></td><td>
  <?php if($canManage):?><form method="post" style="display:inline"><?=csrfField()?><input type="hidden" name="action" value="document_delete"><input type="hidden" name="id" value="<?=$r['id']?>"><button type="submit" onclick="return confirm('Hapus tautan dokumen ini?')">Hapus</button></form><?php endif;?>
  </td></tr><?php endforeach;?>
  <?php if(!$rows):?><tr><td colspan="5">Belum ada dokumen.</td></tr><?php endif;?>
  </tbody></table>
</div>
<?php if($canManage): ?>
<div class="card"><h3>Tambah Dokumen</h3><form method="post"><?=csrfField()?><input type="hidden" name="action" value="document_save">
<label>Kegiatan</label><select name="activity_id" required><?php foreach($activities as$a):?><option value="<?=$a['id']?>"<?=$activityFilter==(int)$a['id']?' selected':''?>><?=e($a['activity_name'])?></option><?php endforeach;?></select>
<label>Jenis Dokumen</label><select name="document_type"><?php foreach($documentTypes as$key=>$label):?><option value="<?=e($key)?>"><?=e($label)?></option><?php endforeach;?></select>
<label>Judul</label><input name="title" required maxlength="200"><label>URL</label><input type="url" name="url" required maxlength="1000"><label>Deskripsi</label><textarea name="description"></textarea><button type="submit">Simpan Dokumen</button></form></div>
<?php endif; ?>
<?php endif;?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
