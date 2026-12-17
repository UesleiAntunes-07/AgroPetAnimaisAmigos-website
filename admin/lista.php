<?php
/* Atualizar o site pela lista de produtos exportada do sistema da loja: enviar, conferir, aplicar. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
require __DIR__ . '/inc/lista.php';
$u = inicia_painel();

$erro = '';
if (post()) {
    confere_token();
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'enviar') {
        try {
            $a = $_FILES['arquivo'] ?? null;
            if (!$a || $a['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Escolha o arquivo da lista.');
            if ($a['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('O arquivo não chegou inteiro. Tente de novo.');
            if ($a['size'] > 8 * 1024 * 1024) throw new RuntimeException('O arquivo é grande demais (máximo 8 MB).');
            $lida = le_lista($a['tmp_name']);
            garante_categorias(array_column($lida['linhas'], 'categoria'));
            guarda_lista($lida);
            vai('lista.php');
        } catch (RuntimeException $ex) { $erro = $ex->getMessage(); }
    } elseif ($acao === 'cancelar') {
        descarta_lista();
        avisa('Lista descartada. Nada mudou no site.');
        vai('lista.php');
    } elseif ($acao === 'aplicar') {
        $lida = lista_guardada();
        if (!$lida) { avisa('A lista expirou. Envie o arquivo de novo.', 'erro'); vai('lista.php'); }
        foreach ((array) ($_POST['cats'] ?? []) as $cid) {
            $cid = (int) $cid;
            exe('UPDATE categorias SET no_site = ?, consulta = ? WHERE id = ?', [isset($_POST['no_site'][$cid]) ? 1 : 0, isset($_POST['consulta'][$cid]) ? 1 : 0, $cid]);
        }
        salva_ajuste('mostrar_sem_foto', isset($_POST['sem_foto']) ? '1' : '0');
        set_time_limit(120);
        $r = aplica_lista($lida['linhas'], isset($_POST['tirar']));
        descarta_lista();
        avisa("Site atualizado: {$r['novos']} entraram no painel e {$r['precos']} preços mudaram" . '. Agora há ' . conta(sql_visivel()) . ' produtos no site.');
        vai('index.php');
    }
}

$lida = lista_guardada();
topo('Atualizar lista', $u, 'lista');

if ($lida):
    $c = compara_lista($lida['linhas']);
    $primeira = $c['ja_tinha'] === 0;
    $muitos = !$primeira && count($c['sumiram']) > $c['ja_tinha'] * 0.2;
    $porCat = []; $mapa = mapa_categorias();
    foreach ($lida['linhas'] as $l) if ($l['estoque'] >= ($l['granel'] ? 0.5 : 1)) { $k = $mapa[$l['categoria']] ?? 0; $porCat[$k] = ($porCat[$k] ?? 0) + 1; }
    $nomes = function (array $l): string { $t = implode('</li><li>', array_map('e', array_slice($l, 0, 60))); return "<ul class=\"nomes\"><li>$t</li></ul>" . (count($l) > 60 ? '<p class="sub">e mais ' . (count($l) - 60) . '.</p>' : ''); };
?>
<div class="cab-pag"><div><h1>Confira antes de atualizar</h1><p class="sub">Nada mudou no site ainda. Os <?= $c['fora'] ?> sem estoque ficam de fora do painel.</p></div></div>

<section class="numeros">
  <p><b><?= $c['total'] ?></b>produtos na lista</p>
  <p><b><?= $c['com_estoque'] ?></b>com estoque</p>
  <p><b><?= $c['novos'] ?></b>entram agora</p>
  <p><b><?= count($c['precos']) ?></b>mudaram de preço</p>
</section>

<form method="post" class="form">
  <?= campo_token() ?>
  <?php if ($muitos): ?><p class="aviso aviso--erro" role="alert">Atenção: <?= count($c['sumiram']) ?> produtos que estavam na última lista não vieram nesta. O relatório pode ter sido exportado com algum filtro.</p><?php endif; ?>

  <?php if (!$primeira && ($c['precos'] || $c['acabaram'] || $c['voltaram'] || $c['sumiram'] || $c['ofertas_caem'])): ?>
  <section class="cartao">
    <h2>O que muda</h2>
    <?php if ($c['ofertas_caem']): ?><details class="dobra" open><summary><?= count($c['ofertas_caem']) ?> oferta(s) deixam de valer</summary><p class="sub">O preço novo da lista ficou igual ou menor que o da oferta.</p><?= $nomes($c['ofertas_caem']) ?></details><?php endif; ?>
    <?php if ($c['precos']): ?><details class="dobra"><summary><?= count($c['precos']) ?> preços diferentes</summary><?= $nomes(array_map(fn($x) => $x[0] . ': ' . dinheiro($x[1]) . ' → ' . dinheiro($x[2]), $c['precos'])) ?></details><?php endif; ?>
    <?php if ($c['acabaram']): ?><details class="dobra"><summary><?= count($c['acabaram']) ?> acabaram e saem do painel</summary><?= $nomes($c['acabaram']) ?></details><?php endif; ?>
    <?php if ($c['voltaram']): ?><details class="dobra"><summary><?= count($c['voltaram']) ?> voltaram ao estoque</summary><?= $nomes($c['voltaram']) ?></details><?php endif; ?>
    <?php if ($c['sumiram']): ?><details class="dobra"><summary><?= count($c['sumiram']) ?> não vieram nesta lista</summary><?= $nomes($c['sumiram']) ?></details>
      <label class="check"><input type="checkbox" name="tirar"<?= $muitos ? '' : ' checked' ?>> Tirar do site os que não vieram</label><?php endif; ?>
  </section>
  <?php endif; ?>

  <details class="cartao dobra"<?= $primeira ? ' open' : '' ?>>
    <summary><h2>O que aparece no site</h2></summary>
    <p class="sub">Só entram produtos com estoque. “Sob consulta” mostra o produto sem preço e fora do carrinho.</p>
    <div class="tabela-cats">
      <div class="tc tc--cab"><span>Categoria</span><span>No site</span><span>Sob consulta</span></div>
      <?php foreach (categorias() as $cat): $cid = (int) $cat['id']; if (empty($porCat[$cid])) continue; ?>
      <div class="tc"><input type="hidden" name="cats[]" value="<?= $cid ?>">
        <span><b><?= e($cat['nome']) ?></b> <small><?= $porCat[$cid] ?> com estoque</small></span>
        <label><input type="checkbox" name="no_site[<?= $cid ?>]" aria-label="Mostrar <?= e($cat['nome']) ?> no site"<?= $cat['no_site'] ? ' checked' : '' ?>></label>
        <label><input type="checkbox" name="consulta[<?= $cid ?>]" aria-label="<?= e($cat['nome']) ?> sob consulta"<?= $cat['consulta'] ? ' checked' : '' ?>></label>
      </div>
      <?php endforeach; ?>
    </div>
    <label class="check"><input type="checkbox" name="sem_foto"<?= ajuste('mostrar_sem_foto', '1') === '1' ? ' checked' : '' ?>> <span>Mostrar também produtos sem foto <small class="sub">(aparecem com um desenho da categoria)</small></span></label>
  </details>

  <?php if ($lida['puladas'] || $lida['repetidas']): ?><p class="sub"><?= $lida['puladas'] ?> linha(s) sem código, nome ou preço e <?= $lida['repetidas'] ?> com código repetido foram deixadas de fora.</p><?php endif; ?>
  <div class="barra-salvar">
    <button class="btn btn--p btn--largo" type="submit" name="acao" value="aplicar">Atualizar o site</button>
    <button class="btn btn--c" type="submit" name="acao" value="cancelar">Cancelar</button>
  </div>
</form>

<?php else:
    $ult = json_decode((string) ajuste('lista_ultima', ''), true); ?>
<div class="cab-pag"><div><h1>Atualizar pela lista</h1><p class="sub"><?= $ult ? 'Última atualização: ' . e(date('d/m/Y \à\s H:i', strtotime($ult['quando']))) . ', com ' . (int) $ult['total'] . ' produtos.' : 'Envie a lista do sistema da loja e o site se atualiza sozinho.' ?></p></div></div>
<?php if ($erro): ?><p class="aviso aviso--erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="cartao form">
  <?= campo_token() ?><input type="hidden" name="acao" value="enviar">
  <ol class="passo-a-passo"><li>No sistema da loja, abra o <b>relatório de produtos</b> e exporte em <b>CSV</b>, sem filtros.</li><li>Escolha o arquivo aqui embaixo.</li><li>Confira o resumo e confirme.</li></ol>
  <label class="campo"><span>Arquivo da lista (.csv)</span><input class="arquivo" type="file" name="arquivo" accept=".csv,text/csv" required></label>
  <button class="btn btn--p btn--largo" type="submit">Ler a lista</button>
</form>
<section class="cartao">
  <h2>O que a lista faz</h2>
  <ul class="regras">
    <li><b>Atualiza</b> preço e estoque de todos os produtos.</li>
    <li><b>Deixa de fora</b> o que está sem estoque. Se o produto tiver foto ou edição sua, ela fica guardada e volta junto quando o estoque voltar.</li>
    <li><b>Não mexe</b> no nome, foto, descrição, categoria e preço de oferta que você editou, nem no que você escondeu.</li>
  </ul>
</section>
<?php endif;
rodape($u);
