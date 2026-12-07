<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Endpoint hanya menerima GET.']);
    exit;
}

$configPath = __DIR__ . '/config.local.php';
if (!is_file($configPath)) {
    http_response_code(503);
    echo json_encode(['error' => 'Database belum dikonfigurasi.']);
    exit;
}

try {
    $config = require $configPath;
    if (
        !is_array($config)
        || empty($config['host'])
        || empty($config['database'])
        || !isset($config['username'], $config['password'], $config['port'])
    ) {
        throw new RuntimeException('Konfigurasi database tidak lengkap.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['database']
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $content = [
        'profile' => $pdo->query('SELECT nama_perusahaan, judul_profil, deskripsi_profil, alamat, telepon, email, visi, misi FROM profil_perusahaan WHERE id = 1')->fetch() ?: null,
        'products' => $pdo->query('SELECT p.kode, p.nama, p.harga, p.deskripsi, p.gambar, k.nama AS kategori FROM produk p LEFT JOIN kategori k ON k.id = p.kategori_id WHERE p.aktif = 1 ORDER BY p.dibuat_pada DESC')->fetchAll(),
        'advantages' => $pdo->query('SELECT judul, deskripsi, ikon FROM keunggulan WHERE aktif = 1 ORDER BY urutan, id')->fetchAll(),
        'testimonials' => $pdo->query('SELECT nama, jabatan, kutipan, rating FROM testimoni WHERE aktif = 1 ORDER BY urutan, id')->fetchAll(),
    ];

    echo json_encode($content, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $exception) {
    error_log('Public content query failed. Type=' . get_class($exception));
    http_response_code(503);
    echo json_encode(['error' => 'Konten website belum dapat dimuat.']);
}
