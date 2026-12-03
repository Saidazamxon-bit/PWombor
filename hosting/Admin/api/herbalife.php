<?php
/**
 * herbalife.php — Herbalife kalkulatori uchun admin API (mahsulotlar, narxlar, yangiliklar).
 * Jadvallar birinchi chaqiruvda avtomatik yaratiladi (hl_products, hl_news, hl_settings).
 *
 * GET  ?action=overview
 * GET  ?action=products
 * POST ?action=product_save    { id?, name, category, vp, recommendedPrice, price25, price35, price42, price50, image, likes, unlikes, sortOrder, isActive }
 * POST ?action=product_delete  { id }
 * POST ?action=product_toggle  { id }
 * POST ?action=bulk_price      { percent, category?, round }   — narxlarni % ga o'zgartirish
 * GET  ?action=news
 * POST ?action=news_save       { id?, title, date, description, content, image, category, slug, sortOrder, isActive }
 * POST ?action=news_delete     { id }
 * GET  ?action=settings ; POST ?action=settings { site_url }
 * POST ?action=seed            { replace: bool } — kalkulatordagi standart ro'yxatni import qilish
 */
require __DIR__ . '/lib/http.php';
require_admin();
$pdo = hl_db();
$act = action();

const HL_CATS = ['mahsulotlar', 'kosmetika', 'boshqa'];
const HL_PRICE_FIELDS = ['recommended_price' => 'recommendedPrice', 'price25' => 'price25', 'price35' => 'price35', 'price42' => 'price42', 'price50' => 'price50'];

function hl_setting(PDO $pdo, string $k, string $def = ''): string
{
    $s = $pdo->prepare('SELECT setting_value FROM hl_settings WHERE setting_key = ?');
    $s->execute([$k]);
    $v = $s->fetchColumn();
    return $v === false ? $def : (string)$v;
}

function hl_insert_product(PDO $pdo, array $p): void
{
    $pdo->prepare('INSERT INTO hl_products (category, name, vp, recommended_price, price25, price35, price42, price50, likes, unlikes, image, sort_order, is_active)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            in_array($p['category'] ?? '', HL_CATS, true) ? $p['category'] : 'mahsulotlar',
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

switch ($act) {

case 'overview': {
    $r = $pdo->query('SELECT category, COUNT(*) c, SUM(is_active) a FROM hl_products GROUP BY category')->fetchAll();
    $by = [];
    foreach ($r as $x) $by[$x['category']] = ['total' => (int)$x['c'], 'active' => (int)$x['a']];
    json_out([
        'products' => (int)$pdo->query('SELECT COUNT(*) FROM hl_products')->fetchColumn(),
        'by_category' => $by,
        'news' => (int)$pdo->query('SELECT COUNT(*) FROM hl_news')->fetchColumn(),
        'last_update' => $pdo->query('SELECT MAX(updated_at) FROM hl_products')->fetchColumn(),
        'site_url' => hl_setting($pdo, 'site_url'),
    ]);
}

case 'products': {
    $rows = $pdo->query("SELECT * FROM hl_products ORDER BY FIELD(category,'mahsulotlar','kosmetika','boshqa'), sort_order, id")->fetchAll();
    json_out(array_map(fn($r) => hl_product_out($r, true), $rows));
}

case 'product_save': {
    need_post();
    $b = body();
    $name = in_str('name');
    if ($name === '') json_error('Mahsulot nomini kiriting.');
    $cat = in_str('category', 'mahsulotlar');
    if (!in_array($cat, HL_CATS, true)) json_error('Kategoriya noto‘g‘ri.');
    $vals = [
        'category' => $cat,
        'name' => $name,
        'vp' => in_num('vp'),
        'recommended_price' => in_num('recommendedPrice'),
        'price25' => in_num('price25'),
        'price35' => in_num('price35'),
        'price42' => in_num('price42'),
        'price50' => in_num('price50'),
        'image' => in_str('image'),
        'likes' => in_int('likes'),
        'unlikes' => in_int('unlikes'),
        'sort_order' => in_int('sortOrder'),
        'is_active' => array_key_exists('isActive', $b) ? ($b['isActive'] ? 1 : 0) : 1,
    ];
    // Chegirmali narx kiritilmagan bo'lsa — tavsiya etilgan narx bilan bir xil
    foreach (['price25', 'price35', 'price42', 'price50'] as $f) if ($vals[$f] <= 0) $vals[$f] = $vals['recommended_price'];
    $id = in_int('id');
    if ($id) {
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($vals)));
        $pdo->prepare("UPDATE hl_products SET $set WHERE id = ?")->execute([...array_values($vals), $id]);
    } else {
        if ($vals['sort_order'] === 0) {
            $s = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+1 FROM hl_products WHERE category = ?');
            $s->execute([$cat]);
            $vals['sort_order'] = (int)$s->fetchColumn();
        }
        $cols = implode(', ', array_keys($vals));
        $q = implode(', ', array_fill(0, count($vals), '?'));
        $pdo->prepare("INSERT INTO hl_products ($cols) VALUES ($q)")->execute(array_values($vals));
        $id = (int)$pdo->lastInsertId();
    }
    json_out(['ok' => true, 'id' => $id]);
}

case 'product_delete': need_post(); $pdo->prepare('DELETE FROM hl_products WHERE id = ?')->execute([in_int('id')]); json_out(['ok' => true]);

case 'product_toggle': need_post(); $pdo->prepare('UPDATE hl_products SET is_active = 1 - is_active WHERE id = ?')->execute([in_int('id')]); json_out(['ok' => true]);

case 'bulk_price': {
    need_post();
    $pct = in_num('percent');
    if ($pct == 0 || $pct < -90 || $pct > 500) json_error('Foiz -90 va 500 oralig‘ida, 0 dan farqli bo‘lsin.');
    $round = max(1, in_int('round', 1));
    $cat = in_str('category');
    $k = 1 + $pct / 100;
    $sets = implode(', ', array_map(fn($c) => "$c = ROUND($c * ? / ?) * ?", array_keys(HL_PRICE_FIELDS)));
    $params = [];
    foreach (HL_PRICE_FIELDS as $_) array_push($params, $k, $round, $round);
    $sql = "UPDATE hl_products SET $sets";
    if (in_array($cat, HL_CATS, true)) { $sql .= ' WHERE category = ?'; $params[] = $cat; }
    $s = $pdo->prepare($sql);
    $s->execute($params);
    json_out(['ok' => true, 'updated' => $s->rowCount()]);
}

case 'news': {
    $rows = $pdo->query('SELECT * FROM hl_news ORDER BY sort_order, id DESC')->fetchAll();
    json_out(array_map(fn($r) => hl_news_out($r, true), $rows));
}

case 'news_save': {
    need_post();
    $b = body();
    $title = in_str('title');
    if ($title === '') json_error('Sarlavhani kiriting.');
    $slug = in_str('slug');
    if ($slug === '') {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title)), '-');
        $slug = substr($slug, 0, 120) ?: 'yangilik-' . time();
    }
    $vals = [
        'title' => $title,
        'date_label' => in_str('date') ?: date('d.m.Y'),
        'description' => (string)($b['description'] ?? ''),
        'content' => (string)($b['content'] ?? ''),
        'image' => in_str('image'),
        'category' => in_str('category'),
        'slug' => $slug,
        'sort_order' => in_int('sortOrder'),
        'is_active' => array_key_exists('isActive', $b) ? ($b['isActive'] ? 1 : 0) : 1,
    ];
    $id = in_int('id');
    if ($id) {
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($vals)));
        $pdo->prepare("UPDATE hl_news SET $set WHERE id = ?")->execute([...array_values($vals), $id]);
    } else {
        $cols = implode(', ', array_keys($vals));
        $q = implode(', ', array_fill(0, count($vals), '?'));
        $pdo->prepare("INSERT INTO hl_news ($cols) VALUES ($q)")->execute(array_values($vals));
        $id = (int)$pdo->lastInsertId();
    }
    json_out(['ok' => true, 'id' => $id]);
}

case 'news_delete': need_post(); $pdo->prepare('DELETE FROM hl_news WHERE id = ?')->execute([in_int('id')]); json_out(['ok' => true]);

case 'settings': {
    if (method() === 'POST') {
        $s = $pdo->prepare('INSERT INTO hl_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach (['site_url'] as $k) if (isset(body()[$k])) $s->execute([$k, rtrim(in_str($k), '/')]);
        json_out(['ok' => true]);
    }
    json_out(['site_url' => hl_setting($pdo, 'site_url')]);
}

case 'seed': {
    need_post();
    $file = __DIR__ . '/data/herbalife_seed.json';
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data)) json_error('herbalife_seed.json topilmadi.', 500);
    $replace = !empty(body()['replace']);
    $pc = (int)$pdo->query('SELECT COUNT(*) FROM hl_products')->fetchColumn();
    $nc = (int)$pdo->query('SELECT COUNT(*) FROM hl_news')->fetchColumn();
    if (!$replace && ($pc > 0 || $nc > 0)) json_error('Jadvallarda allaqachon ma’lumot bor. Almashtirish uchun "replace" ni belgilang.');
    $pdo->beginTransaction();
    try {
        if ($replace) { $pdo->exec('DELETE FROM hl_products'); $pdo->exec('DELETE FROM hl_news'); }
        foreach ($data['products'] ?? [] as $p) hl_insert_product($pdo, $p);
        foreach ($data['news'] ?? [] as $n) hl_insert_news($pdo, $n);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    json_out(['ok' => true, 'products' => count($data['products'] ?? []), 'news' => count($data['news'] ?? [])]);
}

default:
    json_error('Noma’lum amal.', 404);
}
