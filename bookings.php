<?php
require_once __DIR__ . '/../config.php';
require_admin();

$allowed = [
    'pending_verification',
    'confirmed',
    'rented',
    'completed',
    'cancelled'
];

$statusLabels = [
    'pending_verification' => 'Menunggu Verifikasi',
    'confirmed' => 'DP Terverifikasi',
    'rented' => 'Sedang Disewa',
    'completed' => 'Selesai',
    'cancelled' => 'Dibatalkan'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    try {
        $pdo->beginTransaction();

        $q = $pdo->prepare(
            'SELECT * FROM bookings WHERE id = ? FOR UPDATE'
        );
        $q->execute([$id]);
        $booking = $q->fetch();

        if (!$booking) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }

        if ($action === 'verify_dp' || $action === 'reject_dp') {
            $q = $pdo->prepare("
                SELECT *
                FROM payments
                WHERE booking_id = ?
                  AND payment_type = 'dp'
                  AND status = 'pending'
                ORDER BY id DESC
                LIMIT 1
                FOR UPDATE
            ");
            $q->execute([$id]);
            $payment = $q->fetch();

            if (!$payment || empty($payment['proof_path'])) {
                throw new RuntimeException(
                    'Bukti transfer DP belum tersedia atau sudah diproses.'
                );
            }

            if ($action === 'verify_dp') {
                $q = $pdo->prepare("
                    UPDATE payments
                    SET status = 'verified', paid_at = NOW()
                    WHERE id = ? AND status = 'pending'
                ");
                $q->execute([$payment['id']]);

                if ($q->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Pembayaran sudah diproses sebelumnya.'
                    );
                }

                $newPaid = (int) $booking['paid_amount']
                    + (int) $payment['amount'];

                $paymentStatus = $newPaid >= (int) $booking['total_price']
                    ? 'paid'
                    : 'partially_paid';

                $q = $pdo->prepare("
                    UPDATE bookings
                    SET paid_amount = ?,
                        payment_status = ?,
                        status = 'confirmed'
                    WHERE id = ?
                ");
                $q->execute([$newPaid, $paymentStatus, $id]);

                flash('DP berhasil diverifikasi. Booking dikonfirmasi.');
            } else {
                $q = $pdo->prepare("
                    UPDATE payments
                    SET status = 'failed',
                        notes = 'Bukti transfer ditolak admin'
                    WHERE id = ? AND status = 'pending'
                ");
                $q->execute([$payment['id']]);

                $q = $pdo->prepare("
                    UPDATE bookings
                    SET payment_status = 'unpaid',
                        status = 'pending_verification'
                    WHERE id = ?
                ");
                $q->execute([$id]);

                flash('Bukti transfer ditolak. Pelanggan perlu mengunggah bukti baru.');
            }
        } elseif ($action === 'status') {
            $status = $_POST['status'] ?? '';

            if (!in_array($status, $allowed, true)) {
                throw new RuntimeException('Status booking tidak valid.');
            }

            if ($status === 'confirmed') {
                $q = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM payments
                    WHERE booking_id = ?
                      AND payment_type = 'dp'
                      AND status = 'verified'
                ");
                $q->execute([$id]);

                if ((int) $q->fetchColumn() === 0) {
                    throw new RuntimeException(
                        'Verifikasi DP terlebih dahulu sebelum mengonfirmasi booking.'
                    );
                }
            }

            $q = $pdo->prepare(
                'UPDATE bookings SET status = ? WHERE id = ?'
            );
            $q->execute([$status, $id]);

            flash('Status booking diperbarui.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash(
            $ex instanceof PDOException
                ? 'Database gagal memproses permintaan.'
                : $ex->getMessage(),
            'error'
        );
    }

    header('Location: bookings.php');
    exit;
}

$rows = $pdo->query("
    SELECT
        b.*,
        u.name AS customer,
        u.email,
        u.phone,
        u.university,
        u.nim,
        m.name AS motor_name,
        p.id AS payment_id,
        p.amount AS payment_amount,
        p.status AS dp_status,
        p.proof_path,
        p.created_at AS payment_created_at
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    LEFT JOIN motors m ON m.id = b.motor_id
    LEFT JOIN payments p ON p.id = (
        SELECT p2.id
        FROM payments p2
        WHERE p2.booking_id = b.id
          AND p2.payment_type = 'dp'
        ORDER BY p2.id DESC
        LIMIT 1
    )
    ORDER BY b.created_at DESC
")->fetchAll();

$pageTitle = 'Booking Admin';
include __DIR__ . '/../header.php';
?>

<style>
.booking-page {
    padding-top: 35px;
    padding-bottom: 60px;
}

.booking-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 28px;
    flex-wrap: wrap;
}

.booking-heading h1 {
    font-size: clamp(28px, 4vw, 38px);
    margin: 8px 0;
    color: #19372e;
    letter-spacing: -1.2px;
}

.booking-heading p {
    color: #718078;
    margin: 0;
    font-size: 14px;
}

.booking-total {
    padding: 12px 18px;
    border-radius: 12px;
    background: #eaf4ee;
    color: #176b50;
    font-weight: 700;
    font-size: 14px;
}

.booking-admin-nav {
    display: flex;
    gap: 8px;
    padding: 8px;
    background: #fff;
    border: 1px solid #e2eae4;
    border-radius: 15px;
    margin-bottom: 25px;
    overflow-x: auto;
}

.booking-admin-nav a {
    text-decoration: none;
    color: #68776f;
    font-size: 13px;
    font-weight: 600;
    padding: 11px 16px;
    border-radius: 9px;
    white-space: nowrap;
    transition: .2s;
}

.booking-admin-nav a:hover {
    background: #f0f6f1;
    color: #176b50;
}

.booking-admin-nav a.active {
    background: #176b50;
    color: #fff;
}

.booking-table-card {
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 17px;
    overflow: hidden;
    box-shadow: 0 8px 30px rgba(24, 55, 43, .055);
}

.booking-table-top {
    padding: 21px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid #edf1ed;
}

.booking-table-top h3 {
    margin: 0;
    font-size: 17px;
    color: #203a30;
}

.booking-table-top span {
    color: #87938c;
    font-size: 12px;
}

.booking-table-scroll {
    width: 100%;
    overflow-x: auto;
}

.booking-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
    border-spacing: 0;
}

.booking-table thead th {
    padding: 16px 20px;
    background: #f5f8f5;
    color: #63756a;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .7px;
    text-align: left;
    border-bottom: 1px solid #e6ede7;
    white-space: nowrap;
}

.booking-table tbody td {
    padding: 23px 20px;
    border-bottom: 1px solid #edf1ed;
    vertical-align: top;
    color: #4e6257;
    font-size: 13px;
    line-height: 1.8;
}

.booking-table tbody tr:last-child td {
    border-bottom: none;
}

.booking-table tbody tr {
    transition: background .2s;
}

.booking-table tbody tr:hover {
    background: #fbfdfb;
}

.booking-code {
    display: block;
    font-size: 14px;
    font-weight: 800;
    color: #20392f;
    margin-bottom: 7px;
}

.booking-customer {
    display: block;
    font-size: 14px;
    font-weight: 700;
    color: #344b40;
}

.booking-subtext {
    display: block;
    color: #829087;
    font-size: 12px;
    line-height: 1.8;
}

.booking-motor {
    display: block;
    font-size: 14px;
    font-weight: 700;
    color: #344b40;
    margin-bottom: 5px;
}

.booking-date {
    color: #7a8980;
    font-size: 12px;
    white-space: nowrap;
}

.booking-finance {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.booking-finance span {
    color: #75847b;
    font-size: 12px;
}

.booking-finance strong {
    color: #30483c;
    font-size: 13px;
    font-weight: 700;
}

.booking-finance .paid-value {
    color: #176b50;
}

.booking-payment-status {
    display: inline-flex;
    align-items: center;
    width: fit-content;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
    text-transform: capitalize;
    margin-bottom: 8px;
}

.payment-verified {
    color: #176b50;
    background: #e7f5ec;
}

.payment-pending {
    color: #a56a12;
    background: #fff4df;
}

.payment-failed {
    color: #b33d3d;
    background: #fdeaea;
}

.payment-other {
    color: #65736a;
    background: #edf1ed;
}

.booking-proof-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #176b50;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    margin-top: 7px;
}

.booking-proof-link:hover {
    color: #0d4936;
    text-decoration: underline;
}

.booking-action-form {
    margin-top: 10px;
}

.booking-action-form button {
    width: 100%;
    border: none;
    border-radius: 8px;
    padding: 9px 12px;
    background: #176b50;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.booking-action-form button:hover {
    background: #10553e;
    transform: translateY(-1px);
}

.booking-action-form.reject button {
    background: #fff;
    color: #b74747;
    border: 1px solid #f0d5d5;
}

.booking-action-form.reject button:hover {
    background: #fff0f0;
}

.booking-status-badge {
    display: inline-flex;
    align-items: center;
    width: fit-content;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
    margin-bottom: 12px;
}

.status-pending {
    color: #a56a12;
    background: #fff4df;
}

.status-confirmed {
    color: #176b50;
    background: #e7f5ec;
}

.status-rented {
    color: #2366a0;
    background: #e9f2fb;
}

.status-completed {
    color: #5f6870;
    background: #edf0f2;
}

.status-cancelled {
    color: #b33d3d;
    background: #fdeaea;
}

.booking-status-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 155px;
}

.booking-status-form select {
    width: 100%;
    min-width: 0;
    padding: 10px 11px;
    border: 1px solid #dce5de;
    border-radius: 8px;
    background: #fff;
    color: #405449;
    font-size: 12px;
    outline: none;
}

.booking-status-form select:focus {
    border-color: #176b50;
    box-shadow: 0 0 0 3px rgba(23,107,80,.09);
}

.booking-status-form button {
    width: 100%;
    border: none;
    border-radius: 8px;
    padding: 10px;
    background: #176b50;
    color: #fff;
    font-weight: 700;
    font-size: 12px;
    cursor: pointer;
    transition: .2s;
}

.booking-status-form button:hover {
    background: #10553e;
}

.booking-empty {
    text-align: center;
    padding: 55px 20px !important;
    color: #829087 !important;
}

@media (max-width: 768px) {
    .booking-page {
        padding-top: 22px;
    }

    .booking-heading {
        align-items: flex-start;
    }

    .booking-heading h1 {
        font-size: 28px;
    }

    .booking-admin-nav {
        border-radius: 12px;
    }

    .booking-table-top {
        padding: 17px;
    }
}
</style>

<div class="section booking-page">

    <div class="booking-heading">
        <div>
            <span class="eyebrow">PENGELOLAAN ADMIN</span>
            <h1>Booking & Verifikasi DP</h1>
            <p>Kelola pemesanan, pembayaran, dan status penyewaan motor.</p>
        </div>

        <div class="booking-total">
            <?= count($rows) ?> Total Booking
        </div>
    </div>

    <div class="booking-admin-nav">
        <a href="index.php">Dashboard</a>
        <a class="active" href="bookings.php">Booking</a>
        <a href="verifikasi_pelunasan.php">Verifikasi Pelunasan</a>
        <a href="customers.php">Pelanggan</a>
        <a href="deliveries.php">Antar/Kembali</a>
        <a href="rentals.php">Riwayat Sewa</a>
        <a href="damages.php">Kerusakan</a>
        <a href="services.php">Travel & Pindahan</a>
        <a href="reports.php">Laporan</a>
        <a href="settings.php">Pengaturan</a>
    </div>

    <div class="booking-table-card">

        <div class="booking-table-top">
            <h3>Daftar Booking Pelanggan</h3>
            <span>Data pemesanan terbaru</span>
        </div>

        <div class="booking-table-scroll">

            <table class="booking-table">

                <thead>
                    <tr>
                        <th>Booking / Pelanggan</th>
                        <th>Motor / Jadwal</th>
                        <th>Total / DP</th>
                        <th>Bukti / Pembayaran</th>
                        <th>Status Booking</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($rows as $r): ?>

                    <?php
                    $statusClass = [
                        'pending_verification' => 'status-pending',
                        'confirmed' => 'status-confirmed',
                        'rented' => 'status-rented',
                        'completed' => 'status-completed',
                        'cancelled' => 'status-cancelled'
                    ][$r['status']] ?? 'status-completed';

                    $paymentClass = [
                        'verified' => 'payment-verified',
                        'pending' => 'payment-pending',
                        'failed' => 'payment-failed'
                    ][$r['dp_status'] ?? ''] ?? 'payment-other';
                    ?>

                    <tr>

                        <td>
                            <span class="booking-code">
                                <?= e($r['booking_code']) ?>
                            </span>

                            <span class="booking-customer">
                                <?= e($r['customer']) ?>
                            </span>

                            <span class="booking-subtext">
                                <?= e($r['university'] ?? '-') ?>
                            </span>

                            <span class="booking-subtext">
                                <?= e($r['phone'] ?? '-') ?>
                            </span>
                        </td>

                        <td>
                            <span class="booking-motor">
                                <?= e($r['motor_name'] ?? '-') ?>
                            </span>

                            <span class="booking-date">
                                <?= e($r['start_at']) ?>
                            </span>

                            <br>

                            <span class="booking-date">
                                s/d <?= e($r['end_at']) ?>
                            </span>
                        </td>

                        <td>
                            <div class="booking-finance">

                                <span>Total biaya</span>
                                <strong>
                                    <?= rupiah($r['total_price']) ?>
                                </strong>

                                <span>Nominal DP</span>
                                <strong>
                                    <?= rupiah($r['dp_amount']) ?>
                                </strong>

                                <span>Sudah terbayar</span>
                                <strong class="paid-value">
                                    <?= rupiah($r['paid_amount']) ?>
                                </strong>

                            </div>
                        </td>

                        <td>

                            <?php if (!empty($r['payment_id'])): ?>

                                <span class="booking-payment-status <?= $paymentClass ?>">
                                    <?= e($r['dp_status']) ?>
                                </span>

                                <div class="booking-finance">
                                    <span>Nominal pembayaran</span>
                                    <strong>
                                        <?= rupiah($r['payment_amount']) ?>
                                    </strong>
                                </div>

                                <?php if (!empty($r['proof_path'])): ?>

                                    <a
                                        class="booking-proof-link"
                                        href="payment_proof.php?id=<?= (int)$r['payment_id'] ?>"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <span>↗</span>
                                        Lihat bukti transfer
                                    </a>

                                <?php else: ?>

                                    <span class="booking-subtext">
                                        Belum ada bukti
                                    </span>

                                <?php endif; ?>

                                <?php if (
                                    $r['dp_status'] === 'pending'
                                    && !empty($r['proof_path'])
                                ): ?>

                                    <form method="post" class="booking-action-form">

                                        <input
                                            type="hidden"
                                            name="csrf"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$r['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="verify_dp"
                                        >

                                        <button type="submit">
                                            ✓ Verifikasi DP
                                        </button>

                                    </form>

                                    <form
                                        method="post"
                                        class="booking-action-form reject"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$r['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reject_dp"
                                        >

                                        <button
                                            type="submit"
                                            onclick="return confirm('Tolak bukti transfer ini?')"
                                        >
                                            ✕ Tolak DP
                                        </button>

                                    </form>

                                <?php endif; ?>

                            <?php else: ?>

                                <span class="booking-subtext">
                                    Belum ada pembayaran DP
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <span class="booking-status-badge <?= $statusClass ?>">
                                <?= e($statusLabels[$r['status']] ?? str_replace('_', ' ', $r['status'])) ?>
                            </span>

                            <form
                                method="post"
                                class="booking-status-form"
                            >

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= e(csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$r['id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="status"
                                >

                                <select name="status">

                                    <?php foreach ($allowed as $s): ?>

                                        <option
                                            value="<?= e($s) ?>"
                                            <?= $r['status'] === $s ? 'selected' : '' ?>
                                        >
                                            <?= e($statusLabels[$s]) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <button type="submit">
                                    Simpan Status
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="5" class="booking-empty">
                            Belum ada booking pelanggan.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>
    </div>

</div>

<?php include __DIR__ . '/../footer.php'; ?>