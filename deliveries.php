
<?php
require_once __DIR__ . '/../config.php';
require_admin();

/*
|--------------------------------------------------------------------------
| PROSES SIMPAN DATA PENGANTARAN DAN PENGEMBALIAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);

    $deliveryStatus = $_POST['delivery_status'] ?? 'not_scheduled';
    $staff = trim($_POST['staff_name'] ?? '');
    $deliveryAt = trim($_POST['delivery_at'] ?? '');
    $returnedAt = trim($_POST['returned_at'] ?? '');
    $conditionOut = trim($_POST['condition_out'] ?? '');
    $conditionIn = trim($_POST['condition_in'] ?? '');
    $ktmStatus = $_POST['ktm_status'] ?? 'not_delivered';
    $validKtm = ['not_delivered','handed_over','returned'];

    $validStatuses = [
        'not_scheduled',
        'scheduled',
        'on_the_way',
        'delivered',
        'returned'
    ];

    if ($id <= 0 || !in_array($deliveryStatus, $validStatuses, true) || !in_array($ktmStatus, $validKtm, true)) {
        flash('Data pengantaran tidak valid.');
        header('Location: deliveries.php');
        exit;
    }

    $dateValid = static function ($value) {
        if ($value === '') {
            return true;
        }

        $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);

        return $date && $date->format('Y-m-d\TH:i') === $value;
    };

    if (!$dateValid($deliveryAt) || !$dateValid($returnedAt)) {
        flash('Format tanggal atau waktu tidak valid.');
        header('Location: deliveries.php');
        exit;
    }

    // Pastikan booking dan data pengantarannya benar-benar tersedia.
    $q = $pdo->prepare(
        'SELECT b.id, b.status, b.motor_id, b.end_at, d.delivery_status, d.ktm_status
         FROM bookings b
         JOIN deliveries d ON d.booking_id = b.id
         WHERE b.id = ?
         LIMIT 1'
    );
    $q->execute([$id]);
    $booking = $q->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        flash('Data booking atau pengantaran tidak ditemukan.');
        header('Location: deliveries.php');
        exit;
    }

    // KTM fisik tidak boleh ditandai kembali sebelum pernah diserahkan.
    if (
        $ktmStatus === 'returned'
        && !in_array($booking['ktm_status'], ['handed_over', 'returned'], true)
    ) {
        flash('KTM harus berstatus sudah diserahkan sebelum dicatat dikembalikan.');
        header('Location: deliveries.php');
        exit;
    }

    // Pengembalian hanya bisa dicatat setelah motor diserahkan.
    if (
        $deliveryStatus === 'returned'
        && $booking['delivery_status'] !== 'delivered'
        && $booking['delivery_status'] !== 'returned'
    ) {
        flash('Motor harus berstatus sudah diserahkan sebelum dikembalikan.');
        header('Location: deliveries.php');
        exit;
    }

    // Data pengembalian harus lengkap.
    if (
        $deliveryStatus === 'returned'
        && ($returnedAt === '' || $conditionIn === '')
    ) {
        flash('Isi waktu pengembalian dan kondisi motor saat kembali.');
        header('Location: deliveries.php');
        exit;
    }

    // Motor hanya boleh diserahkan jika booking sudah dikonfirmasi
    // atau memang sedang dalam proses penyewaan.
    if (
        $deliveryStatus === 'delivered'
        && !in_array($booking['status'], ['confirmed', 'waiting_delivery', 'rented'], true)
    ) {
        flash('Booking belum siap untuk pengantaran.');
        header('Location: deliveries.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $q = $pdo->prepare(
            "UPDATE deliveries
             SET delivery_status = ?,
                 ktm_status = ?,
                 ktm_handed_at = CASE WHEN ? = 'handed_over' AND ktm_handed_at IS NULL THEN NOW() ELSE ktm_handed_at END,
                 ktm_returned_at = CASE WHEN ? = 'returned' AND ktm_returned_at IS NULL THEN NOW() ELSE ktm_returned_at END,
                 staff_name = ?,
                 delivery_at = ?,
                 condition_out = ?,
                 condition_in = ?,
                 returned_at = ?
             WHERE booking_id = ?"
        );

        $q->execute([
            $deliveryStatus,
            $ktmStatus,
            $ktmStatus,
            $ktmStatus,
            $staff !== '' ? $staff : null,
            $deliveryAt !== '' ? str_replace('T', ' ', $deliveryAt) . ':00' : null,
            $conditionOut !== '' ? $conditionOut : null,
            $conditionIn !== '' ? $conditionIn : null,
            $returnedAt !== '' ? str_replace('T', ' ', $returnedAt) . ':00' : null,
            $id
        ]);

        if ($deliveryStatus === 'delivered') {
            $q = $pdo->prepare(
                "UPDATE bookings
                 SET status = 'rented'
                 WHERE id = ?
                   AND status IN ('confirmed', 'waiting_delivery', 'rented')"
            );
            $q->execute([$id]);
        } elseif ($deliveryStatus === 'returned') {
            $q = $pdo->prepare(
                "UPDATE bookings SET status = 'completed'
                 WHERE id = ? AND status IN ('rented', 'waiting_return', 'completed')"
            );
            $q->execute([$id]);

            // Hitung denda satu kali dari waktu aktual pengembalian.
            $actual = new DateTimeImmutable(str_replace('T', ' ', $returnedAt) . ':00');
            $scheduled = new DateTimeImmutable($booking['end_at']);
            $tolerance = max(0, (int) setting('late_tolerance_minutes', '20'));
            $lateMinutes = max(0, (int) floor(($actual->getTimestamp() - $scheduled->getTimestamp()) / 60) - $tolerance);
            $lateHours = $lateMinutes > 0 ? (int) ceil($lateMinutes / 60) : 0;
            $lateFee = $lateHours * max(0, (int) setting('late_fee_per_hour', '0'));

            $q = $pdo->prepare("UPDATE bookings SET late_minutes=?, late_fee_amount=?, final_total=total_price+?+damage_fee_amount WHERE id=?");
            $q->execute([$lateMinutes, $lateFee, $lateFee, $id]);
        }

        $pdo->commit();

        flash('Data pengantaran dan pengembalian berhasil disimpan.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Delivery update error: ' . $e->getMessage());
        flash('Data gagal disimpan. Periksa log error PHP.');
    }

    header('Location: deliveries.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA PENGANTARAN
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        d.*,
        b.id AS booking_id,
        b.booking_code,
        b.status AS booking_status,
        b.start_at,
        b.end_at,
        b.late_minutes,
        b.late_fee_amount,
        b.total_price,
        b.paid_amount,
        u.name AS customer,
        u.phone,
        m.name AS motor_name
    FROM deliveries d
    JOIN bookings b ON b.id = d.booking_id
    JOIN users u ON u.id = b.user_id
    LEFT JOIN motors m ON m.id = b.motor_id
    ORDER BY b.start_at DESC
";

$rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

$statusLabels = [
    'not_scheduled' => 'Belum dijadwalkan',
    'scheduled'     => 'Terjadwal',
    'on_the_way'    => 'Sedang diantar',
    'delivered'     => 'Sudah diserahkan',
    'returned'      => 'Sudah dikembalikan'
];

$pageTitle = 'Pengantaran dan Pengembalian';
include __DIR__ . '/../header.php';
?>

<style>
   .customer-admin-nav {
    display: flex;
    gap: 8px;
    padding: 8px;
    background: #fff;
    border: 1px solid #e2eae4;
    border-radius: 15px;
    margin-bottom: 25px;
    overflow-x: auto;
}

.customer-admin-nav a {
    text-decoration: none;
    color: #68776f;
    font-size: 13px;
    font-weight: 600;
    padding: 11px 16px;
    border-radius: 9px;
    white-space: nowrap;
    transition: .2s;
}

.customer-admin-nav a:hover {
    background: #f0f6f1;
    color: #176b50;
}

.customer-admin-nav a.active {
    background: #176b50;
    color: #fff;
} 
</style>

<div class="section" style="padding-top:35px">
    <span class="eyebrow">OPERASIONAL</span>
    <h1 style="font-size:38px">Pengantaran & Pengembalian</h1>

    <p class="note">
        Kelola jadwal pengantaran, petugas, penyerahan motor,
        serta kondisi motor ketika dikembalikan.
    </p>

    <div class="customer-admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="bookings.php">Booking</a>
            <a href="verifikasi_pelunasan.php">
            Verifikasi Pelunasan
        </a>
        <a href="customers.php">Pelanggan</a>
        <a class="active" href="deliveries.php">Antar/Kembali</a>
        <a href="rentals.php">Riwayat Sewa</a>
        <a href="damages.php">Kerusakan</a>
         <a href="services.php?type=travel">
            Travel & Pindahan
        </a>
        <a href="reports.php">Laporan</a>
        <a href="settings.php">Pengaturan</a>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Booking & Pelanggan</th>
                    <th>Alamat Pengantaran</th>
                    <th>Jadwal & Petugas</th>
                    <th>Kondisi Motor</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="6" style="text-align:center;padding:30px">
                        Belum ada data pengantaran.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <form method="post">
                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= e(csrf_token()) ?>"
                            >
                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int) $r['booking_id'] ?>"
                            >

                            <td>
                                <strong><?= e($r['booking_code']) ?></strong>
                                <br><?= e($r['customer']) ?>
                                <br><small><?= e($r['phone'] ?? '-') ?></small>
                                <br><strong><?= e($r['motor_name'] ?? '-') ?></strong>
                                <br><small>Booking: <?= e($r['booking_status']) ?></small>
                            </td>

                            <td>
                                <?= e($r['delivery_address'] ?? '-') ?>
                                <br>
                                <small>
                                    Mulai: <?= e($r['start_at'] ?? '-') ?>
                                </small>
                                <br>
                                <small>
                                    Selesai: <?= e($r['end_at'] ?? '-') ?>
                                </small>
                            </td>

                            <td>
                                <div class="field">
                                    <label>Jadwal pengantaran</label>
                                    <input
                                        type="datetime-local"
                                        name="delivery_at"
                                        value="<?= e(
                                            !empty($r['delivery_at'])
                                                ? date('Y-m-d\TH:i', strtotime($r['delivery_at']))
                                                : ''
                                        ) ?>"
                                    >
                                </div>

                                <div class="field">
                                    <label>Nama petugas</label>
                                    <input
                                        type="text"
                                        name="staff_name"
                                        maxlength="100"
                                        value="<?= e($r['staff_name'] ?? '') ?>"
                                        placeholder="Nama petugas"
                                    >
                                </div>

                                <div class="field">
                                    <label>Waktu pengembalian</label>
                                    <input
                                        type="datetime-local"
                                        name="returned_at"
                                        value="<?= e(
                                            !empty($r['returned_at'])
                                                ? date('Y-m-d\TH:i', strtotime($r['returned_at']))
                                                : ''
                                        ) ?>"
                                    >
                                </div>
                            </td>

                            <td>
                                <div class="field">
                                    <label>Kondisi saat diserahkan</label>
                                    <textarea
                                        name="condition_out"
                                        rows="2"
                                        maxlength="2000"
                                        placeholder="Contoh: motor bersih, lampu normal"
                                    ><?= e($r['condition_out'] ?? '') ?></textarea>
                                </div>

                                <div class="field">
                                    <label>Kondisi saat dikembalikan</label>
                                    <textarea
                                        name="condition_in"
                                        rows="2"
                                        maxlength="2000"
                                        placeholder="Catat kondisi atau kerusakan"
                                    ><?= e($r['condition_in'] ?? '') ?></textarea>
                                </div>
                            </td>

                            <td>
                                <div class="field">
                                    <label>Status KTM fisik</label>
                                    <select name="ktm_status" required>
                                        <option value="not_delivered" <?= ($r['ktm_status'] ?? 'not_delivered') === 'not_delivered' ? 'selected' : '' ?>>Belum diserahkan</option>
                                        <option value="handed_over" <?= ($r['ktm_status'] ?? '') === 'handed_over' ? 'selected' : '' ?>>Sudah diserahkan</option>
                                        <option value="returned" <?= ($r['ktm_status'] ?? '') === 'returned' ? 'selected' : '' ?>>Sudah dikembalikan</option>
                                    </select>
                                    <small>Penyerahan KTM fisik dicatat terpisah dari file KTM yang diunggah.</small>
                                    <?php if (!empty($r['ktm_handed_at'])): ?><small>Diserahkan: <?= e($r['ktm_handed_at']) ?></small><?php endif; ?>
                                    <?php if (!empty($r['ktm_returned_at'])): ?><small>Dikembalikan: <?= e($r['ktm_returned_at']) ?></small><?php endif; ?>
                                </div>
                                <div class="field">
                                    <label>Status pengantaran motor</label>
                                <select name="delivery_status" required>
                                    <?php foreach ($statusLabels as $value => $label): ?>
                                        <option
                                            value="<?= e($value) ?>"
                                            <?= ($r['delivery_status'] ?? 'not_scheduled') === $value
                                                ? 'selected'
                                                : '' ?>
                                        >
                                            <?= e($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="note" style="margin-top:10px">
                                    Biaya sewa: <?= rupiah($r['total_price']) ?><br>
                                    Denda: <?= rupiah($r['late_fee_amount'] ?? 0) ?><br>
                                    Total tagihan: <?= rupiah($r['total_price'] + ($r['late_fee_amount'] ?? 0)) ?><br>
                                    Terbayar: <?= rupiah($r['paid_amount']) ?>
                                </div>
                            </td>

                            <td>
                                <button class="small-btn" type="submit">
                                    Simpan
                                </button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
