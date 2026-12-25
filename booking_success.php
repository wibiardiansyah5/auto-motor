
<?php
require_once 'config.php';
require_login();

if (is_admin()) {
    header('Location: admin/index.php');
    exit;
}

$code = trim($_GET['code'] ?? '');

$q = $pdo->prepare("
    SELECT b.*, m.name AS motor_name
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    WHERE b.booking_code = ? AND b.user_id = ?
");
$q->execute([$code, $_SESSION['user']['id']]);
$b = $q->fetch();

if (!$b) {
    http_response_code(404);
    exit('Booking tidak ditemukan.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        if (in_array($b['status'], ['cancelled', 'completed'], true)) {
            throw new RuntimeException('Booking ini tidak menerima pembayaran DP.');
        }

        if ((float)$b['dp_amount'] <= 0) {
            throw new RuntimeException('Nominal DP tidak valid.');
        }

        // Periksa apakah DP sudah pernah diverifikasi.
        $q = $pdo->prepare("
            SELECT COUNT(*)
            FROM payments
            WHERE booking_id = ?
              AND payment_type = 'dp'
              AND status = 'verified'
        ");
        $q->execute([$b['id']]);

        if ($q->fetchColumn() > 0) {
            throw new RuntimeException('DP booking ini sudah diverifikasi.');
        }

        if (
            empty($_FILES['proof']) ||
            $_FILES['proof']['error'] === UPLOAD_ERR_NO_FILE
        ) {
            throw new RuntimeException('Bukti transfer wajib diunggah.');
        }

        // Menggunakan fungsi upload dari config.php.
        $proof = customer_upload('proof', 'dp');

        if (!$proof) {
            throw new RuntimeException('Gagal mengunggah bukti transfer.');
        }

        // Simpan pengajuan pembayaran untuk diperiksa admin.
        $pdo->beginTransaction();

        $q = $pdo->prepare("
            SELECT id
            FROM payments
            WHERE booking_id = ?
              AND payment_type = 'dp'
              AND status = 'pending'
            FOR UPDATE
        ");
        $q->execute([$b['id']]);
        $pending = $q->fetch();

        if ($pending) {
            $q = $pdo->prepare("
                UPDATE payments
                SET amount = ?,
                    method = 'manual',
                    proof_path = ?,
                    notes = 'Bukti transfer DP diunggah pelanggan'
                WHERE id = ?
            ");
            $q->execute([
                $b['dp_amount'],
                $proof,
                $pending['id']
            ]);
        } else {
            $q = $pdo->prepare("
                INSERT INTO payments
                    (booking_id, payment_type, amount, method, status, proof_path, notes)
                VALUES (?, 'dp', ?, 'manual', 'pending', ?, ?)
            ");
            $q->execute([
                $b['id'],
                $b['dp_amount'],
                $proof,
                'Bukti transfer DP diunggah pelanggan'
            ]);
        }

        $q = $pdo->prepare("
            UPDATE bookings
            SET payment_status = 'dp_pending',
                status = 'pending_verification'
            WHERE id = ?
        ");
        $q->execute([$b['id']]);

        $pdo->commit();

        flash('Bukti transfer berhasil dikirim. Tunggu verifikasi admin.');
        header('Location: booking_success.php?code=' . urlencode($code));
        exit;

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex instanceof PDOException
            ? 'Gagal menyimpan pembayaran. Periksa konfigurasi database.'
            : $ex->getMessage();
    }
}

$q = $pdo->prepare("
    SELECT *
    FROM payments
    WHERE booking_id = ?
      AND payment_type = 'dp'
    ORDER BY id DESC
    LIMIT 1
");
$q->execute([$b['id']]);
$payment = $q->fetch();

$bank = setting('payment_bank', 'DANA');
$account = setting('payment_account', '');
$owner = setting('payment_owner', '');

// Rekening BCA
$bcaAccount = setting('bca_account', '');
$bcaOwner = setting('bca_owner', '');

$pageTitle = 'Pembayaran DP — Auto Motor';
include 'header.php';
?>

<div class="form-wrap">
    <div class="form-panel">

        <span class="eyebrow">PEMBAYARAN BOOKING</span>
        <h1>Booking berhasil dikirim</h1>

        <p>
            Silakan lakukan pembayaran DP dan unggah bukti transfer.
            Booking akan dikonfirmasi setelah admin memverifikasi pembayaran.
        </p>

        <?php if ($error): ?>
            <div class="alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <div class="note">
            Kode booking:
            <b><?= e($b['booking_code']) ?></b>
        </div>

        <div class="table-wrap">
            <table>
                <tbody>
                    <tr>
                        <th>Motor</th>
                        <td><?= e($b['motor_name']) ?></td>
                    </tr>
                    <tr>
                        <th>Jadwal</th>
                        <td>
                            <?= e($b['start_at']) ?>
                            sampai
                            <?= e($b['end_at']) ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Total sewa</th>
                        <td><?= rupiah($b['total_price']) ?></td>
                    </tr>
                    <tr>
                        <th>DP yang harus dibayar</th>
                        <td>
                            <strong><?= rupiah($b['dp_amount']) ?></strong>
                        </td>
                    </tr>
                    <tr>
                        <th>Status booking</th>
                        <td><?= e(str_replace('_', ' ', $b['status'])) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

<h2 style="margin-top:28px">Transfer DP</h2>

<!-- REKENING DANA (TAMPILAN LAMA) -->
<div class="note">
    <p>Transfer ke:</p>
    <h2><?= e($bank) ?></h2>

    <p>Nomor rekening / akun:</p>
    <h2><?= e($account) ?></h2>

    <p>Atas nama:</p>
    <strong><?= e($owner) ?></strong>

    <p style="margin-top:14px">
        Nominal transfer:
        <strong><?= rupiah($b['dp_amount']) ?></strong>
    </p>
</div>

<!-- REKENING BCA (MENGGUNAKAN DESAIN LAMA) -->
<div class="note" style="margin-top:15px">
    <p>Transfer ke:</p>
    <h2>BANK BCA</h2>

    <p>Nomor rekening:</p>
    <h2><?= e($bcaAccount) ?></h2>

    <p>Atas nama:</p>
    <strong><?= e($bcaOwner) ?></strong>

    <p style="margin-top:14px">
        Nominal transfer:
        <strong><?= rupiah($b['dp_amount']) ?></strong>
    </p>
</div>

        <?php if ($payment && $payment['status'] === 'verified'): ?>

            <div class="note" style="margin-top:20px">
                <strong>DP sudah diverifikasi admin.</strong>
                <p>Pembayaran DP berhasil dikonfirmasi.</p>
            </div>

        <?php elseif ($payment && $payment['status'] === 'pending'): ?>

            <div class="note" style="margin-top:20px">
                <strong>Menunggu verifikasi pembayaran</strong>
                <p>
                    Bukti transfer sudah dikirim.
                    Admin akan memeriksa pembayaran kamu.
                </p>
            </div>

        <?php elseif (!in_array($b['status'], ['cancelled', 'completed'], true)): ?>

            <h2 style="margin-top:28px">Upload bukti transfer</h2>

            <form method="post" enctype="multipart/form-data">

                <input type="hidden"
                       name="csrf"
                       value="<?= e(csrf_token()) ?>">

                <div class="field">
                    <label>Bukti pembayaran DP</label>
                    <input type="file"
                           name="proof"
                           accept=".jpg,.jpeg,.png,.pdf"
                           required>
                    <small>
                        Format JPG, PNG, atau PDF.
                        Maksimal 5 MB.
                    </small>
                </div>

                <button type="submit" class="btn full">
                    Kirim Bukti Pembayaran
                </button>

            </form>

        <?php else: ?>

            <div class="note">
                Booking ini sudah ditutup.
            </div>

        <?php endif; ?>

        <p style="margin-top:20px">
            <a class="text-link" href="riwayat.php">
                Lihat riwayat booking
            </a>
        </p>

    </div>
</div>

<?php include 'footer.php'; ?>
