
<?php
require_once __DIR__ . '/../config.php';
require_admin();

$keys = [
    'dp_percent',
    'late_tolerance_minutes',
    'late_fee_per_hour',
    'new_customer_full_before_delivery',

    // Pembayaran DANA
    'payment_bank',
    'payment_account',
    'payment_owner',

    // Pembayaran BCA
    'bca_account',
    'bca_owner'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach ($keys as $k) {
        $v = trim($_POST[$k] ?? '');

        if (in_array($k, [
            'dp_percent',
            'late_tolerance_minutes',
            'late_fee_per_hour'
        ], true)) {
            $v = (string) max(0, (int) $v);
        }

        if ($k === 'dp_percent') {
            $v = (string) min(100, (int) $v);
        }

        if ($k === 'new_customer_full_before_delivery') {
            $v = isset($_POST[$k]) ? '1' : '0';
        }

        $q = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE
             setting_value = VALUES(setting_value)'
        );

        $q->execute([$k, $v]);
    }

    flash('Pengaturan berhasil disimpan.');
    header('Location: settings.php');
    exit;
}

$pageTitle = 'Pengaturan Admin';
include __DIR__ . '/../header.php';
?>

<style>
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

/* PEMISAH BAGIAN PENGATURAN */
.settings-section {
    margin-bottom: 25px;
    padding-bottom: 25px;
    border-bottom: 1px solid #e2eae4;
}

.settings-section:last-child {
    border-bottom: none;
}

.settings-section h2 {
    font-size: 22px;
    margin-bottom: 10px;
}

.payment-card {
    border: 1px solid #e2eae4;
    border-radius: 14px;
    padding: 22px;
    margin-top: 18px;
    background: #fff;
}

.payment-card h3 {
    font-size: 18px;
    margin-bottom: 8px;
}

.payment-card p {
    margin-bottom: 18px;
}

.payment-bca {
    border-left: 4px solid #176b50;
}

.payment-dana {
    border-left: 4px solid #176b50;
}
</style>

<div class="section" style="padding-top:35px">

    <span class="eyebrow">KEBIJAKAN USAHA</span>

    <h1 style="font-size:38px">
        Pengaturan Auto Motor
    </h1>

    <!-- NAVIGASI ADMIN -->
    <div class="customer-admin-nav">

        <a href="index.php">Dashboard</a>

        <a href="bookings.php">Booking</a>

        <a href="verifikasi_pelunasan.php">
            Verifikasi Pelunasan
        </a>

        <a href="customers.php">Pelanggan</a>

        <a href="deliveries.php">Antar/Kembali</a>
        <a href="rentals.php">Riwayat Sewa</a>
        <a href="damages.php">Kerusakan</a>

        <a href="services.php?type=travel">
            Travel & Pindahan
        </a>

        <a href="reports.php">Laporan</a>

        <a class="active" href="settings.php">
            Pengaturan
        </a>

    </div>

    <div class="form-panel">

        <form method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= e(csrf_token()) ?>"
            >

            <!-- 1. TARIF DAN KEBIJAKAN SEWA -->
            <div class="settings-section">

                <h2>Tarif dan kebijakan sewa</h2>

                <div class="form-grid">

                    <div class="field">
                        <label>DP (%)</label>

                        <input
                            type="number"
                            name="dp_percent"
                            min="0"
                            max="100"
                            value="<?= e(setting('dp_percent', '30')) ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label>
                            Toleransi keterlambatan (menit)
                        </label>

                        <input
                            type="number"
                            name="late_tolerance_minutes"
                            min="0"
                            value="<?= e(setting('late_tolerance_minutes', '20')) ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label>Denda per jam (Rp)</label>

                        <input
                            type="number"
                            name="late_fee_per_hour"
                            min="0"
                            value="<?= e(setting('late_fee_per_hour', '12000')) ?>"
                            required
                        >
                    </div>

                </div>

                <label class="checkbox-row">

                    <input
                        type="checkbox"
                        name="new_customer_full_before_delivery"
                        <?= setting('new_customer_full_before_delivery', '1') === '1' ? 'checked' : '' ?>
                    >

                    Pelanggan baru wajib melunasi pembayaran sebelum pengantaran

                </label>

            </div>

            <!-- 2. PEMBAYARAN DANA -->
            <div class="settings-section">

                <h2>Rekening pembayaran DANA</h2>

                <p class="muted">
                    Informasi akun DANA untuk menerima pembayaran DP pelanggan.
                </p>

                <div class="payment-card payment-dana">

                    <h3>DANA / E-Wallet</h3>

                    <div class="form-grid">

                        <div class="field">
                            <label>Nama metode pembayaran</label>

                            <input
                                type="text"
                                name="payment_bank"
                                value="<?= e(setting('payment_bank', 'DANA')) ?>"
                                placeholder="DANA"
                                required
                            >
                        </div>

                        <div class="field">
                            <label>Nomor akun DANA</label>

                            <input
                                type="text"
                                name="payment_account"
                                value="<?= e(setting('payment_account', '')) ?>"
                                placeholder="Nomor akun DANA"
                                required
                            >
                        </div>

                        <div class="field">
                            <label>Nama pemilik akun</label>

                            <input
                                type="text"
                                name="payment_owner"
                                value="<?= e(setting('payment_owner', '')) ?>"
                                placeholder="Nama pemilik akun"
                                required
                            >
                        </div>

                    </div>

                </div>

            </div>

            <!-- 3. PEMBAYARAN BANK BCA -->
            <div class="settings-section">

                <h2>Rekening pembayaran Bank BCA</h2>

                <p class="muted">
                    Informasi rekening BCA untuk menerima transfer DP pelanggan.
                </p>

                <div class="payment-card payment-bca">

                    <h3>Bank Central Asia (BCA)</h3>

                    <div class="form-grid">

                        <div class="field">
                            <label>Nama bank</label>

                            <input
                                type="text"
                                value="Bank BCA"
                                readonly
                            >
                        </div>

                        <div class="field">
                            <label>Nomor rekening BCA</label>

                            <input
                                type="text"
                                name="bca_account"
                                value="<?= e(setting('bca_account', '')) ?>"
                                placeholder="Masukkan nomor rekening BCA"
                            >
                        </div>

                        <div class="field">
                            <label>Nama pemilik rekening</label>

                            <input
                                type="text"
                                name="bca_owner"
                                value="<?= e(setting('bca_owner', '')) ?>"
                                placeholder="Nama sesuai rekening BCA"
                            >
                        </div>

                    </div>

                </div>

            </div>

            <button type="submit" class="btn">
                Simpan Pengaturan
            </button>

        </form>

    </div>

</div>

<?php include __DIR__ . '/../footer.php'; ?>
