
<?php

require_once 'config.php';

$pageTitle = 'Privasi Data — Auto Motor';

include 'header.php';
?>

<div class="form-wrap wide">

    <span class="eyebrow">PRIVASI</span>

    <h1 style="font-size:38px">
        Penggunaan data pribadi
    </h1>

    <div class="rule-list">

        <div class="rule">
            <h3>Data yang dikumpulkan</h3>

            <p>
                Data akun, kontak, kampus, NIM, dokumen KTP/KTM,
                jadwal, tujuan, dan catatan booking untuk verifikasi
                serta pengelolaan sewa.
            </p>
        </div>

        <div class="rule">
            <h3>Akses terbatas</h3>

            <p>
                Dokumen identitas disimpan di folder privat dan hanya
                dapat diakses admin melalui halaman yang memerlukan
                autentikasi. Jangan unggah dokumen milik orang lain.
            </p>
        </div>

        <div class="rule">
            <h3>Penggunaan</h3>

            <p>
                Data digunakan untuk verifikasi pelanggan, pemrosesan
                booking, pengantaran, pembayaran, dan penyelesaian
                sengketa terkait sewa.
            </p>
        </div>

        <div class="rule">
            <h3>Keamanan dan retensi</h3>

            <p>
                Website ini merupakan prototipe lokal. Sebelum
                digunakan secara publik, pemilik perlu menetapkan
                masa simpan dan penghapusan dokumen, prosedur insiden,
                serta kebijakan privasi final.
            </p>
        </div>

    </div>

</div>

<?php include 'footer.php'; ?>
