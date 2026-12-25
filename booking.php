
<?php
require_once 'config.php';
require_login();

if (is_admin()) {
    header('Location: admin/index.php');
    exit;
}

$id = (int)($_GET['motor'] ?? $_POST['motor_id'] ?? 0);
$motor = null;

if ($id) {
    $q = $pdo->prepare(
        'SELECT * FROM motors WHERE id = ? AND is_active = 1'
    );
    $q->execute([$id]);
    $motor = $q->fetch();

    if (!$motor) {
        flash('Motor tidak ditemukan.', 'error');
        header('Location: index.php');
        exit;
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        // =====================================
        // 1. VALIDASI JENIS DURASI
        // =====================================

        $type = $_POST['duration'] ?? 'hour';

        if (!in_array($type, ['hour', 'day', 'month'], true)) {
            throw new RuntimeException('Jenis durasi tidak valid.');
        }

        // =====================================
        // 2. AMBIL DATA MOTOR
        // =====================================

        $motorId = (int)($_POST['motor_id'] ?? 0);

        $q = $pdo->prepare(
            'SELECT * FROM motors WHERE id = ? AND is_active = 1'
        );
        $q->execute([$motorId]);
        $motor = $q->fetch();

        if (!$motor) {
            throw new RuntimeException('Pilih motor yang valid.');
        }

        // =====================================
        // 3. VALIDASI JADWAL
        // =====================================

        $start = str_replace('T', ' ', $_POST['start_at'] ?? '');
        $end = str_replace('T', ' ', $_POST['end_at'] ?? '');

        $s = strtotime($start);
        $t = strtotime($end);

        if (!$s || !$t || $t <= $s || $s < time() - 3600) {
            throw new RuntimeException(
                'Tanggal dan waktu booking tidak valid.'
            );
        }

        $hours = (int)ceil(($t - $s) / 3600);

        if ($hours < 4) {
            throw new RuntimeException('Minimal sewa adalah 4 jam.');
        }

        // =====================================
        // 4. DATA PELANGGAN
        // =====================================

        $customerName = trim($_POST['customer_name'] ?? '');
        $customerPhone = trim($_POST['customer_phone'] ?? '');
        $instagram = trim($_POST['instagram'] ?? '');
        $angkatan = trim($_POST['angkatan'] ?? '');
        $friendPhone = trim($_POST['friend_phone'] ?? '');

        if ($customerName === '' || mb_strlen($customerName) > 100) {
            throw new RuntimeException(
                'Nama wajib diisi dan maksimal 100 karakter.'
            );
        }

        if (
            $customerPhone === '' ||
            !preg_match('/^[0-9+\-\s()]{8,20}$/', $customerPhone)
        ) {
            throw new RuntimeException(
                'Nomor WhatsApp tidak valid. Masukkan 8–20 karakter angka atau tanda +.'
            );
        }

        if (mb_strlen($instagram) > 100) {
            throw new RuntimeException(
                'Username Instagram maksimal 100 karakter.'
            );
        }

        if (
            $angkatan !== '' &&
            !preg_match('/^\d{4}$/', $angkatan)
        ) {
            throw new RuntimeException(
                'Angkatan harus berupa tahun 4 digit.'
            );
        }

        if (
            $friendPhone !== '' &&
            !preg_match('/^[0-9+\-\s()]{8,20}$/', $friendPhone)
        ) {
            throw new RuntimeException(
                'Nomor WhatsApp teman tidak valid.'
            );
        }

        // =====================================
        // 5. TUJUAN DAN ALAMAT
        // =====================================

        $purpose = trim($_POST['purpose'] ?? '');
        $zone = trim($_POST['zone'] ?? '');
        $address = trim($_POST['delivery_address'] ?? '');

        if (!$purpose || !$zone || !$address) {
            throw new RuntimeException(
                'Tujuan, zona, dan alamat pengantaran wajib diisi.'
            );
        }

        if (empty($_POST['consent'])) {
            throw new RuntimeException(
                'Persetujuan penggunaan data wajib dicentang.'
            );
        }

        // =====================================
        // 6. CARI TARIF LANGSUNG DARI DATABASE
        // =====================================

        $q = $pdo->prepare("
            SELECT *
            FROM motor_rates
            WHERE motor_id = ?
              AND duration_type = ?
              AND is_active = 1
            ORDER BY id DESC
            LIMIT 1
        ");

        $q->execute([$motorId, $type]);
        $rate = $q->fetch();

        if (!$rate) {
            if ($type === 'month') {
                throw new RuntimeException(
                    'Tarif bulanan untuk motor ini belum diatur admin. Silakan hubungi admin.'
                );
            }

            throw new RuntimeException(
                'Tarif sewa untuk motor ini belum tersedia. Silakan hubungi admin.'
            );
        }

        $price = (float)$rate['price'];
        $minimumUnits = max(1, (int)$rate['minimum_units']);

        if ($price <= 0) {
            throw new RuntimeException(
                'Harga tarif motor belum valid.'
            );
        }

        // =====================================
        // 7. HITUNG TOTAL HARGA
        // =====================================

        if ($type === 'hour') {

            // Tarif per jam, minimal mengikuti minimum_units.
            $units = max($minimumUnits, $hours);
            $total = $price * $units;

        } elseif ($type === 'day') {

            // Tarif harian dihitung per 24 jam.
            $units = max(1, (int)ceil($hours / 24));
            $total = $price * $units;

        } else {

            // Tarif bulanan dihitung per 30 hari.
            $units = max(1, (int)ceil($hours / (24 * 30)));
            $total = $price * $units;

        }

        // =====================================
        // 8. UPLOAD KTM
        // =====================================

        $ktp = null;
        $ktm = customer_upload('ktm', 'ktm');

        if (!$ktm) {
            throw new RuntimeException(
                'Upload KTM wajib untuk pengajuan sewa.'
            );
        }

        // =====================================
        // 9. MULAI TRANSAKSI DATABASE
        // =====================================

        $pdo->beginTransaction();

        // Kunci motor agar tidak diproses bersamaan.
        $lockMotor = $pdo->prepare(
            'SELECT id FROM motors WHERE id = ? AND is_active = 1 FOR UPDATE'
        );

        $lockMotor->execute([$motorId]);

        if (!$lockMotor->fetchColumn()) {
            throw new RuntimeException(
                'Motor tidak tersedia. Silakan pilih motor lain.'
            );
        }

        // =====================================
        // 10. CEK BENTROK JADWAL
        // =====================================

        $q = $pdo->prepare("
            SELECT COUNT(*)
            FROM bookings
            WHERE motor_id = ?
              AND status NOT IN ('cancelled', 'completed')
              AND start_at < ?
              AND end_at > ?
        ");

        $q->execute([
            $motorId,
            date('Y-m-d H:i:s', $t),
            date('Y-m-d H:i:s', $s)
        ]);

        if ((int)$q->fetchColumn() > 0) {
            throw new RuntimeException(
                'Jadwal motor ini bertabrakan dengan booking lain. Pilih waktu atau motor lain.'
            );
        }

        // =====================================
        // 11. BUAT KODE BOOKING
        // =====================================

        $code = 'AM-' . date('ymd') . '-' .
            strtoupper(bin2hex(random_bytes(3)));

        // Hitung DP.
        $dp = round(
            $total * (float)setting('dp_percent', '30') / 100
        );

        // =====================================
        // 12. UPDATE DATA PELANGGAN
        // =====================================

        $q = $pdo->prepare(
            'UPDATE users SET name = ?, phone = ? WHERE id = ?'
        );

        $q->execute([
            $customerName,
            $customerPhone,
            $_SESSION['user']['id']
        ]);

        // =====================================
        // 13. SIMPAN BOOKING
        // =====================================

        $q = $pdo->prepare("
            INSERT INTO bookings (
                booking_code,
                user_id,
                motor_id,
                start_at,
                end_at,
                duration_type,
                purpose,
                zone,
                delivery_address,
                instagram,
                angkatan,
                friend_phone,
                notes,
                ktp_path,
                ktm_path,
                total_price,
                dp_amount,
                status,
                payment_status
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                'pending_verification',
                'unpaid'
            )
        ");

        $q->execute([
            $code,
            $_SESSION['user']['id'],
            $motorId,
            date('Y-m-d H:i:s', $s),
            date('Y-m-d H:i:s', $t),
            $type,
            $purpose,
            $zone,
            $address,
            $instagram !== '' ? $instagram : null,
            $angkatan !== '' ? $angkatan : null,
            $friendPhone !== '' ? $friendPhone : null,
            trim($_POST['notes'] ?? ''),
            $ktp,
            $ktm,
            $total,
            $dp
        ]);

        $bid = $pdo->lastInsertId();

        // =====================================
        // 14. SIMPAN DATA PENGANTARAN
        // =====================================

        $q = $pdo->prepare(
            'INSERT INTO deliveries (booking_id, delivery_address)
             VALUES (?, ?)'
        );

        $q->execute([$bid, $address]);

        // Selesaikan transaksi.
        $pdo->commit();

        // =====================================
        // 15. UPDATE SESSION
        // =====================================

        $_SESSION['user']['name'] = $customerName;
        $_SESSION['user']['phone'] = $customerPhone;

        $_SESSION['last_booking'] = [
            'code' => $code,
            'total' => $total,
            'dp' => $dp,
            'motor' => $motor['name']
        ];

        header(
            'Location: booking_success.php?code=' . urlencode($code)
        );
        exit;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex instanceof PDOException
            ? 'Terjadi masalah saat menyimpan booking. Periksa struktur database atau hubungi admin.'
            : $ex->getMessage();
    }
}

// =====================================
// 16. AMBIL DAFTAR MOTOR
// =====================================

$pageTitle = 'Booking — Auto Motor';
include 'header.php';

$all = $pdo->query(
    'SELECT id, name FROM motors
     WHERE is_active = 1
     ORDER BY name'
)->fetchAll();
?>

<div class="form-wrap wide">
    <div class="form-panel">

        <span class="eyebrow">
            FORMULIR SEWA KHUSUS MAHASISWA
        </span>

        <h1>Ajukan booking</h1>

        <p>
            Pesanan belum disetujui sampai admin memverifikasi KTM,
            jadwal, dan ketersediaan motor.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <div class="note">
            Minimal sewa 4 jam. KTM wajib diunggah untuk verifikasi
            penyewaan. Format file JPG, PNG, atau PDF, maksimal 5 MB.
        </div>

        <form method="post"
              enctype="multipart/form-data"
              style="margin-top:18px">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-grid">

                <!-- NAMA -->
                <div class="field">
                    <label>Nama lengkap</label>

                    <input
                        type="text"
                        name="customer_name"
                        value="<?= e($_POST['customer_name'] ?? $_SESSION['user']['name'] ?? '') ?>"
                        maxlength="100"
                        required
                    >
                </div>

                <!-- WHATSAPP -->
                <div class="field">
                    <label>Nomor WhatsApp</label>

                    <input
                        type="tel"
                        name="customer_phone"
                        value="<?= e($_POST['customer_phone'] ?? $_SESSION['user']['phone'] ?? '') ?>"
                        maxlength="20"
                        placeholder="Contoh: 081234567890"
                        required
                    >
                </div>

                <!-- INSTAGRAM -->
                <div class="field">
                    <label>Instagram</label>

                    <input
                        type="text"
                        name="instagram"
                        value="<?= e($_POST['instagram'] ?? '') ?>"
                        maxlength="100"
                        placeholder="Contoh: @username"
                    >
                </div>

                <!-- ANGKATAN -->
                <div class="field">
                    <label>Prodi dan Angkatan</label>

                    <input
                        type="text"
                        name="angkatan"
                        value="<?= e($_POST['angkatan'] ?? '') ?>"
                        maxlength="4"
                        placeholder="Contoh: 2024"
                    >
                </div>

                <!-- WHATSAPP TEMAN -->
                <div class="field">
                    <label>WhatsApp teman</label>

                    <input
                        type="tel"
                        name="friend_phone"
                        value="<?= e($_POST['friend_phone'] ?? '') ?>"
                        maxlength="20"
                        placeholder="Nomor WhatsApp teman"
                    >
                </div>

                <!-- PILIH MOTOR -->
                <div class="field">
                    <label>Pilih motor</label>

                    <select name="motor_id" required>
                        <option value="">Pilih motor</option>

                        <?php foreach ($all as $m): ?>
                            <option
                                value="<?= (int)$m['id'] ?>"
                                <?= ((int)($_POST['motor_id'] ?? $id) === (int)$m['id']) ? 'selected' : '' ?>
                            >
                                <?= e($m['name']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <!-- MULAI SEWA -->
                <div class="field">
                    <label>Mulai sewa</label>

                    <input
                        type="datetime-local"
                        name="start_at"
                        value="<?= e($_POST['start_at'] ?? '') ?>"
                        required
                    >
                </div>

                <!-- PENGEMBALIAN -->
                <div class="field">
                    <label>Pengembalian</label>

                    <input
                        type="datetime-local"
                        name="end_at"
                        value="<?= e($_POST['end_at'] ?? '') ?>"
                        required
                    >
                </div>

                <!-- DURASI -->
                <div class="field">
                    <label>Durasi/tarif</label>

                    <select name="duration" required>

                        <option
                            value="hour"
                            <?= ($_POST['duration'] ?? 'hour') === 'hour' ? 'selected' : '' ?>
                        >
                            Per jam
                        </option>

                        <option
                            value="day"
                            <?= ($_POST['duration'] ?? '') === 'day' ? 'selected' : '' ?>
                        >
                            Harian / 24 jam
                        </option>

                        <option
                            value="month"
                            <?= ($_POST['duration'] ?? '') === 'month' ? 'selected' : '' ?>
                        >
                            Bulanan / 30 hari
                        </option>

                    </select>
                </div>

                <!-- TUJUAN -->
                <div class="field">
                    <label>Tujuan penggunaan</label>

                    <select name="purpose" required>

                        <option value="">Pilih tujuan</option>

                        <?php
                        $purposes = [
                            'Kuliah/kegiatan kampus',
                            'Keperluan harian',
                            'Jalan-jalan',
                            'Travel pribadi',
                            'Pindahan',
                            'Lainnya'
                        ];

                        foreach ($purposes as $p):
                        ?>

                            <option
                                value="<?= e($p) ?>"
                                <?= ($_POST['purpose'] ?? '') === $p ? 'selected' : '' ?>
                            >
                                <?= e($p) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <!-- ZONA -->
                <div class="field">
                    <label>Zona/lokasi tujuan</label>

                    <input
                        name="zone"
                        value="<?= e($_POST['zone'] ?? '') ?>"
                        required
                        placeholder="Contoh: area Bangkalan"
                    >
                </div>

                <!-- ALAMAT -->
                <div class="field">
                    <label>Alamat pengantaran</label>

                    <input
                        name="delivery_address"
                        value="<?= e($_POST['delivery_address'] ?? '') ?>"
                        required
                        placeholder="Alamat lengkap untuk pengantaran"
                    >
                </div>

                <!-- KTM -->
                <div class="field">
                    <label>Upload KTM</label>

                    <input
                        type="file"
                        name="ktm"
                        accept=".jpg,.jpeg,.png,.pdf"
                        required
                    >
                </div>

            </div>

            <!-- CATATAN -->
            <div class="field">
                <label>Catatan tambahan</label>

                <textarea
                    name="notes"
                    placeholder="Catatan jadwal, lokasi, atau kebutuhan"
                ><?= e($_POST['notes'] ?? '') ?></textarea>
            </div>

            <!-- PERSETUJUAN DATA -->
            <label class="checkbox-row">

                <input
                    type="checkbox"
                    name="consent"
                    value="1"
                    required
                    <?= !empty($_POST['consent']) ? 'checked' : '' ?>
                >

                Saya menyetujui penggunaan KTM dan data kontak untuk
                verifikasi serta pengelolaan penyewaan Auto Motor.

            </label>

            <!-- PERSETUJUAN ATURAN -->
            <label class="checkbox-row">

                <input type="checkbox" required>

                Saya sudah membaca
                <a class="text-link" href="aturan.php">
                    syarat dan ketentuan
                </a>.

            </label>

            <button type="submit" class="btn">
                Kirim Pengajuan Booking
            </button>

        </form>

    </div>
</div>

<?php include 'footer.php'; ?>
