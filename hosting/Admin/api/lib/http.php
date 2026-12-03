<?php
/**
 * lib/http.php — Admin API uchun umumiy qism: JSON javoblar, xatolarni ushlash
 * va administrator tekshiruvi (PW Ombor foydalanuvchilari, role = admin).
 */
require_once __DIR__ . '/db.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// CORS: panel alohida domenda (masalan Vercel) ishlashi uchun. Kirish Bearer token orqali, cookie ishlatilmaydi.
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Max-Age: 86400');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function json_error(string $message, int $code = 400): void
{
    json_out(['error' => $message], $code);
}

set_exception_handler(function (Throwable $e) {
    error_log('[Admin API] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_error('Server xatosi: ' . $e->getMessage(), 500);
});

function body(): array
{
    static $data = null;
    if ($data === null) {
        $raw = file_get_contents('php://input');
        $data = $raw ? json_decode($raw, true) : [];
        if (!is_array($data)) $data = [];
    }
    return $data;
}

function method(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function action(): string
{
    return (string)($_GET['action'] ?? '');
}

function need_post(): void
{
    if (method() !== 'POST') json_error('POST so‘rov kutilgan.', 405);
}

function in_str(string $key, string $default = ''): string
{
    $b = body();
    return isset($b[$key]) ? trim((string)$b[$key]) : $default;
}

function in_num(string $key, float $default = 0): float
{
    $b = body();
    if (!isset($b[$key]) || $b[$key] === '') return $default;
    return (float)str_replace([' ', ','], ['', '.'], (string)$b[$key]);
}

function in_int(string $key, int $default = 0): int
{
    return (int)in_num($key, $default);
}

function bearer_token(bool $allowQuery = false): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!$header && function_exists('apache_request_headers')) {
        $h = apache_request_headers();
        $header = $h['Authorization'] ?? ($h['authorization'] ?? '');
    }
    if (preg_match('/Bearer\s+(\S+)/i', $header, $m)) return $m[1];
    // <img src> so'rovlari header yubora olmaydi — faqat rasm uchun ?t= ruxsat etiladi
    if ($allowQuery && !empty($_GET['t']) && preg_match('/^[a-f0-9]{64}$/', $_GET['t'])) return $_GET['t'];
    return null;
}

/** Faqat PW Ombor'dagi role=admin foydalanuvchi o'ta oladi */
function require_admin(bool $allowQuery = false): array
{
    $token = bearer_token($allowQuery);
    if (!$token) json_error('Tizimga kirish talab qilinadi.', 401);
    $stmt = pw_db()->prepare(
        'SELECT u.id, u.username, u.phone, u.role, u.is_active
         FROM auth_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token = ? AND t.expires_at > NOW()'
    );
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    if (!$user) json_error('Sessiya muddati tugagan. Qaytadan kiring.', 401);
    if (!(int)$user['is_active']) json_error('Foydalanuvchi bloklangan.', 403);
    if ($user['role'] !== 'admin') json_error('Admin panelga faqat Administrator kira oladi.', 403);
    return $user;
}

function tail_file(string $file, int $lines = 200): string
{
    if (!is_file($file)) return '';
    $size = filesize($file);
    $fp = fopen($file, 'rb');
    if (!$fp) return '';
    $chunk = 65536;
    $pos = max(0, $size - $chunk * 4);
    fseek($fp, $pos);
    $data = stream_get_contents($fp);
    fclose($fp);
    $arr = preg_split('/\r?\n/', rtrim((string)$data));
    return implode("\n", array_slice($arr, -$lines));
}
