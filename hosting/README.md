# Print Work — yagona admin panel

Bitta panel quyidagilarni boshqaradi:

| Bo'lim | Nimani boshqaradi |
|---|---|
| **PW Ombor** | mahsulotlar, kirim/chiqim/transfer/hisobdan chiqarish, omborlar, bo'lim va kategoriyalar, yetkazib beruvchilar, foydalanuvchilar, sozlamalar |
| **Qarz bot** | mijozlar va qarzlar (qo'shish, tahrirlash, to'landi, summa ayirish/qaytarish, eslatma, xabar), to'lov cheklari, statistika, stiker va matnlar, karta, loglar |
| **Kino bot** | kinolar va qismlar, xaridorlar, to'lovlar (tasdiqlash/rad etish), foydalanuvchilar (bloklash), majburiy kanallar, xabar yuborish, bot holati, karta, adminlar |
| **Herbalife kalkulator** | mahsulotlar va narxlar (25/35/42/50%), narxlarni % ga o'zgartirish, yangiliklar |

Hech qanday build kerak emas: oddiy PHP + JS.

## O'rnatish (hosting)

1. `Admin/` va `Herbalife/` papkalarini hostingdagi sayt papkasiga yuklang — `PWombor`, `Qarz`, `Test` papkalari yoniga:

   ```
   www/6a70174330801.xvest4.ru/
   ├── Admin/        ← yangi (panel)
   ├── Herbalife/    ← yangi (kalkulator uchun ommaviy API)
   ├── PWombor/
   ├── Qarz/
   └── Test/         (kino.php)
   ```

2. `https://6a70174330801.xvest4.ru/Admin/` ni oching va **PW Ombor administrator** login/paroli bilan kiring (role = admin).
3. **Herbalife → Mahsulotlar → "Standart ro'yxatni import qilish"** — kalkulatordagi 35 ta mahsulot va yangiliklar bazaga yoziladi.
4. Vercel'da (Herbalife-Kalkulator loyihasi) ixtiyoriy: `NEXT_PUBLIC_HERBALIFE_API = https://6a70174330801.xvest4.ru/Herbalife/api`. Kiritilmasa ham shu manzil ishlatiladi.

SQL import kerak emas: parollar va tokenlar mavjud `PWombor/api/config.php`, `Qarz/config.php`, `Test/kino.php` fayllaridan o'qiladi. Herbalife jadvallari (`hl_products`, `hl_news`, `hl_settings`) PW Ombor bazasida avtomatik yaratiladi.

## Sozlash (kerak bo'lsa)

Papkalar boshqa joyda bo'lsa, `Admin/api/config.local.php` yarating:

```php
<?php
return [
    'kino_dir'  => __DIR__ . '/../../Test',
    'kino_file' => 'kino.php',
    // Herbalife uchun alohida baza:
    // 'herbalife_db' => ['host' => 'localhost', 'name' => '...', 'user' => '...', 'pass' => '...'],
];
```

## Xavfsizlik

- Panelga faqat PW Ombor'dagi `admin` rolidagi foydalanuvchilar kiradi. Token 30 kun amal qiladi.
- Bot tokenlari brauzerga chiqmaydi (Telegram rasmlari server orqali ko'rsatiladi).
- `Admin/api/lib` va `Admin/api/data` papkalari `.htaccess` bilan yopilgan.
- `Herbalife/api` — faqat o'qish uchun ochiq API (faol mahsulot va yangiliklar).

## Tekshirish

Panelda **Tizim holati** sahifasi har bir loyiha topilganini va bazaga ulanganini ko'rsatadi.
