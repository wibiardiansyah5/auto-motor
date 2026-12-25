
<?php
require_once __DIR__ . '/config.php';

// Ambil ID motor dari URL
$id = (int) ($_GET['id'] ?? 0);

$query = $pdo->prepare(
    'SELECT * FROM motors WHERE id = ? AND is_active = 1'
);
$query->execute([$id]);
$m = $query->fetch();

// Jika motor tidak ditemukan
if (!$m) {
    http_response_code(404);
    exit('Motor tidak ditemukan.');
}

// Ambil tarif motor
$queryRates = $pdo->prepare(
    "SELECT * FROM motor_rates
     WHERE motor_id = ? AND is_active = 1
     ORDER BY FIELD(duration_type, '6hour', '7hour', '12hour', 'day')"
);

$queryRates->execute([$id]);
$rates = $queryRates->fetchAll();

$pageTitle = $m['name'] . ' — Auto Motor';

include __DIR__ . '/header.php';
?>

<style>
/* KHUSUS FOTO MOTOR HALAMAN DETAIL */
.detail-motor-visual {
    width: 100% !important;
    height: 390px !important;
    min-height: 390px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    overflow: hidden !important;
    padding: 15px !important;
    box-sizing: border-box !important;
    background: #eaf1e9 !important;
    border-radius: 18px !important;
    margin-bottom: 24px !important;
}

.detail-motor-visual img.detail-motor-image {
    display: block !important;
    width: 100% !important;
    height: 100% !important;
    max-width: 100% !important;
    max-height: 100% !important;
    object-fit: contain !important;
    object-position: center !important;
    padding: 0 !important;
    margin: 0 !important;
    background: transparent !important;
    border: none !important;
    box-shadow: none !important;
    mix-blend-mode: multiply !important;
}

@media (max-width: 768px) {
    .detail-motor-visual {
        height: 300px !important;
        min-height: 300px !important;
    }
}
</style>

<div class="form-wrap wide">
    <div class="form-panel">

        <!-- FOTO MOTOR -->
        <div class="motor-visual detail-motor-visual">

            <?php if (!empty($m['photo'])): ?>

                <img
                    src="<?= e(motor_photo_url_local($m['photo'], $m['name'])) ?>"
                    alt="<?= e($m['name']) ?>"
                    class="detail-motor-image"
                    onerror="this.style.display='none'; this.nextElementSibling.style.display='block';"
                >

                <div class="bike-emoji" style="display:none;">🛵</div>

            <?php else: ?>

                <div class="bike-emoji">🛵</div>

            <?php endif; ?>

        </div>

        <!-- INFORMASI MOTOR -->
        <span class="eyebrow">
            DETAIL ARMADA · <?= e($m['code']) ?>
        </span>

        <h1><?= e($m['name']) ?></h1>

        <p><?= e($m['description']) ?></p>

        <p class="muted">
            Merek: <?= e($m['brand'] ?: '-') ?>
            · Tipe: <?= e($m['category'] ?: '-') ?>
            · Tahun: <?= e($m['year_model'] ?: 'Belum tersedia') ?>
        </p>

        <!-- STATUS MOTOR -->
        <p>
            <?php
            if ($m['availability'] === 'available') {
                $status = 'Tersedia';
            } elseif ($m['availability'] === 'busy') {
                $status = 'Sedang disewa';
            } else {
                $status = 'Perawatan';
            }
            ?>

            <span class="status">
                <?= e($status) ?>
            </span>
        </p>

        <!-- DAFTAR TARIF -->
        <h2>Daftar Tarif Sewa</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Durasi</th>
                        <th>Tarif</th>
                        <th>Ketentuan</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($rates): ?>

                        <?php foreach ($rates as $r): ?>

                            <?php
                            $durationNames = [
                                '6hour' => '6 jam',
                                '7hour' => '7 jam',
                                '12hour' => '12 jam',
                                'day' => '24 jam'
                            ];

                            $duration = $durationNames[
                                $r['duration_type']
                            ] ?? $r['duration_type'];
                            ?>

                            <tr>
                                <td><?= e($duration) ?></td>

                                <td>
                                    <?= rupiah($r['price']) ?>
                                </td>

                                <td>
                                    <?php if ($r['duration_type'] === 'hour'): ?>
                                        Minimal
                                        <?= (int) $r['minimum_units'] ?>
                                        jam
                                    <?php else: ?>
                                        Tarif mengikuti konfigurasi admin
                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="3">
                                Tarif belum tersedia. Silakan hubungi admin.
                            </td>
                        </tr>

                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- TOMBOL BOOKING -->
        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-top:20px;">

            <?php if (is_logged_in() && is_admin()): ?>

                <a class="btn" href="admin/index.php">
                    Kembali ke Dashboard Admin
                </a>

            <?php elseif (is_logged_in()): ?>

                <?php if ($m['availability'] === 'available'): ?>

                    <a
                        class="btn"
                        href="booking.php?motor=<?= (int) $m['id'] ?>"
                    >
                        Booking Motor Ini
                    </a>

                <?php else: ?>

                    <span class="muted">
                        Motor belum tersedia untuk booking.
                    </span>

                <?php endif; ?>

            <?php else: ?>

                <a class="btn" href="login.php">
                    Login untuk Booking
                </a>

            <?php endif; ?>

            <a class="btn btn-outline" href="index.php#motor">
                Kembali ke Daftar Motor
            </a>

            <a class="text-link" href="aturan.php">
                Baca Syarat dan Ketentuan
            </a>

        </div>

    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
