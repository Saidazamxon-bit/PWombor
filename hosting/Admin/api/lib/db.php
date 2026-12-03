<?php
/**
 * lib/db.php — hech narsa chiqarmaydigan yordamchi funksiyalar:
 * sozlamalarni o'qish, boshqa loyihalar config faylidan baza ma'lumotini
 * ajratib olish va PDO ulanishlarini yaratish.
 * Bu faylni Admin API ham, Herbalife ommaviy API ham ulaydi.
 */

date_default_timezone_set('Asia/Tashkent');

function admin_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require dirname(__DIR__) . '/config.php';
        $local = dirname(__DIR__) . '/config.local.php';
        if (is_file($local)) {
            $over = require $local;
            if (is_array($over)) $cfg = array_replace($cfg, $over);
        }
    }
    return $cfg;
}

/**
 * PHP faylini ISHGA TUSHIRMASDAN, ichidagi define('NOM', 'qiymat') larni o'qiydi.
 * (Boshqa loyihaning config.php fayli header yuboradi / konstantalar to'qnashadi —
 * shuning uchun include qilmaymiz.)
 */
function php_defines(string $file): array
{
    static $cache = [];
    if (isset($cache[$file])) return $cache[$file];
    $out = [];
    if (is_file($file) && is_readable($file)) {
        $src = (string)file_get_contents($file);
        // define('X', 'qiymat') yoki define("X", "qiymat")
        if (preg_match_all('/define\(\s*[\'"]([A-Z0-9_]+)[\'"]\s*,\s*([\'"])((?:\\\\.|(?!\2).)*)\2\s*\)/s', $src, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) $out[$row[1]] = stripcslashes($row[3]);
        }
        // define('X', 12345)
        if (preg_match_all('/define\(\s*[\'"]([A-Z0-9_]+)[\'"]\s*,\s*(-?\d+)\s*\)/', $src, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) if (!isset($out[$row[1]])) $out[$row[1]] = $row[2];
        }
    }
    return $cache[$file] = $out;
}

function make_pdo(string $host, string $name, string $user, string $pass): PDO
{
    return new PDO(
        'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4',
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ]
    );
}

/** PW Ombor bazasi (admin foydalanuvchilar ham shu yerda) */
function pw_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $cfg = admin_config();
        $d = php_defines($cfg['pwombor_config']);
        if (empty($d['DB_NAME'])) {
            throw new RuntimeException('PW Ombor config.php topilmadi yoki o‘qib bo‘lmadi: ' . $cfg['pwombor_config']);
        }
        $pdo = make_pdo($d['DB_HOST'] ?? 'localhost', $d['DB_NAME'], $d['DB_USER'] ?? '', $d['DB_PASS'] ?? '');
    }
    return $pdo;
}

/** Qarz bot bazasi (faqat o'qish/statistika uchun; bot klasslari o'z ulanishini ishlatadi) */
function qarz_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $cfg = admin_config();
        $d = php_defines($cfg['qarz_dir'] . '/config.php');
        if (empty($d['DB_NAME'])) {
            throw new RuntimeException('Qarz/config.php topilmadi yoki o‘qib bo‘lmadi.');
        }
        $pdo = make_pdo($d['DB_HOST'] ?? 'localhost', $d['DB_NAME'], $d['DB_USER'] ?? '', $d['DB_PASS'] ?? '');
    }
    return $pdo;
}

/** Herbalife kalkulator bazasi (standart: PW Ombor bazasi, hl_ jadvallar) */
function hl_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = admin_config()['herbalife_db'] ?? null;
        $pdo = is_array($c) && !empty($c['name'])
            ? make_pdo($c['host'] ?? 'localhost', $c['name'], $c['user'] ?? '', $c['pass'] ?? '')
            : pw_db();
        hl_ensure_schema($pdo);
        hl_autoseed($pdo);
    }
    return $pdo;
}

/** Herbalife jadvallarini (yo'q bo'lsa) avtomatik yaratadi — phpMyAdmin'da import shart emas */
function hl_ensure_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS hl_products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        category ENUM('mahsulotlar','kosmetika','boshqa') NOT NULL DEFAULT 'mahsulotlar',
        name VARCHAR(255) NOT NULL,
        vp DECIMAL(10,2) NOT NULL DEFAULT 0,
        recommended_price DECIMAL(14,2) NOT NULL DEFAULT 0,
        price25 DECIMAL(14,2) NOT NULL DEFAULT 0,
        price35 DECIMAL(14,2) NOT NULL DEFAULT 0,
        price42 DECIMAL(14,2) NOT NULL DEFAULT 0,
        price50 DECIMAL(14,2) NOT NULL DEFAULT 0,
        likes INT NOT NULL DEFAULT 0,
        unlikes INT NOT NULL DEFAULT 0,
        image VARCHAR(500) NOT NULL DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_cat (category, is_active, sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS hl_news (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        date_label VARCHAR(60) NOT NULL DEFAULT '',
        description TEXT,
        content MEDIUMTEXT,
        image VARCHAR(500) NOT NULL DEFAULT '',
        category VARCHAR(80) NOT NULL DEFAULT '',
        slug VARCHAR(190) NOT NULL DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS hl_settings (
        setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
        setting_value TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function hl_insert_product(PDO $pdo, array $p): void
{
    $pdo->prepare('INSERT INTO hl_products (category, name, vp, recommended_price, price25, price35, price42, price50, likes, unlikes, image, sort_order, is_active)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            in_array($p['category'] ?? '', ['mahsulotlar', 'kosmetika', 'boshqa'], true) ? $p['category'] : 'mahsulotlar',
            $p['name'], (float)($p['vp'] ?? 0), (float)($p['recommendedPrice'] ?? 0),
            (float)($p['price25'] ?? 0), (float)($p['price35'] ?? 0), (float)($p['price42'] ?? 0), (float)($p['price50'] ?? 0),
            (int)($p['likes'] ?? 0), (int)($p['unlikes'] ?? 0), (string)($p['image'] ?? ''),
            (int)($p['sortOrder'] ?? 0), isset($p['isActive']) ? ($p['isActive'] ? 1 : 0) : 1,
        ]);
}

function hl_insert_news(PDO $pdo, array $n): void
{
    $pdo->prepare('INSERT INTO hl_news (title, date_label, description, content, image, category, slug, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([
            $n['title'], (string)($n['date'] ?? ''), (string)($n['description'] ?? ''), (string)($n['content'] ?? ''),
            (string)($n['image'] ?? ''), (string)($n['category'] ?? ''), (string)($n['slug'] ?? ''),
            (int)($n['sortOrder'] ?? 0), isset($n['isActive']) ? ($n['isActive'] ? 1 : 0) : 1,
        ]);
}

/**
 * Birinchi ishga tushishda kalkulatordagi haqiqiy mahsulot va yangiliklarni bazaga yozadi
 * (bir marta: keyin admin hammasini o'chirsa ham qayta yozilmaydi).
 */
function hl_autoseed(PDO $pdo): void
{
    $pdo->exec("INSERT IGNORE INTO hl_settings (setting_key, setting_value) VALUES ('site_url', 'https://pwherba.vercel.app')");
    $lock = $pdo->exec("INSERT IGNORE INTO hl_settings (setting_key, setting_value) VALUES ('seeded', NOW())");
    if ($lock !== 1) return;
    $pc = (int)$pdo->query('SELECT COUNT(*) FROM hl_products')->fetchColumn();
    $nc = (int)$pdo->query('SELECT COUNT(*) FROM hl_news')->fetchColumn();
    if ($pc > 0 || $nc > 0) return;
    $data = json_decode((string)@file_get_contents(dirname(__DIR__) . '/data/herbalife_seed.json'), true);
    if (!is_array($data)) { $pdo->exec("DELETE FROM hl_settings WHERE setting_key = 'seeded'"); return; }
    $pdo->beginTransaction();
    try {
        foreach ($data['products'] ?? [] as $p) hl_insert_product($pdo, $p);
        foreach ($data['news'] ?? [] as $n) hl_insert_news($pdo, $n);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->exec("DELETE FROM hl_settings WHERE setting_key = 'seeded'");
        throw $e;
    }
}

/** Herbalife mahsulot qatorini kalkulator kutgan (TypeScript) shaklga o'giradi */
function hl_product_out(array $r, bool $admin = false): array
{
    $out = [
        'name' => $r['name'],
        'vp' => (float)$r['vp'],
        'recommendedPrice' => (float)$r['recommended_price'],
        'price25' => (float)$r['price25'],
        'price35' => (float)$r['price35'],
        'price42' => (float)$r['price42'],
        'price50' => (float)$r['price50'],
        'likes' => (int)$r['likes'],
        'unlikes' => (int)$r['unlikes'],
        'image' => $r['image'],
        'category' => $r['category'],
    ];
    if ($admin) {
        $out['id'] = (int)$r['id'];
        $out['sortOrder'] = (int)$r['sort_order'];
        $out['isActive'] = (bool)$r['is_active'];
        $out['updatedAt'] = $r['updated_at'];
    }
    return $out;
}

function hl_news_out(array $r, bool $admin = false): array
{
    $out = [
        'id' => (int)$r['id'],
        'title' => $r['title'],
        'date' => $r['date_label'],
        'description' => (string)$r['description'],
        'content' => (string)$r['content'],
        'image' => $r['image'],
        'category' => $r['category'],
        'slug' => $r['slug'],
    ];
    if ($admin) {
        $out['sortOrder'] = (int)$r['sort_order'];
        $out['isActive'] = (bool)$r['is_active'];
    }
    return $out;
}

/** Telegram Bot API chaqiruvi (token bilan) */
function tg_call(string $token, string $method, array $params = [], int $timeout = 15): ?array
{
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    if ($res === false) return null;
    $j = json_decode($res, true);
    return is_array($j) ? $j : null;
}

/**
 * Telegram fayl (rasm/chek) baytlarini oqim qilib beradi — token brauzerga chiqmaydi.
 */
function tg_stream_file(string $token, string $fileId): void
{
    $r = tg_call($token, 'getFile', ['file_id' => $fileId]);
    $path = $r['result']['file_path'] ?? null;
    if (!$path) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Fayl topilmadi';
        exit;
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'mp4' => 'video/mp4', 'pdf' => 'application/pdf'];
    $data = @file_get_contents('https://api.telegram.org/file/bot' . $token . '/' . $path);
    if ($data === false) {
        http_response_code(502);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Faylni yuklab bo‘lmadi';
        exit;
    }
    header_remove('Content-Type');
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    header('Cache-Control: private, max-age=86400');
    echo $data;
    exit;
}
