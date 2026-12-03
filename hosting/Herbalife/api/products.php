<?php
/**
 * GET /Herbalife/api/products.php
 * Javob: { mahsulotlar: Product[], kosmetika: Product[], boshqa: Product[], updatedAt }
 * Product maydonlari kalkulatordagi data/products.ts bilan bir xil.
 */
require __DIR__ . '/_boot.php';

$pdo = hl_db();
$rows = $pdo->query("SELECT * FROM hl_products WHERE is_active = 1 ORDER BY sort_order, id")->fetchAll();
$out = ['mahsulotlar' => [], 'kosmetika' => [], 'boshqa' => []];
foreach ($rows as $r) $out[$r['category']][] = hl_product_out($r);
$out['updatedAt'] = $pdo->query('SELECT MAX(updated_at) FROM hl_products')->fetchColumn();
hl_public_out($out);
