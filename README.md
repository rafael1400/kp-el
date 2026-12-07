# Menjalankan website dan database penjualan

## Persiapan database

1. Pastikan MySQL aktif.
2. Buka phpMyAdmin atau MySQL Workbench, lalu jalankan seluruh isi `database_penjualan.sql`.
3. Jalankan `database_admin.sql` satu kali untuk menambahkan tabel dan kolom yang digunakan dashboard.
4. Jalankan `database_order_status.sql` satu kali untuk menambahkan status pembayaran pesanan.
5. Jalankan `database_product_archive.sql` satu kali untuk mengaktifkan arsip produk yang tetap menjaga riwayat transaksi.
6. Pengaturan lokal `api/config.local.php` sudah disiapkan untuk MySQL XAMPP lokal. Jika username atau password MySQL Anda berbeda, sesuaikan file tersebut. Untuk instalasi lain, salin `api/config.example.php` menjadi `api/config.local.php`, lalu isi kredensialnya. File konfigurasi lokal ini tidak dimasukkan ke Git.
7. Salin `api/admin_config.example.php` menjadi `api/admin_config.local.php`, lalu ganti nilai `username` dan `password_hash`. Buat hash kata sandi dengan PHP:

   ```powershell
   & 'C:\xampp\php\php.exe' -r "echo password_hash('KataSandiKuatAnda', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Salin hasil hash ke `password_hash`. Jangan simpan kata sandi asli dalam file konfigurasi. File konfigurasi admin lokal tidak dimasukkan ke Git.

Gunakan akun MySQL khusus aplikasi dengan password yang kuat. Jangan gunakan akun `root` tanpa password pada server yang dapat diakses dari internet.

## Menggunakan XAMPP `htdocs`

Salinan website tersedia di `C:\xampp\htdocs\mujurjaya`. Jalankan Apache dan MySQL dari XAMPP Control Panel, lalu buka:

- Website: `http://localhost/mujurjaya/`
- Admin: `http://localhost/mujurjaya/admin.php`

File konfigurasi lokal admin/database dan foto di `images/uploads/` harus tetap tersedia di folder proyek. Data tabel tetap berada di MySQL; jangan pindahkan folder data MySQL ke `htdocs`. Untuk mengedit salinan yang dipakai Apache, buka folder `C:\xampp\htdocs\mujurjaya` di VS Code.

## Menjalankan website secara lokal

Di PowerShell, jalankan dari folder proyek:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t 'D:\KP\project-kp'
```

Kemudian buka `http://127.0.0.1:8000`. Jangan membuka `index.html` langsung dari file explorer atau memakai Live Server, karena keduanya tidak menjalankan endpoint PHP.

Buka `http://127.0.0.1:8000/admin.php` untuk mengelola pesanan, produk, profil perusahaan, visi-misi, keunggulan, dan testimoni. Di menu Produk, produk yang memiliki riwayat pesanan dapat diarsipkan agar hilang dari katalog tanpa menghapus detail transaksi. Produk arsip tidak bisa dipesan dan dapat diaktifkan kembali dari admin. Di menu Pesanan, admin dapat memperbarui status pesanan dan status pembayaran secara manual; integrasi QRIS otomatis belum tersedia. Foto produk dapat dipilih langsung dari perangkat (JPG, PNG, atau WebP, maksimal 5 MB) dan disimpan di `images/uploads/`; kolom URL/path gambar tetap tersedia sebagai alternatif. Konten aktif akan dimuat ke website publik. Pelanggan dapat memilih beberapa jenis produk sekaligus dan mengatur jumlah masing-masing dalam satu pesanan. Saat formulir berhasil disimpan, pesanan dan seluruh rinciannya masuk ke tabel `penjualan` dan `detail_penjualan`, lalu pesan konfirmasi WhatsApp dibuka. Stok tidak otomatis berubah.

## Flowchart

Lihat [flowchart-penjualan.md](./flowchart-penjualan.md) untuk sumber Mermaid yang mencakup website XAMPP, pemesanan multi-produk, arsip produk, pengelolaan admin, dan MySQL.

![Flowchart Sistem Website dan Penjualan PD Mujur Jaya](./flowchart-penjualan.svg)

Gunakan [versi SVG](./flowchart-penjualan.svg) untuk dimasukkan ke laporan atau dicetak tanpa kehilangan ketajaman.
