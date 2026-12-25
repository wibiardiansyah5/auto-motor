
<?php
require_once __DIR__ . '/../config.php';
require_admin();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if (
            $paymentId < 1 ||
            !in_array($action, ['approve', 'reject'], true)
        ) {
            throw new RuntimeException('Permintaan tidak valid.');
        }

        $pdo->beginTransaction();

        // Ambil data pengajuan pelunasan.
        $q = $pdo->prepare("
            SELECT *
            FROM payments
            WHERE id = ?
              AND payment_type = 'pelunasan'
            FOR UPDATE
        ");
        $q->execute([$paymentId]);
        $payment = $q->fetch();

        if (!$payment || $payment['status'] !== 'pending') {
            throw new RuntimeException(
                'Pengajuan tidak ditemukan atau sudah diproses.'
            );
        }

        // Kunci data booking.
        $q = $pdo->prepare("
            SELECT *
            FROM bookings
            WHERE id = ?
            FOR UPDATE
        ");
        $q->execute([$payment['booking_id']]);
        $booking = $q->fetch();

        if (!$booking) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }

        if ($action === 'approve') {

            // Pastikan DP sudah diverifikasi.
            $q = $pdo->prepare("
                SELECT COUNT(*)
                FROM payments
                WHERE booking_id = ?
                  AND payment_type = 'dp'
                  AND status IN ('verified', 'paid')
            ");
            $q->execute([$payment['booking_id']]);

            if ((int) $q->fetchColumn() < 1) {
                throw new RuntimeException(
                    'DP belum diverifikasi admin.'
                );
            }

            // Hitung pembayaran sah lainnya.
            $q = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0)
                FROM payments
                WHERE booking_id = ?
                  AND status IN ('verified', 'paid')
                  AND id <> ?
            ");
            $q->execute([
                $payment['booking_id'],
                $paymentId
            ]);

            $paidBefore = (float) $q->fetchColumn();
            $total = (float) (($booking['final_total'] ?? 0) > 0 ? $booking['final_total'] : $booking['total_price']);
            $amount = (float) $payment['amount'];
            $paidAfter = $paidBefore + $amount;

            if ($amount <= 0 || $paidAfter > $total) {
                throw new RuntimeException(
                    'Nominal pembayaran melebihi total biaya booking.'
                );
            }

            // Verifikasi pengajuan pelunasan.
            $q = $pdo->prepare("
                UPDATE payments
                SET status = 'verified', paid_at = NOW()
                WHERE id = ?
                  AND booking_id = ?
                  AND payment_type = 'pelunasan'
                  AND status = 'pending'
            ");
            $q->execute([
                $paymentId,
                $payment['booking_id']
            ]);

            if ($q->rowCount() !== 1) {
                throw new RuntimeException(
                    'Status pembayaran gagal diperbarui.'
                );
            }

            // Perbarui ringkasan pembayaran booking.
            $paymentStatus = ($paidAfter >= $total)
                ? 'paid'
                : 'partially_paid';

            $q = $pdo->prepare("
                UPDATE bookings
                SET paid_amount = ?,
                    payment_status = ?
                WHERE id = ?
            ");
            $q->execute([
                $paidAfter,
                $paymentStatus,
                $payment['booking_id']
            ]);

            $success = ($paymentStatus === 'paid')
                ? 'Pelunasan berhasil diverifikasi. Pembayaran sudah LUNAS.'
                : 'Pembayaran diverifikasi, tetapi masih ada sisa tagihan.';

        } else {

            // Tolak bukti agar pelanggan bisa mengirim ulang.
            $q = $pdo->prepare("
                UPDATE payments
                SET status = 'failed'
                WHERE id = ?
                  AND payment_type = 'pelunasan'
                  AND status = 'pending'
            ");
            $q->execute([$paymentId]);

            if ($q->rowCount() !== 1) {
                throw new RuntimeException(
                    'Bukti pembayaran gagal ditolak.'
                );
            }

            $success =
                'Bukti pelunasan ditolak. Pelanggan dapat mengirim ulang.';
        }

        $pdo->commit();

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex instanceof PDOException
            ? 'Database gagal memproses pembayaran.'
            : $ex->getMessage();
    }
}

// Tampilkan pengajuan yang masih pending.
$q = $pdo->query("
    SELECT
        p.id AS payment_id,
        p.amount,
        p.proof_path,
        p.created_at,
        b.booking_code,
        b.total_price,
        b.final_total,
        b.late_fee_amount,
        b.damage_fee_amount,
        b.status AS booking_status,
        m.name AS motor_name,
        u.name AS customer_name
    FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    LEFT JOIN motors m ON m.id = b.motor_id
    LEFT JOIN users u ON u.id = b.user_id
    WHERE LOWER(TRIM(p.payment_type)) = 'pelunasan'
      AND LOWER(TRIM(p.status)) = 'pending'
    ORDER BY p.id DESC
");
$payments = $q->fetchAll();

$pageTitle = 'Verifikasi Pelunasan — Admin';
include __DIR__ . '/../header.php';
?>

<div class="form-wrap wide">
    <div class="form-panel">
        <span class="eyebrow">ADMIN · PEMBAYARAN</span>
        <h1>Verifikasi pelunasan</h1>

        <?php if ($error): ?>
            <div class="alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert"><?= e($success) ?></div>
        <?php endif; ?>

        <?php if (!$payments): ?>
            <p>Tidak ada bukti pelunasan yang menunggu verifikasi.</p>
        <?php endif; ?>

        <?php foreach ($payments as $p): ?>
            <div style="
                border:1px solid #dce5df;
                border-radius:16px;
                padding:20px;
                margin-top:20px;
            ">
                <h3><?= e($p['booking_code']) ?></h3>
                <p>Motor: <?= e($p['motor_name'] ?? '-') ?></p>
                <p>Pelanggan: <?= e($p['customer_name'] ?? '-') ?></p>
                <p>Biaya sewa: <?= rupiah($p['total_price']) ?></p>
                <p>Denda: <?= rupiah($p['late_fee_amount'] ?? 0) ?></p>
                <p>Kerusakan: <?= rupiah($p['damage_fee_amount'] ?? 0) ?></p>
                <p>Total tagihan: <strong><?= rupiah(($p['final_total'] ?? 0) > 0 ? $p['final_total'] : $p['total_price']) ?></strong></p>
                <p>Status booking: <?= e($p['booking_status']) ?></p>
                <p>Nominal pelunasan:
                    <strong><?= rupiah($p['amount']) ?></strong>
                </p>
                <p>Diajukan: <?= e($p['created_at'] ?? '-') ?></p>

                <?php if (!empty($p['proof_path'])): ?>
                    <p>
                        <a
                            class="text-link"
                            href="payment_proof.php?id=<?= (int) $p['payment_id'] ?>"
                            target="_blank"
                            rel="noopener"
                        >Lihat bukti transfer</a>
                    </p>
                <?php else: ?>
                    <p class="muted">Bukti transfer tidak tersedia.</p>
                <?php endif; ?>

                <form method="post"
                      style="display:flex;gap:10px;flex-wrap:wrap;margin-top:15px">
                    <input type="hidden" name="csrf"
                           value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="payment_id"
                           value="<?= (int) $p['payment_id'] ?>">

                    <button type="submit" name="action" value="approve"
                            class="btn"
                            onclick="return confirm('Verifikasi pembayaran ini?')">
                        Verifikasi Pembayaran
                    </button>

                    <button type="submit" name="action" value="reject"
                            class="btn btn-outline"
                            onclick="return confirm('Tolak bukti pelunasan ini?')">
                        Tolak Bukti
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php include __DIR__ . '/../footer.php'; ?>
