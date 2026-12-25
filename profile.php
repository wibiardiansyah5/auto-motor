<?php

require_once __DIR__ . '/config.php';
require_login();

$error = '';

// =====================================================
// AMBIL DATA PROFIL PELANGGAN
// =====================================================
$userId = $_SESSION['user']['id'];

$q = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$q->execute([$userId]);
$u = $q->fetch(PDO::FETCH_ASSOC);

if (!$u) {
    die('Data pelanggan tidak ditemukan.');
}

// =====================================================
// PROSES SIMPAN PROFIL DAN UPLOAD FOTO
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $name       = trim($_POST['name'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $university = trim($_POST['university'] ?? '');
    $prodi      = trim($_POST['prodi'] ?? '');

    $newPhoto  = null;
    $uploadDir = __DIR__ . '/uploads/profil/';

    if ($name === '' || $phone === '') {
        $error = 'Nama dan nomor WhatsApp wajib diisi.';
    }

    // -------------------------------------------------
    // VALIDASI DAN UPLOAD FOTO
    // -------------------------------------------------
    if (
        $error === '' &&
        isset($_FILES['profile_photo']) &&
        $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES['profile_photo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Foto gagal diupload. Silakan coba kembali.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $error = 'Ukuran foto maksimal 2 MB.';
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $error = 'File foto tidak valid.';
        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedTypes[$mime])) {
                $error = 'Format foto harus JPG, PNG, atau WEBP.';
            } else {

                // Buat folder otomatis jika belum tersedia.
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                    $error = 'Folder penyimpanan foto gagal dibuat.';
                } else {

                    // Nama file acak agar tidak bentrok.
                    $newPhoto = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];
                    $destination = $uploadDir . $newPhoto;

                    if (!move_uploaded_file($file['tmp_name'], $destination)) {
                        $error = 'Foto tidak berhasil disimpan.';
                        $newPhoto = null;
                    }
                }
            }
        }
    }

    // -------------------------------------------------
    // SIMPAN DATA KE DATABASE
    // -------------------------------------------------
    if ($error === '') {

        try {

            $q = $pdo->prepare("
                UPDATE users
                SET
                    name = ?,
                    phone = ?,
                    university = ?,
                    prodi = ?,
                    profile_photo = COALESCE(?, profile_photo)
                WHERE id = ?
            ");

            $q->execute([$name, $phone, $university, $prodi, $newPhoto, $userId]);

            // Perbarui session.
            $_SESSION['user']['name']       = $name;
            $_SESSION['user']['phone']      = $phone;
            $_SESSION['user']['university'] = $university;
            $_SESSION['user']['prodi']      = $prodi;

            flash('Profil berhasil diperbarui.');

            header('Location: profile.php');
            exit;

        } catch (PDOException $e) {

            $error = 'Gagal menyimpan profil. Silakan periksa database.';

            // Hapus file baru jika penyimpanan database gagal.
            if ($newPhoto !== null && is_file($uploadDir . $newPhoto)) {
                unlink($uploadDir . $newPhoto);
            }
        }
    }

    // Ambil kembali data terbaru untuk ditampilkan.
    $q = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $q->execute([$userId]);
    $u = $q->fetch(PDO::FETCH_ASSOC);
}

// =====================================================
// INISIAL DAN FOTO PROFIL
// =====================================================
$displayName = trim($u['name'] ?? '');

$initial = $displayName !== ''
    ? mb_strtoupper(mb_substr($displayName, 0, 1))
    : '?';

$profilePhoto = '';

if (!empty($u['profile_photo'])) {

    $photoName = basename($u['profile_photo']);
    $photoPath = __DIR__ . '/uploads/profil/' . $photoName;

    if (is_file($photoPath)) {
        $profilePhoto = 'uploads/profil/' . rawurlencode($photoName);
    }
}

$pageTitle = 'Profil Pelanggan';

include 'header.php';

?>

<style>
.pf-wrap {
    --pf-green: #0f6b4f;
    --pf-green-dark: #0a4f3a;
    --pf-green-soft: #e8f3ee;
    --pf-ink: #101c17;
    --pf-text: #34443d;
    --pf-muted: #6a7a73;
    --pf-line: #e3e9e5;
    --pf-bg: #f6f8f7;
    --pf-radius: 16px;

    max-width: 1080px;
    margin: 0 auto;
    padding: clamp(24px, 4vw, 48px) 20px 64px;

    display: grid;
    grid-template-columns: 320px minmax(0, 1fr);
    gap: 28px;
    align-items: start;

    font-family: inherit;
    color: var(--pf-text);
}

.pf-wrap *,
.pf-wrap *::before,
.pf-wrap *::after {
    box-sizing: border-box;
}

.pf-card {
    background: #fff;
    border: 1px solid var(--pf-line);
    border-radius: var(--pf-radius);
    box-shadow: 0 1px 2px rgba(16, 28, 23, .04), 0 8px 24px -12px rgba(16, 28, 23, .10);
    overflow: hidden;
}

/* ---------- Kartu ringkasan (kiri) ---------- */
.pf-side {
    position: sticky;
    top: 24px;
}

.pf-cover {
    height: 96px;
    background:
        radial-gradient(circle at 85% 20%, rgba(255, 255, 255, .16), transparent 45%),
        linear-gradient(120deg, var(--pf-green-dark), var(--pf-green));
}

.pf-side-body {
    padding: 0 24px 24px;
    text-align: center;
}

.pf-avatar {
    width: 104px;
    height: 104px;
    margin: -52px auto 14px;
    border-radius: 50%;
    border: 4px solid #fff;
    background: linear-gradient(135deg, var(--pf-green), #2f9a78);
    color: #fff;
    display: grid;
    place-items: center;
    overflow: hidden;
    font-size: 40px;
    font-weight: 700;
    box-shadow: 0 6px 16px -6px rgba(10, 79, 58, .5);
}

.pf-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.pf-side h2 {
    margin: 0 0 4px;
    font-size: 20px;
    line-height: 1.3;
    font-weight: 700;
    color: var(--pf-ink);
    overflow-wrap: anywhere;
}

.pf-sub {
    margin: 0;
    font-size: 14px;
    color: var(--pf-muted);
    text-transform: capitalize;
}

.pf-meta {
    margin: 22px 0 0;
    padding: 6px 0 0;
    border-top: 1px solid var(--pf-line);
    text-align: left;
}

.pf-meta-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 0;
    border-bottom: 1px solid var(--pf-line);
}

.pf-meta-item:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.pf-meta-icon {
    flex: none;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: var(--pf-green-soft);
    color: var(--pf-green);
    display: grid;
    place-items: center;
}

.pf-meta-icon svg {
    width: 17px;
    height: 17px;
}

.pf-meta-text {
    min-width: 0;
}

.pf-meta dt {
    margin: 0 0 2px;
    font-size: 12px;
    color: var(--pf-muted);
}

.pf-meta dd {
    margin: 0;
    font-size: 14px;
    font-weight: 500;
    color: var(--pf-ink);
    overflow-wrap: anywhere;
}

/* ---------- Form (kanan) ---------- */
.pf-head {
    padding: 32px 36px 24px;
    border-bottom: 1px solid var(--pf-line);
}

.pf-head h1 {
    margin: 0 0 6px;
    font-size: clamp(24px, 3.4vw, 30px);
    line-height: 1.2;
    letter-spacing: -0.02em;
    font-weight: 700;
    color: var(--pf-ink);
}

.pf-lead {
    margin: 0;
    max-width: 60ch;
    font-size: 15px;
    line-height: 1.6;
    color: var(--pf-muted);
}

.pf-form {
    padding: 0;
}

.pf-section {
    padding: 28px 36px;
    border-bottom: 1px solid var(--pf-line);
}

.pf-section h3 {
    margin: 0 0 4px;
    font-size: 16px;
    font-weight: 700;
    color: var(--pf-ink);
}

.pf-section-desc {
    margin: 0 0 20px;
    font-size: 13.5px;
    color: var(--pf-muted);
}

.pf-alert {
    margin: 24px 36px 0;
    padding: 12px 16px;
    border-radius: 12px;
    font-size: 14px;
    line-height: 1.5;
    display: flex;
    gap: 10px;
    align-items: flex-start;
}

.pf-alert svg {
    flex: none;
    width: 18px;
    height: 18px;
    margin-top: 1px;
}

.pf-alert.error {
    background: #fef3f2;
    color: #b42318;
    border: 1px solid #fecdca;
}

/* Ganti foto (di bawah avatar) */
.pf-photo-edit {
    margin: 0 0 18px;
}

.pf-file-input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    overflow: hidden;
    pointer-events: none;
}

.pf-upload-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 16px;
    font-size: 14px;
    font-weight: 600;
    color: var(--pf-ink);
    background: #fff;
    border: 1px solid #cfd9d4;
    border-radius: 10px;
    cursor: pointer;
    transition: background .15s, border-color .15s;
}

.pf-upload-btn svg {
    width: 16px;
    height: 16px;
}

.pf-upload-btn:hover {
    background: var(--pf-bg);
    border-color: #b6c4bd;
}

.pf-file-input:focus-visible + .pf-upload-btn {
    outline: 3px solid rgba(15, 107, 79, .35);
    outline-offset: 2px;
}

.pf-file-name {
    display: none !important;
}

.pf-file-name.is-error {
    color: #b42318;
}

/* Field */
.pf-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.pf-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.pf-field.full {
    grid-column: 1 / -1;
}

.pf-field label {
    font-size: 14px;
    font-weight: 600;
    color: var(--pf-ink);
}

.pf-field .req {
    color: #d92d20;
    margin-left: 2px;
}

.pf-field input {
    width: 100%;
    height: 46px;
    padding: 0 14px;
    font: inherit;
    font-size: 15px;
    color: var(--pf-ink);
    background: #fff;
    border: 1px solid #d3ddd8;
    border-radius: 10px;
    transition: border-color .15s, box-shadow .15s;
}

.pf-field input::placeholder {
    color: #9aa9a2;
}

.pf-field input:hover:not(:disabled) {
    border-color: #b6c4bd;
}

.pf-field input:focus {
    outline: none;
    border-color: var(--pf-green);
    box-shadow: 0 0 0 4px rgba(15, 107, 79, .14);
}

.pf-field input:disabled {
    background: var(--pf-bg);
    color: var(--pf-muted);
    cursor: not-allowed;
}

.pf-hint {
    font-size: 12.5px;
    color: var(--pf-muted);
}

/* Aksi */
.pf-actions {
    padding: 20px 36px;
    background: var(--pf-bg);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
}

.pf-actions-note {
    font-size: 13px;
    color: var(--pf-muted);
}

.pf-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-width: 176px;
    height: 46px;
    padding: 0 24px;
    font: inherit;
    font-size: 15px;
    font-weight: 600;
    color: #fff;
    background: var(--pf-green);
    border: 0;
    border-radius: 10px;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(10, 79, 58, .3);
    transition: background .15s, transform .1s;
}

.pf-submit:hover {
    background: var(--pf-green-dark);
}

.pf-submit:active {
    transform: translateY(1px);
}

.pf-submit:focus-visible {
    outline: 3px solid rgba(15, 107, 79, .4);
    outline-offset: 2px;
}

/* Responsif */
@media (max-width: 900px) {
    .pf-wrap {
        grid-template-columns: 1fr;
    }

    .pf-side {
        position: static;
    }
}

@media (max-width: 560px) {
    .pf-head,
    .pf-section,
    .pf-actions {
        padding-left: 20px;
        padding-right: 20px;
    }

    .pf-alert {
        margin-left: 20px;
        margin-right: 20px;
    }

    .pf-grid {
        grid-template-columns: 1fr;
    }

    .pf-actions {
        flex-direction: column-reverse;
        align-items: stretch;
        text-align: center;
    }

    .pf-submit {
        width: 100%;
    }
}
</style>

<div class="pf-wrap">

    <!-- RINGKASAN AKUN -->
    <aside class="pf-card pf-side">

        <div class="pf-cover"></div>

        <div class="pf-side-body">

            <div class="pf-avatar" id="sideAvatar">
                <?php if ($profilePhoto !== ''): ?>
                    <img src="<?= e($profilePhoto) ?>" alt="Foto profil <?= e($u['name']) ?>">
                <?php else: ?>
                    <?= e($initial) ?>
                <?php endif; ?>
            </div>

            <div class="pf-photo-edit">
                <input
                    type="file"
                    class="pf-file-input"
                    id="profile_photo"
                    name="profile_photo"
                    form="profileForm"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >
                <label for="profile_photo" class="pf-upload-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg>
                    <?= $profilePhoto !== '' ? 'Ganti foto' : 'Pilih foto' ?>
                </label>
                <p class="pf-file-name" id="photoName">JPG, PNG, atau WEBP. Maks 2 MB.</p>
            </div>

            <h2><?= e($u['name'] ?? '') ?></h2>

            <p class="pf-sub">
                <?= e(($u['university'] ?? '') !== '' ? $u['university'] : 'Perguruan tinggi belum diisi') ?>
            </p>

            <dl class="pf-meta">

                <div class="pf-meta-item">
                    <span class="pf-meta-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/></svg>
                    </span>
                    <div class="pf-meta-text">
                        <dt>Program studi</dt>
                        <dd><?= e(($u['prodi'] ?? '') !== '' ? $u['prodi'] : '—') ?></dd>
                    </div>
                </div>

                <div class="pf-meta-item">
                    <span class="pf-meta-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
                    </span>
                    <div class="pf-meta-text">
                        <dt>WhatsApp</dt>
                        <dd><?= e(($u['phone'] ?? '') !== '' ? $u['phone'] : '—') ?></dd>
                    </div>
                </div>

                <div class="pf-meta-item">
                    <span class="pf-meta-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
                    </span>
                    <div class="pf-meta-text">
                        <dt>Email akun</dt>
                        <dd><?= e($u['email'] ?? '') ?></dd>
                    </div>
                </div>

            </dl>

        </div>

    </aside>

    <!-- FORM PROFIL -->
    <section class="pf-card">

        <div class="pf-head">
            <h1>Profil saya</h1>
            <p class="pf-lead">
                Data ini dipakai admin untuk memverifikasi booking
                dan menghubungimu saat motor diantar.
            </p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="pf-alert error" role="alert">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="pf-form" id="profileForm">

            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <!-- DATA DIRI -->
            <div class="pf-section">

                <h3>Data diri</h3>
                <p class="pf-section-desc">Pastikan data sesuai agar proses verifikasi booking lebih cepat.</p>

                <div class="pf-grid">

                    <div class="pf-field">
                        <label for="name">Nama lengkap<span class="req">*</span></label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="<?= e($u['name'] ?? '') ?>"
                            placeholder="Sesuai KTP"
                            autocomplete="name"
                            required
                        >
                    </div>

                    <div class="pf-field">
                        <label for="phone">Nomor WhatsApp<span class="req">*</span></label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="<?= e($u['phone'] ?? '') ?>"
                            placeholder="08xxxxxxxxxx"
                            autocomplete="tel"
                            required
                        >
                    </div>

                    <div class="pf-field">
                        <label for="university">Perguruan tinggi</label>
                        <input
                            type="text"
                            id="university"
                            name="university"
                            value="<?= e($u['university'] ?? '') ?>"
                            placeholder="Nama kampus"
                        >
                    </div>

                    <div class="pf-field">
                        <label for="prodi">Program studi</label>
                        <input
                            type="text"
                            id="prodi"
                            name="prodi"
                            value="<?= e($u['prodi'] ?? '') ?>"
                            placeholder="Program studi"
                        >
                    </div>

                </div>

            </div>

            <!-- AKUN -->
            <div class="pf-section">

                <h3>Akun</h3>
                <p class="pf-section-desc">Email dipakai untuk masuk dan tidak dapat diubah.</p>

                <div class="pf-field">
                    <label for="email">Email</label>
                    <input
                        type="email"
                        id="email"
                        value="<?= e($u['email'] ?? '') ?>"
                        disabled
                    >
                </div>

            </div>

            <div class="pf-actions">
                <span class="pf-actions-note"><span style="color:#d92d20">*</span> Wajib diisi</span>
                <button type="submit" class="pf-submit">Simpan perubahan</button>
            </div>

        </form>

    </section>

</div>

<script>
(function () {
    var input   = document.getElementById('profile_photo');
    var preview = document.getElementById('sideAvatar');
    var label   = document.getElementById('photoName');
    var MAX     = 2 * 1024 * 1024;

    if (!input) return;

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        label.classList.remove('is-error');

        if (!file) return;

        if (file.size > MAX) {
            label.textContent = 'Ukuran foto maksimal 2 MB.';
            label.classList.add('is-error');
            input.value = '';
            return;
        }

        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
            label.textContent = 'Format foto harus JPG, PNG, atau WEBP.';
            label.classList.add('is-error');
            input.value = '';
            return;
        }

        var img = document.createElement('img');
        img.alt = 'Pratinjau foto baru';
        img.src = URL.createObjectURL(file);
        preview.innerHTML = '';
        preview.appendChild(img);

        label.textContent = 'Foto baru dipilih. Klik "Simpan perubahan" untuk menyimpan.';
    });
})();
</script>

<?php include 'footer.php'; ?>