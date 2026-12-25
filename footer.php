
</main>

<footer class="footer">

    <div class="footer-inner">

        <a class="brand brand-footer" href="index.php">
            <span class="brand-mark">AM</span>

            <span>
                AUTO <b>MOTOR</b>
                <small>RENTAL MAHASISWA</small>
            </span>
        </a>

        <p>
            Rental motor khusus mahasiswa.
            Berlokasi di Gili Residence.
        </p>

        <div class="footer-contact">

            <a
                href="<?= e(whatsapp_url(
                    'Halo Auto Motor, saya ingin bertanya tentang sewa motor.'
                )) ?>"
                target="_blank"
                rel="noopener"
            >
                WhatsApp: 0878-5028-7441 ↗
            </a>

            <span>
                Jam layanan 07.00–22.00 ·
                Admin online untuk pertanyaan
            </span>

        </div>

    </div>

    <div class="copyright">

        <a href="privasi.php">Privasi Data</a>
        ·
        <a href="payment.php">Pembayaran</a>
        ·
        © <?= date('Y') ?> Auto Motor.
        Dibuat untuk memudahkan mobilitas mahasiswa.

    </div>

</footer>

<script src="assets/app.js"></script>

</body>
</html>
