<?php
/* =========================================================
   Catálogo público (JSON) lido pela vitrine do site.
   Só mostra produtos publicados. Sem dados internos (estoque exato,
   códigos de barras, custos).
   ========================================================= */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/produtos.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: public, max-age=60');

if (!instalado()) {
    http_response_code(503);
    echo json_encode(['erro' => 'painel não instalado']);
    exit;
}
try {
    require_once __DIR__ . '/inc/banco.php';
    migra();
    echo json_encode(catalogo_publico(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $ex) {
    http_response_code(500);
    header('Cache-Control: no-store');
    error_log('catalogo: ' . $ex->getMessage());
    echo json_encode(['erro' => 'indisponível']);
}
