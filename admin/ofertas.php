<?php
/* Ofertas da semana: buscar, pôr o preço de oferta em vários produtos e salvar de uma vez. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
$u = inicia_painel();

$q = texto($_REQUEST['q'] ?? '', 80);
$cat = (int) ($_REQUEST['cat'] ?? 0);
$ver = ($_REQUEST['ver'] ?? '') === 'todos' || $q !== '' || $cat ? 'todos' : 'atuais';
$pag = max(1, (int) ($_REQUEST['pag'] ?? 1));
$url = fn(array $m = []) => 'ofertas.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'cat' => $cat ?: '', 'ver' => $ver === 'todos' ? 'todos' : '', 'pag' => $pag > 1 ? $pag : ''], $m), fn($v) => $v !== ''));

$erros = []; $digitado = [];
if (post()) {
    confere_token();
    $ate = (string) ($_POST['ate'] ?? '');
    if ($ate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) $erros[] = 'Escolha uma data válida.';
    elseif ($ate !== '' && $ate < date('Y-m-d')) $erros[] = 'A validade não pode ser uma data que já passou.';
    $mudar = [];
    foreach ((array) ($_POST['promo'] ?? []) as $oid => $v) {
        $digitado[(int) $oid] = (string) $v;
        $o = um('SELECT o.*, p.nome AS pnome, p.promo_ate FROM opcoes o JOIN produtos p ON p.id = o.produto_id WHERE o.id = ?', [(int) $oid]);
        if (!$o) continue;
        $v = trim((string) $v); $promo = le_valor($v);
        $nome = $o['pnome'] . ($o['nome'] !== '' ? ' ' . $o['nome'] : '');
        if ($v !== '' && ($promo === null || $promo <= 0)) { $erros[] = "“{$nome}”: não entendi o preço “{$v}”."; continue; }
        if ($promo !== null && $promo >= (float) $o['preco']) { $erros[] = "“{$nome}”: a oferta precisa ser menor que " . dinheiro((float) $o['preco']) . '.'; continue; }
        $atual = $o['promo'] === null ? null : (float) $o['promo'];
        // oferta vencida que ficou na tela é renovada com a data nova
        $renova = $promo !== null && $o['promo_ate'] && $o['promo_ate'] < date('Y-m-d');
        if ($promo !== $atual || $renova) $mudar[] = [(int) $o['id'], (int) $o['produto_id'], $promo];
    }
    if (!$erros) {
        db()->beginTransaction();
        foreach ($mudar as [$oid, $pid, $promo]) {
            exe('UPDATE opcoes SET promo = ? WHERE id = ?', [$promo, $oid]);
            if ($promo !== null) exe('UPDATE produtos SET promo_ate = ?, ativo = 1, atualizado_em = ? WHERE id = ?', [$ate ?: null, agora(), $pid]);
        }
        db()->commit();
        marca_catalogo();
        $poe = count(array_filter($mudar, fn($m) => $m[2] !== null)); $tira = count($mudar) - $poe;
        avisa($mudar ? implode(' e ', array_filter([$poe ? "$poe oferta(s) no ar" . ($ate ? ' até ' . date('d/m', strtotime($ate)) : '') : '', $tira ? "$tira encerrada(s)" : ''])) . '.' : 'Nenhum preço de oferta mudou.');
        vai($url());
    }
}

$par = [];
$onde = 'p.consulta = 0 AND COALESCE(c.consulta, 0) = 0';
if ($ver === 'atuais') $onde .= ' AND EXISTS (SELECT 1 FROM opcoes f WHERE f.produto_id = p.id AND f.promo > 0)';
else $onde .= ' AND NOT ' . sql_sem_estoque() . ' AND COALESCE(c.no_site, 1) = 1';
foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $t) { $onde .= ' AND (p.nome LIKE ? OR p.nome_loja LIKE ? OR p.codigo = ? OR EXISTS (SELECT 1 FROM opcoes b WHERE b.produto_id = p.id AND b.codigo = ?))'; array_push($par, "%$t%", "%$t%", $t, $t); }
if ($cat) { $onde .= ' AND p.categoria_id = ?'; $par[] = $cat; }
$total = conta($onde, $par); $por = 40; $pags = max(1, (int) ceil($total / $por)); $pag = min($pag, $pags);
$prods = todos('SELECT p.*, c.nome AS cat_nome, (CASE WHEN ' . sql_visivel() . ' THEN 1 ELSE 0 END) AS visivel' . JUNTA . "WHERE $onde ORDER BY (CASE WHEN p.codigo = ? THEN 0 ELSE 1 END), p.nome LIMIT $por OFFSET " . ($pag - 1) * $por, [...$par, $q]);
$ops = opcoes_dos(array_column($prods, 'id'));
$noAr = conta(sql_visivel() . ' AND ' . sql_oferta());

topo('Ofertas', $u, 'ofertas');
?>
<div class="cab-pag"><div><h1>Ofertas da semana</h1><p class="sub"><?= $noAr ?> no site agora. Escreva o preço de oferta e salve tudo de uma vez.</p></div></div>
<?php if ($erros): ?><div class="aviso aviso--erro" role="alert"><p>Nada foi salvo ainda:</p><?php foreach (array_slice($erros, 0, 8) as $er) echo '<p>' . e($er) . '</p>'; ?></div><?php endif; ?>

<form class="busca" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar produto para pôr em oferta" aria-label="Buscar produto">
  <select name="cat" aria-label="Categoria" data-envia><option value="">Todas as categorias</option>
    <?php foreach (categorias() as $c): if ($c['consulta'] || !$c['no_site']) continue; ?><option value="<?= (int) $c['id'] ?>"<?= $cat === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn--c" type="submit">Buscar</button>
</form>
<nav class="filtros" aria-label="O que mostrar">
  <a class="chip" href="ofertas.php"<?= $ver === 'atuais' ? ' aria-current="true"' : '' ?>>Com oferta</a>
  <a class="chip" href="ofertas.php?ver=todos"<?= $ver === 'todos' ? ' aria-current="true"' : '' ?>>Todos com estoque</a>
</nav>

<?php if (!$prods): ?>
<section class="vazio"><h2><?= $ver === 'atuais' ? 'Nenhuma oferta montada' : 'Nada encontrado com estoque' ?></h2>
  <p><?= $ver === 'atuais' ? 'Busque um produto acima ou veja todos os que têm estoque.' : 'Tente outra palavra ou outra categoria.' ?></p>
  <a class="btn btn--p" href="ofertas.php?ver=todos">Ver todos com estoque</a></section>
<?php else: ?>
<form method="post" class="form" id="formOfertas">
  <?= campo_token() ?><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat" value="<?= $cat ?: '' ?>"><input type="hidden" name="ver" value="<?= $ver ?>"><input type="hidden" name="pag" value="<?= $pag ?>">
  <ul class="lista">
    <?php foreach ($prods as $p) foreach ($ops[(int) $p['id']] ?? [] as $o): $oid = (int) $o['id']; $preco = (float) $o['preco'];
      $venceu = $p['promo_ate'] && $p['promo_ate'] < date('Y-m-d') && $o['promo'] !== null; ?>
    <li class="item oferta">
      <span class="item__foto"><img src="<?= $p['foto'] ? 'uploads/' . e($p['foto']) : '../assets/i-patinha.webp' ?>" alt="" loading="lazy" width="72" height="72"<?= $p['foto'] ? '' : ' class="sem-foto"' ?>></span>
      <span class="item__txt"><b><?= e($p['nome'] . ($o['nome'] !== '' ? ' · ' . $o['nome'] : '')) ?></b>
        <small><?= dinheiro($preco) ?><?= $p['unidade'] === 'kg' ? '/kg' : '' ?><?= $o['estoque'] !== null ? ' · estoque ' . num_br($o['estoque']) : '' ?></small>
        <?php if ($venceu || (!$p['visivel'] && $o['promo'] !== null)): ?><span class="selos"><?php if ($venceu): ?><em class="selo selo--cinza">Venceu em <?= date('d/m', strtotime($p['promo_ate'])) ?></em><?php endif; ?><?php if (!$p['visivel']): ?><em class="selo selo--vermelho">Fora do site</em><?php endif; ?></span><?php endif; ?>
      </span>
      <span class="oferta__campo" data-preco="<?= $preco ?>">
        <label><span class="sr">Preço de oferta de <?= e($p['nome']) ?></span><input name="promo[<?= $oid ?>]" value="<?= e($digitado[$oid] ?? preco_br($o['promo'])) ?>" inputmode="decimal" placeholder="Oferta" autocomplete="off"></label>
        <span class="oferta__rapido"><button type="button" data-desc="10">-10%</button><button type="button" data-desc="15">-15%</button><button type="button" data-desc="20">-20%</button><button type="button" data-desc="" aria-label="Tirar oferta">×</button></span>
      </span>
    </li>
    <?php endforeach; ?>
  </ul>
  <div class="barra-salvar">
    <label class="campo barra-salvar__data"><span>Valem até</span><input type="date" name="ate" value="<?= e($_POST['ate'] ?? proximo_dia(6)) ?>"></label>
    <button class="btn btn--p btn--largo" type="submit">Salvar ofertas</button>
  </div>
</form>
<?= paginas($pag, $pags, $url) ?>
<?php endif; ?>

<details class="semana"><summary>Mexer em todas de uma vez</summary><div class="semana__corpo">
  <form method="post" action="acoes.php" class="linha-form"><?= campo_token() ?><input type="hidden" name="acao" value="validade">
    <label class="campo"><span>Todas as ofertas valem até</span><input type="date" name="data" value="<?= e(proximo_dia(6)) ?>" required></label><button class="btn btn--v" type="submit">Aplicar</button></form>
  <details class="confirma-inline"><summary class="btn btn--c">Encerrar todas as ofertas</summary>
    <form method="post" action="acoes.php"><?= campo_token() ?><input type="hidden" name="acao" value="encerrar"><p>Isso apaga todos os preços de oferta. Os produtos continuam no site com o preço normal.</p><button class="btn btn--perigo" type="submit">Sim, encerrar ofertas</button></form></details>
</div></details>
<?php rodape($u);
