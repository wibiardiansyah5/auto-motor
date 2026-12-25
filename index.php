
<?php
require_once __DIR__ . '/../config.php';
require_admin();

// ======================================
// STATISTIK DASHBOARD
// ======================================

$counts = [
    'pending' => $pdo->query("
        SELECT COUNT(*)
        FROM bookings
        WHERE status = 'pending_verification'
    ")->fetchColumn(),

    'bookings' => $pdo->query("
        SELECT COUNT(*)
        FROM bookings
    ")->fetchColumn(),

    'customers' => $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'customer'
    ")->fetchColumn(),

    'revenue' => $pdo->query("
        SELECT COALESCE(SUM(paid_amount), 0)
        FROM bookings
    ")->fetchColumn(),

    'services' => $pdo->query("
        SELECT COUNT(*)
        FROM service_requests
    ")->fetchColumn(),

    'pending_services' => $pdo->query("
        SELECT COUNT(*)
        FROM service_requests
        WHERE status = 'pending'
    ")->fetchColumn()
];

// ======================================
// BOOKING TERBARU
// ======================================

$rows = $pdo->query("
    SELECT
        b.*,
        u.name AS customer,
        m.name AS motor_name
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    LEFT JOIN motors m ON m.id = b.motor_id
    ORDER BY b.created_at DESC
    LIMIT 8
")->fetchAll();

// ======================================
// PENGAJUAN LAYANAN TERBARU
// ======================================

$serviceRows = $pdo->query("
    SELECT
        s.*,
        u.name AS customer_name
    FROM service_requests s
    LEFT JOIN users u ON u.id = s.user_id
    ORDER BY s.created_at DESC
    LIMIT 5
")->fetchAll();

$pageTitle = 'Dashboard Admin';

include __DIR__ . '/../header.php';
?>

<style>
.admin-dashboard {
    padding-top: 35px;
    padding-bottom: 60px;
}

.admin-dashboard h1 {
    font-size: 38px;
    color: #19372e;
    margin: 10px 0;
}

.admin-dashboard .dashboard-description {
    color: #718078;
    margin-bottom: 25px;
    line-height: 1.7;
}

.admin-dashboard .admin-nav {
    display: flex;
    gap: 8px;
    padding: 8px;
    background: #fff;
    border: 1px solid #e2eae4;
    border-radius: 15px;
    margin-bottom: 28px;
    overflow-x: auto;
}

.admin-dashboard .admin-nav a {
    text-decoration: none;
    color: #68776f;
    font-size: 13px;
    font-weight: 600;
    padding: 12px 16px;
    border-radius: 9px;
    white-space: nowrap;
}

.admin-dashboard .admin-nav a.active,
.admin-dashboard .admin-nav a:hover {
    background: #176b50;
    color: #fff;
}

.admin-dashboard .dashboard-cards {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 35px;
}

.admin-dashboard .dash-card {
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 16px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(24,55,43,.04);
}

.admin-dashboard .dash-card span {
    color: #718078;
    font-size: 13px;
}

.admin-dashboard .dash-card strong {
    display: block;
    color: #203a30;
    font-size: 29px;
    margin-top: 10px;
}

.admin-dashboard .dash-card a {
    display: inline-block;
    margin-top: 12px;
    color: #176b50;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.admin-dashboard .dash-card a:hover {
    text-decoration: underline;
}

.admin-dashboard .dashboard-section {
    margin-top: 35px;
}

.admin-dashboard .dashboard-section h2 {
    font-size: 23px;
    color: #203a30;
    margin-bottom: 8px;
}

.admin-dashboard .section-description {
    color: #849188;
    font-size: 13px;
    margin-bottom: 18px;
}

.admin-dashboard .table-wrap {
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 15px;
    overflow-x: auto;
    box-shadow: 0 5px 20px rgba(24,55,43,.04);
}

.admin-dashboard table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.admin-dashboard th {
    background: #f3f7f3;
    color: #52645a;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .4px;
    text-align: left;
    padding: 17px;
    white-space: nowrap;
}

.admin-dashboard td {
    padding: 18px 17px;
    color: #52645a;
    font-size: 13px;
    border-top: 1px solid #edf1ed;
    vertical-align: middle;
}

.admin-dashboard td b {
    color: #203a30;
}

.admin-dashboard .muted {
    color: #849188;
    font-size: 12px;
    margin-top: 5px;
}

.admin-dashboard .status-label {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    background: #edf3ee;
    color: #52645a;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.admin-dashboard .status-pending {
    background: #fff4df;
    color: #a56b13;
}

.admin-dashboard .status-confirmed {
    background: #e5f5eb;
    color: #167447;
}

.admin-dashboard .status-rejected {
    background: #fdecec;
    color: #bb4545;
}

.admin-dashboard .empty-row {
    text-align: center;
    padding: 35px;
    color: #849188;
}

.admin-dashboard .view-all {
    color: #176b50;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
}

.admin-dashboard .view-all:hover {
    text-decoration: underline;
}

@media(max-width:850px) {
    .admin-dashboard .dashboard-cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width:550px) {
    .admin-dashboard .dashboard-cards {
        grid-template-columns: 1fr;
    }

    .admin-dashboard h1 {
        font-size: 30px;
    }
}
</style>

<div class="section admin-dashboard">

    <span class="eyebrow">PANEL PENGELOLA</span>

    <h1>Dashboard Admin</h1>

    <p class="dashboard-description">
        Pantau aktivitas penyewaan motor, pembayaran,
        pelanggan, serta layanan tambahan Auto Motor.
    </p>

    <!-- NAVIGASI ADMIN -->
    <div class="admin-nav">

        <a class="active" href="index.php">
            Dashboard
        </a>

        <a href="bookings.php">
            Booking 
        </a>

        <a href="verifikasi_pelunasan.php">
            Verifikasi Pelunasan
        </a>

        <a href="customers.php">
            Pelanggan
        </a>

        <a href="deliveries.php">
            Antar/Kembali
        </a>

        <a href="rentals.php">
            Riwayat Sewa
        </a>

        <a href="damages.php">
            Kerusakan
        </a>

        <a href="services.php?type=travel">
            Travel & Pindahan
        </a>

        <a href="reports.php">
            Laporan
        </a>

        <a href="settings.php">
            Pengaturan
        </a>

    </div>

    <!-- STATISTIK -->
    <div class="dashboard-cards">

        <div class="dash-card">
            <span>Menunggu Verifikasi Booking</span>
            <strong><?= (int) $counts['pending'] ?></strong>
            <a href="bookings.php">Lihat booking →</a>
        </div>

        <div class="dash-card">
            <span>Total Booking</span>
            <strong><?= (int) $counts['bookings'] ?></strong>
            <a href="bookings.php">Kelola booking →</a>
        </div>

        <div class="dash-card">
            <span>Total Pelanggan</span>
            <strong><?= (int) $counts['customers'] ?></strong>
            <a href="customers.php">Lihat pelanggan →</a>
        </div>

        <div class="dash-card">
            <span>Pembayaran Tercatat</span>
            <strong><?= rupiah($counts['revenue']) ?></strong>
            <a href="reports.php">Lihat laporan →</a>
        </div>

        <div class="dash-card">
            <span>Total Pengajuan Layanan</span>
            <strong><?= (int) $counts['services'] ?></strong>
            <a href="services.php?type=travel">Lihat pengajuan →</a>
        </div>

        <div class="dash-card">
            <span>Pengajuan Layanan Menunggu</span>
            <strong><?= (int) $counts['pending_services'] ?></strong>
            <a href="services.php?type=travel">Konfirmasi layanan →</a>
        </div>

    </div>

    <!-- BOOKING TERBARU -->
    <div class="dashboard-section">

        <h2>Booking Terbaru</h2>

        <p class="section-description">
            Daftar delapan transaksi booking terbaru pelanggan.
        </p>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Kode Booking</th>
                        <th>Pelanggan</th>
                        <th>Motor</th>
                        <th>Jadwal Mulai</th>
                        <th>Total Harga</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$rows): ?>

                        <tr>
                            <td colspan="6" class="empty-row">
                                Belum ada data booking.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($rows as $r): ?>

                            <?php
                            $bookingStatus = $r['status'];

                            $bookingClass = 'status-label';

                            if ($bookingStatus === 'pending_verification') {
                                $bookingClass .= ' status-pending';
                            } elseif (
                                in_array(
                                    $bookingStatus,
                                    ['confirmed', 'rented', 'completed'],
                                    true
                                )
                            ) {
                                $bookingClass .= ' status-confirmed';
                            } elseif ($bookingStatus === 'cancelled') {
                                $bookingClass .= ' status-rejected';
                            }
                            ?>

                            <tr>

                                <td>
                                    <b><?= e($r['booking_code']) ?></b>
                                </td>

                                <td>
                                    <?= e($r['customer']) ?>
                                </td>

                                <td>
                                    <?= e($r['motor_name'] ?? '-') ?>
                                </td>

                                <td>
                                    <?= e($r['start_at']) ?>
                                </td>

                                <td>
                                    <?= rupiah($r['total_price']) ?>
                                </td>

                                <td>
                                    <span class="<?= e($bookingClass) ?>">
                                        <?= e(str_replace(
                                            '_',
                                            ' ',
                                            $bookingStatus
                                        )) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- PENGAJUAN LAYANAN TERBARU -->
    <div class="dashboard-section">

        <h2>Pengajuan Travel & Pindahan Terbaru</h2>

        <p class="section-description">
            Pantau pengajuan layanan tambahan dari pelanggan.
        </p>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Kode Pengajuan</th>
                        <th>Pelanggan</th>
                        <th>Jenis Layanan</th>
                        <th>Jadwal</th>
                        <th>Tarif</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$serviceRows): ?>

                        <tr>
                            <td colspan="6" class="empty-row">
                                Belum ada pengajuan layanan.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($serviceRows as $s): ?>

                            <?php
                            $serviceStatus = $s['status'] ?? 'pending';

                            $serviceClass = 'status-label';

                            if ($serviceStatus === 'pending') {
                                $serviceClass .= ' status-pending';
                            } elseif ($serviceStatus === 'confirmed') {
                                $serviceClass .= ' status-confirmed';
                            } elseif ($serviceStatus === 'rejected') {
                                $serviceClass .= ' status-rejected';
                            }
                            ?>

                            <tr>

                                <td>
                                    <b><?= e($s['request_code']) ?></b>
                                </td>

                                <td>
                                    <?= e($s['customer_name'] ?? '-') ?>
                                </td>

                                <td>
                                    <?= $s['service_type'] === 'travel'
                                        ? 'Travel'
                                        : 'Pindahan Kost' ?>
                                </td>

                                <td>
                                    <?= e($s['service_at']) ?>
                                </td>

                                <td>
                                    <?= $s['quote_amount'] !== null
                                        ? rupiah($s['quote_amount'])
                                        : 'Belum ditentukan' ?>
                                </td>

                                <td>
                                    <span class="<?= e($serviceClass) ?>">
                                        <?= e(str_replace(
                                            '_',
                                            ' ',
                                            $serviceStatus
                                        )) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div style="text-align:right;margin-top:15px">
            <a class="view-all" href="services.php?type=travel">
                Kelola semua pengajuan layanan →
            </a>
        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    setInterval(function () {
        window.location.reload();
    }, 10000);
});
</script>

<?php include __DIR__ . '/../footer.php'; ?>
