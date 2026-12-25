<?php
require_once __DIR__ . '/../config.php';
require_admin();

$status = $_GET['status'] ?? 'all';
$search = trim($_GET['q'] ?? '');

if (!in_array($status, ['all', 'rented', 'completed'], true)) {
    $status = 'all';
}

$where = [];
$params = [];

/*
 * Riwayat armada hanya menampilkan booking yang sudah masuk tahap sewa.
 * Status deliveries menjadi fallback jika status booking belum tersinkron.
 */
$where[] = "(
    b.status IN ('rented', 'waiting_return', 'completed')
    OR d.delivery_status IN ('delivered', 'returned')
)";

if ($status === 'rented') {
    $where[] = "(
        b.status IN ('rented', 'waiting_return')
        OR d.delivery_status = 'delivered'
    )";
} elseif ($status === 'completed') {
    $where[] = "(
        b.status = 'completed'
        OR d.delivery_status = 'returned'
    )";
}

if ($search !== '') {
    $where[] = "(
        b.booking_code LIKE ?
        OR m.name LIKE ?
        OR m.code LIKE ?
        OR u.name LIKE ?
        OR u.phone LIKE ?
    )";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$sql = "
    SELECT
        b.id,
        b.booking_code,
        b.status,
        b.start_at,
        b.end_at,
        b.total_price,
        b.paid_amount,
        b.late_minutes,
        b.late_fee_amount,
        b.damage_fee_amount,
        b.final_total,
        m.name AS motor_name,
        m.code AS motor_code,
        m.photo,
        u.name AS customer_name,
        u.phone,
        d.delivery_status,
        d.returned_at,
        COALESCE((
            SELECT SUM(dr.fee_amount)
            FROM damage_reports dr
            WHERE dr.booking_id = b.id
              AND dr.status IN ('approved', 'settled')
        ), 0) AS damage_total
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    INNER JOIN users u ON u.id = b.user_id
    LEFT JOIN deliveries d ON d.booking_id = b.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY b.start_at DESC, b.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Riwayat Penyewaan Motor — Admin';
include __DIR__ . '/../header.php';
?>

<style>
.rental-toolbar {
    display:grid;
    grid-template-columns:1fr 1.4fr auto;
    gap:16px;
    align-items:end;
    padding:24px;
    margin:22px 0;
    background:#fff;
    border:1px solid var(--line);
    border-radius:20px;
    box-shadow:var(--shadow-sm);
}
.rental-toolbar .field { margin:0; }
.rental-table td { vertical-align:top; }
.rental-bike {
    width:92px;height:66px;object-fit:contain;
    padding:5px;background:#f1f6f2;border-radius:12px;
    margin-bottom:8px;
}
.rental-status {
    display:inline-flex;align-items:center;
    padding:6px 11px;border-radius:999px;
    font-size:11px;font-weight:800;
    background:#e8f2ec;color:#17684f;
    white-space:nowrap;
}
.rental-status.done { background:#eaf0ff;color:#3656a6; }
.rental-cost { min-width:165px;line-height:1.85;font-size:12px; }
.rental-cost strong { color:var(--ink);font-size:13px; }
.rental-sub { color:var(--muted);font-size:12px; }
@media(max-width:850px) {
    .rental-toolbar { grid-template-columns:1fr; }
}
</style>

<div class="section admin-page" style="padding-top:35px">
    <span class="eyebrow">ADMIN · ARMADA</span>
    <h1 style="font-size:38px">Motor Sedang &amp; Sudah Disewa</h1>
    <p class="muted">Daftar booking yang sudah diserahkan kepada pelanggan atau telah selesai dikembalikan.</p>

    <div class="customer-admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="bookings.php">Booking</a>
        <a href="verifikasi_pelunasan.php">Verifikasi Pelunasan</a>
        <a href="deliveries.php">Antar/Kembali</a>
        <a class="active" href="rentals.php">Riwayat Sewa</a>
        <a href="damages.php">Kerusakan</a>
        <a href="reports.php">Laporan</a>
    </div>

    <form method="get" class="rental-toolbar">
        <div class="field">
            <label>Status penyewaan</label>
            <select name="status">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua</option>
                <option value="rented" <?= $status === 'rented' ? 'selected' : '' ?>>Sedang disewa</option>
                <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Selesai</option>
            </select>
        </div>
        <div class="field">
            <label>Cari motor, kode booking, atau pelanggan</label>
            <input name="q" value="<?= e($search) ?>" placeholder="Contoh: Honda Beat / AM-... / nama pelanggan">
        </div>
        <button class="btn" type="submit">Terapkan Filter</button>
    </form>

    <div class="table-wrap">
        <table class="rental-table">
            <thead>
                <tr>
                    <th>Motor</th>
                    <th>Pelanggan &amp; Booking</th>
                    <th>Jadwal Sewa</th>
                    <th>Pengembalian</th>
                    <th>Rincian Biaya</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="6" style="text-align:center;padding:36px">
                    Belum ada data penyewaan. Booking akan muncul di sini setelah status pengantaran menjadi <b>Sudah diserahkan</b>.
                </td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $sewa = (int)($r['total_price'] ?? 0);
                    $denda = (int)($r['late_fee_amount'] ?? 0);
                    $kerusakan = (int)($r['damage_total'] ?? 0);
                    $total = max((int)($r['final_total'] ?? 0), $sewa + $denda + $kerusakan);
                    $terbayar = (int)($r['paid_amount'] ?? 0);
                    $isDone = ($r['status'] === 'completed' || $r['delivery_status'] === 'returned');
                    $photo = motor_photo_url_local($r['photo'] ?? '');
                    ?>
                    <tr>
                        <td>
                            <?php if ($photo): ?>
                                <img class="rental-bike" src="../<?= e($photo) ?>" alt="<?= e($r['motor_name'] ?? 'Motor') ?>">
                            <?php endif; ?>
                            <b><?= e($r['motor_name'] ?? 'Motor dihapus') ?></b><br>
                            <span class="rental-sub"><?= e($r['motor_code'] ?? '-') ?></span>
                        </td>
                        <td>
                            <b><?= e($r['customer_name']) ?></b><br>
                            <span class="rental-sub"><?= e($r['phone'] ?? '-') ?></span><br>
                            <b><?= e($r['booking_code']) ?></b>
                        </td>
                        <td>
                            <?= e($r['start_at']) ?><br>
                            <span class="rental-sub">s/d</span><br>
                            <?= e($r['end_at']) ?>
                        </td>
                        <td>
                            <?php if (!empty($r['returned_at'])): ?>
                                <?= e(date('d-m-Y H:i', strtotime($r['returned_at']))) ?>
                            <?php else: ?>
                                <span class="rental-sub">Belum dikembalikan</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="rental-cost">
                                Sewa: <?= rupiah($sewa) ?><br>
                                Denda: <?= rupiah($denda) ?><br>
                                Kerusakan: <?= rupiah($kerusakan) ?><br>
                                <strong>Total: <?= rupiah($total) ?></strong><br>
                                Terbayar: <?= rupiah($terbayar) ?><br>
                                Sisa: <strong><?= rupiah(max(0, $total - $terbayar)) ?></strong>
                            </div>
                        </td>
                        <td>
                            <span class="rental-status <?= $isDone ? 'done' : '' ?>">
                                <?= $isDone ? 'Selesai' : 'Sedang disewa' ?>
                            </span>
                            <?php if ($r['status'] !== 'completed' && $r['delivery_status'] === 'returned'): ?>
                                <br><small class="rental-sub">Status booking perlu disinkronkan</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
