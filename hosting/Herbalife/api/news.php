<?php
/**
 * GET /Herbalife/api/news.php
 * Javob: NewsItem[]  { id, title, date, description, content, image, category, slug }
 */
require __DIR__ . '/_boot.php';

$rows = hl_db()->query('SELECT * FROM hl_news WHERE is_active = 1 ORDER BY sort_order, id DESC')->fetchAll();
hl_public_out(array_map('hl_news_out', $rows));
