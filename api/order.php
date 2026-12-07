<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond($statusCode, $data)
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function readText($payload, $key, $label, $maximumLength, $required = true)
{
    $value = $payload[$key] ?? '';

    if (!is_string($value)) {
        respond(422, ['error' => $label . ' tidak valid.']);
    }

    $value = trim($value);
    if (($required && $value === '') || strlen($value) > $maximumLength) {
        respond(422, ['error' => $label . ' wajib diisi dan maksimal ' . $maximumLength . ' karakter.']);
    }

    return $value;
}

function formatMoney($cents)
{
    return intdiv($cents, 100) . '.' . str_pad(
        (string) ($cents % 100),
        2,
        '0',
        STR_PAD_LEFT
    );
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Endpoint hanya menerima POST.']);
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || strlen($rawBody) > 16384) {
    respond(413, ['error' => 'Data pesanan terlalu besar.']);
}

try {
    $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $error) {
    respond(400, ['error' => 'Format data pesanan tidak valid.']);
}

if (!is_array($payload)) {
    respond(400, ['error' => 'Data pesanan tidak valid.']);
}

$name = readText($payload, 'name', 'Nama', 150);
$phone = readText($payload, 'phone', 'Nomor telepon', 40);
if (!preg_match('/^[0-9+\s().-]+$/', $phone)) {
    respond(422, ['error' => 'Nomor telepon hanya boleh berisi angka dan tanda pemisah umum.']);
}
$phone = preg_replace('/\D+/', '', $phone);
if (strlen($phone) < 8 || strlen($phone) > 20) {
    respond(422, ['error' => 'Nomor telepon harus berisi 8 sampai 20 digit.']);
}

$email = readText($payload, 'email', 'Email', 254, false);
if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    respond(422, ['error' => 'Alamat email tidak valid.']);
}
$email = $email === '' ? null : $email;

$address = readText($payload, 'address', 'Alamat pengiriman', 1000);
$buyerType = readText($payload, 'buyerType', 'Kategori pembeli', 50);
$paymentMethod = readText($payload, 'paymentMethod', 'Metode pembayaran', 100);
$shippingMethod = readText($payload, 'shippingMethod', 'Metode pengiriman', 100);
$notes = readText($payload, 'notes', 'Catatan', 1000, false);
$requestedItems = [];
if (array_key_exists('items', $payload)) {
    if (!is_array($payload['items']) || count($payload['items']) < 1 || count($payload['items']) > 50) {
        respond(422, ['error' => 'Pesanan harus berisi antara 1 dan 50 produk.']);
    }

    $seenProductCodes = [];
    foreach ($payload['items'] as $item) {
        if (!is_array($item)) {
            respond(422, ['error' => 'Data produk pesanan tidak valid.']);
        }

        $productCode = readText($item, 'productCode', 'Kode produk', 50);
        $quantity = filter_var(
            $item['quantity'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 10000]]
        );
        if ($quantity === false) {
            respond(422, ['error' => 'Jumlah setiap produk harus berupa angka antara 1 dan 10.000.']);
        }
        if (isset($seenProductCodes[$productCode])) {
            respond(422, ['error' => 'Produk yang sama tidak boleh muncul lebih dari sekali dalam keranjang.']);
        }

        $seenProductCodes[$productCode] = true;
        $requestedItems[] = [
            'productCode' => $productCode,
            'quantity' => $quantity,
        ];
    }
} else {
    $productCode = readText($payload, 'productCode', 'Produk', 50);
    $quantity = filter_var(
        $payload['quantity'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 10000]]
    );
    if ($quantity === false) {
        respond(422, ['error' => 'Jumlah produk harus berupa angka antara 1 dan 10.000.']);
    }
    $requestedItems[] = [
        'productCode' => $productCode,
        'quantity' => $quantity,
    ];
}

if (!in_array($buyerType, [
    'Eceran / Rumah Tangga',
    'UMKM / Resto / Kedai',
    'Distributor / Grosir',
], true)) {
    respond(422, ['error' => 'Kategori pembeli tidak valid.']);
}

if (!in_array($paymentMethod, [
    'COD / Bayar di Tempat',
    'Invoice TOP (Khusus Grosir)',
], true)) {
    respond(422, ['error' => 'Metode pembayaran tidak valid.']);
}

if (!in_array($shippingMethod, [
    'Kurir Regular (JNE / J&T / Sicepat)',
    'Kurir Instant (Gojek / Grab)',
    'Armada Truk Pabrik PD Mujur Jaya',
], true)) {
    respond(422, ['error' => 'Metode pengiriman tidak valid.']);
}

$configPath = __DIR__ . '/config.local.php';
if (!is_file($configPath)) {
    respond(503, ['error' => 'Koneksi database belum diatur. Buat api/config.local.php dari api/config.example.php.']);
}

$config = require $configPath;
if (
    !is_array($config)
    || empty($config['host'])
    || empty($config['database'])
    || !isset($config['username'], $config['password'])
    || !isset($config['port'])
) {
    respond(503, ['error' => 'Pengaturan koneksi database tidak lengkap.']);
}

$pdo = null;
try {
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['database']
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->beginTransaction();
    $productQuery = $pdo->prepare(
        'SELECT id, nama, harga FROM produk WHERE kode = :kode AND aktif = 1 FOR UPDATE'
    );
    $maxOrderCents = 999999999999;
    $quantitiesByCode = [];
    foreach ($requestedItems as $item) {
        $quantitiesByCode[$item['productCode']] = $item['quantity'];
    }

    $productCodes = array_keys($quantitiesByCode);
    sort($productCodes, SORT_STRING);
    $productsByCode = [];
    foreach ($productCodes as $code) {
        $productQuery->execute(['kode' => $code]);
        $product = $productQuery->fetch(PDO::FETCH_ASSOC);
        if (!$product) {
            $pdo->rollBack();
            respond(422, ['error' => 'Salah satu produk tidak ditemukan. Periksa kembali keranjang.']);
        }

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $product['harga'])) {
            throw new RuntimeException('Invalid product price in database.');
        }

        $priceParts = explode('.', $product['harga'], 2);
        $priceCents = ((int) $priceParts[0] * 100)
            + (int) str_pad($priceParts[1] ?? '', 2, '0');
        $quantity = $quantitiesByCode[$code];
        if ($priceCents <= 0 || $priceCents > intdiv($maxOrderCents, $quantity)) {
            $pdo->rollBack();
            respond(422, ['error' => 'Harga produk atau jumlah pesanan tidak valid.']);
        }

        $productsByCode[$code] = [
            'product' => $product,
            'priceCents' => $priceCents,
            'quantity' => $quantity,
        ];
    }

    $totalCents = 0;
    $orderItems = [];
    foreach ($requestedItems as $item) {
        $productData = $productsByCode[$item['productCode']];
        $lineTotalCents = $productData['priceCents'] * $productData['quantity'];
        if ($lineTotalCents > $maxOrderCents - $totalCents) {
            $pdo->rollBack();
            respond(422, ['error' => 'Total harga pesanan melebihi batas yang diizinkan.']);
        }
        $totalCents += $lineTotalCents;
        $orderItems[] = [
            'productId' => $productData['product']['id'],
            'productName' => $productData['product']['nama'],
            'quantity' => $productData['quantity'],
            'unitPrice' => formatMoney($productData['priceCents']),
            'total' => formatMoney($lineTotalCents),
        ];
    }
    $total = formatMoney($totalCents);

    $customerQuery = $pdo->prepare(
        'INSERT INTO pelanggan (nama, telepon, email, alamat, jenis_pembeli)
         VALUES (:nama, :telepon, :email, :alamat, :jenis_pembeli)
         ON DUPLICATE KEY UPDATE
            id = LAST_INSERT_ID(id),
            nama = VALUES(nama),
            email = VALUES(email),
            alamat = VALUES(alamat),
            jenis_pembeli = VALUES(jenis_pembeli)'
    );
    $customerQuery->execute([
        'nama' => $name,
        'telepon' => $phone,
        'email' => $email,
        'alamat' => $address,
        'jenis_pembeli' => $buyerType,
    ]);
    $customerId = $pdo->lastInsertId();

    $orderNumber = 'MJ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    $orderQuery = $pdo->prepare(
        'INSERT INTO penjualan (
            nomor_faktur, pelanggan_id, nama_pemesan, telepon_pemesan,
            email_pemesan, kategori_pembeli, alamat_pengiriman,
            subtotal, diskon, total, metode_pembayaran,
            metode_pengiriman, catatan, status, status_pembayaran
         ) VALUES (
            :nomor_faktur, :pelanggan_id, :nama_pemesan, :telepon_pemesan,
            :email_pemesan, :kategori_pembeli, :alamat_pengiriman,
            :subtotal, 0, :total, :metode_pembayaran,
            :metode_pengiriman, :catatan, :status, :status_pembayaran
         )'
    );
    $orderQuery->execute([
        'nomor_faktur' => $orderNumber,
        'pelanggan_id' => $customerId,
        'nama_pemesan' => $name,
        'telepon_pemesan' => $phone,
        'email_pemesan' => $email,
        'kategori_pembeli' => $buyerType,
        'alamat_pengiriman' => $address,
        'subtotal' => $total,
        'total' => $total,
        'metode_pembayaran' => $paymentMethod,
        'metode_pengiriman' => $shippingMethod,
        'catatan' => $notes === '' ? null : $notes,
        'status' => 'menunggu_konfirmasi',
        'status_pembayaran' => 'belum_dibayar',
    ]);
    $orderId = $pdo->lastInsertId();

    $detailQuery = $pdo->prepare(
        'INSERT INTO detail_penjualan (penjualan_id, produk_id, jumlah, harga_satuan)
         VALUES (:penjualan_id, :produk_id, :jumlah, :harga_satuan)'
    );
    foreach ($orderItems as $item) {
        $detailQuery->execute([
            'penjualan_id' => $orderId,
            'produk_id' => $item['productId'],
            'jumlah' => $item['quantity'],
            'harga_satuan' => $item['unitPrice'],
        ]);
    }

    $pdo->commit();
    $response = [
        'orderNumber' => $orderNumber,
        'items' => array_map(function ($item) {
            unset($item['productId']);
            return $item;
        }, $orderItems),
        'totalQuantity' => array_sum(array_column($orderItems, 'quantity')),
        'total' => $total,
    ];
    if (count($orderItems) === 1) {
        $response['productName'] = $orderItems[0]['productName'];
        $response['quantity'] = $orderItems[0]['quantity'];
        $response['unitPrice'] = $orderItems[0]['unitPrice'];
    }
    respond(201, $response);
} catch (PDOException $error) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Order database operation failed. SQLSTATE=' . $error->getCode());
    respond(503, ['error' => 'Pesanan belum tersimpan karena database tidak dapat diakses.']);
} catch (Throwable $error) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Order processing failed. Type=' . get_class($error));
    respond(500, ['error' => 'Terjadi kesalahan saat menyimpan pesanan.']);
}
