
<?php

require_once 'config.php';

$pageTitle = 'Kontak — Auto Motor';

include 'header.php';
?>

<div class="form-wrap">
    <div class="form-panel">

        <span class="eyebrow">HUBUNGI KAMI</span>

        <h1>Auto Motor</h1>

        <p>
            Rental motor khusus mahasiswa.
        </p>

        <div class="rule">
            <h3>Lokasi</h3>
            <p>Perumahan Gili Residence</p>
        </div>

        <div class="rule" style="margin-top:12px">
            <h3>Jam layanan</h3>

            <p>
                07.00–22.00. Admin dapat dihubungi melalui
                WhatsApp untuk pertanyaan dan konfirmasi.
            </p>
        </div>

        <div class="rule" style="margin-top:12px">
            <h3>WhatsApp</h3>
            <p>0878-5028-7441</p>
        </div>

        <a
            class="btn full"
            style="margin-top:18px"
            target="_blank"
            rel="noopener"
            href="<?= e(whatsapp_url(
                'Halo Auto Motor, saya ingin bertanya tentang layanan rental.'
            )) ?>"
        >
            Chat WhatsApp
        </a>

    </div>
</div>

<?php include 'footer.php'; ?>
