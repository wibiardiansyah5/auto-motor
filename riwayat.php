
<?php
require_once __DIR__ . '/config.php';
require_login();

$userId = (int) ($_SESSION['user']['id'] ?? 0);

$q = $pdo->prepare("
    SELECT
        b.*,
        m.name AS motor_name,
        d.delivery_status,
        d.delivery_at,
        d.staff_name,
        d.returned_at,
        d.condition_out,
        d.condition_in,
        d.delivery_address,
        d.ktm_status,
        d.ktm_handed_at,
        d.ktm_returned_at,
        b.late_minutes,
        b.late_fee_amount,
        b.damage_fee_amount,
        b.final_total
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    LEFT JOIN deliveries d ON d.booking_id = b.id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$q->execute([$userId]);
$rows = $q->fetchAll(PDO::FETCH_ASSOC);

$deliveryLabels = [
    'not_scheduled' => 'Belum dijadwalkan',
    'scheduled'     => 'Terjadwal',
    'on_the_way'    => 'Sedang diantar',
    'delivered'     => 'Sudah diserahkan',
    'returned'      => 'Sudah dikembalikan'
];

$pageTitle = 'Pesanan Saya — Auto Motor';
include __DIR__ . '/header.php';
?>


<style>
.history-intro { margin:8px 0 24px; color:var(--muted); max-width:720px; line-height:1.7; }
.history-nav { margin:20px 0 24px; }
.history-table td { vertical-align:top; }
.history-code { display:inline-block; margin-top:5px; color:var(--green-dark); font-weight:800; }
.history-status {
 display:inline-flex; padding:6px 10px; border-radius:999px;
 background:#e8f2ec; color:#17684f; font-size:11px; font-weight:800;
}
.history-cost { min-width:145px; line-height:1.8; font-size:12px; }
.history-cost strong { color:var(--ink); }
.history-actions { display:flex; flex-direction:column; gap:9px; }
.history-actions a { font-weight:700; }
@media(max-width:760px) {
 .history-table { min-width:900px; }
}
</style>

<div class="section" style="padding-top:45px">
    <span class="eyebrow">AKUN PELANGGAN</span>
    <h1 style="font-size:38px">Status dan riwayat booking</h1>

    <div class="admin-nav history-nav">
        <a href="profile.php">Profil</a>
        <a class="active" href="riwayat.php">Riwayat Booking</a>
        <a href="payment.php">Pembayaran</a>
    </div>

    <?php if (!$rows): ?>
        <div class="form-panel">
            <h2>Booking belum ditemukan</h2>
            <p class="muted history-intro">
                Kamu belum memiliki riwayat booking.
            </p>
            <a class="btn" href="index.php#motor">Cari Motor</a>
        </div>
    <?php else: ?>

        <div class="table-wrap">
            <table class="history-table">
                <thead>
                    <tr>
                        <th>Kode / Motor</th>
                        <th>Jadwal Sewa</th>
                        <th>Biaya</th>
                        <th>Status Sewa</th>
                        <th>Pembayaran</th>
                        <th>Pengantaran & Pengembalian</th>
                        <th>Kontak</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <b><?= e($r['booking_code']) ?></b><br>
                            <?= e($r['motor_name'] ?? 'Layanan') ?>
                        </td>

                        <td>
                            <?= e($r['start_at']) ?><br>
                            s/d <?= e($r['end_at']) ?>
                        </td>

                        <td>
                            <?= rupiah($r['total_price']) ?><br>
                            <span class="muted">
                                DP: <?= rupiah($r['dp_amount']) ?>
                            </span>
                        </td>

                        <td>
                            <?= e(str_replace(
                                '_',
                                ' ',
                                ucfirst($r['status'])
                            )) ?>
                        </td>

                        <td>
                            <?= e(str_replace(
                                '_',
                                ' ',
                                $r['payment_status']
                            )) ?><br>
                            <span class="muted">
                                Terbayar <?= rupiah($r['paid_amount']) ?>
                            </span>
                        </td>

                        <td>
                            <strong>Status:</strong><br>
                            <?= e(
                                $deliveryLabels[$r['delivery_status'] ?? 'not_scheduled']
                                ?? 'Belum tersedia'
                            ) ?>

                            <?php if (!empty($r['delivery_at'])): ?>
                                <br><span class="muted">Jadwal antar:</span><br>
                                <?= e(date(
                                    'd-m-Y H:i',
                                    strtotime($r['delivery_at'])
                                )) ?>
                            <?php endif; ?>

                            <?php if (!empty($r['staff_name'])): ?>
                                <br><span class="muted">Petugas:</span>
                                <?= e($r['staff_name']) ?>
                            <?php endif; ?>

                            <?php if (!empty($r['returned_at'])): ?>
                                <br><span class="muted">Waktu kembali:</span><br>
                                <?= e(date(
                                    'd-m-Y H:i',
                                    strtotime($r['returned_at'])
                                )) ?>
                            <?php endif; ?>

                            <?php if (!empty($r['delivery_address'])): ?>
                                <br><span class="muted">Alamat:</span><br>
                                <?= e($r['delivery_address']) ?>
                            <?php endif; ?>

                            <?php if (!empty($r['condition_in'])): ?>
                                <br><span class="muted">Catatan pengembalian:</span><br>
                                <?= e($r['condition_in']) ?>
                            <?php endif; ?>
                            <br><strong>Status KTM fisik:</strong>
                            <?= e(['not_delivered'=>'Belum diserahkan','handed_over'=>'Sudah diserahkan','returned'=>'Sudah dikembalikan'][$r['ktm_status'] ?? 'not_delivered']) ?>
                            <?php if (!empty($r['ktm_handed_at'])): ?><br><small>Diserahkan: <?=e($r['ktm_handed_at'])?></small><?php endif; ?>
                            <?php if (!empty($r['ktm_returned_at'])): ?><br><small>Dikembalikan: <?=e($r['ktm_returned_at'])?></small><?php endif; ?>
                            <br><a class="text-link" href="customer_damage.php?booking_id=<?=(int)$r['id']?>">Laporan kerusakan</a>
                        </td>

                        <td>
                            <a
                                class="text-link"
                                target="_blank"
                                rel="noopener"
                                href="<?= e(whatsapp_url(
                                    'Halo Auto Motor, saya ingin menanyakan booking '
                                    . $r['booking_code'] . '.'
                                )) ?>"
                            >
                                WhatsApp
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</div>

<?php include __DIR__ . '/footer.php'; ?>
