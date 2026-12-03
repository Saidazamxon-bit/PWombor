<?php
/**
 * system.php — tizim holatini tekshirish (har bir loyiha topildimi, bazaga ulanadimi).
 * GET ?action=health
 */
require __DIR__ . '/lib/http.php';
require_admin();
$cfg = admin_config();

function check(callable $fn): array
{
    try {
        $r = $fn();
        return ['ok' => true] + (is_array($r) ? $r : ['info' => $r]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

$out = [
    'php' => PHP_VERSION,
    'curl' => function_exists('curl_init'),
    'time' => date('Y-m-d H:i:s'),
];

$out['pwombor'] = check(function () use ($cfg) {
    $pdo = pw_db();
    $t = [];
    foreach (['users', 'products', 'product_stock', 'transactions', 'warehouses', 'categories'] as $tb) {
        $t[$tb] = (int)$pdo->query("SELECT COUNT(*) FROM `$tb`")->fetchColumn();
    }
    return ['path' => $cfg['pwombor_config'], 'tables' => $t];
});

$out['qarz'] = check(function () use ($cfg) {
    $pdo = qarz_db();
    $t = [];
    foreach (['users', 'orders', 'stickers', 'text_templates', 'pending_payments', 'debt_adjustments', 'settings'] as $tb) {
        try { $t[$tb] = (int)$pdo->query("SELECT COUNT(*) FROM `$tb`")->fetchColumn(); }
        catch (Throwable $e) { $t[$tb] = 'YO‘Q'; }
    }
    $d = php_defines($cfg['qarz_dir'] . '/config.php');
    return ['path' => $cfg['qarz_dir'], 'tables' => $t, 'token' => !empty($d['BOT_TOKEN'])];
});

$out['kino'] = check(function () use ($cfg) {
    $dir = rtrim($cfg['kino_dir'], '/');
    $file = $dir . '/' . $cfg['kino_file'];
    if (!is_file($file)) throw new RuntimeException('Topilmadi: ' . $file);
    $src = (string)file_get_contents($file);
    return [
        'path' => $dir,
        'token' => (bool)preg_match('/define\(\s*[\'"]API_KEY[\'"]/', $src),
        'writable' => is_writable($dir) && (!is_dir("$dir/kino") || is_writable("$dir/kino")),
        'films' => count(glob("$dir/kino/*", GLOB_ONLYDIR) ?: []),
    ];
});

$out['herbalife'] = check(function () {
    $pdo = hl_db();
    return [
        'products' => (int)$pdo->query('SELECT COUNT(*) FROM hl_products')->fetchColumn(),
        'news' => (int)$pdo->query('SELECT COUNT(*) FROM hl_news')->fetchColumn(),
        'database' => is_array(admin_config()['herbalife_db'] ?? null) ? 'alohida baza' : 'PW Ombor bazasi (hl_ jadvallar)',
    ];
});

json_out($out);
