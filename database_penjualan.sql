CREATE DATABASE IF NOT EXISTS db_penjualan
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_penjualan;

CREATE TABLE IF NOT EXISTS kategori (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kategori_nama (nama)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS pelanggan (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(150) NOT NULL,
    telepon VARCHAR(20) NOT NULL,
    email VARCHAR(254) NULL,
    alamat TEXT NOT NULL,
    jenis_pembeli VARCHAR(50) NOT NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pelanggan_telepon (telepon),
    KEY idx_pelanggan_email (email)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS produk (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kategori_id BIGINT UNSIGNED NULL,
    kode VARCHAR(50) NOT NULL,
    nama VARCHAR(150) NOT NULL,
    harga DECIMAL(12, 2) NOT NULL,
    stok INT UNSIGNED NOT NULL DEFAULT 0,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_produk_kode (kode),
    KEY idx_produk_nama (nama),
    CONSTRAINT chk_produk_harga CHECK (harga >= 0),
    CONSTRAINT fk_produk_kategori FOREIGN KEY (kategori_id)
        REFERENCES kategori (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS penjualan (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomor_faktur VARCHAR(50) NOT NULL,
    pelanggan_id BIGINT UNSIGNED NOT NULL,
    nama_pemesan VARCHAR(150) NOT NULL,
    telepon_pemesan VARCHAR(20) NOT NULL,
    email_pemesan VARCHAR(254) NULL,
    kategori_pembeli VARCHAR(50) NOT NULL,
    alamat_pengiriman TEXT NOT NULL,
    tanggal TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subtotal DECIMAL(12, 2) NOT NULL,
    diskon DECIMAL(12, 2) NOT NULL DEFAULT 0,
    total DECIMAL(12, 2) NOT NULL,
    metode_pembayaran VARCHAR(100) NOT NULL,
    metode_pengiriman VARCHAR(100) NOT NULL,
    catatan TEXT NULL,
    status ENUM('menunggu_konfirmasi', 'diproses', 'selesai', 'dibatalkan')
        NOT NULL DEFAULT 'menunggu_konfirmasi',
    PRIMARY KEY (id),
    UNIQUE KEY uq_penjualan_nomor_faktur (nomor_faktur),
    KEY idx_penjualan_tanggal (tanggal),
    KEY idx_penjualan_pelanggan (pelanggan_id),
    KEY idx_penjualan_status (status),
    CONSTRAINT chk_penjualan_nilai CHECK (
        subtotal >= 0 AND diskon >= 0 AND total >= 0 AND diskon <= subtotal
    ),
    CONSTRAINT fk_penjualan_pelanggan FOREIGN KEY (pelanggan_id)
        REFERENCES pelanggan (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS detail_penjualan (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    penjualan_id BIGINT UNSIGNED NOT NULL,
    produk_id BIGINT UNSIGNED NOT NULL,
    jumlah INT UNSIGNED NOT NULL,
    harga_satuan DECIMAL(12, 2) NOT NULL,
    total_baris DECIMAL(14, 2)
        GENERATED ALWAYS AS (jumlah * harga_satuan) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_detail_produk_per_penjualan (penjualan_id, produk_id),
    KEY idx_detail_produk (produk_id),
    CONSTRAINT chk_detail_jumlah CHECK (jumlah > 0),
    CONSTRAINT chk_detail_harga CHECK (harga_satuan >= 0),
    CONSTRAINT fk_detail_penjualan FOREIGN KEY (penjualan_id)
        REFERENCES penjualan (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_detail_produk FOREIGN KEY (produk_id)
        REFERENCES produk (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB;

INSERT INTO kategori (nama)
VALUES ('Bihun Sagu')
ON DUPLICATE KEY UPDATE
    nama = VALUES(nama);

INSERT INTO produk (kategori_id, kode, nama, harga)
SELECT id, 'BIHUN-SAGU-5PCS', 'Bihun Sagu (5 pcs/pack)', 28000.00
FROM kategori
WHERE nama = 'Bihun Sagu'
ON DUPLICATE KEY UPDATE
    kategori_id = VALUES(kategori_id),
    nama = VALUES(nama),
    harga = VALUES(harga);
