<?php
/**
 * Admin panel sozlamalari.
 * -----------------------------------------------------------------
 * Bu yerda PAROL YO'Q. Baza login/parollari mavjud loyihalarning
 * o'z config fayllaridan avtomatik o'qiladi:
 *   - PW Ombor:  PWombor/api/config.php   (DB_HOST, DB_NAME, DB_USER, DB_PASS)
 *   - Qarz bot:  Qarz/config.php          (BOT_TOKEN, DB_*)
 *   - Kino bot:  Test/kino.php            (API_KEY)
 *
 * Agar papkalar boshqa joyda bo'lsa — faqat yo'llarni o'zgartiring.
 * Shaxsiy o'zgarishlar uchun shu papkada `config.local.php` yaratib,
 * xuddi shu shakldagi massivni qaytarishingiz mumkin (u ustun turadi).
 */
$root = dirname(__DIR__, 2); // .../6a70174330801.xvest4.ru

return [
    // Loyihalar joylashuvi (hosting ildiziga nisbatan)
    'pwombor_config' => $root . '/PWombor/api/config.php',
    'qarz_dir'       => $root . '/Qarz',
    'kino_dir'       => $root . '/Test',
    'kino_file'      => 'kino.php',

    // Herbalife kalkulator jadvallari qaysi bazada turadi:
    //   null  -> PW Ombor bazasida (hl_ prefiksli jadvallar) — qo'shimcha baza yaratish shart emas
    //   massiv -> alohida baza: ['host' => 'localhost', 'name' => '...', 'user' => '...', 'pass' => '...']
    'herbalife_db'   => null,

    // Tokenning amal qilish muddati (kun)
    'token_days'     => 30,
];
