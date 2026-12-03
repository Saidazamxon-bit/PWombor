<?php
/**
 * pwombor.php — PW Ombor uchun PW Ombor API'sida YO'Q bo'lgan admin amallari.
 * (Mahsulot, ombor, kategoriya, operatsiyalar va h.k. uchun admin panel
 *  to'g'ridan-to'g'ri PWombor/api/*.php ni o'sha token bilan chaqiradi.)
 *
 * GET  ?action=users
 * POST ?action=user_create     { username, phone, password, role }
 * POST ?action=user_update     { id, role?, is_active?, phone? }
 * POST ?action=user_password   { id, password }
 * POST ?action=user_delete     { id }
 * GET  ?action=low_stock
 * POST ?action=tx_delete       { id }   — hujjatni o'chiradi va qoldiqni ORQAGA qaytaradi
 */
require __DIR__ . '/lib/http.php';
$me = require_admin();
$pdo = pw_db();
$act = action();

const ROLES = ['admin', 'manager', 'operator'];

if ($act === 'users') {
    $rows = $pdo->query(
        'SELECT u.id, u.username, u.phone, u.role, u.is_active, u.created_at,
                (SELECT MAX(t.created_at) FROM auth_tokens t WHERE t.user_id = u.id) AS last_login
         FROM users u ORDER BY u.id'
    )->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['is_active'] = (bool)$r['is_active']; }
    json_out($rows);
}

if ($act === 'user_create') {
    need_post();
    $username = in_str('username');
    $phone = in_str('phone');
    $password = (string)(body()['password'] ?? '');
    $role = in_str('role', 'operator');
    if (!preg_match('/^[a-zA-Z0-9_.]{3,60}$/', $username)) json_error('Username: 3-60 belgi, faqat lotin harf, raqam, "_" va ".".');
    if (mb_strlen($password) < 4) json_error('Parol kamida 4 belgi bo‘lsin.');
    if (!in_array($role, ROLES, true)) $role = 'operator';
    $c = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $c->execute([$username]);
    if ($c->fetch()) json_error('Bu username band.');
    $pdo->prepare('INSERT INTO users (username, phone, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)')
        ->execute([$username, $phone, password_hash($password, PASSWORD_BCRYPT), $role]);
    json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($act === 'user_update') {
    need_post();
    $id = in_int('id');
    if (!$id) json_error('id kerak.');
    $b = body();
    $f = []; $p = [];
    if (isset($b['role'])) {
        if (!in_array($b['role'], ROLES, true)) json_error('Noto‘g‘ri rol.');
        if ($id === (int)$me['id'] && $b['role'] !== 'admin') json_error('O‘zingizning admin rolingizni olib tashlay olmaysiz.');
        $f[] = 'role = ?'; $p[] = $b['role'];
    }
    if (isset($b['is_active'])) {
        if ($id === (int)$me['id'] && !$b['is_active']) json_error('O‘zingizni bloklay olmaysiz.');
        $f[] = 'is_active = ?'; $p[] = $b['is_active'] ? 1 : 0;
    }
    if (isset($b['phone'])) { $f[] = 'phone = ?'; $p[] = trim((string)$b['phone']); }
    if (!$f) json_error('O‘zgartiriladigan maydon yo‘q.');
    $p[] = $id;
    $pdo->prepare('UPDATE users SET ' . implode(', ', $f) . ' WHERE id = ?')->execute($p);
    if (isset($b['is_active']) && !$b['is_active']) {
        $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$id]);
    }
    json_out(['ok' => true]);
}

if ($act === 'user_password') {
    need_post();
    $id = in_int('id');
    $password = (string)(body()['password'] ?? '');
    if (!$id) json_error('id kerak.');
    if (mb_strlen($password) < 4) json_error('Parol kamida 4 belgi bo‘lsin.');
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_BCRYPT), $id]);
    if ($id !== (int)$me['id']) $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$id]);
    json_out(['ok' => true]);
}

if ($act === 'user_delete') {
    need_post();
    $id = in_int('id');
    if (!$id) json_error('id kerak.');
    if ($id === (int)$me['id']) json_error('O‘zingizni o‘chira olmaysiz.');
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    json_out(['ok' => true]);
}

if ($act === 'low_stock') {
    $rows = $pdo->query(
        'SELECT ps.id, p.name, p.barcode, p.unit, ps.qty, ps.min_qty, w.name AS warehouse
         FROM product_stock ps JOIN products p ON p.id = ps.product_id JOIN warehouses w ON w.id = ps.warehouse_id
         WHERE ps.qty <= ps.min_qty ORDER BY (ps.qty - ps.min_qty) ASC LIMIT 200'
    )->fetchAll();
    json_out($rows);
}

if ($act === 'tx_delete') {
    need_post();
    $id = in_int('id');
    if (!$id) json_error('id kerak.');
    $t = $pdo->prepare('SELECT * FROM transactions WHERE id = ?');
    $t->execute([$id]);
    $tx = $t->fetch();
    if (!$tx) json_error('Hujjat topilmadi.', 404);
    $items = $pdo->prepare('SELECT product_id, qty FROM transaction_items WHERE transaction_id = ?');
    $items->execute([$id]);
    $items = $items->fetchAll();

    $adjust = function (int $productId, int $warehouseId, float $delta) use ($pdo) {
        $pdo->prepare(
            'INSERT INTO product_stock (product_id, warehouse_id, qty, min_qty) VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)'
        )->execute([$productId, $warehouseId, $delta]);
    };

    $pdo->beginTransaction();
    try {
        foreach ($items as $it) {
            $pid = (int)$it['product_id'];
            $q = (float)$it['qty'];
            $wid = (int)$tx['warehouse_id'];
            switch ($tx['type']) {
                case 'kirim': $adjust($pid, $wid, -$q); break;
                case 'chiqim':
                case 'hisobdan_chiqarish': $adjust($pid, $wid, $q); break;
                case 'transfer':
                    $adjust($pid, $wid, $q);
                    if ($tx['target_warehouse_id']) $adjust($pid, (int)$tx['target_warehouse_id'], -$q);
                    break;
            }
        }
        $pdo->prepare('DELETE FROM transactions WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    json_out(['ok' => true]);
}

json_error('Noma’lum amal.', 404);
