# Flowchart Sistem Website & Penjualan PD Mujur Jaya

Diagram ini merangkum versi terbaru website, alur pemesanan, pengelolaan admin, dan penyimpanan MySQL. Website lokal dijalankan melalui Apache XAMPP pada `http://localhost/mujurjaya/`; dashboard admin ada di `http://localhost/mujurjaya/admin.php`.

```mermaid
flowchart TD
    subgraph HOST["Hosting Lokal · XAMPP"]
        A([Mulai]) --> B[Browser membuka website melalui Apache]
        B --> C[Website menampilkan halaman publik]
        C --> D[api/content.php mengambil profil dan konten aktif]
        D --> E[Katalog menampilkan produk dengan aktif = 1]
    end

    subgraph ORDER["Alur Pemesanan"]
        E --> F[Pelanggan memilih beberapa produk dan mengisi formulir]
        F --> G{Input lengkap dan valid di browser?}
        G -- Tidak --> F
        G -- Ya --> H[api/order.php memvalidasi pesanan di server]
        H --> I{Produk masih aktif dan data valid?}
        I -- Tidak --> J[Tolak pesanan dan tampilkan pesan kesalahan]
        I -- Ya --> K[Ambil harga MySQL dan hitung total di server]
        K --> L[Buat atau perbarui pelanggan]
        L --> M[Simpan penjualan dan detail dalam transaksi]
        M --> N{Commit berhasil?}
        N -- Tidak --> O[Rollback; pesanan tidak tersimpan]
        N -- Ya --> P[Status awal: menunggu_konfirmasi]
        P --> Q[Status pembayaran awal: belum_dibayar]
        Q --> R[Website menampilkan nomor dan rincian pesanan]
        R --> S[Pelanggan melanjutkan konfirmasi melalui WhatsApp]
        J --> T{Lanjut manual melalui WhatsApp?}
        O --> T
        T -- Ya --> U[WhatsApp dibuka dengan catatan pesanan belum tersimpan]
        T -- Tidak --> V([Selesai tanpa pesanan])
    end

    subgraph ADMIN["Alur Admin"]
        W[Admin membuka admin.php dan login] --> X{Login berhasil?}
        X -- Tidak --> W
        X -- Ya --> Y[Dashboard admin]
        Y --> Z[Kelola profil, visi-misi, keunggulan, dan testimoni]
        Y --> AA[Kelola produk]
        AA --> AB{Produk memiliki riwayat pesanan?}
        AB -- Tidak --> AC[Produk dapat dihapus permanen]
        AB -- Ya --> AD[Arsipkan produk]
        AD --> AE[Produk hilang dari katalog dan pesanan baru]
        AD --> AF[Riwayat transaksi tetap dipertahankan]
        Y --> AG[Buka menu Pesanan]
        AG --> AH[Perbarui status pesanan dan pembayaran secara manual]
    end

    subgraph DB["MySQL · db_penjualan"]
        DB1[(profil_perusahaan · keunggulan · testimoni)]
        DB2[(produk · aktif)]
        DB3[(pelanggan)]
        DB4[(penjualan · status · status_pembayaran)]
        DB5[(detail_penjualan · jumlah · harga saat pesan)]
        DB2 --- DB5
        DB3 --- DB4
        DB4 --- DB5
    end

    D -. baca konten .-> DB1
    D -. baca katalog aktif .-> DB2
    H -. cek status produk .-> DB2
    K -. baca harga .-> DB2
    L -. simpan pelanggan .-> DB3
    M -. simpan header .-> DB4
    M -. simpan item .-> DB5
    AD -. ubah aktif = 0 .-> DB2
    AH -. simpan status .-> DB4
```

## Catatan

- Harga dan total akhir dihitung ulang di server memakai harga produk dari MySQL.
- Produk arsip tidak tampil di katalog dan tidak dapat dipesan; produk dapat diaktifkan kembali dari admin.
- Produk yang sudah tercatat di `detail_penjualan` tidak dapat dihapus permanen agar invoice lama tetap utuh.
- Status pembayaran diperbarui manual oleh admin setelah verifikasi. Integrasi QRIS otomatis belum tersedia.
- Stok tidak otomatis berkurang saat pesanan dibuat.
- Peta lokasi dapat digeser dan di-zoom di website; tombol **Buka Google Maps** membuka lokasi eksternal.
- File website berada di `C:\xampp\htdocs\mujurjaya`; data tabel tetap tersimpan di MySQL.
