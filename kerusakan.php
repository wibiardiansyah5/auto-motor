<?php
require_once __DIR__ . '/config.php';
require_login();
if (is_admin()) { header('Location: admin/damages.php'); exit; }

$q = $pdo->prepare("
    SELECT b.id, b.booking_code, b.status, b.start_at, b.end_at,
           m.name AS motor_name,
           (SELECT COUNT(*) FROM damage_reports dr WHERE dr.booking_id=b.id) AS report_count
    FROM bookings b
    LEFT JOIN motors m ON m.id=b.motor_id
    WHERE b.user_id=? AND b.status IN ('rented','waiting_return','completed')
    ORDER BY b.created_at DESC
");
$q->execute([(int)$_SESSION['user']['id']]);
$rows = $q->fetchAll();
$pageTitle = 'Laporan Kerusakan — Auto Motor';
include __DIR__ . '/header.php';
?>
<div class="section" style="padding-top:40px;padding-bottom:55px">
    <span class="eyebrow">AKUN PELANGGAN</span>
    <h1 style="font-size:38px">Laporan Kerusakan Motor</h1>
    <p class="muted">Pilih booking untuk melaporkan kondisi atau kerusakan motor. Kamu juga dapat melihat status laporan yang sudah dikirim.</p>
    <div class="admin-nav" style="margin-bottom:22px">
        <a href="riwayat.php">Riwayat Booking</a>
        <a class="active" href="kerusakan.php">Laporan Kerusakan</a>
        <a href="pelunasan.php">Pelunasan</a>
        <a href="profile.php">Profil Saya</a>
    </div>
    <?php if (!$rows): ?>
        <div class="form-panel"><h2>Belum ada booking yang dapat dilaporkan</h2><p class="muted">Menu laporan kerusakan tersedia untuk booking yang sedang disewa, menunggu pengembalian, atau sudah selesai.</p><a class="btn" href="riwayat.php">Lihat Riwayat Booking</a></div>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Kode Booking</th><th>Motor</th><th>Jadwal</th><th>Status Sewa</th><th>Laporan</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?=e($r['booking_code'])?></strong></td>
                    <td><?=e($r['motor_name'] ?? '-')?></td>
                    <td><?=e($r['start_at'])?><br>s/d <?=e($r['end_at'])?></td>
                    <td><?=e(str_replace('_',' ',$r['status']))?></td>
                    <td><?= (int)$r['report_count'] ?> laporan</td>
                    <td><a class="text-link" href="customer_damage.php?booking_id=<?=(int)$r['id']?>">Buka laporan / tambah laporan</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
