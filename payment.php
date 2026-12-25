
<?php

require_once 'config.php';
require_login();

// Ambil seluruh booking milik pelanggan yang sedang login.
$q = $pdo->prepare("
    SELECT
        b.*,
        m.name AS motor_name
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");

$q->execute([
    $_SESSION['user']['id']
]);

$rows = $q->fetchAll();

$pageTitle = 'Pembayaran — Auto Motor';

include 'header.php';
?>

<div class="section" style="padding-top:40px">

    <span class="eyebrow">PEMBAYARAN</span>

    <h1 style="font-size:38px">
        Pembayaran dan pelunasan
    </h1>

    <p class="muted">
       Pembayaran dilakukan melalui transfer manual menggunakan DANA
    atau BCA. Unggah bukti transfer pada halaman booking dan tunggu
    verifikasi dari admin.
    </p>

    <p><a class="btn" href="pelunasan.php">Ajukan Pelunasan</a></p>

    <div class="note">
        Jangan mengirim uang ke rekening yang tidak dikonfirmasi
        langsung oleh admin. Jangan menganggap pembayaran berhasil
        hanya karena membuka halaman ini.
    </div>

    <div class="table-wrap">

        <table>
            <thead>
                <tr>
                    <th>Booking</th>
                    <th>Total</th>
                    <th>DP estimasi</th>
                    <th>Sudah tercatat</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6">
                            Belum ada data pembayaran.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($rows as $b): ?>
                        <tr>

                            <td>
                                <b>
                                    <?= e($b['booking_code']) ?>
                                </b>
                                <br>
                                <?= e($b['motor_name'] ?? '-') ?>
                            </td>

                            <td>
                                <?= rupiah($b['total_price']) ?>
                            </td>

                            <td>
                                <?= rupiah($b['dp_amount']) ?>
                            </td>

                            <td>
                                <?= rupiah($b['paid_amount']) ?>
                            </td>

                            <td>
                                <?= e($b['payment_status']) ?>
                            </td>

                            <td>
                                <a
                                    class="text-link"
                                    target="_blank"
                                    rel="noopener"
                                    href="<?= e(whatsapp_url(
                                        'Halo Auto Motor, saya ingin konfirmasi pembayaran untuk '
                                        . $b['booking_code'] . '.'
                                    )) ?>"
                                >
                                    Tanya admin
                                </a>
                            </td>

                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>
        </table>

    </div>

</div>

<?php include 'footer.php'; ?>
