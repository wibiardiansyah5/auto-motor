
<?php
require_once 'config.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $university = trim($_POST['university'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$name || !$phone || !$university || strlen($password) < 10) {
        $error = 'Lengkapi semua data. Kata sandi minimal 10 karakter.';
    } else {
        try {
            $email = 'pelanggan_' . bin2hex(random_bytes(12)) . '@auto-motor.local';

            $q = $pdo->prepare(
                "INSERT INTO users
                (name, email, phone, university, nim, password, role)
                VALUES (?, ?, ?, ?, NULL, ?, 'customer')"
            );

            $q->execute([
                $name,
                $email,
                $phone,
                $university,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            flash('Pendaftaran berhasil. Silakan login.');
            header('Location: login.php');
            exit;
        } catch (PDOException $e) {
            $error = 'Pendaftaran gagal. Nomor HP mungkin sudah terdaftar atau terjadi kesalahan database.';
        }
    }
}

$pageTitle = 'Daftar — Auto Motor';
include 'header.php';
?>

<div class="form-wrap">
    <div class="form-panel">
        <span class="eyebrow">AKUN MAHASISWA</span>
        <h1>Buat akun</h1>
        <p>Registrasi untuk membuat akun pelanggan.</p>

        <?php if ($error): ?>
            <div class="alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="field">
                <label>Nama lengkap</label>
                <input name="name" required maxlength="120">
            </div>

            <div class="field">
                <label>Nomor HP / WhatsApp</label>
                <input type="tel" name="phone" required maxlength="30">
            </div>

            <div class="field">
                <label>Perguruan tinggi</label>
                <input name="university" placeholder="Nama kampus" required>
            </div>

            <div class="field">
                <label>Kata sandi (minimal 10 karakter)</label>
                <input type="password" name="password"
                       minlength="10" required autocomplete="new-password">
            </div>

            <button type="submit" class="btn full">
                Daftar sebagai pelanggan
            </button>
        </form>

        <p style="margin-top: 18px">
            Sudah punya akun?
            <a class="text-link" href="login.php">Masuk</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>
