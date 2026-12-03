<?php
/**
 * auth.php — admin panelga kirish.
 * Login PW Ombor foydalanuvchilari orqali (faqat Administrator roli).
 * Berilgan token PW Ombor API'si uchun ham amal qiladi (bitta kirish — hamma joy).
 *
 * POST ?action=login            { username, password }
 * GET  ?action=me
 * POST ?action=logout
 * POST ?action=change_password  { old_password, new_password }
 */
require __DIR__ . '/lib/http.php';

$act = action();

if ($act === 'login') {
    need_post();
    $username = in_str('username');
    $password = (string)(body()['password'] ?? '');
    if ($username === '' || $password === '') json_error('Login va parolni kiriting.');

    $pdo = pw_db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $u = $stmt->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        usleep(400000); // parol terib ko'rishni sekinlashtirish
        json_error('Login yoki parol noto‘g‘ri.', 401);
    }
    if (!(int)$u['is_active']) json_error('Foydalanuvchi bloklangan.', 403);
    if ($u['role'] !== 'admin') json_error('Admin panelga faqat Administrator kira oladi.', 403);

    $token = bin2hex(random_bytes(32));
    $days = (int)(admin_config()['token_days'] ?? 30);
    $pdo->prepare('INSERT INTO auth_tokens (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))')
        ->execute([$u['id'], $token, $days]);
    // Eskirgan tokenlarni tozalab qo'yamiz
    $pdo->exec('DELETE FROM auth_tokens WHERE expires_at < NOW()');

    json_out([
        'token' => $token,
        'user' => ['id' => (int)$u['id'], 'username' => $u['username'], 'phone' => $u['phone'], 'role' => $u['role']],
    ]);
}

if ($act === 'me') {
    $u = require_admin();
    json_out(['id' => (int)$u['id'], 'username' => $u['username'], 'phone' => $u['phone'], 'role' => $u['role']]);
}

if ($act === 'logout') {
    $t = bearer_token();
    if ($t) pw_db()->prepare('DELETE FROM auth_tokens WHERE token = ?')->execute([$t]);
    json_out(['ok' => true]);
}

if ($act === 'change_password') {
    need_post();
    $u = require_admin();
    $old = (string)(body()['old_password'] ?? '');
    $new = (string)(body()['new_password'] ?? '');
    if (mb_strlen($new) < 6) json_error('Yangi parol kamida 6 belgidan iborat bo‘lsin.');
    $pdo = pw_db();
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$u['id']]);
    $hash = $stmt->fetchColumn();
    if (!$hash || !password_verify($old, $hash)) json_error('Joriy parol noto‘g‘ri.');
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_BCRYPT), $u['id']]);
    // Boshqa qurilmalardagi sessiyalarni yopamiz (joriysidan tashqari)
    $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ? AND token != ?')->execute([$u['id'], bearer_token()]);
    json_out(['ok' => true]);
}

json_error('Noma’lum amal.', 404);
