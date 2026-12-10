<?php
/* Baixa uma cópia (JSON) de categorias, produtos e opções. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
inicia_painel();
$dados = [
    'gerado_em' => agora(),
    'categorias' => todos('SELECT * FROM categorias ORDER BY ordem'),
    'produtos' => todos('SELECT * FROM produtos ORDER BY id'),
    'opcoes' => todos('SELECT * FROM opcoes ORDER BY produto_id, ordem'),
];
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="agropet-produtos-' . date('Y-m-d') . '.json"');
echo json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
