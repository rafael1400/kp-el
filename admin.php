<?php

declare(strict_types=1);

session_name('mujur_jaya_admin');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
]);
session_start();
header('Cache-Control: no-store');

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectTo($tab = 'overview')
{
    header('Location: admin.php?tab=' . rawurlencode($tab));
    exit;
}

function postText($key, $label, $maximum, $required = true)
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new InvalidArgumentException($label . ' tidak valid.');
    }

    $value = trim($value);
    if (($required && $value === '') || strlen($value) > $maximum) {
        throw new InvalidArgumentException($label . ' wajib diisi dan maksimal ' . $maximum . ' karakter.');
    }

    return $value;
}

function postId()
{
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new InvalidArgumentException('Data yang dipilih tidak valid.');
    }

    return $id;
}

function checkCsrf()
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
    }
}

function input($name, $label, $value = '', $type = 'text', $required = true, $attributes = '')
{
    echo '<label class="block text-sm font-medium text-slate-300">' . h($label);
    echo '<input ' . $attributes . ' type="' . h($type) . '" name="' . h($name) . '" value="' . h($value)
        . '" class="mt-2 w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-3 text-white outline-none transition placeholder:text-slate-600 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-400/20"'
        . ($required ? ' required' : '') . '></label>';
}

function textarea($name, $label, $value = '', $required = true, $rows = 4)
{
    echo '<label class="block text-sm font-medium text-slate-300">' . h($label);
    echo '<textarea name="' . h($name) . '" rows="' . (int) $rows
        . '" class="mt-2 w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-3 text-white outline-none transition placeholder:text-slate-600 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-400/20"'
        . ($required ? ' required' : '') . '>' . h($value) . '</textarea></label>';
}

function csrfField()
{
    echo '<input type="hidden" name="csrf_token" value="' . h($_SESSION['csrf_token']) . '">';
}

function saveProductImage($file, &$uploadedPath)
{
    if ($file === null || !is_array($file) || !isset($file['error'])) {
        return null;
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Foto gagal diunggah. Periksa ukuran file lalu coba kembali.');
    }

    $temporaryPath = $file['tmp_name'] ?? null;
    $fileSize = filter_var($file['size'] ?? null, FILTER_VALIDATE_INT);
    if (
        !is_string($temporaryPath)
        || !is_uploaded_file($temporaryPath)
        || $fileSize === false
        || $fileSize < 1
        || $fileSize > 5 * 1024 * 1024
    ) {
        throw new InvalidArgumentException('Foto harus berukuran maksimal 5 MB.');
    }

    $imageTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $imageInfo = @getimagesize($temporaryPath);
    if (
        !is_string($mimeType)
        || !isset($imageTypes[$mimeType])
        || $imageInfo === false
        || ($imageInfo['mime'] ?? '') !== $mimeType
    ) {
        throw new InvalidArgumentException('Format foto harus JPG, PNG, atau WebP.');
    }

    $uploadDirectory = __DIR__ . '/images/uploads';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Folder penyimpanan foto tidak dapat dibuat.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $imageTypes[$mimeType];
    $uploadedPath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($temporaryPath, $uploadedPath)) {
        $uploadedPath = null;
        throw new RuntimeException('Foto tidak berhasil disimpan ke folder website.');
    }

    return 'images/uploads/' . $fileName;
}

function discardUploadedProductImage(&$uploadedPath)
{
    if (is_string($uploadedPath) && is_file($uploadedPath) && !unlink($uploadedPath)) {
        error_log('Unable to remove an uncommitted product image.');
    }
    $uploadedPath = null;
}

$configPath = __DIR__ . '/api/admin_config.local.php';
$adminConfig = is_file($configPath) ? require $configPath : null;
$passwordInfo = is_array($adminConfig) && isset($adminConfig['password_hash']) && is_string($adminConfig['password_hash'])
    ? password_get_info($adminConfig['password_hash'])
    : [];
$adminReady = is_array($adminConfig)
    && isset($adminConfig['username'], $adminConfig['password_hash'])
    && is_string($adminConfig['username'])
    && $adminConfig['username'] !== ''
    && is_string($adminConfig['password_hash'])
    && isset($passwordInfo['algo'])
    && $passwordInfo['algo'] !== null;

$notice = '';
$error = '';
$tabs = ['overview', 'pesanan', 'produk', 'profil', 'keunggulan', 'testimoni'];
$orderStatuses = [
    'menunggu_konfirmasi' => 'Menunggu konfirmasi',
    'diproses' => 'Diproses',
    'selesai' => 'Selesai',
    'dibatalkan' => 'Dibatalkan',
];
$paymentStatuses = [
    'belum_dibayar' => 'Belum dibayar',
    'lunas' => 'Lunas',
    'gagal' => 'Gagal',
    'kedaluwarsa' => 'Kedaluwarsa',
];
$tab = $_GET['tab'] ?? 'overview';
if (!is_string($tab) || !in_array($tab, $tabs, true)) {
    $tab = 'overview';
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $loginToken = $_POST['csrf_token'] ?? '';
    $attempts = $_SESSION['login_attempts'] ?? 0;
    $lastAttempt = $_SESSION['login_attempt_at'] ?? 0;
    if (time() - $lastAttempt > 900) {
        $attempts = 0;
    }

    if (
        $adminReady
        && is_string($username)
        && is_string($password)
        && is_string($loginToken)
        && hash_equals($_SESSION['csrf_token'], $loginToken)
        && $attempts < 5
        && hash_equals($adminConfig['username'], $username)
        && password_verify($password, $adminConfig['password_hash'])
    ) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['login_attempts'] = 0;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        redirectTo();
    }

    $_SESSION['login_attempts'] = $attempts + 1;
    $_SESSION['login_attempt_at'] = time();
    $error = $attempts >= 5
        ? 'Terlalu banyak percobaan. Coba lagi setelah 15 menit.'
        : 'Nama pengguna atau kata sandi salah.';
}

$authenticated = !empty($_SESSION['authenticated']);
$pdo = null;
$dataError = '';
$uploadedProductImage = null;

if ($authenticated) {
    $databaseConfigPath = __DIR__ . '/api/config.local.php';
    if (!is_file($databaseConfigPath)) {
        $dataError = 'Konfigurasi database belum tersedia. Atur api/config.local.php terlebih dahulu.';
    } else {
        try {
            $databaseConfig = require $databaseConfigPath;
            if (
                !is_array($databaseConfig)
                || empty($databaseConfig['host'])
                || empty($databaseConfig['database'])
                || !isset($databaseConfig['username'], $databaseConfig['password'], $databaseConfig['port'])
            ) {
                throw new RuntimeException('Konfigurasi database tidak lengkap.');
            }

            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $databaseConfig['host'],
                $databaseConfig['port'],
                $databaseConfig['database']
            );
            $pdo = new PDO($dsn, $databaseConfig['username'], $databaseConfig['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (Throwable $exception) {
            error_log('Admin database connection failed. Type=' . get_class($exception));
            $dataError = 'Database tidak dapat diakses. Periksa api/config.local.php dan pastikan MySQL aktif.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($_POST['action'] ?? '', ['login'], true)) {
    if (($_POST['action'] ?? '') === 'logout' && $authenticated) {
        try {
            checkCsrf();
            $_SESSION = [];
            session_regenerate_id(true);
            redirectTo();
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    } elseif (!$authenticated || !$pdo instanceof PDO) {
        http_response_code(403);
        $error = 'Sesi admin berakhir atau database belum tersedia.';
    } else {
        try {
            checkCsrf();
            $action = $_POST['action'] ?? '';
            $tab = $_POST['tab'] ?? 'overview';
            if (!is_string($tab) || !in_array($tab, $tabs, true)) {
                $tab = 'overview';
            }

            if ($action === 'logout') {
                $_SESSION = [];
                session_regenerate_id(true);
                redirectTo();
            } elseif ($action === 'order_status_update') {
                $orderId = postId();
                $orderStatus = postText('status', 'Status pesanan', 32);
                $paymentStatus = postText('status_pembayaran', 'Status pembayaran', 32);
                if (!array_key_exists($orderStatus, $orderStatuses) || !array_key_exists($paymentStatus, $paymentStatuses)) {
                    throw new InvalidArgumentException('Status pesanan atau pembayaran tidak valid.');
                }

                $statement = $pdo->prepare(
                    'UPDATE penjualan SET status = :status, status_pembayaran = :status_pembayaran WHERE id = :id'
                );
                $statement->execute([
                    'status' => $orderStatus,
                    'status_pembayaran' => $paymentStatus,
                    'id' => $orderId,
                ]);
                if ($statement->rowCount() === 0) {
                    $exists = $pdo->prepare('SELECT 1 FROM penjualan WHERE id = :id');
                    $exists->execute(['id' => $orderId]);
                    if (!$exists->fetchColumn()) {
                        throw new RuntimeException('Pesanan tidak ditemukan.');
                    }
                }
                $notice = 'Status pesanan berhasil diperbarui.';
                $tab = 'pesanan';
            } elseif ($action === 'profile_save') {
                $email = postText('email', 'Email', 254, false);
                $phone = postText('telepon', 'Nomor telepon', 40, false);
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    throw new InvalidArgumentException('Alamat email tidak valid.');
                }
                if ($phone !== '' && !preg_match('/^[0-9+\s().-]{8,40}$/', $phone)) {
                    throw new InvalidArgumentException('Nomor telepon hanya boleh berisi angka dan tanda pemisah umum.');
                }
                $statement = $pdo->prepare(
                    'UPDATE profil_perusahaan SET nama_perusahaan = :nama, judul_profil = :judul,
                        deskripsi_profil = :deskripsi, alamat = :alamat, telepon = :telepon,
                        email = :email, visi = :visi, misi = :misi WHERE id = 1'
                );
                $statement->execute([
                    'nama' => postText('nama_perusahaan', 'Nama perusahaan', 150),
                    'judul' => postText('judul_profil', 'Judul profil', 200),
                    'deskripsi' => postText('deskripsi_profil', 'Deskripsi profil', 5000),
                    'alamat' => postText('alamat', 'Alamat', 1000, false),
                    'telepon' => $phone,
                    'email' => $email,
                    'visi' => postText('visi', 'Visi', 2000),
                    'misi' => postText('misi', 'Misi', 5000),
                ]);
                $notice = 'Profil perusahaan berhasil diperbarui.';
            } elseif (in_array($action, ['product_create', 'product_update'], true)) {
                $fields = [
                    'kode' => postText('kode', 'Kode produk', 50),
                    'nama' => postText('nama', 'Nama produk', 150),
                    'harga' => postText('harga', 'Harga', 15),
                    'stok' => postText('stok', 'Stok', 10),
                    'deskripsi' => postText('deskripsi', 'Deskripsi', 2000, false),
                    'gambar' => postText('gambar', 'URL gambar', 500, false),
                ];
                if (!preg_match('/^[A-Za-z0-9._-]+$/', $fields['kode'])) {
                    throw new InvalidArgumentException('Kode produk hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.');
                }
                if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $fields['harga']) || (float) $fields['harga'] <= 0) {
                    throw new InvalidArgumentException('Harga harus berupa angka lebih dari 0 dengan maksimal 2 angka desimal.');
                }
                if (!preg_match('/^\d{1,10}$/', $fields['stok'])) {
                    throw new InvalidArgumentException('Stok harus berupa bilangan bulat positif atau nol.');
                }
                $categoryId = $_POST['kategori_id'] ?? '';
                if (!is_string($categoryId) || $categoryId === '') {
                    $categoryId = null;
                } else {
                    $categoryId = filter_var($categoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($categoryId === false) {
                        throw new InvalidArgumentException('Kategori produk tidak valid.');
                    }
                }

                $uploadedImage = saveProductImage($_FILES['gambar_file'] ?? null, $uploadedProductImage);
                if ($uploadedImage !== null) {
                    $fields['gambar'] = $uploadedImage;
                }
                if (
                    $fields['gambar'] !== ''
                    && !preg_match('~^(https?://[^\r\n]+|/(?!/)[^\r\n]*|images/[^\r\n]*)$~i', $fields['gambar'])
                ) {
                    throw new InvalidArgumentException('Gambar harus menggunakan URL HTTPS atau path lokal images/.');
                }

                $values = [
                    'kategori_id' => $categoryId,
                    'kode' => $fields['kode'],
                    'nama' => $fields['nama'],
                    'harga' => $fields['harga'],
                    'stok' => (int) $fields['stok'],
                    'deskripsi' => $fields['deskripsi'] === '' ? null : $fields['deskripsi'],
                    'gambar' => $fields['gambar'] === '' ? null : $fields['gambar'],
                ];
                if ($action === 'product_create') {
                    $statement = $pdo->prepare(
                        'INSERT INTO produk (kategori_id, kode, nama, harga, stok, deskripsi, gambar)
                         VALUES (:kategori_id, :kode, :nama, :harga, :stok, :deskripsi, :gambar)'
                    );
                    $statement->execute($values);
                    $uploadedProductImage = null;
                    $notice = 'Produk berhasil ditambahkan.';
                } else {
                    $values['id'] = postId();
                    $statement = $pdo->prepare(
                        'UPDATE produk SET kategori_id = :kategori_id, kode = :kode, nama = :nama,
                            harga = :harga, stok = :stok, deskripsi = :deskripsi, gambar = :gambar WHERE id = :id'
                    );
                    $statement->execute($values);
                    $uploadedProductImage = null;
                    $notice = 'Produk berhasil diperbarui.';
                }
                $tab = 'produk';
            } elseif ($action === 'product_set_active') {
                $id = postId();
                $active = postText('aktif', 'Status produk', 1);
                if (!in_array($active, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Status produk tidak valid.');
                }

                $statement = $pdo->prepare('UPDATE produk SET aktif = :aktif WHERE id = :id');
                $statement->execute(['aktif' => (int) $active, 'id' => $id]);
                if ($statement->rowCount() === 0) {
                    $exists = $pdo->prepare('SELECT 1 FROM produk WHERE id = :id');
                    $exists->execute(['id' => $id]);
                    if (!$exists->fetchColumn()) {
                        throw new RuntimeException('Produk tidak ditemukan.');
                    }
                }
                $notice = $active === '1'
                    ? 'Produk berhasil diaktifkan dan ditampilkan di katalog.'
                    : 'Produk berhasil diarsipkan dan disembunyikan dari katalog.';
                $tab = 'produk';
            } elseif (in_array($action, ['advantage_create', 'advantage_update'], true)) {
                $values = [
                    'judul' => postText('judul', 'Judul keunggulan', 150),
                    'deskripsi' => postText('deskripsi', 'Deskripsi', 1000),
                    'ikon' => postText('ikon', 'Ikon', 30, false),
                    'urutan' => (int) postText('urutan', 'Urutan', 6),
                    'aktif' => isset($_POST['aktif']) ? 1 : 0,
                ];
                if ($values['urutan'] < 0 || !preg_match('/^\d+$/', (string) $_POST['urutan'])) {
                    throw new InvalidArgumentException('Urutan harus berupa bilangan bulat positif atau nol.');
                }
                if ($action === 'advantage_create') {
                    $statement = $pdo->prepare(
                        'INSERT INTO keunggulan (judul, deskripsi, ikon, urutan, aktif)
                         VALUES (:judul, :deskripsi, :ikon, :urutan, :aktif)'
                    );
                    $statement->execute($values);
                    $notice = 'Keunggulan berhasil ditambahkan.';
                } else {
                    $values['id'] = postId();
                    $statement = $pdo->prepare(
                        'UPDATE keunggulan SET judul = :judul, deskripsi = :deskripsi, ikon = :ikon,
                            urutan = :urutan, aktif = :aktif WHERE id = :id'
                    );
                    $statement->execute($values);
                    $notice = 'Keunggulan berhasil diperbarui.';
                }
                $tab = 'keunggulan';
            } elseif (in_array($action, ['testimonial_create', 'testimonial_update'], true)) {
                $values = [
                    'nama' => postText('nama', 'Nama', 150),
                    'jabatan' => postText('jabatan', 'Jabatan atau lokasi', 200, false),
                    'kutipan' => postText('kutipan', 'Testimoni', 2000),
                    'rating' => (int) postText('rating', 'Rating', 1),
                    'urutan' => (int) postText('urutan', 'Urutan', 6),
                    'aktif' => isset($_POST['aktif']) ? 1 : 0,
                ];
                if ($values['rating'] < 1 || $values['rating'] > 5 || !preg_match('/^[1-5]$/', (string) $_POST['rating'])) {
                    throw new InvalidArgumentException('Rating harus berupa angka 1 sampai 5.');
                }
                if ($values['urutan'] < 0 || !preg_match('/^\d+$/', (string) $_POST['urutan'])) {
                    throw new InvalidArgumentException('Urutan harus berupa bilangan bulat positif atau nol.');
                }
                if ($action === 'testimonial_create') {
                    $statement = $pdo->prepare(
                        'INSERT INTO testimoni (nama, jabatan, kutipan, rating, urutan, aktif)
                         VALUES (:nama, :jabatan, :kutipan, :rating, :urutan, :aktif)'
                    );
                    $statement->execute($values);
                    $notice = 'Testimoni berhasil ditambahkan.';
                } else {
                    $values['id'] = postId();
                    $statement = $pdo->prepare(
                        'UPDATE testimoni SET nama = :nama, jabatan = :jabatan, kutipan = :kutipan,
                            rating = :rating, urutan = :urutan, aktif = :aktif WHERE id = :id'
                    );
                    $statement->execute($values);
                    $notice = 'Testimoni berhasil diperbarui.';
                }
                $tab = 'testimoni';
            } elseif (in_array($action, ['product_delete', 'advantage_delete', 'testimonial_delete'], true)) {
                $id = postId();
                if ($action === 'product_delete') {
                    $historyQuery = $pdo->prepare('SELECT COUNT(*) FROM detail_penjualan WHERE produk_id = :id');
                    $historyQuery->execute(['id' => $id]);
                    $orderHistoryCount = (int) $historyQuery->fetchColumn();
                    if ($orderHistoryCount > 0) {
                        throw new RuntimeException(
                            'Produk tidak dapat dihapus karena tercatat pada ' . $orderHistoryCount
                            . ' pesanan. Arsipkan produk agar hilang dari katalog tanpa merusak riwayat transaksi.'
                        );
                    }
                }
                $table = [
                    'product_delete' => 'produk',
                    'advantage_delete' => 'keunggulan',
                    'testimonial_delete' => 'testimoni',
                ][$action];
                $statement = $pdo->prepare('DELETE FROM ' . $table . ' WHERE id = :id');
                $statement->execute(['id' => $id]);
                $tab = [
                    'product_delete' => 'produk',
                    'advantage_delete' => 'keunggulan',
                    'testimonial_delete' => 'testimoni',
                ][$action];
                $notice = 'Data berhasil dihapus.';
            } else {
                throw new InvalidArgumentException('Aksi tidak dikenali.');
            }

            $_SESSION['notice'] = $notice;
            redirectTo($tab);
        } catch (InvalidArgumentException | RuntimeException $exception) {
            discardUploadedProductImage($uploadedProductImage);
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            discardUploadedProductImage($uploadedProductImage);
            error_log('Admin database operation failed. SQLSTATE=' . $exception->getCode());
            if ($exception->getCode() === '23000' && isset($action) && $action === 'product_delete') {
                $error = 'Produk tidak dapat dihapus karena sudah digunakan pada riwayat transaksi. Arsipkan produk untuk menyembunyikannya dari katalog.';
                $tab = 'produk';
            } else {
                $error = $exception->getCode() === '23000'
                    ? 'Data tidak dapat disimpan karena kode produk sudah digunakan atau terhubung dengan data lain.'
                    : 'Perubahan tidak dapat disimpan. Pastikan database admin sudah dipasang lalu coba kembali.';
            }
        } catch (Throwable $exception) {
            discardUploadedProductImage($uploadedProductImage);
            error_log('Admin request failed. Type=' . get_class($exception));
            $error = 'Terjadi kesalahan saat memproses perubahan.';
        }
    }
}

if (isset($_SESSION['notice'])) {
    $notice = $_SESSION['notice'];
    unset($_SESSION['notice']);
}

if (!$authenticated || !$pdo instanceof PDO) {
    $loginCsrf = h($_SESSION['csrf_token']);
    ?><!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Admin — PD Mujur Jaya</title><script src="https://cdn.tailwindcss.com"></script>
        <style>body{background:radial-gradient(ellipse at 18% 20%,#16544b 0,transparent 34%),radial-gradient(ellipse at 85% 85%,#392d67 0,transparent 36%),#07111d}</style>
    </head>
    <body class="min-h-screen flex items-center justify-center px-5 text-white">
        <main class="w-full max-w-md rounded-3xl border border-white/15 bg-white/[.08] p-8 shadow-2xl backdrop-blur-2xl">
            <div class="mb-7 flex items-center gap-3"><div class="grid h-12 w-12 place-items-center rounded-2xl bg-emerald-400/15 text-2xl">✦</div><div><p class="font-semibold">PD Mujur Jaya</p><p class="text-sm text-slate-400">Admin dashboard</p></div></div>
            <h1 class="text-2xl font-bold">Selamat datang</h1><p class="mt-2 text-sm text-slate-400">Masuk untuk mengelola konten perusahaan.</p>
            <?php if (!$adminReady): ?>
                <div class="mt-6 rounded-xl border border-amber-300/20 bg-amber-400/10 p-4 text-sm leading-6 text-amber-100">
                    Konfigurasi admin belum dibuat. Salin <code>api/admin_config.example.php</code> menjadi <code>api/admin_config.local.php</code>, lalu atur username dan hash kata sandi Anda.
                    <p class="mt-2 text-amber-200/80">Buat hash dengan PHP: <code>php -r "echo password_hash('KataSandiKuatAnda', PASSWORD_DEFAULT);"</code></p>
                </div>
            <?php else: ?>
                <?php if ($error !== ''): ?><div class="mt-5 rounded-xl border border-rose-300/20 bg-rose-400/10 p-3 text-sm text-rose-100"><?= h($error) ?></div><?php endif; ?>
                <form method="post" class="mt-6 space-y-4">
                    <input type="hidden" name="action" value="login"><input type="hidden" name="csrf_token" value="<?= $loginCsrf ?>">
                    <label class="block text-sm text-slate-300">Nama pengguna<input name="username" autocomplete="username" required class="mt-2 w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-3 text-white outline-none focus:border-emerald-400"></label>
                    <label class="block text-sm text-slate-300">Kata sandi<input type="password" name="password" autocomplete="current-password" required class="mt-2 w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-3 text-white outline-none focus:border-emerald-400"></label>
                    <button class="w-full rounded-xl bg-emerald-400 px-4 py-3 font-semibold text-slate-950 transition hover:bg-emerald-300">Masuk ke dashboard</button>
                </form>
            <?php endif; ?>
        </main>
    </body></html><?php
    exit;
}

$profile = $pdo->query('SELECT * FROM profil_perusahaan WHERE id = 1')->fetch() ?: [];
$categories = $pdo->query('SELECT id, nama FROM kategori ORDER BY nama')->fetchAll();
$products = $pdo->query(
    'SELECT p.*, k.nama AS kategori_nama,
        (SELECT COUNT(*) FROM detail_penjualan d WHERE d.produk_id = p.id) AS jumlah_pesanan
     FROM produk p
     LEFT JOIN kategori k ON k.id = p.kategori_id
     ORDER BY p.dibuat_pada DESC'
)->fetchAll();
$advantages = $pdo->query('SELECT * FROM keunggulan ORDER BY urutan, id')->fetchAll();
$testimonials = $pdo->query('SELECT * FROM testimoni ORDER BY urutan, id')->fetchAll();
$orderCount = (int) $pdo->query('SELECT COUNT(*) FROM penjualan')->fetchColumn();
$orders = [];
if ($tab === 'pesanan') {
    $orders = $pdo->query(
        'SELECT id, nomor_faktur, tanggal, nama_pemesan, telepon_pemesan, total,
            metode_pembayaran, status, status_pembayaran
         FROM penjualan
         ORDER BY tanggal DESC, id DESC
         LIMIT 100'
    )->fetchAll();

    if ($orders) {
        $orderIds = array_column($orders, 'id');
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $itemQuery = $pdo->prepare(
            'SELECT d.penjualan_id, p.nama, d.jumlah
             FROM detail_penjualan d
             JOIN produk p ON p.id = d.produk_id
             WHERE d.penjualan_id IN (' . $placeholders . ')
             ORDER BY d.penjualan_id, d.id'
        );
        $itemQuery->execute($orderIds);
        $itemsByOrder = [];
        foreach ($itemQuery->fetchAll() as $item) {
            $itemsByOrder[$item['penjualan_id']][] = $item['nama'] . ' × ' . $item['jumlah'];
        }
        foreach ($orders as &$order) {
            $order['items'] = $itemsByOrder[$order['id']] ?? [];
        }
        unset($order);
    }
}
$counts = [
    'produk' => count($products),
    'pesanan' => $orderCount,
    'keunggulan' => count($advantages),
    'testimoni' => count($testimonials),
];
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = null;
if ($editId !== false && $editId !== null) {
    $table = ['produk' => 'produk', 'keunggulan' => 'keunggulan', 'testimoni' => 'testimoni'][$tab] ?? null;
    if ($table !== null) {
        $statement = $pdo->prepare('SELECT * FROM ' . $table . ' WHERE id = :id');
        $statement->execute(['id' => $editId]);
        $editing = $statement->fetch() ?: null;
    }
}

$titles = [
    'overview' => ['Ringkasan', 'Pantau dan kelola konten website Anda.'],
    'pesanan' => ['Pesanan', 'Tinjau pesanan dan perbarui status pembayaran maupun prosesnya.'],
    'produk' => ['Produk', 'Kelola katalog, harga, dan stok produk.'],
    'profil' => ['Profil perusahaan', 'Perbarui profil, visi, misi, dan informasi kontak.'],
    'keunggulan' => ['Keunggulan', 'Tampilkan alasan pelanggan memilih perusahaan Anda.'],
    'testimoni' => ['Testimoni', 'Kelola cerita dan ulasan pelanggan.'],
];
$navIcons = ['overview' => '◫', 'pesanan' => '▤', 'produk' => '▧', 'profil' => '◎', 'keunggulan' => '✧', 'testimoni' => '❝'];
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titles[$tab][0]) ?> — PD Mujur Jaya</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body{background:radial-gradient(ellipse at 18% 8%,#174d47 0,transparent 30%),radial-gradient(ellipse at 88% 90%,#29234d 0,transparent 32%),#07111d}
        .glass{background:rgba(255,255,255,.055);border:1px solid rgba(255,255,255,.09);box-shadow:0 24px 70px rgba(0,0,0,.2);backdrop-filter:blur(22px)}
    </style>
</head>
<body class="min-h-screen text-slate-100 antialiased">
<div class="mx-auto flex min-h-screen max-w-[1600px] flex-col lg:flex-row">
    <aside class="glass z-10 m-3 rounded-3xl p-5 lg:m-5 lg:flex lg:w-64 lg:shrink-0 lg:flex-col">
        <a href="admin.php" class="flex items-center gap-3"><span class="grid h-11 w-11 place-items-center rounded-2xl bg-emerald-400/15 text-2xl text-emerald-300">✦</span><span><b class="block">Mujur Jaya</b><small class="text-slate-400">Admin workspace</small></span></a>
        <p class="mb-3 mt-9 px-3 text-[10px] font-bold uppercase tracking-[.22em] text-slate-500">Menu utama</p>
        <nav class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-1">
            <?php foreach ($titles as $key => $title): ?>
                <a href="admin.php?tab=<?= h($key) ?>" class="<?= $tab === $key ? 'bg-emerald-300/15 text-emerald-200 ring-1 ring-emerald-300/20' : 'text-slate-400 hover:bg-white/5 hover:text-white' ?> flex items-center gap-3 rounded-xl px-3 py-3 text-sm transition"><span class="w-5 text-center text-lg"><?= h($navIcons[$key]) ?></span><?= h($title[0]) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="mt-auto hidden rounded-2xl border border-white/10 bg-white/[.03] p-4 text-xs leading-5 text-slate-400 lg:block"><span class="mb-2 block text-emerald-300">● &nbsp;Workspace aktif</span>Perubahan konten tersimpan ke database website.</div>
    </aside>
    <main class="min-w-0 flex-1 p-3 pt-1 sm:p-5 lg:pt-5">
        <header class="glass mb-6 flex items-center justify-between gap-4 rounded-3xl px-5 py-4 sm:px-7">
            <div><p class="text-xs font-medium text-emerald-300">PD MUJUR JAYA <span class="text-slate-600">/</span> <?= h(strtoupper($tab)) ?></p><h1 class="mt-1 text-xl font-bold sm:text-2xl"><?= h($titles[$tab][0]) ?></h1><p class="mt-1 hidden text-sm text-slate-400 sm:block"><?= h($titles[$tab][1]) ?></p></div>
            <form method="post"><input type="hidden" name="action" value="logout"><?php csrfField(); ?><button class="rounded-xl border border-white/10 px-4 py-2.5 text-sm text-slate-300 transition hover:border-rose-300/30 hover:text-rose-200">Keluar</button></form>
        </header>
        <?php if ($dataError !== ''): ?><div class="mb-5 rounded-2xl border border-amber-300/20 bg-amber-400/10 p-4 text-sm text-amber-100"><?= h($dataError) ?></div><?php endif; ?>
        <?php if ($notice !== ''): ?><div class="mb-5 rounded-2xl border border-emerald-300/20 bg-emerald-400/10 p-4 text-sm text-emerald-100"><?= h($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="mb-5 rounded-2xl border border-rose-300/20 bg-rose-400/10 p-4 text-sm text-rose-100"><?= h($error) ?></div><?php endif; ?>

        <?php if ($tab === 'overview'): ?>
            <section class="glass relative mb-5 overflow-hidden rounded-3xl p-6 sm:p-9">
                <div class="absolute -right-10 -top-20 h-64 w-64 rounded-full bg-emerald-300/10 blur-3xl"></div>
                <p class="text-sm text-emerald-200">Selamat datang kembali 👋</p><h2 class="mt-3 max-w-2xl text-3xl font-bold leading-tight sm:text-4xl">Kelola cerita dan pengalaman <span class="text-emerald-300">Mujur Jaya</span> dari satu tempat.</h2><p class="mt-4 max-w-xl text-sm leading-6 text-slate-400">Semua perubahan produk, profil perusahaan, keunggulan, dan testimoni akan tampil di website.</p>
                <a href="admin.php?tab=produk" class="mt-6 inline-flex rounded-xl bg-emerald-300 px-5 py-3 text-sm font-semibold text-slate-950 transition hover:bg-emerald-200">Kelola produk <span class="ml-2">↗</span></a>
            </section>
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <?php foreach (['pesanan' => ['Pesanan masuk', '▤'], 'produk' => ['Produk terdaftar', '▧'], 'keunggulan' => ['Keunggulan', '✧'], 'testimoni' => ['Testimoni', '❝']] as $key => $card): ?>
                    <a href="admin.php?tab=<?= h($key) ?>" class="glass rounded-2xl p-5 transition hover:-translate-y-1 hover:bg-white/[.08]"><span class="text-2xl text-emerald-300"><?= h($card[1]) ?></span><p class="mt-4 text-sm text-slate-400"><?= h($card[0]) ?></p><p class="mt-1 text-3xl font-bold"><?= (int) $counts[$key] ?><span class="ml-2 text-xs font-normal text-slate-500">data</span></p></a>
                <?php endforeach; ?>
            </section>
            <section class="glass mt-5 rounded-2xl p-5 sm:p-6"><h2 class="font-semibold">Informasi perusahaan</h2><p class="mt-2 text-sm text-slate-400"><?= h($profile['nama_perusahaan'] ?? 'Profil perusahaan belum tersedia') ?><?= !empty($profile['alamat']) ? ' · ' . h($profile['alamat']) : '' ?></p><a href="admin.php?tab=profil" class="mt-4 inline-block text-sm text-emerald-300 hover:text-emerald-200">Perbarui profil →</a></section>
        <?php elseif ($tab === 'pesanan'): ?>
            <section class="glass mb-5 rounded-2xl border border-amber-300/10 p-4 text-sm leading-6 text-slate-300">
                Status pembayaran diperbarui manual. Tandai <b class="text-emerald-300">Lunas</b> hanya setelah pembayaran benar-benar diverifikasi; QRIS otomatis belum terhubung.
            </section>
            <section class="glass overflow-hidden rounded-3xl">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-5 py-4">
                    <h2 class="font-semibold">Daftar pesanan <span class="ml-2 text-xs text-slate-500"><?= $orderCount ?> total</span></h2>
                    <span class="text-xs text-slate-500">Menampilkan maksimal 100 pesanan terbaru</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1100px] text-left text-sm">
                        <thead class="text-xs uppercase tracking-wider text-slate-500">
                            <tr><th class="px-5 py-4">Pesanan</th><th class="px-5 py-4">Pelanggan & produk</th><th class="px-5 py-4">Total</th><th class="px-5 py-4">Metode</th><th class="px-5 py-4">Ubah status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-white/[.06]">
                            <?php foreach ($orders as $order): ?>
                                <tr class="align-top">
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <b class="block text-white"><?= h($order['nomor_faktur']) ?></b>
                                        <span class="mt-1 block text-xs text-slate-500"><?= h(date('d M Y H:i', strtotime($order['tanggal']))) ?></span>
                                    </td>
                                    <td class="max-w-xs px-5 py-4">
                                        <b class="block text-white"><?= h($order['nama_pemesan']) ?></b>
                                        <span class="text-xs text-slate-500"><?= h($order['telepon_pemesan']) ?></span>
                                        <ul class="mt-2 space-y-1 text-xs text-slate-300">
                                            <?php foreach ($order['items'] as $item): ?><li><?= h($item) ?></li><?php endforeach; ?>
                                        </ul>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 font-semibold text-white">Rp <?= number_format((float) $order['total'], 0, ',', '.') ?></td>
                                    <td class="px-5 py-4 text-slate-300"><?= h($order['metode_pembayaran']) ?></td>
                                    <td class="px-5 py-4">
                                        <form method="post" class="grid min-w-[280px] gap-2 sm:grid-cols-2">
                                            <input type="hidden" name="action" value="order_status_update">
                                            <input type="hidden" name="tab" value="pesanan">
                                            <input type="hidden" name="id" value="<?= (int) $order['id'] ?>">
                                            <?php csrfField(); ?>
                                            <label class="text-xs text-slate-400">Status pesanan
                                                <select name="status" class="mt-1 w-full rounded-lg border border-white/10 bg-slate-950/70 px-2 py-2 text-xs text-white">
                                                    <?php foreach ($orderStatuses as $value => $label): ?>
                                                        <option value="<?= h($value) ?>" <?= $order['status'] === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="text-xs text-slate-400">Status pembayaran
                                                <select name="status_pembayaran" class="mt-1 w-full rounded-lg border border-white/10 bg-slate-950/70 px-2 py-2 text-xs text-white">
                                                    <?php foreach ($paymentStatuses as $value => $label): ?>
                                                        <option value="<?= h($value) ?>" <?= $order['status_pembayaran'] === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <button class="rounded-lg bg-emerald-300 px-3 py-2 text-xs font-semibold text-slate-950 transition hover:bg-emerald-200 sm:col-span-2">Simpan status</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$orders): ?><tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">Belum ada pesanan.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php elseif ($tab === 'profil'): ?>
            <form method="post" class="glass rounded-3xl p-5 sm:p-8"><input type="hidden" name="action" value="profile_save"><input type="hidden" name="tab" value="profil"><?php csrfField(); ?>
                <div class="grid gap-5 md:grid-cols-2">
                    <?php input('nama_perusahaan', 'Nama perusahaan', $profile['nama_perusahaan'] ?? ''); ?>
                    <?php input('judul_profil', 'Judul profil di website', $profile['judul_profil'] ?? ''); ?>
                    <div class="md:col-span-2"><?php textarea('deskripsi_profil', 'Deskripsi perusahaan', $profile['deskripsi_profil'] ?? '', true, 5); ?></div>
                    <?php input('alamat', 'Alamat perusahaan', $profile['alamat'] ?? '', 'text', false); ?>
                    <?php input('telepon', 'Nomor telepon / WhatsApp', $profile['telepon'] ?? '', 'text', false); ?>
                    <?php input('email', 'Email perusahaan', $profile['email'] ?? '', 'email', false); ?>
                    <div class="md:col-span-2"><?php textarea('visi', 'Visi', $profile['visi'] ?? ''); ?></div>
                    <div class="md:col-span-2"><?php textarea('misi', 'Misi (pisahkan setiap poin dengan baris baru)', $profile['misi'] ?? '', true, 5); ?></div>
                </div><button class="mt-6 rounded-xl bg-emerald-300 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-200">Simpan profil</button>
            </form>
        <?php elseif ($tab === 'produk'): ?>
            <?php $productForm = $editing ?: ['id' => '', 'kode' => '', 'nama' => '', 'harga' => '', 'stok' => '', 'kategori_id' => '', 'deskripsi' => '', 'gambar' => '']; ?>
            <section class="glass rounded-3xl p-5 sm:p-7"><div class="mb-5 flex items-center justify-between"><div><h2 class="font-semibold"><?= $editing ? 'Edit produk' : 'Tambah produk' ?></h2><p class="mt-1 text-xs text-slate-400">Produk ini juga digunakan pada formulir pemesanan.</p></div><?php if ($editing): ?><a href="admin.php?tab=produk" class="text-sm text-slate-400 hover:text-white">Batal edit</a><?php endif; ?></div>
                <form method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="<?= $editing ? 'product_update' : 'product_create' ?>"><input type="hidden" name="tab" value="produk"><?php if ($editing): ?><input type="hidden" name="id" value="<?= h($productForm['id']) ?>"><?php endif; ?><?php csrfField(); ?>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <?php input('kode', 'Kode produk', $productForm['kode']); ?><?php input('nama', 'Nama produk', $productForm['nama']); ?><?php input('harga', 'Harga (Rp)', $productForm['harga'], 'number', true, 'min="0.01" step="0.01"'); ?><?php input('stok', 'Stok', $productForm['stok'], 'number', true, 'min="0" step="1"'); ?>
                        <label class="block text-sm font-medium text-slate-300">Kategori<select name="kategori_id" class="mt-2 w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-3 text-white outline-none focus:border-emerald-400"><option value="">Tanpa kategori</option><?php foreach ($categories as $category): ?><option value="<?= h($category['id']) ?>" <?= (string) $productForm['kategori_id'] === (string) $category['id'] ? 'selected' : '' ?>><?= h($category['nama']) ?></option><?php endforeach; ?></select></label>
                        <?php input('gambar', 'URL / path gambar (opsional)', $productForm['gambar'] ?? '', 'text', false); ?>
                        <label class="block text-sm font-medium text-slate-300">Pilih foto dari perangkat
                            <input type="file" name="gambar_file" accept="image/jpeg,image/png,image/webp" class="mt-2 block w-full cursor-pointer rounded-xl border border-white/10 bg-slate-950/60 text-sm text-slate-300 file:mr-4 file:border-0 file:bg-emerald-300 file:px-4 file:py-3 file:font-semibold file:text-slate-950 hover:file:bg-emerald-200">
                            <span class="mt-2 block text-xs text-slate-500">JPG, PNG, atau WebP · maksimal 5 MB. Foto baru menggantikan URL/path di atas.</span>
                        </label>
                        <div class="sm:col-span-2 lg:col-span-3"><?php textarea('deskripsi', 'Deskripsi produk', $productForm['deskripsi'] ?? '', false, 3); ?></div>
                    </div>
                    <?php if (!empty($productForm['gambar'])): ?><div class="mt-4 flex items-center gap-3 text-xs text-slate-400"><img src="<?= h($productForm['gambar']) ?>" alt="Foto produk saat ini" class="h-14 w-14 rounded-lg border border-white/10 object-cover"><span>Foto produk saat ini</span></div><?php endif; ?>
                    <button class="mt-5 rounded-xl bg-emerald-300 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-200"><?= $editing ? 'Simpan perubahan' : 'Tambah produk' ?></button>
                </form>
            </section>
            <section class="glass mt-5 overflow-hidden rounded-3xl">
                <div class="border-b border-white/10 px-5 py-4">
                    <h2 class="font-semibold">Daftar produk <span class="ml-2 text-xs text-slate-500"><?= count($products) ?> produk</span></h2>
                    <p class="mt-1 text-xs text-slate-400">Produk yang pernah dipesan tidak dapat dihapus permanen. Arsipkan untuk menyembunyikannya dari katalog.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left text-sm">
                        <thead class="text-xs uppercase tracking-wider text-slate-500">
                            <tr><th class="px-5 py-4">Produk</th><th class="px-5 py-4">Status</th><th class="px-5 py-4">Kategori</th><th class="px-5 py-4">Harga</th><th class="px-5 py-4">Stok</th><th class="px-5 py-4">Riwayat</th><th class="px-5 py-4 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-white/[.06]">
                            <?php foreach ($products as $product): ?>
                                <tr>
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <?php if (!empty($product['gambar'])): ?>
                                                <img src="<?= h($product['gambar']) ?>" alt="" class="h-12 w-12 rounded-lg border border-white/10 object-cover">
                                            <?php else: ?>
                                                <span class="grid h-12 w-12 place-items-center rounded-lg border border-white/10 bg-white/5 text-slate-500">▧</span>
                                            <?php endif; ?>
                                            <div><b class="block text-white"><?= h($product['nama']) ?></b><span class="text-xs text-slate-500"><?= h($product['kode']) ?></span></div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="<?= $product['aktif'] ? 'bg-emerald-300/10 text-emerald-200' : 'bg-slate-300/10 text-slate-400' ?> rounded-full px-2.5 py-1 text-xs"><?= $product['aktif'] ? 'Aktif' : 'Diarsipkan' ?></span>
                                    </td>
                                    <td class="px-5 py-4 text-slate-400"><?= h($product['kategori_nama'] ?? '—') ?></td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">Rp <?= number_format((float) $product['harga'], 0, ',', '.') ?></td>
                                    <td class="px-5 py-4 text-slate-300"><?= (int) $product['stok'] ?></td>
                                    <td class="px-5 py-4 text-slate-400"><?= (int) $product['jumlah_pesanan'] ?> pesanan</td>
                                    <td class="px-5 py-4">
                                        <div class="flex items-center justify-end gap-3">
                                            <a href="admin.php?tab=produk&edit=<?= (int) $product['id'] ?>" class="text-emerald-300 hover:text-emerald-200">Edit</a>
                                            <form method="post">
                                                <input type="hidden" name="action" value="product_set_active">
                                                <input type="hidden" name="tab" value="produk">
                                                <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                                                <input type="hidden" name="aktif" value="<?= $product['aktif'] ? '0' : '1' ?>">
                                                <?php csrfField(); ?>
                                                <button class="<?= $product['aktif'] ? 'text-amber-200 hover:text-amber-100' : 'text-sky-200 hover:text-sky-100' ?>"><?= $product['aktif'] ? 'Arsipkan' : 'Aktifkan' ?></button>
                                            </form>
                                            <?php if ((int) $product['jumlah_pesanan'] === 0): ?>
                                                <form method="post" onsubmit="return confirm('Hapus produk ini secara permanen? Tindakan ini tidak dapat dibatalkan.');">
                                                    <input type="hidden" name="action" value="product_delete">
                                                    <input type="hidden" name="tab" value="produk">
                                                    <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                                                    <?php csrfField(); ?>
                                                    <button class="text-rose-300 hover:text-rose-200">Hapus</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-xs text-slate-500" title="Produk ini tercatat pada riwayat transaksi">Terkait pesanan</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$products): ?><tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">Belum ada produk.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php elseif ($tab === 'keunggulan'): ?>
            <?php $advantageForm = $editing ?: ['id' => '', 'judul' => '', 'deskripsi' => '', 'ikon' => '✦', 'urutan' => 0, 'aktif' => 1]; ?>
            <section class="glass rounded-3xl p-5 sm:p-7"><div class="mb-5 flex justify-between"><h2 class="font-semibold"><?= $editing ? 'Edit keunggulan' : 'Tambah keunggulan' ?></h2><?php if ($editing): ?><a href="admin.php?tab=keunggulan" class="text-sm text-slate-400">Batal edit</a><?php endif; ?></div>
                <form method="post"><input type="hidden" name="action" value="<?= $editing ? 'advantage_update' : 'advantage_create' ?>"><input type="hidden" name="tab" value="keunggulan"><?php if ($editing): ?><input type="hidden" name="id" value="<?= h($advantageForm['id']) ?>"><?php endif; ?><?php csrfField(); ?><div class="grid gap-4 sm:grid-cols-2"><?php input('judul', 'Judul', $advantageForm['judul']); ?><?php input('ikon', 'Ikon / emoji', $advantageForm['ikon'], 'text', false); ?><?php input('urutan', 'Urutan tampilan', $advantageForm['urutan'], 'number', true, 'min="0" step="1"'); ?><label class="flex items-center gap-3 pt-6 text-sm text-slate-300"><input type="checkbox" name="aktif" value="1" <?= !empty($advantageForm['aktif']) ? 'checked' : '' ?> class="h-4 w-4 accent-emerald-400">Tampilkan di website</label><div class="sm:col-span-2"><?php textarea('deskripsi', 'Deskripsi', $advantageForm['deskripsi'], true, 3); ?></div></div><button class="mt-5 rounded-xl bg-emerald-300 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-200"><?= $editing ? 'Simpan perubahan' : 'Tambah keunggulan' ?></button></form>
            </section>
            <section class="mt-5 grid gap-4 md:grid-cols-2"><?php foreach ($advantages as $item): ?><article class="glass rounded-2xl p-5"><div class="flex justify-between gap-4"><div><span class="text-2xl"><?= h($item['ikon']) ?></span><h3 class="mt-3 font-semibold"><?= h($item['judul']) ?></h3></div><span class="<?= $item['aktif'] ? 'text-emerald-300' : 'text-slate-500' ?> text-xs"><?= $item['aktif'] ? 'Aktif' : 'Disembunyikan' ?></span></div><p class="mt-2 text-sm leading-6 text-slate-400"><?= h($item['deskripsi']) ?></p><div class="mt-4 flex gap-4 text-sm"><a class="text-emerald-300" href="admin.php?tab=keunggulan&edit=<?= (int) $item['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Hapus keunggulan ini?');"><input type="hidden" name="action" value="advantage_delete"><?php csrfField(); ?><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="text-rose-300">Hapus</button></form></div></article><?php endforeach; ?></section>
        <?php elseif ($tab === 'testimoni'): ?>
            <?php $testimonialForm = $editing ?: ['id' => '', 'nama' => '', 'jabatan' => '', 'kutipan' => '', 'rating' => 5, 'urutan' => 0, 'aktif' => 1]; ?>
            <section class="glass rounded-3xl p-5 sm:p-7"><div class="mb-5 flex justify-between"><h2 class="font-semibold"><?= $editing ? 'Edit testimoni' : 'Tambah testimoni' ?></h2><?php if ($editing): ?><a href="admin.php?tab=testimoni" class="text-sm text-slate-400">Batal edit</a><?php endif; ?></div>
                <form method="post"><input type="hidden" name="action" value="<?= $editing ? 'testimonial_update' : 'testimonial_create' ?>"><input type="hidden" name="tab" value="testimoni"><?php if ($editing): ?><input type="hidden" name="id" value="<?= h($testimonialForm['id']) ?>"><?php endif; ?><?php csrfField(); ?><div class="grid gap-4 sm:grid-cols-2"><?php input('nama', 'Nama pelanggan', $testimonialForm['nama']); ?><?php input('jabatan', 'Jabatan / lokasi', $testimonialForm['jabatan'], 'text', false); ?><?php input('rating', 'Rating (1–5)', $testimonialForm['rating'], 'number', true, 'min="1" max="5" step="1"'); ?><?php input('urutan', 'Urutan tampilan', $testimonialForm['urutan'], 'number', true, 'min="0" step="1"'); ?><label class="flex items-center gap-3 pt-2 text-sm text-slate-300"><input type="checkbox" name="aktif" value="1" <?= !empty($testimonialForm['aktif']) ? 'checked' : '' ?> class="h-4 w-4 accent-emerald-400">Tampilkan di website</label><div class="sm:col-span-2"><?php textarea('kutipan', 'Isi testimoni', $testimonialForm['kutipan'], true, 4); ?></div></div><button class="mt-5 rounded-xl bg-emerald-300 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-200"><?= $editing ? 'Simpan perubahan' : 'Tambah testimoni' ?></button></form>
            </section>
            <section class="mt-5 grid gap-4 md:grid-cols-2"><?php foreach ($testimonials as $item): ?><article class="glass rounded-2xl p-5"><div class="flex justify-between"><div class="text-amber-300"><?= str_repeat('★', (int) $item['rating']) ?><span class="text-slate-600"><?= str_repeat('★', 5 - (int) $item['rating']) ?></span></div><span class="<?= $item['aktif'] ? 'text-emerald-300' : 'text-slate-500' ?> text-xs"><?= $item['aktif'] ? 'Aktif' : 'Disembunyikan' ?></span></div><p class="mt-4 text-sm leading-6 text-slate-300">“<?= h($item['kutipan']) ?>”</p><h3 class="mt-4 font-semibold"><?= h($item['nama']) ?></h3><p class="text-xs text-slate-500"><?= h($item['jabatan']) ?></p><div class="mt-4 flex gap-4 text-sm"><a class="text-emerald-300" href="admin.php?tab=testimoni&edit=<?= (int) $item['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Hapus testimoni ini?');"><input type="hidden" name="action" value="testimonial_delete"><?php csrfField(); ?><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="text-rose-300">Hapus</button></form></div></article><?php endforeach; ?></section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
