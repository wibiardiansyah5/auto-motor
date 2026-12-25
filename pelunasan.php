<?php
require_once __DIR__ . '/config.php';
require_login();

if (is_admin()) {
    header('Location: admin/index.php');
    exit;
}

$userId = (int) $_SESSION['user']['id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);

        if ($bookingId < 1) {
            throw new RuntimeException('Booking tidak valid.');
        }

        $pdo->beginTransaction();

        $q = $pdo->prepare("
            SELECT *
            FROM bookings
            WHERE id = ? AND user_id = ?
            FOR UPDATE
        ");
        $q->execute([$bookingId, $userId]);
        $booking = $q->fetch();

        if (!$booking) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }

        if (!in_array($booking['status'], ['confirmed', 'rented'], true)) {
            throw new RuntimeException(
                'Pelunasan hanya bisa diajukan setelah DP diverifikasi.'
            );
        }

        // Pastikan DP sudah sah.
        $q = $pdo->prepare("
            SELECT COUNT(*)
            FROM payments
            WHERE booking_id = ?
              AND payment_type = 'dp'
              AND status IN ('verified', 'paid')
        ");
        $q->execute([$bookingId]);

        if ((int) $q->fetchColumn() < 1) {
            throw new RuntimeException('DP belum diverifikasi admin.');
        }

        // Hitung seluruh pembayaran yang sudah sah.
        $q = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM payments
            WHERE booking_id = ?
              AND status IN ('verified', 'paid')
        ");
        $q->execute([$bookingId]);

        $paid = (float) $q->fetchColumn();
        $total = (float) (($booking['final_total'] ?? 0) > 0 ? $booking['final_total'] : $booking['total_price']);
        $remaining = max(0, $total - $paid);

        if ($remaining <= 0) {
            throw new RuntimeException('Booking ini sudah lunas.');
        }

        // Cegah pengajuan pelunasan ganda.
        $q = $pdo->prepare("
            SELECT COUNT(*)
            FROM payments
            WHERE booking_id = ?
              AND payment_type = 'pelunasan'
              AND status = 'pending'
        ");
        $q->execute([$bookingId]);

        if ((int) $q->fetchColumn() > 0) {
            throw new RuntimeException(
                'Bukti pelunasan sebelumnya masih menunggu verifikasi admin.'
            );
        }

        $proofPath = customer_upload('proof', 'pelunasan');

        if (!$proofPath) {
            throw new RuntimeException(
                'Bukti transfer pelunasan wajib diunggah.'
            );
        }

        $q = $pdo->prepare("
            INSERT INTO payments
                (booking_id, payment_type, amount, method, status, proof_path)
            VALUES
                (?, 'pelunasan', ?, 'manual', 'pending', ?)
        ");
        $q->execute([$bookingId, $remaining, $proofPath]);

        $pdo->commit();

        $success = 'Bukti pelunasan berhasil dikirim. Menunggu verifikasi admin.';

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex instanceof PDOException
            ? 'Gagal menyimpan pembayaran. Periksa tabel payments.'
            : $ex->getMessage();
    }
}

// Ambil booking pelanggan.
$q = $pdo->prepare("
    SELECT
        b.id,
        b.booking_code,
        b.status,
        b.payment_status,
        b.total_price,
        b.final_total,
        b.late_fee_amount,
        b.damage_fee_amount,
        m.name AS motor_name
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    WHERE b.user_id = ?
      AND b.status <> 'cancelled'
    ORDER BY b.id DESC
");
$q->execute([$userId]);
$bookings = $q->fetchAll();

// Total pembayaran yang sudah diverifikasi.
$paymentQuery = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments
    WHERE booking_id = ?
      AND status IN ('verified', 'paid')
");

// Status pelunasan terbaru.
$pelunasanStatusQuery = $pdo->prepare("
    SELECT status
    FROM payments
    WHERE booking_id = ?
      AND payment_type = 'pelunasan'
    ORDER BY id DESC
    LIMIT 1
");

// Apakah pelunasan masih menunggu verifikasi?
$pendingQuery = $pdo->prepare("
    SELECT COUNT(*)
    FROM payments
    WHERE booking_id = ?
      AND payment_type = 'pelunasan'
      AND status = 'pending'
");

// Status DP.
$dpQuery = $pdo->prepare("
    SELECT COUNT(*)
    FROM payments
    WHERE booking_id = ?
      AND payment_type = 'dp'
      AND status IN ('verified', 'paid')
");

// Label status booking dalam bahasa Indonesia.
$statusLabels = [
    'pending'   => 'Menunggu verifikasi',
    'confirmed' => 'Dikonfirmasi',
    'rented'    => 'Sedang disewa',
    'completed' => 'Selesai',
];

$pageTitle = 'Pembayaran dan Pelunasan — Auto Motor';
include __DIR__ . '/header.php';
?>

<style>
.pl-wrap {
  --pl-green: #146b4f;
  --pl-green-soft: #e8f4ed;
  --pl-ink: #12261f;
  --pl-muted: #5d6e67;
  --pl-line: #d8e2dc;
  --pl-amber: #8a5a00;
  --pl-amber-soft: #fff4dc;

  max-width: 820px;
  margin: 0 auto;
  padding: clamp(24px, 5vw, 56px) 20px;
}

.pl-head h1 {
  margin: 0 0 8px;
  font-size: clamp(28px, 4.5vw, 38px);
  letter-spacing: -0.02em;
  color: var(--pl-ink);
}

.pl-head p {
  margin: 0 0 28px;
  max-width: 56ch;
  color: var(--pl-muted);
  line-height: 1.6;
}

.pl-empty {
  padding: 32px;
  text-align: center;
  border: 1px dashed var(--pl-line);
  border-radius: 18px;
  color: var(--pl-muted);
}

/* ---------- Kartu booking ---------- */
.pl-card {
  background: #fff;
  border: 1px solid var(--pl-line);
  border-radius: 20px;
  box-shadow: 0 24px 48px -34px rgba(14, 77, 57, .4);
  overflow: hidden;
}

.pl-card + .pl-card {
  margin-top: 20px;
}

.pl-card-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
  padding: 22px 26px;
  border-bottom: 1px solid var(--pl-line);
}

.pl-card-top h2 {
  margin: 0 0 4px;
  font-size: 22px;
  color: var(--pl-ink);
}

.pl-code {
  font-size: 13.5px;
  color: var(--pl-muted);
}

.pl-code strong {
  color: var(--pl-ink);
  letter-spacing: .02em;
}

.pl-badge {
  display: inline-block;
  padding: 6px 12px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 600;
  background: var(--pl-green-soft);
  color: var(--pl-green);
}

.pl-badge.muted {
  background: #eef1ef;
  color: var(--pl-muted);
}

/* ---------- Ringkasan biaya ---------- */
.pl-body {
  padding: 24px 26px 26px;
}

.pl-amounts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  margin-bottom: 18px;
}

.pl-amounts dt {
  font-size: 13px;
  color: var(--pl-muted);
  margin-bottom: 4px;
}

.pl-amounts dd {
  margin: 0;
  font-size: 20px;
  font-weight: 700;
  letter-spacing: -0.01em;
  color: var(--pl-ink);
}

.pl-amounts .due dd {
  color: var(--pl-green);
}

.pl-progress {
  height: 8px;
  border-radius: 999px;
  background: #e8eeea;
  overflow: hidden;
  margin-bottom: 22px;
}

.pl-progress span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--pl-green), #34a07e);
}

/* ---------- Kotak status ---------- */
.pl-state {
  display: flex;
  gap: 14px;
  padding: 16px 18px;
  border-radius: 14px;
  background: #f3f6f4;
  color: var(--pl-ink);
  line-height: 1.55;
}

.pl-state strong {
  display: block;
  margin-bottom: 2px;
}

.pl-state p {
  margin: 0;
  font-size: 14.5px;
  color: var(--pl-muted);
}

.pl-state-icon {
  flex: none;
  width: 32px;
  height: 32px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #dfe6e2;
  color: var(--pl-muted);
  font-size: 16px;
  font-weight: 700;
}

.pl-state.ok {
  background: var(--pl-green-soft);
}

.pl-state.ok .pl-state-icon {
  background: var(--pl-green);
  color: #fff;
}

.pl-state.wait {
  background: var(--pl-amber-soft);
}

.pl-state.wait .pl-state-icon {
  background: #f1c35c;
  color: var(--pl-amber);
}

/* ---------- Form upload ---------- */
.pl-upload label {
  display: block;
  margin-bottom: 10px;
  font-weight: 600;
  font-size: 15px;
  color: var(--pl-ink);
}

.pl-upload input[type="file"] {
  display: block;
  width: 100%;
  box-sizing: border-box;
  padding: 18px;
  font: inherit;
  font-size: 14px;
  color: var(--pl-muted);
  background: #f8fbf9;
  border: 1.5px dashed #b9cbc1;
  border-radius: 14px;
  cursor: pointer;
}

.pl-upload input[type="file"]:focus {
  outline: none;
  border-color: var(--pl-green);
  box-shadow: 0 0 0 4px rgba(20, 107, 79, .14);
}

.pl-upload input[type="file"]::file-selector-button {
  margin-right: 14px;
  padding: 9px 16px;
  font: inherit;
  font-weight: 600;
  color: #fff;
  background: var(--pl-green);
  border: 0;
  border-radius: 10px;
  cursor: pointer;
}

.pl-upload small {
  display: block;
  margin: 10px 0 18px;
  color: var(--pl-muted);
  font-size: 13px;
}

@media (max-width: 560px) {
  .pl-amounts {
    grid-template-columns: 1fr;
    gap: 12px;
  }

  .pl-card-top,
  .pl-body {
    padding-left: 20px;
    padding-right: 20px;
  }
}
</style>

<div class="pl-wrap">

    <div class="pl-head">
        <h1>Pelunasan sewa motor</h1>

        <p>
            Kirim bukti transfer pelunasan. Status akan berubah
            setelah admin memverifikasi pembayaran.
        </p>
    </div>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if (!$bookings): ?>
        <div class="pl-empty">
            Belum ada riwayat booking. Pilih motor di halaman utama
            untuk mulai menyewa.
        </div>
    <?php endif; ?>

    <?php foreach ($bookings as $b): ?>
        <?php
        $bookingId = (int) $b['id'];
        $total = (float) (($b['final_total'] ?? 0) > 0 ? $b['final_total'] : $b['total_price']);

        $paymentQuery->execute([$bookingId]);
        $paid = (float) $paymentQuery->fetchColumn();

        $remaining = max(0, $total - $paid);

        $pelunasanStatusQuery->execute([$bookingId]);
        $pelunasanStatus = $pelunasanStatusQuery->fetchColumn();

        $pendingQuery->execute([$bookingId]);
        $hasPending = (int) $pendingQuery->fetchColumn() > 0;

        $dpQuery->execute([$bookingId]);
        $dpVerified = (int) $dpQuery->fetchColumn() > 0;

        $isPaid = $remaining <= 0 || $b['payment_status'] === 'paid';

        $canPay = $dpVerified
            && in_array($b['status'], ['confirmed', 'rented'], true);

        $percent = $total > 0
            ? (int) min(100, round($paid / $total * 100))
            : 0;

        if ($isPaid) {
            $percent = 100;
        }

        $statusText = $statusLabels[$b['status']]
            ?? ucfirst(str_replace('_', ' ', $b['status']));
        ?>

        <article class="pl-card">

            <div class="pl-card-top">
                <div>
                    <h2><?= e($b['motor_name'] ?? 'Motor') ?></h2>

                    <div class="pl-code">
                        Kode booking
                        <strong><?= e($b['booking_code']) ?></strong>
                    </div>
                </div>

                <span class="pl-badge <?= $isPaid ? '' : 'muted' ?>">
                    <?= e($isPaid ? 'Lunas' : $statusText) ?>
                </span>
            </div>

            <div class="pl-body">

                <dl class="pl-amounts">
                    <div>
                        <dt>Biaya penyewaan</dt>
                        <dd><?= rupiah($b['total_price']) ?></dd>
                    </div>
                    <div>
                        <dt>Denda keterlambatan</dt>
                        <dd><?= rupiah($b['late_fee_amount'] ?? 0) ?></dd>
                    </div>
                    <div>
                        <dt>Biaya kerusakan</dt>
                        <dd><?= rupiah($b['damage_fee_amount'] ?? 0) ?></dd>
                    </div>
                    <div>
                        <dt>Total tagihan</dt>
                        <dd><?= rupiah($total) ?></dd>
                    </div>

                    <div>
                        <dt>Sudah dibayar</dt>
                        <dd><?= rupiah($paid) ?></dd>
                    </div>

                    <div class="due">
                        <dt>Sisa pelunasan</dt>
                        <dd><?= rupiah($remaining) ?></dd>
                    </div>
                </dl>

                <div
                    class="pl-progress"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="<?= $percent ?>"
                    aria-label="Progres pembayaran"
                >
                    <span style="width: <?= $percent ?>%"></span>
                </div>

                <?php if ($isPaid): ?>

                    <div class="pl-state ok">
                        <div class="pl-state-icon" aria-hidden="true">✓</div>
                        <div>
                            <strong>Pembayaran sudah lunas</strong>
                            <p>
                                Pembayaran sebesar <?= rupiah($total) ?>
                                sudah terpenuhi. Kamu tidak perlu
                                melakukan pelunasan lagi.
                            </p>
                        </div>
                    </div>

                <?php elseif (in_array($pelunasanStatus, ['verified', 'paid'], true) && $remaining > 0): ?>

                    <div class="pl-state ok">
                        <div class="pl-state-icon" aria-hidden="true">✓</div>
                        <div>
                            <strong>Pelunasan sudah terverifikasi</strong>
                            <p>
                                Bukti transfer telah disetujui admin.
                                Sisa tagihan: <?= rupiah($remaining) ?>
                            </p>
                        </div>
                    </div>

                <?php elseif ($hasPending): ?>

                    <div class="pl-state wait">
                        <div class="pl-state-icon" aria-hidden="true">…</div>
                        <div>
                            <strong>Menunggu verifikasi admin</strong>
                            <p>
                                Bukti pelunasan sudah dikirim dan
                                sedang diperiksa.
                            </p>
                        </div>
                    </div>

                <?php elseif (!$canPay): ?>

                    <div class="pl-state">
                        <div class="pl-state-icon" aria-hidden="true">i</div>
                        <div>
                            <strong>Pelunasan belum tersedia</strong>
                            <p>
                                Pelunasan bisa dikirim setelah DP
                                diverifikasi admin.
                            </p>
                        </div>
                    </div>

                <?php else: ?>

                    <form
                        method="post"
                        enctype="multipart/form-data"
                        class="pl-upload"
                    >
                        <input type="hidden" name="csrf"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden" name="booking_id"
                               value="<?= $bookingId ?>">

                        <label for="proof-<?= $bookingId ?>">
                            Unggah bukti transfer pelunasan
                        </label>

                        <input
                            type="file"
                            id="proof-<?= $bookingId ?>"
                            name="proof"
                            accept=".jpg,.jpeg,.png,.pdf"
                            required
                        >

                        <small>
                            Format JPG, PNG, atau PDF, maksimal 5 MB.
                        </small>

                        <button type="submit" class="btn">
                            Kirim bukti pelunasan
                        </button>
                    </form>

                <?php endif; ?>

            </div>
        </article>

    <?php endforeach; ?>

</div>

<?php include __DIR__ . '/footer.php'; ?>