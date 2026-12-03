<?php
/**
 * system.php — tizim holatini tekshirish (har bir loyiha topildimi, bazaga ulanadimi).
 * GET  ?action=health
 * POST ?action=migrate — PW Ombor bazasida yetishmayotgan ustunlarni qo'shadi (xavfsiz, qayta ishga tushirsa bo'ladi)
 */
require __DIR__ . '/lib/http.php';
require_admin();
$cfg = admin_config();

/** PW Ombor API kutadigan, lekin eski schema.sql da bo'lmagan ustunlar */
function pw_missing_columns(PDO $pdo): array
{
    $need = [
        'categories.parent_id' => 'ALTER TABLE `categories` ADD COLUMN `parent_id` INT UNSIGNED NULL DEFAULT NULL, ADD INDEX `idx_parent` (`parent_id`)',
        'products.type' => "ALTER TABLE `products` ADD COLUMN `type` VARCHAR(20) NOT NULL DEFAULT 'tayyor'",
    ];
    $out = [];
    foreach ($need as $key => $sql) {
        [$t, $c] = explode('.', $key);
        $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $s->execute([$t, $c]);
        if (!(int)$s->fetchColumn()) $out[$key] = $sql;
    }
    return $out;
}

if (action() === 'migrate') {
    need_post();
    $pdo = pw_db();
    $done = [];
    foreach (pw_missing_columns($pdo) as $key => $sql) { $pdo->exec($sql); $done[] = $key; }
    json_out(['ok' => true, 'added' => $done]);
}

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
    return ['path' => $cfg['pwombor_config'], 'tables' => $t, 'missing' => array_keys(pw_missing_columns($pdo))];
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

$out['herbalife'] = check(function () {
    $pdo = hl_db();
    return [
        'products' => (int)$pdo->query('SELECT COUNT(*) FROM hl_products')->fetchColumn(),
        'news' => (int)$pdo->query('SELECT COUNT(*) FROM hl_news')->fetchColumn(),
        'database' => is_array(admin_config()['herbalife_db'] ?? null) ? 'alohida baza' : 'PW Ombor bazasi (hl_ jadvallar)',
    ];
});

json_out($out);
