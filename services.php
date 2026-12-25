
<?php
require_once __DIR__ . '/../config.php';
require_admin();

$pageTitle = 'Pengajuan Layanan - Admin';

$error = '';
$success = '';

// PILIH JENIS LAYANAN
$type = $_GET['type'] ?? 'travel';

if (!in_array($type, ['travel', 'moving'], true)) {
    $type = 'travel';
}

$typeLabel = $type === 'travel' ? 'Travel' : 'Pindahan Kost';

// PROSES KONFIRMASI DAN PENOLAKAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $requestId = (int) ($_POST['request_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $postType = $_POST['service_type'] ?? 'travel';

    if (!in_array($postType, ['travel', 'moving'], true)) {
        $postType = 'travel';
    }

    try {
        if (
            $requestId < 1 ||
            !in_array($action, ['confirm', 'reject'], true)
        ) {
            throw new RuntimeException('Permintaan tidak valid.');
        }

        $pdo->beginTransaction();

        // Ambil pengajuan
        $q = $pdo->prepare("
            SELECT *
            FROM service_requests
            WHERE id = ?
              AND service_type = ?
            FOR UPDATE
        ");

        $q->execute([$requestId, $postType]);
        $request = $q->fetch();

        if (!$request) {
            throw new RuntimeException('Pengajuan tidak ditemukan.');
        }

        if ($request['status'] !== 'pending') {
            throw new RuntimeException(
                'Pengajuan ini sudah pernah diproses.'
            );
        }

        // KONFIRMASI TARIF
        if ($action === 'confirm') {

            $quote = filter_var(
                $_POST['quote_amount'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            if ($quote === false || $quote <= 0) {
                throw new RuntimeException(
                    'Masukkan tarif penawaran yang valid.'
                );
            }

            $q = $pdo->prepare("
                UPDATE service_requests
                SET quote_amount = ?,
                    status = 'quoted'
                WHERE id = ?
                  AND service_type = ?
                  AND status = 'pending'
            ");

            $q->execute([
                $quote,
                $requestId,
                $postType
            ]);

            if ($q->rowCount() !== 1) {
                throw new RuntimeException(
                    'Pengajuan gagal dikonfirmasi.'
                );
            }

            $success = 'Pengajuan ' .
                ($postType === 'travel' ? 'Travel' : 'Pindahan Kost') .
                ' berhasil dikonfirmasi. Tarif sudah disimpan.';

        } else {

            // TOLAK PENGAJUAN
            $q = $pdo->prepare("
                UPDATE service_requests
                SET status = 'rejected'
                WHERE id = ?
                  AND service_type = ?
                  AND status = 'pending'
            ");

            $q->execute([
                $requestId,
                $postType
            ]);

            if ($q->rowCount() !== 1) {
                throw new RuntimeException(
                    'Pengajuan gagal ditolak.'
                );
            }

            $success = 'Pengajuan berhasil ditolak.';
        }

        $pdo->commit();

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex instanceof PDOException
            ? 'Database gagal memproses pengajuan.'
            : $ex->getMessage();
    }

    $type = $postType;
    $typeLabel = $type === 'travel' ? 'Travel' : 'Pindahan Kost';
}

// AMBIL DATA PENGAJUAN
$q = $pdo->prepare("
    SELECT
        s.*,
        u.name AS customer_name,
        u.phone AS customer_phone,
        u.email AS customer_email,
        u.university AS customer_university
    FROM service_requests s
    LEFT JOIN users u ON u.id = s.user_id
    WHERE s.service_type = ?
    ORDER BY
        CASE
            WHEN s.status = 'pending' THEN 0
            ELSE 1
        END,
        s.created_at DESC
");

$q->execute([$type]);
$rows = $q->fetchAll();

// STATISTIK
$totalRequests = count($rows);
$totalPending = 0;
$totalConfirmed = 0;
$totalRejected = 0;
$totalAccepted = 0;
$totalDeclined = 0;

foreach ($rows as $r) {
    if ($r['status'] === 'pending') {
        $totalPending++;
    } elseif ($r['status'] === 'quoted') {
        $totalConfirmed++;
    } elseif ($r['status'] === 'rejected') {
        $totalRejected++;
    } elseif ($r['status'] === 'accepted') {
        $totalAccepted++;
    } elseif ($r['status'] === 'declined') {
        $totalDeclined++;
    }
}

include __DIR__ . '/../header.php';
?>

<style>
.service-admin-page {
    padding-top: 35px;
    padding-bottom: 60px;
}

.service-heading {
    margin-bottom: 25px;
}

.service-heading h1 {
    font-size: clamp(28px, 4vw, 38px);
    color: #19372e;
    margin: 9px 0;
}

.service-heading p {
    color: #718078;
    font-size: 14px;
    line-height: 1.7;
}

/* NAVIGASI */
.service-admin-nav {
    display: flex;
    gap: 8px;
    padding: 8px;
    background: #fff;
    border: 1px solid #e2eae4;
    border-radius: 15px;
    margin-bottom: 25px;
    overflow-x: auto;
}

.service-admin-nav a {
    text-decoration: none;
    color: #68776f;
    font-size: 13px;
    font-weight: 600;
    padding: 11px 16px;
    border-radius: 9px;
    white-space: nowrap;
}

.service-admin-nav a.active,
.service-admin-nav a:hover {
    background: #176b50;
    color: #fff;
}

/* TAB */
.service-tabs {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.service-tab {
    display: block;
    text-decoration: none;
    background: #fff;
    border: 1px solid #dfe9e2;
    border-radius: 15px;
    padding: 20px 23px;
    color: #405649;
    transition: .2s;
}

.service-tab:hover {
    border-color: #176b50;
    transform: translateY(-2px);
}

.service-tab.active {
    background: #176b50;
    border-color: #176b50;
    color: #fff;
    box-shadow: 0 8px 22px rgba(23,107,80,.15);
}

.service-tab strong {
    display: block;
    font-size: 17px;
    margin-bottom: 6px;
}

.service-tab span {
    font-size: 12px;
    opacity: .8;
}

/* STATISTIK */
.service-stats {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 28px;
}

.service-stat {
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 14px;
    padding: 20px;
}

.service-stat span {
    color: #7b8980;
    font-size: 12px;
}

.service-stat strong {
    display: block;
    color: #203a30;
    font-size: 27px;
    margin-top: 8px;
}

/* JUDUL RIWAYAT */
.service-list-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin: 28px 0 17px;
}

.service-list-heading h2 {
    font-size: 23px;
    color: #203a30;
    margin: 0;
}

.service-list-heading span {
    font-size: 12px;
    color: #718078;
}

/* KARTU PENGAJUAN */
.service-card {
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 18px;
    box-shadow: 0 5px 20px rgba(24,55,43,.04);
}

.service-card-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
    border-bottom: 1px solid #edf1ed;
    padding-bottom: 18px;
    margin-bottom: 20px;
}

.service-code {
    color: #176b50;
    font-size: 12px;
    font-weight: 800;
}

.service-card h3 {
    color: #203a30;
    font-size: 20px;
    margin: 7px 0;
}

.service-date {
    color: #87938c;
    font-size: 12px;
}

.service-type-badge {
    padding: 9px 14px;
    border-radius: 20px;
    background: #eaf4ee;
    color: #176b50;
    font-size: 11px;
    font-weight: 800;
}

.service-status {
    display: inline-block;
    padding: 8px 13px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
}

.status-pending {
    background: #fff4df;
    color: #a56b13;
}

.status-confirmed {
    background: #e5f5eb;
    color: #167447;
}

.status-rejected {
    background: #fdecec;
    color: #bb4545;
}

/* INFORMASI PELANGGAN */
.service-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 21px 30px;
}

.service-info span {
    display: block;
    color: #8a978e;
    font-size: 12px;
    margin-bottom: 7px;
}

.service-info strong {
    color: #405649;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.service-price {
    color: #176b50 !important;
    font-size: 19px !important;
    font-weight: 800;
}

/* CATATAN */
.service-notes {
    background: #f6f9f6;
    border: 1px solid #e8efe9;
    padding: 16px;
    border-radius: 11px;
    margin-top: 22px;
}

.service-notes span {
    color: #849188;
    font-size: 11px;
    font-weight: 700;
}

.service-notes p {
    color: #43594d;
    font-size: 13px;
    margin: 7px 0 0;
    line-height: 1.7;
}

/* FORM AKSI */
.service-action {
    border-top: 1px solid #edf1ed;
    margin-top: 23px;
    padding-top: 21px;
}

.service-action h4 {
    color: #263e32;
    margin: 0 0 16px;
    font-size: 16px;
}

.service-action label {
    display: block;
    color: #53665a;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 8px;
}

.service-action input {
    width: 100%;
    max-width: 420px;
    box-sizing: border-box;
    padding: 13px 15px;
    border: 1px solid #d5e1d8;
    border-radius: 10px;
    font: inherit;
}

.service-action input:focus {
    outline: none;
    border-color: #176b50;
    box-shadow: 0 0 0 3px rgba(23,107,80,.08);
}

.service-action-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 16px;
}

.service-reject {
    background: #fff;
    border: 1px solid #e5bcbc;
    color: #b64d4d;
    border-radius: 10px;
    padding: 12px 18px;
    font-weight: 700;
    cursor: pointer;
}

.service-reject:hover {
    background: #fff3f3;
}

.service-processed {
    border-top: 1px solid #edf1ed;
    margin-top: 22px;
    padding-top: 18px;
    color: #718078;
    font-size: 13px;
    line-height: 1.8;
}

.service-empty {
    padding: 55px 20px;
    background: #fff;
    border: 1px solid #e0e9e2;
    border-radius: 15px;
    text-align: center;
    color: #829087;
}

.service-empty h3 {
    color: #203a30;
    margin-bottom: 8px;
}

@media(max-width:1000px) {
    .service-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media(max-width:600px) {
    .service-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .service-info-grid {
        grid-template-columns: 1fr;
    }

    .service-card {
        padding: 17px;
    }

    .service-tabs {
        gap: 9px;
    }

    .service-tab {
        padding: 16px;
    }

    .service-list-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<div class="section service-admin-page">

    <div class="service-heading">
        <span class="eyebrow">PENGELOLAAN LAYANAN</span>

        <h1>Pengajuan <?= e($typeLabel) ?></h1>

        <p>
            Kelola pengajuan <?= e($typeLabel) ?> pelanggan,
            periksa detail permintaan, dan berikan penawaran tarif.
        </p>
    </div>

    <!-- NAVIGASI ADMIN -->
    <div class="service-admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="bookings.php">Booking</a>
        <a href="verifikasi_pelunasan.php">Verifikasi Pelunasan</a>
        <a href="customers.php">Pelanggan</a>
        <a href="deliveries.php">Antar/Kembali</a>
        <a class="active" href="services.php?type=travel">
            Travel & Pindahan
        </a>
        <a href="reports.php">Laporan</a>
        <a href="settings.php">Pengaturan</a>
    </div>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert"><?= e($success) ?></div>
    <?php endif; ?>

    <!-- TAB PILIHAN LAYANAN -->
    <div class="service-tabs">

        <a
            href="services.php?type=travel"
            class="service-tab <?= $type === 'travel' ? 'active' : '' ?>"
        >
            <strong>Travel</strong>
            <span>Layanan antar jemput perjalanan</span>
        </a>

        <a
            href="services.php?type=moving"
            class="service-tab <?= $type === 'moving' ? 'active' : '' ?>"
        >
            <strong>Pindahan Kost</strong>
            <span>Layanan angkut barang pindahan</span>
        </a>

    </div>

    <!-- STATISTIK -->
    <div class="service-stats">

        <div class="service-stat">
            <span>Total Pengajuan <?= e($typeLabel) ?></span>
            <strong><?= $totalRequests ?></strong>
        </div>

        <div class="service-stat">
            <span>Menunggu Konfirmasi</span>
            <strong><?= $totalPending ?></strong>
        </div>

        <div class="service-stat">
            <span>Sudah Dikonfirmasi</span>
            <strong><?= $totalConfirmed ?></strong>
        </div>

        <div class="service-stat">
            <span>Ditolak Admin</span>
            <strong><?= $totalRejected ?></strong>
        </div>

        <div class="service-stat">
            <span>Disetujui Pelanggan</span>
            <strong><?= $totalAccepted ?></strong>
        </div>

        <div class="service-stat">
            <span>Ditolak Pelanggan</span>
            <strong><?= $totalDeclined ?></strong>
        </div>

    </div>

    <!-- RIWAYAT -->
    <div class="service-list-heading">
        <h2>Riwayat <?= e($typeLabel) ?></h2>
        <span><?= $totalRequests ?> pengajuan ditemukan</span>
    </div>

    <?php if (!$rows): ?>

        <div class="service-empty">
            <h3>Belum ada pengajuan <?= e($typeLabel) ?></h3>
            <p>
                Pengajuan <?= e($typeLabel) ?> dari pelanggan
                akan muncul di halaman ini.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($rows as $r): ?>

            <?php
            $status = $r['status'] ?? 'pending';

            $statusLabels = [
                'pending' => 'Menunggu Konfirmasi',
                'quoted' => 'Menunggu Keputusan Pelanggan',
                'accepted' => 'Disetujui Pelanggan',
                'declined' => 'Ditolak Pelanggan',
                'rejected' => 'Pengajuan Ditolak Admin'
            ];

            $statusClasses = [
                'pending' => 'status-pending',
                'quoted' => 'status-confirmed',
                'accepted' => 'status-confirmed',
                'declined' => 'status-rejected',
                'rejected' => 'status-rejected'
            ];

            $statusLabel = $statusLabels[$status] ?? $status;
            $statusClass = $statusClasses[$status] ?? 'status-pending';
            ?>

            <div class="service-card">

                <div class="service-card-top">

                    <div>
                        <span class="service-code">
                            <?= e($r['request_code']) ?>
                        </span>

                        <h3>
                            <?= $type === 'travel'
                                ? 'Permintaan Layanan Travel'
                                : 'Permintaan Pindahan Kost' ?>
                        </h3>

                        <span class="service-date">
                            Diajukan: <?= e($r['created_at']) ?>
                        </span>
                    </div>

                    <span class="service-type-badge">
                        <?= $type === 'travel' ? 'TRAVEL' : 'PINDAHAN KOST' ?>
                    </span>

                </div>

                <div style="margin-bottom:20px">
                    <span class="service-status <?= e($statusClass) ?>">
                        <?= e($statusLabel) ?>
                    </span>
                </div>

                <div class="service-info-grid">

                    <div class="service-info">
                        <span>Nama Pelanggan</span>
                        <strong>
                            <?= e($r['customer_name'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="service-info">
                        <span>Nomor WhatsApp</span>
                        <strong>
                            <?= e($r['customer_phone'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="service-info">
                        <span>Email</span>
                        <strong>
                            <?= e($r['customer_email'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="service-info">
                        <span>Universitas</span>
                        <strong>
                            <?= e($r['customer_university'] ?? '-') ?>
                        </strong>
                    </div>

                    <div class="service-info">
                        <span>Tanggal dan Waktu</span>
                        <strong><?= e($r['service_at']) ?></strong>
                    </div>

                    <div class="service-info">
                        <span>Lokasi Asal / Penjemputan</span>
                        <strong><?= e($r['pickup_location']) ?></strong>
                    </div>

                    <div class="service-info">
                        <span>Tujuan</span>
                        <strong><?= e($r['destination']) ?></strong>
                    </div>

                    <?php if ($type === 'travel'): ?>

                        <div class="service-info">
                            <span>Jumlah Penumpang</span>
                            <strong>
                                <?= (int) ($r['passengers'] ?? 0) ?> orang
                            </strong>
                        </div>

                    <?php else: ?>

                        <div class="service-info">
                            <span>Jenis Barang Pindahan</span>
                            <strong>
                                <?= e($r['item_details'] ?? '-') ?>
                            </strong>
                        </div>

                    <?php endif; ?>

                    <div class="service-info">
                        <span>Penawaran Tarif</span>
                        <strong class="service-price">
                            <?= $r['quote_amount'] !== null
                                ? rupiah($r['quote_amount'])
                                : 'Belum ditentukan' ?>
                        </strong>
                    </div>

                </div>

                <?php if (!empty($r['notes'])): ?>

                    <div class="service-notes">
                        <span>CATATAN PELANGGAN</span>
                        <p><?= nl2br(e($r['notes'])) ?></p>
                    </div>

                <?php endif; ?>

                <!-- AKSI ADMIN -->
                <?php if ($status === 'pending'): ?>

                    <div class="service-action">

                        <h4>Konfirmasi Pengajuan Layanan</h4>

                        <form method="post">

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="request_id"
                                value="<?= (int) $r['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="service_type"
                                value="<?= e($type) ?>"
                            >

                            <label>Tarif penawaran (Rupiah)</label>

                            <input
                                type="number"
                                name="quote_amount"
                                min="1"
                                step="1"
                                placeholder="Contoh: 150000"
                                required
                            >

                            <div class="service-action-buttons">

                                <button
                                    type="submit"
                                    name="action"
                                    value="confirm"
                                    class="btn"
                                    onclick="return confirm('Yakin ingin mengonfirmasi pengajuan dan tarif ini?')"
                                >
                                    Konfirmasi Pengajuan
                                </button>

                                <button
                                    type="submit"
                                    name="action"
                                    value="reject"
                                    class="service-reject"
                                    formnovalidate
                                    onclick="return confirm('Yakin ingin menolak pengajuan ini?')"
                                >
                                    Tolak Pengajuan
                                </button>

                            </div>

                        </form>

                    </div>

                <?php else: ?>

                    <div class="service-processed">

                        <?php if ($status === 'quoted'): ?>

                            <strong style="color:#176b50">
                                <i class="fa fa-check-circle"></i>
                                Pengajuan sudah dikonfirmasi.
                            </strong>

                            <br>

                            Tarif penawaran:
                            <strong style="color:#176b50">
                                <?= rupiah($r['quote_amount']) ?>
                            </strong>

                        <?php elseif ($status === 'accepted'): ?>

                            <strong style="color:#176b50">
                                Pelanggan menyetujui penawaran tarif.
                            </strong>
                            <br>
                            Tarif yang disetujui:
                            <strong style="color:#176b50">
                                <?= rupiah($r['quote_amount']) ?>
                            </strong>

                        <?php elseif ($status === 'declined'): ?>

                            <strong style="color:#bb4545">
                                Pelanggan menolak penawaran tarif.
                            </strong>
                            <br>
                            Pelanggan dapat menghubungi admin untuk negosiasi.

                        <?php elseif ($status === 'rejected'): ?>

                            <strong style="color:#bb4545">
                                Pengajuan ini telah ditolak oleh admin.
                            </strong>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/../footer.php'; ?>
