<?php
/* Lista de produtos do painel. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
$u = inicia_painel();

$q = texto($_GET['q'] ?? '', 80);
$f = in_array($_GET['f'] ?? '', ['oferta', 'sem', 'esgotados', 'pausados'], true) ? $_GET['f'] : '';
$cat = (int) ($_GET['cat'] ?? 0);

$where = []; $par = [];
if ($q !== '') { $where[] = '(p.nome LIKE ? OR p.codigo LIKE ? OR EXISTS (SELECT 1 FROM opcoes x WHERE x.produto_id = p.id AND x.codigo LIKE ?))'; array_push($par, "%$q%", "%$q%", "%$q%"); }
if ($cat) { $where[] = 'p.categoria_id = ?'; $par[] = $cat; }
if ($f === 'pausados') $where[] = 'p.ativo = 0';
$sql = 'SELECT p.*, c.nome AS cat_nome FROM produtos p LEFT JOIN categorias c ON c.id = p.categoria_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.ativo DESC, p.atualizado_em DESC';
$prods = todos($sql, $par);
$ops = [];
foreach (todos('SELECT * FROM opcoes ORDER BY ordem, id') as $o) $ops[(int) $o['produto_id']][] = $o;

$total = ['todos' => 0, 'oferta' => 0, 'esgotados' => 0, 'pausados' => 0];
$lista = [];
foreach ($prods as $p) {
    $os = $ops[(int) $p['id']] ?? [];
    $oferta = false; foreach ($os as $o) if (em_oferta($p, $o)) $oferta = true;
    $esg = produto_esgotado($p, $os);
    $p['_ops'] = $os; $p['_oferta'] = $oferta && !$p['consulta']; $p['_esg'] = $esg;
    if ($f === 'oferta' && !$p['_oferta']) continue;
    if ($f === 'sem' && $p['_oferta']) continue;
    if ($f === 'esgotados' && !$esg) continue;
    $lista[] = $p;
}
// contadores sem filtro de situação
foreach (todos('SELECT * FROM produtos') as $p) {
    $os = $ops[(int) $p['id']] ?? [];
    $total['todos']++;
    if (!$p['ativo']) $total['pausados']++;
    if (produto_esgotado($p, $os)) $total['esgotados']++;
    foreach ($os as $o) if (em_oferta($p, $o) && !$p['consulta']) { $total['oferta']++; break; }
}
$cats = categorias();
$link = fn(array $mudar) => 'index.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'f' => $f, 'cat' => $cat ?: ''], $mudar), fn($v) => $v !== '' && $v !== 0));

topo('Produtos', $u, 'produtos');
?>
<div class="cab-pag">
  <div>
    <h1>Produtos</h1>
    <p class="sub"><?= $total['todos'] ?> cadastrados · <?= $total['oferta'] ?> em oferta agora</p>
  </div>
  <a class="btn btn--p" href="produto.php">+ Novo produto</a>
</div>

<form class="busca" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nome ou código" aria-label="Buscar produto">
  <?php if ($f): ?><input type="hidden" name="f" value="<?= e($f) ?>"><?php endif; ?>
  <select name="cat" aria-label="Categoria" data-envia>
    <option value="">Todas as categorias</option>
    <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $cat === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn--c" type="submit">Buscar</button>
</form>

<nav class="filtros" aria-label="Situação">
  <?php foreach (['' => ['Todos', $total['todos']], 'oferta' => ['Em oferta', $total['oferta']], 'sem' => ['Sem oferta', $total['todos'] - $total['oferta']], 'esgotados' => ['Esgotados', $total['esgotados']], 'pausados' => ['Pausados', $total['pausados']]] as $k => [$t, $n]): ?>
    <a class="chip" href="<?= e($link(['f' => $k])) ?>"<?= $f === $k ? ' aria-current="true"' : '' ?>><?= $t ?> <b><?= $n ?></b></a>
  <?php endforeach; ?>
</nav>

<details class="semana">
  <summary>Ações da semana</summary>
  <div class="semana__corpo">
    <form method="post" action="acoes.php" class="linha-form">
      <?= campo_token() ?><input type="hidden" name="acao" value="validade">
      <label class="campo"><span>Todas as ofertas valem até</span><input type="date" name="data" value="<?= e(proximo_dia(6)) ?>" required></label>
      <button class="btn btn--v" type="submit">Aplicar</button>
    </form>
    <details class="confirma-inline">
      <summary class="btn btn--c">Encerrar todas as ofertas</summary>
      <form method="post" action="acoes.php">
        <?= campo_token() ?><input type="hidden" name="acao" value="encerrar">
        <p>Isso apaga o preço de oferta de todos os produtos. Os preços normais continuam.</p>
        <button class="btn btn--perigo" type="submit">Sim, encerrar ofertas</button>
      </form>
    </details>
  </div>
</details>

<?php if (!$lista): ?>
  <section class="vazio">
    <img src="../assets/gato.webp" width="140" height="180" alt="">
    <h2><?= $total['todos'] ? 'Nenhum produto com esse filtro' : 'Nenhum produto cadastrado ainda' ?></h2>
    <p><?= $total['todos'] ? 'Tente outra busca ou limpe os filtros.' : 'Cadastre o primeiro produto e ele aparece na vitrine do site.' ?></p>
    <a class="btn btn--p" href="<?= $total['todos'] ? 'index.php' : 'produto.php' ?>"><?= $total['todos'] ? 'Limpar filtros' : '+ Cadastrar produto' ?></a>
  </section>
<?php else: ?>
<ul class="lista">
  <?php foreach ($lista as $p):
    $o = $p['_ops'][0] ?? null;
    $min = null; $minPromo = null;
    foreach ($p['_ops'] as $op) { $pr = em_oferta($p, $op) ? (float) $op['promo'] : (float) $op['preco']; if ($min === null || $pr < $min) { $min = $pr; $minPromo = em_oferta($p, $op) ? (float) $op['preco'] : null; } }
    $venceu = $p['promo_ate'] && $p['promo_ate'] < date('Y-m-d');
  ?>
  <li class="item<?= $p['ativo'] ? '' : ' item--pausado' ?>">
    <a class="item__link" href="produto.php?id=<?= (int) $p['id'] ?>">
      <span class="item__foto"><?php if ($p['foto']): ?><img src="uploads/<?= e($p['foto']) ?>" alt="" loading="lazy" width="72" height="72"><?php else: ?><img src="../assets/i-patinha.webp" alt="" width="72" height="72" class="sem-foto"><?php endif; ?></span>
      <span class="item__txt">
        <b><?= e($p['nome']) ?></b>
        <small><?= e(implode(' · ', array_filter([$p['codigo'] ? 'cód. ' . $p['codigo'] : '', $p['cat_nome'] ?? '', count($p['_ops']) > 1 ? count($p['_ops']) . ' opções' : '']))) ?></small>
        <span class="item__preco"><?php if ($p['consulta']): ?>Sob consulta<?php else: ?><?php if ($minPromo): ?><s><?= dinheiro($minPromo) ?></s> <?php endif; ?><?= count($p['_ops']) > 1 ? 'a partir de ' : '' ?><?= dinheiro($min) ?><?= $p['unidade'] === 'kg' ? '/kg' : '' ?><?php endif; ?></span>
        <span class="selos">
          <?php if (!$p['ativo']): ?><em class="selo selo--cinza">Pausado</em><?php endif; ?>
          <?php if ($p['_oferta']): ?><em class="selo selo--laranja">Oferta<?= $p['promo_ate'] ? ' até ' . date('d/m', strtotime($p['promo_ate'])) : '' ?></em><?php elseif ($venceu): ?><em class="selo selo--cinza">Oferta vencida</em><?php endif; ?>
          <?php if ($p['_esg']): ?><em class="selo selo--vermelho">Esgotado</em><?php endif; ?>
          <?php if (!$p['foto']): ?><em class="selo selo--cinza">Sem foto</em><?php endif; ?>
        </span>
      </span>
    </a>
    <form method="post" action="acoes.php" class="item__acao">
      <?= campo_token() ?><input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
      <input type="hidden" name="volta" value="<?= e($link([])) ?>">
      <button class="interruptor" type="submit" role="switch" aria-checked="<?= $p['ativo'] ? 'true' : 'false' ?>" aria-label="<?= $p['ativo'] ? 'Publicado no site. Toque para pausar' : 'Pausado. Toque para publicar' ?>" title="<?= $p['ativo'] ? 'No site' : 'Fora do site' ?>"><i></i></button>
      <small><?= $p['ativo'] ? 'No site' : 'Pausado' ?></small>
    </form>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif;
rodape($u);
