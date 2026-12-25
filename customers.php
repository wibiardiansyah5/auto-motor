
<?php

require_once __DIR__ . '/../config.php';
require_admin();

// Ambil data pelanggan dan jumlah booking masing-masing.
$rows = $pdo->query("
    SELECT
        u.*,
        COUNT(b.id) AS bookings_count
    FROM users u
    LEFT JOIN bookings b ON b.user_id = u.id
    WHERE u.role = 'customer'
    GROUP BY u.id
    ORDER BY u.created_at DESC
")->fetchAll();

$pageTitle = 'Pelanggan Admin';

include __DIR__ . '/../header.php';
?>

<style>
/* =====================================
   ADMIN PELANGGAN - PROFESSIONAL DESIGN
===================================== */

.customer-page {
    padding-top: 35px;
    padding-bottom: 60px;
}

.customer-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 28px;
}

.customer-heading h1 {
    font-size: clamp(28px, 4vw, 38px);
    color: #19372e;
    letter-spacing: -1px;
    margin: 8px 0;
}

.customer-heading p {
    color: #7b8980;
    font-size: 14px;
    margin: 0;
}

.customer-total {
    background: #eaf4ee;
    color: #176b50;
    border-radius: 12px;
    padding: 12px 18px;
    font-size: 13px;
    font-weight: 800;
}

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

.customer-table-card {
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 17px;
    overflow: hidden;
    box-shadow: 0 8px 30px rgba(24, 55, 43, .055);
}

.customer-table-header {
    padding: 21px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid #edf1ed;
}

.customer-table-header h3 {
    margin: 0;
    font-size: 17px;
    color: #203a30;
}

.customer-table-header span {
    color: #87938c;
    font-size: 12px;
}

.customer-table-scroll {
    width: 100%;
    overflow-x: auto;
}

.customer-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.customer-table thead th {
    padding: 16px 22px;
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

.customer-table tbody td {
    padding: 21px 22px;
    border-bottom: 1px solid #edf1ed;
    vertical-align: middle;
    color: #4e6257;
    font-size: 13px;
}

.customer-table tbody tr:last-child td {
    border-bottom: none;
}

.customer-table tbody tr {
    transition: background .2s;
}

.customer-table tbody tr:hover {
    background: #fbfdfb;
}

.customer-name {
    display: block;
    color: #263e32;
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 4px;
}

.customer-id {
    font-size: 11px;
    color: #9aa69e;
}

.customer-contact {
    display: flex;
    flex-direction: column;
    gap: 7px;
    max-width: 280px;
}

.customer-email {
    color: #435b4d;
    font-size: 12px;
    overflow-wrap: anywhere;
    line-height: 1.6;
}

.customer-phone {
    color: #7b8980;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.customer-campus {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #43594d;
    line-height: 1.6;
    max-width: 220px;
}



.customer-booking-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 36px;
    height: 32px;
    padding: 0 10px;
    border-radius: 9px;
    background: #e8f4ed;
    color: #176b50;
    font-size: 13px;
    font-weight: 800;
}

.customer-date {
    color: #748279;
    font-size: 12px;
    white-space: nowrap;
}

.customer-empty {
    text-align: center;
    padding: 55px 20px !important;
    color: #849188 !important;
}

@media (max-width: 768px) {
    .customer-page {
        padding-top: 22px;
    }

    .customer-heading h1 {
        font-size: 28px;
    }

    .customer-admin-nav {
        border-radius: 12px;
    }

    .customer-table-header {
        padding: 17px;
    }
}
</style>

<div class="section customer-page">

    <!-- HEADER HALAMAN -->
    <div class="customer-heading">

        <div>
            <span class="eyebrow">DATA PENGGUNA</span>

            <h1>Pelanggan</h1>

            <p>
                Kelola dan lihat informasi seluruh pelanggan Auto Motor.
            </p>
        </div>

        <div class="customer-total">
            <?= count($rows) ?> Total Pelanggan
        </div>

    </div>

    <!-- NAVIGASI ADMIN -->
    <div class="customer-admin-nav">

        <a href="index.php">Dashboard</a>

        <a href="bookings.php">Booking</a>

            <a href="verifikasi_pelunasan.php">
            Verifikasi Pelunasan
        </a>

        <a class="active" href="customers.php">Pelanggan</a>

        <a href="deliveries.php">Antar/Kembali</a>
        <a href="rentals.php">Riwayat Sewa</a>
        <a href="damages.php">Kerusakan</a>

              <a href="services.php?type=travel">
            Travel & Pindahan
        </a>

        <a href="reports.php">Laporan</a>

        <a href="settings.php">Pengaturan</a>

    </div>

    <!-- TABEL PELANGGAN -->
    <div class="customer-table-card">

        <div class="customer-table-header">

            <h3>Daftar Pelanggan</h3>

            <span>Informasi pelanggan terdaftar</span>

        </div>

        <div class="customer-table-scroll">

            <table class="customer-table">

                <thead>

                    <tr>
                        <th>Nama Pelanggan</th>
                        <th>Informasi Kontak</th>
                        <th>Kampus / NIM</th>
                        <th>Booking</th>
                        <th>Tanggal Terdaftar</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($rows)): ?>

                        <tr>
                            <td colspan="5" class="customer-empty">
                                Belum ada data pelanggan.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($rows as $r): ?>

                            <tr>

                                <!-- NAMA -->
                                <td>

                                    <span class="customer-name">
                                        <?= e($r['name']) ?>
                                    </span>

                                    <span class="customer-id">
                                        ID Pelanggan #<?= (int) $r['id'] ?>
                                    </span>

                                </td>

                                <!-- KONTAK -->
                                <td>

                                    <div class="customer-contact">

                                        <span class="customer-email">
                                            <?= e($r['email'] ?? '-') ?>
                                        </span>

                                        <span class="customer-phone">
                                            <span>☎</span>
                                            <?= e($r['phone'] ?? '-') ?>
                                        </span>

                                    </div>

                                </td>

                                <!-- KAMPUS / NIM -->
                                <td>

                                    <span class="customer-campus">
                                        <?= e($r['university'] ?? '-') ?>
                                    </span>

                                </td>

                                <!-- JUMLAH BOOKING -->
                                <td>

                                    <span class="customer-booking-count">
                                        <?= (int) $r['bookings_count'] ?>
                                    </span>

                                </td>

                                <!-- TANGGAL TERDAFTAR -->
                                <td>

                                    <span class="customer-date">
                                        <?= e($r['created_at']) ?>
                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php include __DIR__ . '/../footer.php'; ?>
