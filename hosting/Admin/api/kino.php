<?php
/**
 * kino.php — "Kino" Telegram boti (Test/kino.php) uchun admin API.
 * Bot ma'lumotlarni fayllarda saqlaydi — panel aynan o'sha fayllar bilan ishlaydi:
 *   kino/<id>/{nomi,narx,rasm,buyers}.txt, kino/<id>/parts/<n>/{nomi,film,malumot,downcount}.txt
 *   users/<id>.txt, block, channel.txt, channel2.txt, channel3.txt, kino_ch.txt,
 *   tizim/admins.txt, holat.txt, tolov/karta.txt, tolov/pending/<uid>_<kid>.txt, tolov/log.txt
 *
 * GET  ?action=overview
 * GET  ?action=films&q=
 * GET  ?action=film&id=
 * POST ?action=film_update   { id, nomi, narx, rasm }
 * POST ?action=film_delete   { id }
 * POST ?action=part_save     { id, part, nomi, malumot, film }
 * POST ?action=part_delete   { id, part }
 * POST ?action=buyer_add     { id, user_id } | buyer_remove { id, user_id }
 * GET  ?action=users&q=&page=
 * POST ?action=block { user_id } | unblock { user_id }
 * GET  ?action=channels ; POST ?action=channels_save { public:[], secret:[{link,id}], links:[], kino_ch }
 * GET  ?action=admins   ; POST ?action=admins_save { admins:[] }
 * GET  ?action=settings ; POST ?action=settings { status, card }
 * GET  ?action=payments ; POST ?action=payment_ok|payment_no { user_id, kino_id }
 * POST ?action=broadcast { text, html, offset }
 * POST ?action=send      { user_id, text }
 * GET  ?action=photo&file_id=&t=
 * GET  ?action=logs ; POST ?action=logs_clear
 */
require __DIR__ . '/lib/http.php';

$act = action();
require_admin($act === 'photo');

$cfg = admin_config();
$K = rtrim($cfg['kino_dir'], '/');
$botFile = $K . '/' . ($cfg['kino_file'] ?? 'kino.php');
if (!is_dir($K) || !is_file($botFile)) json_error('Kino bot papkasi topilmadi: ' . $K, 500);

$src = (string)file_get_contents($botFile);
$TOKEN = preg_match('/define\(\s*[\'"]API_KEY[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/', $src, $m) ? $m[1] : '';
$MAIN_ADMIN = preg_match('/\$Axmedovs\s*=\s*[\'"](\d+)[\'"]/', $src, $m) ? $m[1] : '';
unset($src);

// ---------- yordamchilar ----------
function kf(string $rel): string { global $K; return $K . '/' . $rel; }
function kread(string $rel): string { $f = kf($rel); return is_file($f) ? (string)file_get_contents($f) : ''; }
function kwrite(string $rel, string $data): void
{
    $f = kf($rel);
    if (!is_dir(dirname($f))) mkdir(dirname($f), 0777, true);
    if (file_put_contents($f, $data, LOCK_EX) === false) json_error('Faylga yozib bo‘lmadi: ' . $rel, 500);
}
function klines(string $rel): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', kread($rel))), fn($x) => $x !== ''));
}
function kid_ok($id): string
{
    $id = trim((string)$id);
    if (!ctype_digit($id)) json_error('ID noto‘g‘ri.');
    return $id;
}
function kfilm_dir(string $id): string
{
    $id = kid_ok($id);
    if (!is_dir(kf("kino/$id"))) json_error('Kino topilmadi.', 404);
    return "kino/$id";
}
function kparts(string $id): array
{
    $r = [];
    foreach (glob(kf("kino/$id/parts/*"), GLOB_ONLYDIR) ?: [] as $d) {
        if (ctype_digit(basename($d))) $r[] = basename($d);
    }
    sort($r, SORT_NUMERIC);
    return $r;
}
function krmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = "$dir/$f";
        is_dir($p) && !is_link($p) ? krmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}
function ktg(string $method, array $params = []): ?array
{
    global $TOKEN;
    if (!$TOKEN) return null;
    return tg_call($TOKEN, $method, $params);
}
function kblocked(): array { return array_flip(klines('block')); }
function kis_buyer(string $kid, string $uid): bool { return in_array($uid, klines("kino/$kid/buyers.txt"), true); }
function kfilm_summary(string $id): array
{
    $parts = kparts($id);
    $down = 0;
    foreach ($parts as $p) $down += (int)trim(kread("kino/$id/parts/$p/downcount.txt"));
    return [
        'id' => $id,
        'nomi' => trim(kread("kino/$id/nomi.txt")),
        'narx' => (int)trim(kread("kino/$id/narx.txt")),
        'rasm' => trim(kread("kino/$id/rasm.txt")),
        'parts' => count($parts),
        'buyers' => count(klines("kino/$id/buyers.txt")),
        'downloads' => $down,
        'created' => @filemtime(kf("kino/$id")) ? date('Y-m-d H:i', filemtime(kf("kino/$id"))) : null,
    ];
}
function kall_films(): array
{
    $ids = [];
    foreach (glob(kf('kino/*'), GLOB_ONLYDIR) ?: [] as $d) if (ctype_digit(basename($d))) $ids[] = basename($d);
    sort($ids, SORT_NUMERIC);
    return array_reverse($ids);
}
function kuser_ids(): array
{
    $ids = [];
    foreach (glob(kf('users/*.txt')) ?: [] as $f) {
        $id = basename($f, '.txt');
        if (ctype_digit($id)) $ids[$id] = trim((string)file_get_contents($f));
    }
    return $ids;
}
/** Botdagi kinoYubor() ning "tekin/sotib olingan" qismi — kinoni foydalanuvchiga yuboradi */
function ksend_film(string $to, string $kid): bool
{
    $parts = kparts($kid);
    if (!$parts) return false;
    $me = ktg('getMe');
    $bot = $me['result']['username'] ?? '';
    $nomi = kread("kino/$kid/nomi.txt");
    if (count($parts) === 1) {
        $p = $parts[0];
        $dir = "kino/$kid/parts/$p";
        $dc = (int)trim(kread("$dir/downcount.txt")) + 1;
        kwrite("$dir/downcount.txt", (string)$dc);
        $r = ktg('sendVideo', [
            'chat_id' => $to,
            'video' => trim(kread("$dir/film.txt")),
            'caption' => "<b>🍿 kino nomi: " . kread("$dir/nomi.txt") . "</b>\n\nkino haqida: <blockquote>" . kread("$dir/malumot.txt") . "</blockquote>\n\nId: <code>$kid</code>\n#️⃣ Qism: <code>$p</code>\n🗂 Yuklashlar soni: $dc\n\n🤖 Bizning bot: @$bot",
            'parse_mode' => 'html',
            'reply_markup' => json_encode(['inline_keyboard' => [[['text' => '📋 Ulashish', 'url' => "https://t.me/share/url?url=https://t.me/$bot?start=$kid"]]]]),
        ]);
        return ($r['ok'] ?? false) === true;
    }
    $rows = []; $row = [];
    foreach ($parts as $i => $pn) {
        $row[] = ['text' => $pn, 'callback_data' => "get_part|$kid|$pn"];
        if (($i + 1) % 5 === 0) { $rows[] = $row; $row = []; }
    }
    if ($row) $rows[] = $row;
    $malumot = kread("kino/$kid/parts/{$parts[0]}/malumot.txt") ?: "Ma'lumot topilmadi.";
    $cap = "<b>🍿 kino nomi: $nomi</b>\n\nkino haqida: <blockquote>$malumot</blockquote>\n\nId: <code>$kid</code>\n<b>Qismlari:</b>";
    $rasm = trim(kread("kino/$kid/rasm.txt"));
    $kb = json_encode(['inline_keyboard' => $rows]);
    $r = $rasm !== ''
        ? ktg('sendPhoto', ['chat_id' => $to, 'photo' => $rasm, 'caption' => $cap, 'parse_mode' => 'html', 'reply_markup' => $kb])
        : ktg('sendMessage', ['chat_id' => $to, 'text' => $cap, 'parse_mode' => 'html', 'reply_markup' => $kb]);
    return ($r['ok'] ?? false) === true;
}

// ---------- amallar ----------
switch ($act) {

case 'overview': {
    $films = kall_films();
    $paid = 0; $buyers = 0;
    foreach ($films as $f) {
        if ((int)trim(kread("kino/$f/narx.txt")) > 0) $paid++;
        $buyers += count(klines("kino/$f/buyers.txt"));
    }
    $users = kuser_ids();
    $today = date('d.m.Y');
    json_out([
        'films' => count($films),
        'paid_films' => $paid,
        'purchases' => $buyers,
        'users' => count($users),
        'users_today' => count(array_filter($users, fn($d) => $d === $today)),
        'blocked' => count(kblocked()),
        'pending_payments' => count(glob(kf('tolov/pending/*.txt')) ?: []),
        'status' => trim(kread('holat.txt')) ?: 'Yoqilgan',
        'channels' => count(klines('channel.txt')) + intdiv(count(klines('channel2.txt')), 2) + count(klines('channel3.txt')),
    ]);
}

case 'films': {
    $q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
    $out = [];
    foreach (kall_films() as $id) {
        $s = kfilm_summary($id);
        if ($q !== '' && mb_strpos(mb_strtolower($s['nomi']), $q) === false && $s['id'] !== $q) continue;
        $out[] = $s;
    }
    json_out($out);
}

case 'film': {
    $dir = kfilm_dir($_GET['id'] ?? '');
    $id = basename($dir);
    $parts = [];
    foreach (kparts($id) as $p) {
        $parts[] = [
            'part' => $p,
            'nomi' => kread("$dir/parts/$p/nomi.txt"),
            'malumot' => kread("$dir/parts/$p/malumot.txt"),
            'film' => trim(kread("$dir/parts/$p/film.txt")),
            'downcount' => (int)trim(kread("$dir/parts/$p/downcount.txt")),
        ];
    }
    json_out(kfilm_summary($id) + ['parts_list' => $parts, 'buyers_list' => klines("$dir/buyers.txt")]);
}

case 'film_update': {
    need_post();
    $dir = kfilm_dir(in_str('id'));
    $b = body();
    if (isset($b['nomi'])) { if (in_str('nomi') === '') json_error('Nom bo‘sh bo‘lmasin.'); kwrite("$dir/nomi.txt", in_str('nomi')); }
    if (isset($b['narx'])) kwrite("$dir/narx.txt", (string)max(0, in_int('narx')));
    if (isset($b['rasm'])) kwrite("$dir/rasm.txt", in_str('rasm'));
    json_out(['ok' => true]);
}

case 'film_delete': {
    need_post();
    $dir = kfilm_dir(in_str('id'));
    krmdir(kf($dir));
    json_out(['ok' => true]);
}

case 'part_save': {
    need_post();
    $dir = kfilm_dir(in_str('id'));
    $part = in_str('part');
    if ($part === '') { $ps = kparts(basename($dir)); $part = (string)(($ps ? max(array_map('intval', $ps)) : 0) + 1); }
    $part = kid_ok($part);
    $pd = "$dir/parts/$part";
    $b = body();
    if (!is_dir(kf($pd)) && in_str('film') === '') json_error('Yangi qism uchun video file_id kerak.');
    foreach (['nomi', 'malumot', 'film'] as $k) if (isset($b[$k])) kwrite("$pd/$k.txt", in_str($k));
    if (!is_file(kf("$pd/downcount.txt"))) kwrite("$pd/downcount.txt", '0');
    json_out(['ok' => true, 'part' => $part]);
}

case 'part_delete': {
    need_post();
    $dir = kfilm_dir(in_str('id'));
    $part = kid_ok(in_str('part'));
    krmdir(kf("$dir/parts/$part"));
    json_out(['ok' => true]);
}

case 'buyer_add':
case 'buyer_remove': {
    need_post();
    $dir = kfilm_dir(in_str('id'));
    $uid = kid_ok(in_str('user_id'));
    $list = klines("$dir/buyers.txt");
    if ($act === 'buyer_add') { if (!in_array($uid, $list, true)) $list[] = $uid; }
    else $list = array_values(array_filter($list, fn($x) => $x !== $uid));
    kwrite("$dir/buyers.txt", $list ? implode("\n", $list) . "\n" : '');
    json_out(['ok' => true]);
}

case 'users': {
    $q = trim((string)($_GET['q'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 100;
    $users = kuser_ids();
    $blocked = kblocked();
    $buys = [];
    foreach (kall_films() as $f) foreach (klines("kino/$f/buyers.txt") as $b) $buys[$b] = ($buys[$b] ?? 0) + 1;
    // Bloklangan, lekin users/ da yo'q IDlar ham ko'rinsin
    foreach ($blocked as $bid => $_) if (!isset($users[$bid]) && ctype_digit((string)$bid)) $users[(string)$bid] = '';
    $admins = array_flip(klines('tizim/admins.txt'));
    $rows = [];
    foreach ($users as $id => $date) {
        $id = (string)$id;
        if ($q !== '' && strpos($id, $q) === false) continue;
        $ts = $date ? DateTime::createFromFormat('d.m.Y', $date) : false;
        $rows[] = ['id' => $id, 'joined' => $date, 'ts' => $ts ? $ts->getTimestamp() : 0, 'blocked' => isset($blocked[$id]), 'purchases' => $buys[$id] ?? 0, 'admin' => isset($admins[$id]) || $id === $MAIN_ADMIN];
    }
    usort($rows, fn($a, $b) => $b['ts'] <=> $a['ts']);
    json_out(['total' => count($rows), 'page' => $page, 'per_page' => $per, 'rows' => array_slice($rows, ($page - 1) * $per, $per)]);
}

case 'block':
case 'unblock': {
    need_post();
    $uid = kid_ok(in_str('user_id'));
    if ($act === 'block' && $uid === $MAIN_ADMIN) json_error('Asosiy adminni bloklab bo‘lmaydi.');
    $list = klines('block');
    if ($act === 'block') { if (!in_array($uid, $list, true)) $list[] = $uid; }
    else $list = array_values(array_filter($list, fn($x) => $x !== $uid));
    kwrite('block', $list ? "\n" . implode("\n", $list) : '');
    json_out(['ok' => true]);
}

case 'channels': {
    $c2 = klines('channel2.txt');
    $secret = [];
    for ($i = 0; $i + 1 < count($c2); $i += 2) $secret[] = ['link' => $c2[$i], 'id' => $c2[$i + 1]];
    json_out([
        'public' => klines('channel.txt'),
        'secret' => $secret,
        'links' => klines('channel3.txt'),
        'kino_ch' => trim(kread('kino_ch.txt')),
    ]);
}

case 'channels_save': {
    need_post();
    $b = body();
    $pub = [];
    foreach ((array)($b['public'] ?? []) as $c) {
        $c = trim((string)$c);
        if ($c === '') continue;
        if ($c[0] !== '@') $c = '@' . preg_replace('~^https?://t\.me/~i', '', $c);
        if (!preg_match('/^@[A-Za-z0-9_]{4,}$/', $c)) json_error("Kanal username noto‘g‘ri: $c");
        $pub[] = $c;
    }
    $sec = [];
    foreach ((array)($b['secret'] ?? []) as $s) {
        $link = trim((string)($s['link'] ?? '')); $id = trim((string)($s['id'] ?? ''));
        if ($link === '' && $id === '') continue;
        if (!preg_match('~^https?://~', $link) || !preg_match('/^-?\d+$/', $id)) json_error('Maxfiy kanal uchun havola (https://...) va kanal ID (-100...) kerak.');
        $sec[] = $link; $sec[] = $id;
    }
    $links = [];
    foreach ((array)($b['links'] ?? []) as $l) {
        $l = trim((string)$l);
        if ($l === '') continue;
        if (!preg_match('~^https?://~', $l)) json_error("Havola noto‘g‘ri: $l");
        $links[] = $l;
    }
    $pub ? kwrite('channel.txt', implode("\n", $pub)) : @unlink(kf('channel.txt'));
    $sec ? kwrite('channel2.txt', implode("\n", $sec) . "\n") : @unlink(kf('channel2.txt'));
    $links ? kwrite('channel3.txt', implode("\n", $links) . "\n") : @unlink(kf('channel3.txt'));
    if (isset($b['kino_ch'])) kwrite('kino_ch.txt', trim((string)$b['kino_ch']));
    json_out(['ok' => true]);
}

case 'admins': json_out(['main' => $MAIN_ADMIN, 'admins' => klines('tizim/admins.txt')]);

case 'admins_save': {
    need_post();
    $list = [];
    foreach ((array)(body()['admins'] ?? []) as $a) {
        $a = trim((string)$a);
        if ($a === '' || $a === $MAIN_ADMIN) continue;
        if (!ctype_digit($a)) json_error("Admin ID faqat raqam bo‘lsin: $a");
        $list[$a] = true;
    }
    kwrite('tizim/admins.txt', implode("\n", array_keys($list)));
    json_out(['ok' => true]);
}

case 'settings': {
    if (method() === 'POST') {
        $b = body();
        if (isset($b['status'])) kwrite('holat.txt', $b['status'] === 'off' ? "O'chirilgan" : 'Yoqilgan');
        if (isset($b['card'])) {
            $card = trim((string)$b['card']);
            $owner = trim((string)($b['owner'] ?? ''));
            kwrite('tolov/karta.txt', $owner !== '' ? $card . "\n" . $owner : $card);
        }
        json_out(['ok' => true]);
    }
    $k = preg_split('/\r?\n/', trim(kread('tolov/karta.txt')), 2);
    $me = ktg('getMe');
    $wh = ktg('getWebhookInfo');
    json_out([
        'status' => trim(kread('holat.txt')) === "O'chirilgan" ? 'off' : 'on',
        'card' => trim($k[0] ?? ''),
        'owner' => trim($k[1] ?? ''),
        'bot_username' => $me['result']['username'] ?? null,
        'webhook_url' => $wh['result']['url'] ?? null,
        'webhook_error' => $wh['result']['last_error_message'] ?? null,
        'main_admin' => $MAIN_ADMIN,
    ]);
}

case 'payments': {
    $out = [];
    foreach (glob(kf('tolov/pending/*.txt')) ?: [] as $f) {
        if (!preg_match('/^(\d+)_(\d+)\.txt$/', basename($f), $m)) continue;
        $out[] = [
            'user_id' => $m[1],
            'kino_id' => $m[2],
            'kino' => trim(kread("kino/{$m[2]}/nomi.txt")),
            'narx' => (int)trim((string)file_get_contents($f)),
            'time' => date('Y-m-d H:i', filemtime($f)),
            'owned' => kis_buyer($m[2], $m[1]),
        ];
    }
    usort($out, fn($a, $b) => strcmp($b['time'], $a['time']));
    json_out(['pending' => $out, 'log' => tail_file(kf('tolov/log.txt'), 100)]);
}

case 'payment_ok':
case 'payment_no': {
    need_post();
    $uid = kid_ok(in_str('user_id'));
    $kid = kid_ok(in_str('kino_id'));
    $pf = kf("tolov/pending/{$uid}_{$kid}.txt");
    if (!is_file($pf)) json_error('Bu chek allaqachon ko‘rib chiqilgan.');
    @unlink($pf);
    $nomi = trim(kread("kino/$kid/nomi.txt"));
    $sent = false;
    if ($act === 'payment_ok') {
        if (!kis_buyer($kid, $uid)) file_put_contents(kf("kino/$kid/buyers.txt"), $uid . "\n", FILE_APPEND | LOCK_EX);
        file_put_contents(kf('tolov/log.txt'), '[' . date('Y-m-d H:i:s') . "] OK user=$uid kino=$kid admin=panel\n", FILE_APPEND);
        $r = ktg('sendMessage', ['chat_id' => $uid, 'text' => "<b>✅ To'lovingiz tasdiqlandi!</b>\n\n🎬 <b>$nomi</b> kinosi sizga ochildi. Marhamat, tomosha qiling 🍿", 'parse_mode' => 'html']);
        $sent = ($r['ok'] ?? false) === true;
        if ($sent) ksend_film($uid, $kid);
    } else {
        file_put_contents(kf('tolov/log.txt'), '[' . date('Y-m-d H:i:s') . "] NO user=$uid kino=$kid admin=panel\n", FILE_APPEND);
        $r = ktg('sendMessage', [
            'chat_id' => $uid,
            'text' => "<b>❌ To'lovingiz tasdiqlanmadi.</b>\n\n🎬 Kino: <b>$nomi</b>\n\n<i>Chek noto'g'ri bo'lishi mumkin. Qayta urinib ko'ring yoki admin bilan bog'laning.</i>",
            'parse_mode' => 'html',
            'reply_markup' => json_encode(['inline_keyboard' => [[['text' => "💳 Qayta to'lash", 'callback_data' => "buy|$kid"]]]]),
        ]);
        $sent = ($r['ok'] ?? false) === true;
    }
    json_out(['ok' => true, 'sent' => $sent]);
}

case 'broadcast': {
    need_post();
    set_time_limit(120);
    $text = (string)(body()['text'] ?? '');
    if (trim($text) === '') json_error('Matn bo‘sh.');
    $html = !empty(body()['html']);
    $offset = max(0, in_int('offset'));
    $batch = 25;
    $blocked = kblocked();
    $ids = array_values(array_filter(array_keys(kuser_ids()), fn($id) => !isset($blocked[(string)$id])));
    $slice = array_slice($ids, $offset, $batch);
    $sent = 0; $failed = 0;
    foreach ($slice as $id) {
        $p = ['chat_id' => (string)$id, 'text' => $text, 'disable_web_page_preview' => true];
        if ($html) $p['parse_mode'] = 'html';
        $r = ktg('sendMessage', $p);
        if (($r['ok'] ?? false) === true) $sent++; else $failed++;
        usleep(60000);
    }
    $next = $offset + count($slice);
    json_out(['sent' => $sent, 'failed' => $failed, 'next' => $next, 'total' => count($ids), 'done' => $next >= count($ids)]);
}

case 'send': {
    need_post();
    $uid = kid_ok(in_str('user_id'));
    $text = in_str('text');
    if ($text === '') json_error('Matn bo‘sh.');
    $r = ktg('sendMessage', ['chat_id' => $uid, 'text' => $text]);
    if (($r['ok'] ?? false) !== true) json_error('Yuborilmadi: ' . ($r['description'] ?? 'Telegram javob bermadi'), 502);
    json_out(['ok' => true]);
}

case 'photo': {
    $fid = (string)($_GET['file_id'] ?? '');
    if (!$TOKEN || $fid === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $fid)) json_error('file_id noto‘g‘ri.');
    tg_stream_file($TOKEN, $fid);
}

case 'logs': json_out(['text' => tail_file(kf('log.txt'), 300)]);

case 'logs_clear': need_post(); kwrite('log.txt', ''); json_out(['ok' => true]);

default:
    json_error('Noma’lum amal.', 404);
}
