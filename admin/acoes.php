<?php
/* Ações rápidas da lista: publicar/pausar, validade das ofertas, encerrar ofertas, excluir. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/produtos.php';
require __DIR__ . '/inc/imagem.php';
inicia_painel();
if (!post()) vai('index.php');
confere_token();

$acao = $_POST['acao'] ?? '';
$id = (int) ($_POST['id'] ?? 0);
$volta = (string) ($_POST['volta'] ?? 'index.php');
if (in_array($acao, ['validade', 'encerrar'], true)) $volta = 'ofertas.php';
if ($volta !== 'ofertas.php' && !preg_match('/^index\.php(\?[\w=&%.+-]*)?$/', $volta)) $volta = 'index.php';

switch ($acao) {
    case 'alternar':
        $p = um('SELECT id, nome, ativo FROM produtos WHERE id = ?', [$id]);
        if ($p) {
            exe('UPDATE produtos SET ativo = ?, atualizado_em = ? WHERE id = ?', [$p['ativo'] ? 0 : 1, agora(), $id]);
            marca_catalogo();
            avisa($p['ativo'] ? "“{$p['nome']}” foi escondido do site." : "“{$p['nome']}” pode aparecer no site.");
        }
        break;
    case 'validade':
        $d = (string) ($_POST['data'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { avisa('Escolha uma data válida.', 'erro'); break; }
        $n = exe('UPDATE produtos SET promo_ate = ?, atualizado_em = ? WHERE id IN (SELECT produto_id FROM opcoes WHERE promo IS NOT NULL AND promo > 0)', [$d, agora()]);
        marca_catalogo();
        avisa("Validade aplicada em $n produto(s) com preço de oferta: até " . date('d/m', strtotime($d)) . '.');
        break;
    case 'encerrar':
        exe('UPDATE produtos SET promo_ate = NULL WHERE promo_ate IS NOT NULL');
        exe('UPDATE opcoes SET promo = NULL WHERE promo IS NOT NULL');
        marca_catalogo();
        avisa('Todas as ofertas foram encerradas. Os produtos continuam no site com o preço normal.');
        break;
    case 'excluir':
        $p = um('SELECT id, nome, foto FROM produtos WHERE id = ?', [$id]);
        if ($p) {
            exe('DELETE FROM opcoes WHERE produto_id = ?', [$id]);
            exe('DELETE FROM produtos WHERE id = ?', [$id]);
            apaga_foto($p['foto']);
            marca_catalogo();
            avisa("“{$p['nome']}” foi excluído.");
        }
        $volta = 'index.php';
        break;
}
vai($volta);
