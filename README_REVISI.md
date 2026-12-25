# Auto Motor V2 — Paket Revisi

Paket ini merupakan pengembangan dari source code Auto Motor V2 yang diberikan, bukan website baru.

## Perubahan utama
- Menambahkan halaman pelanggan `customer_damage.php` untuk mengirim laporan kerusakan beserta bukti.
- Menambahkan `admin/damages.php` untuk admin meninjau laporan, menyetujui/menolak, dan menentukan biaya perbaikan.
- Menambahkan `damage_evidence.php` untuk menampilkan bukti secara aman (pelanggan hanya dapat melihat bukti booking miliknya; admin dapat melihat seluruh bukti).
- Mengembangkan `admin/deliveries.php` untuk mencatat waktu kembali aktual, menghitung denda berdasarkan toleransi dan tarif per jam, serta mencatat status dan waktu serah terima/pengembalian KTM fisik.
- Menambahkan `admin/rentals.php` untuk daftar penyewaan aktif/selesai dengan pencarian dan rincian biaya.
- Mengembangkan `admin/reports.php` dengan periode tanggal, rincian sewa/denda/kerusakan/tagihan, cetak atau simpan sebagai PDF melalui dialog cetak browser, dan ekspor CSV yang dapat dibuka di Excel.
- Memperbarui `riwayat.php`, `pelunasan.php`, `admin/verifikasi_pelunasan.php`, dan `payment.php` agar rincian tagihan dan pelunasan memperhitungkan biaya tambahan.
- Memperbarui schema dasar dan menambahkan migration yang mempertahankan data lama.

## Cara menerapkan pada XAMPP (database yang sudah berisi data)
1. Salin folder `Auto_Motor_V2` hasil ekstrak ke `C:\xampp\htdocs\`.
2. Backup database `db_auto_motor` terlebih dahulu melalui phpMyAdmin (Export).
3. Buka phpMyAdmin, pilih database `db_auto_motor`.
4. Pilih menu Import, lalu jalankan `database/migration_revisi_automotor.sql`.
5. Jangan import ulang file schema dasar ke database lama. Untuk database yang sudah ada, cukup jalankan migration.
6. Pastikan folder `private_uploads` dapat ditulisi oleh PHP.
7. Buka website dan login sebagai admin untuk menguji menu Kerusakan, Riwayat Sewa, Antar/Kembali, dan Laporan.

## Database baru
Untuk instalasi database kosong, import `database/db_auto_motor.sql`, buat akun admin sesuai mekanisme proyek, lalu jalankan migration `database/migration_revisi_automotor.sql`. Migration aman dijalankan lebih dari sekali untuk kolom-kolom tambahan.

## Aturan perhitungan denda
Denda dihitung saat admin menyimpan status pengembalian motor sebagai `returned`.
- Menit terlambat = selisih waktu aktual dengan jadwal kembali dikurangi toleransi.
- Jika hasilnya positif, jam denda dibulatkan ke atas.
- Denda = jumlah jam denda × tarif denda per jam pada Pengaturan.
- Perhitungan disimpan pada booking, sehingga reload halaman tidak menambahkan denda kedua kali. Jika admin mengubah waktu aktual dan menyimpan ulang, nilai dihitung ulang berdasarkan waktu terbaru.

## Catatan output laporan
- Tombol Cetak / Simpan PDF menggunakan fitur Print browser. Pada dialog printer pilih **Save as PDF**.
- Download Excel menghasilkan CSV UTF-8 yang dapat dibuka di Microsoft Excel.

## Pemeriksaan yang dilakukan
- Semua file PHP diperiksa dengan `php -l` dan tidak ditemukan syntax error.
- Pengujian koneksi ke MySQL, proses upload aktual, dan alur klik browser belum dapat dijalankan di lingkungan ini. Jalankan pengujian manual sesuai checklist berikut.

## Checklist uji
1. Pelanggan membuat booking dan mengirim DP.
2. Admin memverifikasi DP.
3. Admin mengubah status pengantaran menjadi Sudah diserahkan.
4. Admin mengubah KTM fisik menjadi Sudah diserahkan; periksa waktu tercatat.
5. Ubah KTM menjadi Sudah dikembalikan setelah diserahkan; periksa waktu tercatat.
6. Admin simpan waktu pengembalian motor yang lebih lambat dari jadwal + toleransi; periksa denda dan menit keterlambatan.
7. Pelanggan kirim laporan kerusakan dan foto; admin setujui dengan biaya; periksa total tagihan.
8. Pelanggan buka menu Pelunasan; periksa biaya sewa, denda, kerusakan, dan sisa tagihan.
9. Admin verifikasi pelunasan.
10. Admin pilih rentang tanggal pada Laporan, cetak PDF, dan unduh CSV; cocokkan nilainya.
11. Admin buka Riwayat Sewa, gunakan filter status dan pencarian motor/pelanggan.
