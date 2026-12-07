USE db_penjualan;

ALTER TABLE produk
    ADD COLUMN deskripsi TEXT NULL AFTER stok,
    ADD COLUMN gambar VARCHAR(500) NULL AFTER deskripsi;

CREATE TABLE IF NOT EXISTS profil_perusahaan (
    id TINYINT UNSIGNED NOT NULL,
    nama_perusahaan VARCHAR(150) NOT NULL,
    judul_profil VARCHAR(200) NOT NULL,
    deskripsi_profil TEXT NOT NULL,
    alamat VARCHAR(1000) NOT NULL DEFAULT '',
    telepon VARCHAR(40) NOT NULL DEFAULT '',
    email VARCHAR(254) NOT NULL DEFAULT '',
    visi TEXT NOT NULL,
    misi TEXT NOT NULL,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS keunggulan (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    judul VARCHAR(150) NOT NULL,
    deskripsi TEXT NOT NULL,
    ikon VARCHAR(30) NOT NULL DEFAULT '✦',
    urutan INT UNSIGNED NOT NULL DEFAULT 0,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_keunggulan_tampilan (aktif, urutan)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS testimoni (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(150) NOT NULL,
    jabatan VARCHAR(200) NOT NULL DEFAULT '',
    kutipan TEXT NOT NULL,
    rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    urutan INT UNSIGNED NOT NULL DEFAULT 0,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_testimoni_tampilan (aktif, urutan)
) ENGINE = InnoDB;

INSERT INTO profil_perusahaan (
    id, nama_perusahaan, judul_profil, deskripsi_profil, alamat, telepon, email, visi, misi
) VALUES (
    1,
    'PD Mujur Jaya',
    'Produsen Bihun Sagu dengan Standar Higienis Modern',
    'PD Mujur Jaya didirikan dengan komitmen menyajikan olahan bihun sagu terbaik, aman, dan berkualitas bagi masyarakat Indonesia. Kami menggunakan teknologi modern dan melayani konsumen rumah tangga hingga mitra usaha di seluruh Indonesia.',
    '',
    '',
    '',
    'Menjadi produsen bihun terdepan di Indonesia yang dikenal dengan inovasi kualitas prima, keamanan pangan, dan distribusi terlengkap.',
    'Menggunakan tepung sagu sebagai satu-satunya bahan baku bihun.\nMenerapkan standar higienis dan saniter yang ketat dalam setiap tahap produksi.\nMemberikan pelayanan terbaik dan pengiriman tepat waktu untuk setiap pemesanan mitra.'
)
ON DUPLICATE KEY UPDATE id = VALUES(id);

INSERT INTO keunggulan (judul, deskripsi, ikon, urutan)
SELECT '100% Bahan Baku Alami', 'Dibuat hanya dari tepung sagu berkualitas, tanpa campuran tepung beras maupun tepung jagung.', '🌾', 1
WHERE NOT EXISTS (SELECT 1 FROM keunggulan);

INSERT INTO keunggulan (judul, deskripsi, ikon, urutan)
SELECT 'Bebas Bahan Pengawet', 'Diolah dengan proses higienis sehingga tahan lama secara alami tanpa tambahan pemutih maupun pengawet.', '🧪', 2
WHERE (SELECT COUNT(*) FROM keunggulan) = 1;

INSERT INTO keunggulan (judul, deskripsi, ikon, urutan)
SELECT 'Tekstur Kenyal & Tidak Hancur', 'Bihun tetap utuh saat ditumis, digoreng, maupun disiram kuah panas.', '🍲', 3
WHERE (SELECT COUNT(*) FROM keunggulan) = 2;

INSERT INTO testimoni (nama, jabatan, kutipan, rating, urutan)
SELECT 'Ibu Ratna', 'Pemilik Warung Kuliner, Jakarta', 'Bihun sagu dari PD Mujur Jaya ini cocok untuk usaha warung makan saya. Teksturnya kenyal dan enak untuk berbagai hidangan!', 5, 1
WHERE NOT EXISTS (SELECT 1 FROM testimoni);

INSERT INTO testimoni (nama, jabatan, kutipan, rating, urutan)
SELECT 'H. Ahmad Hidayat', 'Distributor Sembako, Surabaya', 'Proses pemesanan bihun sagu via website sangat responsif. Produk sampai tepat waktu dengan kemasan rapi dan aman.', 5, 2
WHERE (SELECT COUNT(*) FROM testimoni) = 1;

INSERT INTO testimoni (nama, jabatan, kutipan, rating, urutan)
SELECT 'Siti Dewi', 'Ibu Rumah Tangga, Bandung', 'Bihun sagunya rasanya enak dan bersih. Anak-anak di rumah suka dijadikan bihun kuah sup. Sangat direkomendasikan!', 5, 3
WHERE (SELECT COUNT(*) FROM testimoni) = 2;

UPDATE produk
SET deskripsi = 'Dibuat hanya dari tepung sagu. Satu pack berisi 5 pcs.',
    gambar = 'images/WhatsApp Image 2026-10-07 at 09.00.26.jpeg'
WHERE kode = 'BIHUN-SAGU-5PCS' AND deskripsi IS NULL;
