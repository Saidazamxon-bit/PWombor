<?php
/**
 * qarz.php — "Qarzlar boshqaruvi" Telegram boti uchun admin API.
 * Botning O'Z klasslaridan (OrderRepo, UserRepo, AdminPanel ...) foydalanadi —
 * shuning uchun panel va bot bir xil mantiq bilan ishlaydi.
 *
 * GET  ?action=overview
 * GET  ?action=clients&q=&filter=debt|all
 * GET  ?action=client&id=
 * POST ?action=client_update   { id, alias, phone }
 * POST ?action=order_add       { user_id, amount }
 * POST ?action=order_edit      { id, amount }
 * POST ?action=order_close     { id }          (to'landi — statistikaga kiradi)
 * POST ?action=order_void      { id }          (statistikasiz o'chirish)
 * POST ?action=order_reopen    { id }
 * POST ?action=close_all       { user_id }
 * POST ?action=void_all        { user_id }
 * POST ?action=reduce          { user_id, amount, notify }
 * POST ?action=undo_adjustment { id }
 * POST ?action=notify          { user_id }
 * POST ?action=notify_all      { except_hours? }
 * POST ?action=send_message    { user_id, text }
 * GET  ?action=stats&from=YYYY-MM-DD&to=YYYY-MM-DD
 * GET  ?action=stickers | templates
 * POST ?action=sticker_update { id, amount, title } | sticker_delete { id }
 * POST ?action=template_save  { id?, type, phrase, amount } | template_delete { id }
 * GET  ?action=payments&status=pending
 * POST ?action=payment_confirm { id } | payment_cancel { id }
 * GET  ?action=photo&file_id=&t=TOKEN
 * GET  ?action=settings ; POST ?action=settings { card_number, card_owner }
 * GET  ?action=logs ; POST ?action=logs_clear
 */
require __DIR__ . '/lib/http.php';

$act = action();
require_admin($act === 'photo');

$cfg = admin_config();
$qarzDir = rtrim($cfg['qarz_dir'], '/');
if (!is_file($qarzDir . '/config.php')) json_error('Qarz bot papkasi topilmadi: ' . $qarzDir, 500);

// Avval ulanishni tekshiramiz (bot klassi xato bo'lsa die() qiladi — JSON buziladi)
qarz_db();
require_once $qarzDir . '/config.php';

$db = Database::get();

function q_user(int $id): array
{
    $u = UserRepo::findById($id);
    if (!$u) json_error('Mijoz topilmadi.', 404);
    return $u;
}

function q_bc(array $user): ?string
{
    return SettingsRepo::get('current_business_connection_id')
        ?? UserRepo::latestBusinessConnectionId()
        ?? ($user['business_connection_id'] ?? null);
}

function q_ok($r): bool
{
    return is_array($r) && ($r['ok'] ?? false) === true;
}

function q_has_column(PDO $db, string $table, string $col): bool
{
    static $cache = [];
    $k = "$table.$col";
    if (!isset($cache[$k])) {
        $cache[$k] = (bool)$db->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $db->quote($col))->fetch();
    }
    return $cache[$k];
}

function q_client_row(array $u): array
{
    return [
        'id' => (string)$u['id'],
        'name' => UserRepo::displayName($u),
        'username' => $u['username'] ?? null,
        'first_name' => $u['first_name'] ?? null,
        'last_name' => $u['last_name'] ?? null,
        'alias' => $u['alias'] ?? null,
        'phone' => $u['phone_number'] ?? null,
        'total_debt' => (float)($u['total_debt'] ?? 0),
        'open_count' => (int)($u['open_count'] ?? 0),
        'last_order' => $u['last_order'] ?? null,
        'created_at' => $u['created_at'] ?? null,
    ];
}

switch ($act) {

case 'overview': {
    $r = [];
    $r['clients'] = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $row = $db->query("SELECT COUNT(DISTINCT user_id) d, COALESCE(SUM(amount),0) s, COUNT(*) c FROM orders WHERE status='open'")->fetch();
    $r['debtors'] = (int)$row['d'];
    $r['total_debt'] = (float)$row['s'];
    $r['open_orders'] = (int)$row['c'];
    $t = $db->query("SELECT COUNT(*) c, COALESCE(SUM(amount + " . (q_has_column($db, 'orders', 'paid_amount') ? 'paid_amount' : '0') . "),0) s FROM orders WHERE status != 'voided' AND created_at >= CURDATE()")->fetch();
    $r['today_given'] = ['count' => (int)$t['c'], 'sum' => (float)$t['s']];
    $t = $db->query("SELECT COUNT(*) c, COALESCE(SUM(amount),0) s FROM orders WHERE status = 'closed' AND closed_at >= CURDATE()")->fetch();
    $r['today_paid'] = ['count' => (int)$t['c'], 'sum' => (float)$t['s']];
    $r['pending_payments'] = (int)$db->query("SELECT COUNT(*) FROM pending_payments WHERE status='pending'")->fetchColumn();
    $r['card_number'] = SettingsRepo::get('card_number');
    $r['business_connected'] = (bool)(SettingsRepo::get('current_business_connection_id') ?? UserRepo::latestBusinessConnectionId());
    json_out($r);
}

case 'clients': {
    $q = trim((string)($_GET['q'] ?? ''));
    $filter = $_GET['filter'] ?? 'debt';
    $sql = "SELECT u.*,
                   COALESCE(SUM(CASE WHEN o.status='open' THEN o.amount ELSE 0 END),0) AS total_debt,
                   COALESCE(SUM(CASE WHEN o.status='open' THEN 1 ELSE 0 END),0) AS open_count,
                   MAX(o.created_at) AS last_order
            FROM users u LEFT JOIN orders o ON o.user_id = u.id";
    $params = [];
    if ($q !== '') {
        $like = '%' . ltrim($q, '@') . '%';
        $sql .= ' WHERE (CAST(u.id AS CHAR) LIKE ? OR u.username LIKE ? OR u.alias LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR CONCAT_WS(" ", u.first_name, u.last_name) LIKE ?'
              . (q_has_column($db, 'users', 'phone_number') ? ' OR u.phone_number LIKE ?' : '') . ')';
        $params = [$like, $like, $like, $like, $like, $like];
        if (q_has_column($db, 'users', 'phone_number')) $params[] = $like;
    }
    $sql .= ' GROUP BY u.id';
    if ($filter === 'debt') $sql .= ' HAVING total_debt > 0';
    $sql .= ' ORDER BY total_debt DESC, last_order DESC LIMIT 1000';
    $s = $db->prepare($sql);
    $s->execute($params);
    json_out(array_map('q_client_row', $s->fetchAll()));
}

case 'client': {
    $id = (int)($_GET['id'] ?? 0);
    $u = q_user($id);
    $u['total_debt'] = UserRepo::totalDebt($id);
    $s = $db->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 500');
    $s->execute([$id]);
    $orders = $s->fetchAll();
    $u['open_count'] = count(array_filter($orders, fn($o) => $o['status'] === 'open'));
    $adj = [];
    try {
        $s = $db->prepare('SELECT id, amount, undone, created_at FROM debt_adjustments WHERE user_id = ? ORDER BY id DESC LIMIT 50');
        $s->execute([$id]);
        $adj = $s->fetchAll();
    } catch (Throwable $e) { /* jadval yo'q bo'lishi mumkin */ }
    $last = OrderRepo::lastActiveAdjustment($id);
    $paidTotal = 0; $given = 0;
    foreach ($orders as $o) {
        if ($o['status'] === 'voided') continue;
        $given += (float)$o['amount'] + (float)($o['paid_amount'] ?? 0);
        if ($o['status'] === 'closed') $paidTotal += (float)$o['amount'] + (float)($o['paid_amount'] ?? 0);
        else $paidTotal += (float)($o['paid_amount'] ?? 0);
    }
    json_out([
        'client' => q_client_row($u) + ['business_connection_id' => !empty($u['business_connection_id'])],
        'orders' => array_map(fn($o) => [
            'id' => (int)$o['id'],
            'amount' => (float)$o['amount'],
            'paid_amount' => (float)($o['paid_amount'] ?? 0),
            'status' => $o['status'],
            'sticker_id' => $o['sticker_id'],
            'chek_message_id' => $o['chek_message_id'],
            'created_at' => $o['created_at'],
            'closed_at' => $o['closed_at'],
        ], $orders),
        'adjustments' => $adj,
        'undo_id' => $last ? (int)$last['id'] : null,
        'summary' => ['given' => $given, 'paid' => $paidTotal, 'debt' => (float)$u['total_debt']],
    ]);
}

case 'client_update': {
    need_post();
    $id = in_int('id');
    q_user($id);
    $b = body();
    if (array_key_exists('alias', $b)) {
        $alias = trim((string)$b['alias']);
        $db->prepare('UPDATE users SET alias = ? WHERE id = ?')->execute([$alias === '' ? null : $alias, $id]);
    }
    if (array_key_exists('phone', $b) && q_has_column($db, 'users', 'phone_number')) {
        $phone = trim((string)$b['phone']);
        $db->prepare('UPDATE users SET phone_number = ? WHERE id = ?')->execute([$phone === '' ? null : $phone, $id]);
    }
    json_out(['ok' => true]);
}

case 'order_add': {
    need_post();
    $uid = in_int('user_id');
    $u = q_user($uid);
    $amount = in_num('amount');
    if ($amount <= 0) json_error('Summa 0 dan katta bo‘lsin.');
    $oid = OrderRepo::create($uid, 0, $amount, null, $u['business_connection_id'] ?? null);
    json_out(['ok' => true, 'id' => $oid]);
}

case 'order_edit': {
    need_post();
    $id = in_int('id');
    $amount = in_num('amount');
    if ($amount <= 0) json_error('Summa 0 dan katta bo‘lsin.');
    if (!OrderRepo::findById($id)) json_error('Yozuv topilmadi.', 404);
    $db->prepare('UPDATE orders SET amount = ? WHERE id = ?')->execute([$amount, $id]);
    json_out(['ok' => true]);
}

case 'order_close':  need_post(); OrderRepo::closeOrder(in_int('id')); json_out(['ok' => true]);
case 'order_void':   need_post(); OrderRepo::voidOrder(in_int('id')); json_out(['ok' => true]);
case 'order_reopen': need_post();
    $db->prepare("UPDATE orders SET status = 'open', closed_at = NULL WHERE id = ?")->execute([in_int('id')]);
    json_out(['ok' => true]);
case 'close_all':    need_post(); json_out(['ok' => true, 'count' => OrderRepo::closeAllForUser(in_int('user_id'))]);
case 'void_all':     need_post(); json_out(['ok' => true, 'count' => OrderRepo::voidAllForUser(in_int('user_id'))]);

case 'reduce': {
    need_post();
    $uid = in_int('user_id');
    $u = q_user($uid);
    $amount = in_num('amount');
    if ($amount <= 0) json_error('Summa 0 dan katta bo‘lsin.');
    $before = UserRepo::totalDebt($uid);
    if ($before <= 0) json_error('Bu mijozning ochiq qarzi yo‘q.');
    $adjId = OrderRepo::reduceDebtLogged($uid, $amount, null);
    $after = UserRepo::totalDebt($uid);
    $sent = null;
    if (!empty(body()['notify'])) {
        $bc = q_bc($u);
        if ($bc) {
            $paid = min($amount, $before);
            $text = "✅ Siz bergansiz: <b>" . number_format($paid, 0, '.', ' ') . " so'm</b>\n";
            $text .= $after > 0
                ? "💰 Qolgan qarzingiz: <b>" . number_format($after, 0, '.', ' ') . " so'm</b>"
                : "🎉 Qarzingiz qolmadi. Rahmat!";
            $sent = q_ok(Telegram::sendMessage($uid, $text, $bc));
        } else {
            $sent = false;
        }
    }
    json_out(['ok' => true, 'adjustment_id' => $adjId, 'before' => $before, 'after' => $after, 'sent' => $sent]);
}

case 'undo_adjustment': {
    need_post();
    if (!OrderRepo::undoAdjustment(in_int('id'))) json_error('Qaytarib bo‘lmadi (faqat eng oxirgi ayirishni qaytarish mumkin).');
    json_out(['ok' => true]);
}

case 'notify': {
    need_post();
    $uid = in_int('user_id');
    $u = q_user($uid);
    $total = UserRepo::totalDebt($uid);
    if ($total <= 0) json_error('Bu mijozning ochiq qarzi yo‘q.');
    $u['total_debt'] = $total;
    $ok = AdminPanel::sendDebtNotificationToDebtor($u);
    if (!$ok) json_error('Xabar yuborilmadi: Business Connection topilmadi yoki Telegram rad etdi.', 502);
    json_out(['ok' => true]);
}

case 'notify_all': {
    need_post();
    set_time_limit(300);
    $exceptHours = in_int('except_hours');
    $sent = 0; $failed = 0; $skipped = 0; $names = [];
    foreach (UserRepo::allDebtors() as $d) {
        if ($exceptHours > 0 && !empty($d['oldest_open']) && strtotime($d['oldest_open']) > time() - $exceptHours * 3600) {
            $skipped++;
            continue;
        }
        if (AdminPanel::sendDebtNotificationToDebtor($d)) $sent++;
        else { $failed++; $names[] = UserRepo::displayName($d); }
        usleep(300000);
    }
    json_out(['ok' => true, 'sent' => $sent, 'failed' => $failed, 'skipped' => $skipped, 'failed_names' => $names]);
}

case 'send_message': {
    need_post();
    $uid = in_int('user_id');
    $u = q_user($uid);
    $text = in_str('text');
    if ($text === '') json_error('Matn bo‘sh.');
    $bc = q_bc($u);
    if (!$bc) json_error('Business Connection topilmadi.');
    $r = Telegram::sendMessage($uid, htmlspecialchars($text, ENT_NOQUOTES), $bc);
    if (!q_ok($r)) json_error('Telegram xabarni qabul qilmadi: ' . ($r['description'] ?? 'noma’lum xato'), 502);
    json_out(['ok' => true]);
}

case 'stats': {
    $from = $_GET['from'] ?? '';
    $to = $_GET['to'] ?? '';
    $fromSql = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from . ' 00:00:00' : null;
    $toSql = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? date('Y-m-d 00:00:00', strtotime($to . ' +1 day')) : null;

    $breakdown = OrderRepo::periodBreakdownDetailed($fromSql, $toSql);

    $where = ["status != 'voided'"]; $p = [];
    if ($fromSql) { $where[] = 'created_at >= ?'; $p[] = $fromSql; }
    if ($toSql) { $where[] = 'created_at < ?'; $p[] = $toSql; }
    $w = implode(' AND ', $where);
    $paidCol = q_has_column($db, 'orders', 'paid_amount') ? 'paid_amount' : '0';
    $s = $db->prepare("SELECT COUNT(*) c,
            COALESCE(SUM(amount + $paidCol),0) given,
            COALESCE(SUM(CASE WHEN status='closed' THEN amount + $paidCol ELSE $paidCol END),0) paid,
            COALESCE(SUM(CASE WHEN status='open' THEN amount ELSE 0 END),0) open_sum,
            COALESCE(SUM(CASE WHEN status='open' THEN 1 ELSE 0 END),0) open_c,
            COALESCE(SUM(CASE WHEN status='closed' THEN 1 ELSE 0 END),0) closed_c
        FROM orders WHERE $w");
    $s->execute($p);
    $totals = $s->fetch();

    $s = $db->prepare("SELECT DATE(created_at) d, COUNT(*) c, COALESCE(SUM(amount + $paidCol),0) s
        FROM orders WHERE $w GROUP BY DATE(created_at) ORDER BY d DESC LIMIT 62");
    $s->execute($p);
    $daily = array_reverse($s->fetchAll());

    $s = $db->prepare("SELECT o.user_id, COALESCE(SUM(o.amount),0) s FROM orders o WHERE o.status='open' GROUP BY o.user_id ORDER BY s DESC LIMIT 10");
    $s->execute();
    $top = [];
    foreach ($s->fetchAll() as $r) {
        $u = UserRepo::findById((int)$r['user_id']);
        $top[] = ['id' => (string)$r['user_id'], 'name' => $u ? UserRepo::displayName($u) : $r['user_id'], 'debt' => (float)$r['s']];
    }
    json_out(['totals' => $totals, 'breakdown' => $breakdown['breakdown'] ?? $breakdown, 'daily' => $daily, 'top' => $top]);
}

case 'stickers': {
    $rows = $db->query('SELECT * FROM stickers ORDER BY type, amount')->fetchAll();
    json_out($rows);
}

case 'sticker_update': {
    need_post();
    $id = in_int('id');
    $b = body();
    if (isset($b['amount']) && $b['amount'] !== '') StickerRepo::updateAmount($id, in_num('amount'));
    if (array_key_exists('title', $b)) $db->prepare('UPDATE stickers SET title = ? WHERE id = ?')->execute([in_str('title') ?: null, $id]);
    json_out(['ok' => true]);
}

case 'sticker_delete': need_post(); StickerRepo::delete(in_int('id')); json_out(['ok' => true]);

case 'templates': {
    try { $rows = $db->query('SELECT * FROM text_templates ORDER BY type, id')->fetchAll(); }
    catch (Throwable $e) { json_error('text_templates jadvali yo‘q (migration_text_templates.sql import qiling).', 500); }
    json_out($rows);
}

case 'template_save': {
    need_post();
    $type = in_str('type') === 'payment' ? 'payment' : 'debt';
    $phrase = in_str('phrase');
    if ($phrase === '') json_error('Ibora bo‘sh.');
    $norm = TextTemplateRepo::normalize($phrase);
    $amountRaw = body()['amount'] ?? null;
    $amount = ($amountRaw === null || $amountRaw === '' || TextTemplateRepo::hasPlaceholder($norm)) ? null : in_num('amount');
    if ($type === 'debt' && $amount === null && !TextTemplateRepo::hasPlaceholder($norm)) {
        json_error('Qarz matni uchun summa kiriting yoki iborada /summa ishlating.');
    }
    $id = in_int('id');
    if ($id) {
        $db->prepare('UPDATE text_templates SET type = ?, phrase = ?, amount = ? WHERE id = ?')->execute([$type, $norm, $amount, $id]);
    } else {
        $id = TextTemplateRepo::create($type, $norm, $amount);
    }
    json_out(['ok' => true, 'id' => $id]);
}

case 'template_delete': need_post(); TextTemplateRepo::delete(in_int('id')); json_out(['ok' => true]);

case 'payments': {
    $status = $_GET['status'] ?? 'pending';
    $sql = 'SELECT p.*, u.username, u.first_name, u.last_name, u.alias FROM pending_payments p LEFT JOIN users u ON u.id = p.user_id';
    $params = [];
    if (in_array($status, ['pending', 'confirmed', 'cancelled'], true)) { $sql .= ' WHERE p.status = ?'; $params[] = $status; }
    $sql .= ' ORDER BY p.id DESC LIMIT 300';
    $s = $db->prepare($sql);
    $s->execute($params);
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $out[] = [
            'id' => (int)$r['id'],
            'user_id' => (string)$r['user_id'],
            'name' => UserRepo::displayName(array_merge($r, ['id' => $r['user_id']])),
            'photo_file_id' => $r['photo_file_id'],
            'status' => $r['status'],
            'created_at' => $r['created_at'],
            'debt' => UserRepo::totalDebt((int)$r['user_id']),
        ];
    }
    json_out($out);
}

case 'payment_confirm':
case 'payment_cancel': {
    need_post();
    $id = in_int('id');
    $s = $db->prepare('SELECT * FROM pending_payments WHERE id = ?');
    $s->execute([$id]);
    $p = $s->fetch();
    if (!$p) json_error('Chek topilmadi.', 404);
    if ($p['status'] !== 'pending') json_error('Bu chek allaqachon ko‘rib chiqilgan.');
    $closed = 0;
    if ($act === 'payment_confirm') {
        $closed = OrderRepo::closeAllForUser((int)$p['user_id']);
        $db->prepare("UPDATE pending_payments SET status = 'confirmed' WHERE id = ?")->execute([$id]);
        $msg = "✅ To'lovingiz qabul qilindi va tasdiqlandi. Rahmat!";
    } else {
        $db->prepare("UPDATE pending_payments SET status = 'cancelled' WHERE id = ?")->execute([$id]);
        $msg = "❌ Kechirasiz, to'lov cheki tasdiqlanmadi. Iltimos, admin bilan bog'laning.";
    }
    // Bot chatidagi tugmalarni olib tashlaymiz (qayta bosilmasin)
    if (!empty($p['admin_notify_message_id'])) {
        Telegram::editMessageReplyMarkup(ADMIN_ID, (int)$p['admin_notify_message_id'], null);
    }
    $sent = false;
    if (!empty($p['business_connection_id'])) {
        $sent = q_ok(Telegram::sendMessage((int)$p['user_id'], $msg, $p['business_connection_id'], $p['customer_message_id'] ? (int)$p['customer_message_id'] : null));
    }
    json_out(['ok' => true, 'closed' => $closed, 'sent' => $sent]);
}

case 'photo': {
    $fid = (string)($_GET['file_id'] ?? '');
    if ($fid === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $fid)) json_error('file_id noto‘g‘ri.');
    tg_stream_file(BOT_TOKEN, $fid);
}

case 'settings': {
    if (method() === 'POST') {
        $b = body();
        if (isset($b['card_number'])) SettingsRepo::set('card_number', trim((string)$b['card_number']));
        if (isset($b['card_owner'])) SettingsRepo::set('card_owner', trim((string)$b['card_owner']));
        json_out(['ok' => true]);
    }
    $me = Telegram::call('getMe');
    $wh = Telegram::call('getWebhookInfo');
    json_out([
        'card_number' => SettingsRepo::get('card_number', ''),
        'card_owner' => SettingsRepo::get('card_owner', ''),
        'bot_username' => $me['result']['username'] ?? null,
        'admin_id' => (string)ADMIN_ID,
        'webhook_url' => $wh['result']['url'] ?? null,
        'webhook_pending' => $wh['result']['pending_update_count'] ?? null,
        'webhook_error' => $wh['result']['last_error_message'] ?? null,
        'business_connected' => (bool)(SettingsRepo::get('current_business_connection_id') ?? UserRepo::latestBusinessConnectionId()),
    ]);
}

case 'logs': json_out(['text' => tail_file($qarzDir . '/logs/error.log', 300)]);

case 'logs_clear': {
    need_post();
    $f = $qarzDir . '/logs/error.log';
    if (is_file($f)) file_put_contents($f, '');
    json_out(['ok' => true]);
}

default:
    json_error('Noma’lum amal.', 404);
}
