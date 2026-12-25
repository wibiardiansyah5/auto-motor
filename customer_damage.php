
<?php
require_once __DIR__ . '/config.php';
require_login();

// Admin tidak diperbolehkan menggunakan halaman laporan pelanggan.
if (is_admin()) {
    header('Location: admin/index.php');
    exit;
}

$userId = (int) ($_SESSION['user']['id'] ?? 0);
$bookingId = (int) ($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);

// Ambil data booking berdasarkan pelanggan yang sedang login.
$q = $pdo->prepare("
    SELECT
        b.*,
        m.name AS motor_name
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    WHERE b.id = ?
      AND b.user_id = ?
    LIMIT 1
");
$q->execute([$bookingId, $userId]);

$booking = $q->fetch(PDO::FETCH_ASSOC);

// Pastikan booking ditemukan dan merupakan milik pelanggan.
if (!$booking) {
    http_response_code(404);
    exit('Booking tidak ditemukan.');
}

$error = '';

/*
|--------------------------------------------------------------------------
| PROSES KIRIM LAPORAN KERUSAKAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        /*
         * Pelanggan dapat melaporkan kerusakan kapan saja.
         * Tidak ada pembatasan berdasarkan status booking atau pembayaran.
         * Kepemilikan booking tetap diverifikasi berdasarkan user_id.
         */

        $description = trim($_POST['description'] ?? '');

        if ($description === '' || mb_strlen($description) < 5) {
            throw new RuntimeException(
                'Deskripsi kerusakan minimal 5 karakter.'
            );
        }

        if (mb_strlen($description) > 3000) {
            throw new RuntimeException(
                'Deskripsi kerusakan maksimal 3000 karakter.'
            );
        }

        // Upload bukti kerusakan bersifat opsional.
        $evidence = null;

        if (
            isset($_FILES['evidence']) &&
            $_FILES['evidence']['error'] !== UPLOAD_ERR_NO_FILE
        ) {
            $evidence = customer_upload('evidence', 'damage');
        }

        // Simpan laporan dengan status menunggu pemeriksaan admin.
        $q = $pdo->prepare("
            INSERT INTO damage_reports (
                booking_id,
                description,
                evidence_path,
                fee_amount,
                status
            )
            VALUES (?, ?, ?, 0, 'reported')
        ");

        $q->execute([
            $bookingId,
            $description,
            $evidence
        ]);

        flash(
            'Laporan kerusakan berhasil dikirim dan menunggu pemeriksaan admin.'
        );

        header(
            'Location: customer_damage.php?booking_id=' . $bookingId
        );
        exit;

    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            error_log('Customer damage error: ' . $e->getMessage());

            $error = 'Laporan gagal disimpan. Silakan periksa struktur tabel damage_reports.';
        } else {
            $error = $e->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL RIWAYAT LAPORAN KERUSAKAN
|--------------------------------------------------------------------------
*/

$q = $pdo->prepare("
    SELECT *
    FROM damage_reports
    WHERE booking_id = ?
    ORDER BY created_at DESC
");

$q->execute([$bookingId]);
$reports = $q->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Laporan Kerusakan — Auto Motor';

include __DIR__ . '/header.php';
?>

<div class="form-wrap wide">
    <div class="form-panel">

        <span class="eyebrow">
            PELAPORAN KONDISI MOTOR
        </span>

        <h1>Laporan kerusakan motor</h1>

        <p>
            Booking:
            <strong>
                <?= e($booking['booking_code']) ?>
            </strong>
            ·
            <?= e($booking['motor_name'] ?? '-') ?>
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <div class="note" style="margin:20px 0">
            Pelanggan dapat mengirim laporan kerusakan kapan saja,
            termasuk setelah melakukan pelunasan maupun setelah
            penyewaan selesai. Pastikan laporan sesuai dengan
            kondisi motor pada booking yang dipilih.
        </div>

        <h2>Tambah laporan</h2>

        <form
            method="post"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="booking_id"
                value="<?= $bookingId ?>"
            >

            <div class="field">
                <label>Deskripsi kerusakan</label>

                <textarea
                    name="description"
                    rows="4"
                    maxlength="3000"
                    required
                    placeholder="Jelaskan bagian motor yang rusak dan kondisi saat ditemukan"
                ></textarea>
            </div>

            <div class="field">
                <label>Foto bukti (opsional)</label>

                <input
                    type="file"
                    name="evidence"
                    accept=".jpg,.jpeg,.png,.pdf"
                >

                <small>
                    JPG, PNG, atau PDF, maksimal 5 MB.
                </small>
            </div>

            <button
                class="btn"
                type="submit"
            >
                Kirim Laporan
            </button>

        </form>

        <h2 style="margin-top:30px">
            Riwayat laporan
        </h2>

        <div class="table-wrap">
            <table>

                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Deskripsi</th>
                        <th>Biaya</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($reports as $r): ?>

                        <tr>

                            <td>
                                <?= e($r['created_at']) ?>
                            </td>

                            <td>
                                <?= nl2br(e($r['description'])) ?>

                                <?php if (!empty($r['evidence_path'])): ?>
                                    <br>

                                    <a
                                        class="text-link"
                                        href="damage_evidence.php?id=<?= (int) $r['id'] ?>"
                                    >
                                        Lihat foto bukti
                                    </a>
                                <?php endif; ?>

                            </td>

                            <td>
                                <?= rupiah($r['fee_amount']) ?>
                            </td>

                            <td>
                                <?= e($r['status']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$reports): ?>

                        <tr>
                            <td colspan="4">
                                Belum ada laporan kerusakan.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>
        </div>

        <a
            class="text-link"
            href="riwayat.php"
        >
            Kembali ke riwayat booking
        </a>

    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
