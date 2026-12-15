<?php
/* =========================================================
   Porta de entrada da integração.
   POST com cabeçalho "Authorization: Bearer <chave>" e corpo JSON:
     { "itens": [ { "codigo": "7891234567890", "nome": "Ração X 15 kg", "preco": 229.90, "estoque": 12 } ] }
   Responde quantos itens foram atualizados, criados (pausados) ou ignorados.
   Fica desligada até o dono gerar a chave em Conta → Integração.
   ========================================================= */
declare(strict_types=1);
require dirname(__DIR__) . '/inc/app.php';
require dirname(__DIR__) . '/inc/produtos.php';
require dirname(__DIR__) . '/inc/integracao.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$responde = function (int $status, array $corpo): never { http_response_code($status); echo json_encode($corpo, JSON_UNESCAPED_UNICODE); exit; };

if (!instalado()) $responde(503, ['erro' => 'Painel não instalado.']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $responde(405, ['erro' => 'Use POST.']);
require_once dirname(__DIR__) . '/inc/banco.php';
migra();
if (!integracao_ligada()) $responde(403, ['erro' => 'Integração desligada no painel.']);

$cab = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$chave = preg_match('/^Bearer\s+(\S+)$/i', $cab, $m) ? $m[1] : '';
$tentou = um('SELECT COUNT(*) n FROM tentativas WHERE chave = ? AND quando >= ?', ['api:' . ip(), date('Y-m-d H:i:s', time() - 900)]);
if ((int) $tentou['n'] >= 10) $responde(429, ['erro' => 'Muitas tentativas. Espere 15 minutos.']);
if ($chave === '' || !hash_equals((string) ajuste('integracao_chave'), hash('sha256', $chave))) {
    exe('INSERT INTO tentativas (chave, quando) VALUES (?, ?)', ['api:' . ip(), agora()]);
    $responde(401, ['erro' => 'Chave inválida.']);
}

$corpo = file_get_contents('php://input', false, null, 0, 5 * 1024 * 1024);
$dados = json_decode((string) $corpo, true);
if (!is_array($dados) || !isset($dados['itens']) || !is_array($dados['itens'])) $responde(400, ['erro' => 'Envie um JSON com a lista "itens".']);

try {
    $r = importa_itens($dados['itens']);
    $responde(200, ['ok' => true] + $r);
} catch (Throwable $ex) {
    error_log('importar: ' . $ex->getMessage());
    $responde(500, ['erro' => 'Não deu para importar. Nada foi alterado.']);
}
