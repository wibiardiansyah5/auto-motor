<?php
require_once __DIR__ . '/../config.php';
require_admin();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $id=(int)($_POST['id']??0); $action=$_POST['action']??'';
        if ($id<1 || !in_array($action,['approve','reject'],true)) throw new RuntimeException('Permintaan tidak valid.');
        $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT dr.*, b.id AS bid FROM damage_reports dr JOIN bookings b ON b.id=dr.booking_id WHERE dr.id=? FOR UPDATE");
        $q->execute([$id]); $r=$q->fetch();
        if (!$r || !in_array($r['status'],['reported','reviewing'],true)) throw new RuntimeException('Laporan sudah diproses atau tidak ditemukan.');
        if ($action==='approve') {
            $fee=(int)($_POST['fee_amount']??0);
            if ($fee<0) throw new RuntimeException('Biaya kerusakan tidak valid.');
            $q=$pdo->prepare("UPDATE damage_reports SET fee_amount=?, status='approved', verified_by=? WHERE id=?");
            $q->execute([$fee,(int)$_SESSION['user']['id'],$id]);
        } else {
            $q=$pdo->prepare("UPDATE damage_reports SET status='rejected', fee_amount=0, verified_by=? WHERE id=?");
            $q->execute([(int)$_SESSION['user']['id'],$id]);
        }
        $q=$pdo->prepare("UPDATE bookings SET damage_fee_amount=(SELECT COALESCE(SUM(fee_amount),0) FROM damage_reports WHERE booking_id=? AND status IN ('approved','settled')), final_total=total_price+late_fee_amount+(SELECT COALESCE(SUM(fee_amount),0) FROM damage_reports WHERE booking_id=? AND status IN ('approved','settled')) WHERE id=?");
        $q->execute([$r['booking_id'],$r['booking_id'],$r['booking_id']]);
        $pdo->commit();
        flash($action==='approve'?'Biaya kerusakan disetujui dan ditambahkan ke tagihan.':'Laporan kerusakan ditolak.');
        header('Location: damages.php'); exit;
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); $error=$e instanceof PDOException?'Gagal memproses laporan. Pastikan migration sudah dijalankan.':$e->getMessage(); }
}
$q=$pdo->query("SELECT dr.*, b.booking_code, b.total_price, u.name AS customer_name, m.name AS motor_name FROM damage_reports dr JOIN bookings b ON b.id=dr.booking_id JOIN users u ON u.id=b.user_id LEFT JOIN motors m ON m.id=b.motor_id ORDER BY dr.created_at DESC");
$rows=$q->fetchAll();
$pageTitle='Laporan Kerusakan — Admin'; include __DIR__.'/../header.php';
?>
<div class="section" style="padding-top:35px"><span class="eyebrow">ADMIN · OPERASIONAL</span><h1 style="font-size:38px">Laporan Kerusakan Motor</h1>
<div class="customer-admin-nav"><a href="index.php">Dashboard</a><a href="bookings.php">Booking</a><a href="deliveries.php">Antar/Kembali</a><a class="active" href="damages.php">Kerusakan</a><a href="reports.php">Laporan</a></div>
<?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
<div class="table-wrap"><table><thead><tr><th>Booking/Pelanggan</th><th>Motor</th><th>Laporan/Bukti</th><th>Status</th><th>Biaya perbaikan</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><b><?=e($r['booking_code'])?></b><br><?=e($r['customer_name'])?></td><td><?=e($r['motor_name']??'-')?></td><td><?=nl2br(e($r['description']))?><?php if($r['evidence_path']):?><br><a class="text-link" href="../damage_evidence.php?id=<?=(int)$r['id']?>" target="_blank">Lihat bukti foto</a><?php endif;?></td><td><?=e($r['status'])?></td><td><?=rupiah($r['fee_amount'])?></td><td><?php if(in_array($r['status'],['reported','reviewing'],true)):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><div class="field"><label>Biaya (Rp)</label><input type="number" name="fee_amount" min="0" value="<?=(int)$r['fee_amount']?>" required></div><button class="btn" name="action" value="approve">Setujui</button> <button class="btn btn-outline" name="action" value="reject" onclick="return confirm('Tolak laporan ini?')">Tolak</button></form><?php else:?>Sudah diproses<?php endif;?></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="6">Belum ada laporan kerusakan.</td></tr><?php endif;?>
</tbody></table></div></div>
<?php include __DIR__.'/../footer.php';?>
