<?php
/**
 * Herbalife kalkulatori uchun OMMAVIY (faqat o'qish) API — umumiy qism.
 * Baza ulanishi Admin panel bilan bir xil (Admin/api/lib/db.php).
 */
require_once dirname(__DIR__, 2) . '/Admin/api/lib/db.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');
// Narx o'zgarsa 1 daqiqada saytda ko'rinadi
header('Cache-Control: public, max-age=60');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

function hl_public_out($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(function (Throwable $e) {
    error_log('[Herbalife API] ' . $e->getMessage());
    header('Cache-Control: no-store');
    hl_public_out(['error' => 'Server vaqtincha ishlamayapti'], 500);
});
