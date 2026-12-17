<?php
/* Lista de produtos do painel. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
$u = inicia_painel();

$situacoes = [
    '' => ['Todos', 'NOT ' . sql_guardado()],
    'site' => ['No site', sql_visivel()],
    'oferta' => ['Em oferta', sql_visivel() . ' AND ' . sql_oferta()],
    'foto' => ['Sem foto', sql_visivel() . ' AND p.foto IS NULL'],
    'pausados' => ['Escondidos', 'p.ativo = 0 AND NOT ' . sql_guardado()],
    'guardados' => ['Guardados', sql_guardado()],
];
$q = texto($_GET['q'] ?? '', 80);
$f = isset($situacoes[$_GET['f'] ?? '']) ? (string) ($_GET['f'] ?? '') : '';
$cat = (int) ($_GET['cat'] ?? 0);
$pag = max(1, (int) ($_GET['pag'] ?? 1));

$onde = ''; $par = [];
foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $t) {
    $onde .= ' AND (p.nome LIKE ? OR p.nome_loja LIKE ? OR p.codigo = ? OR EXISTS (SELECT 1 FROM opcoes b WHERE b.produto_id = p.id AND b.codigo LIKE ?))';
    array_push($par, "%$t%", "%$t%", $t, "$t%");
}
if ($cat) { $onde .= ' AND p.categoria_id = ?'; $par[] = $cat; }
$filtro = $onde; $onde = $situacoes[$f][1] . $filtro;
$guardados = $q !== '' && $f !== 'guardados' ? conta(sql_guardado() . $filtro, $par) : 0;
$achados = conta($onde, $par); $por = 40; $pags = max(1, (int) ceil($achados / $por)); $pag = min($pag, $pags);
$lista = todos('SELECT p.*, c.nome AS cat_nome, COALESCE(c.no_site, 1) AS cat_site, COALESCE(c.consulta, 0) AS cat_consulta,
    (CASE WHEN ' . sql_visivel() . ' THEN 1 ELSE 0 END) AS visivel, (CASE WHEN ' . sql_oferta() . ' THEN 1 ELSE 0 END) AS oferta, (CASE WHEN ' . sql_sem_estoque() . ' THEN 1 ELSE 0 END) AS sem_estoque'
    . JUNTA . "WHERE $onde ORDER BY (CASE WHEN p.codigo = ? THEN 0 ELSE 1 END), visivel DESC, p.nome LIMIT $por OFFSET " . ($pag - 1) * $por, [...$par, $q]);
$ops = opcoes_dos(array_column($lista, 'id'));
$n = array_map(fn($s) => conta($s[1]), $situacoes);
$link = fn(array $mudar = []) => 'index.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'f' => $f, 'cat' => $cat ?: '', 'pag' => $pag > 1 ? $pag : ''], $mudar), fn($v) => $v !== ''));

topo('Produtos', $u, 'produtos');
?>
<div class="cab-pag">
  <div><h1>Produtos</h1><p class="sub"><?= $n['site'] ?> no site · <?= $n['oferta'] ?> em oferta · <?= $n[''] ?> no painel</p></div>
  <div class="linha-botoes"><a class="btn btn--p" href="lista.php">Atualizar lista</a><a class="btn btn--c" href="produto.php">+ Novo</a></div>
</div>

<form class="busca" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nome ou código" aria-label="Buscar produto">
  <?php if ($f): ?><input type="hidden" name="f" value="<?= e($f) ?>"><?php endif; ?>
  <select name="cat" aria-label="Categoria" data-envia><option value="">Todas as categorias</option>
    <?php foreach (categorias() as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $cat === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn--c" type="submit">Buscar</button>
</form>
<nav class="filtros" aria-label="Situação">
  <?php foreach ($situacoes as $k => [$t]): ?><a class="chip" href="<?= e($link(['f' => $k, 'pag' => ''])) ?>"<?= $f === $k ? ' aria-current="true"' : '' ?>><?= $t ?> <b><?= $n[$k] ?></b></a><?php endforeach; ?>
</nav>

<?php if ($f === 'guardados'): ?><p class="sub">Produtos sem estoque que têm foto ou edição sua. Não aparecem no site e voltam sozinhos, do jeito que você deixou, quando a lista trouxer estoque.</p><?php endif; ?>
<?php if ($guardados): ?><p class="aviso aviso--info"><?= $guardados ?> produto(s) sem estoque também combinam com essa busca. <a href="<?= e($link(['f' => 'guardados', 'pag' => ''])) ?>">Ver guardados</a></p><?php endif; ?>
<?php if (!$lista): $vazio = !$n['']; ?>
  <section class="vazio">
    <img src="../assets/gato.webp" width="140" height="180" alt="">
    <h2><?= $vazio ? 'Nenhum produto ainda' : 'Nenhum produto com esse filtro' ?></h2>
    <p><?= $vazio ? 'Envie a lista do sistema da loja e todos entram de uma vez.' : 'Tente outra busca ou limpe os filtros.' ?></p>
    <a class="btn btn--p" href="<?= $vazio ? 'lista.php' : 'index.php' ?>"><?= $vazio ? 'Enviar a lista' : 'Limpar filtros' ?></a>
  </section>
<?php else: ?>
<ul class="lista">
  <?php foreach ($lista as $p):
    $os = $ops[(int) $p['id']] ?? []; $consulta = $p['consulta'] || $p['cat_consulta'];
    $min = null; $de = null;
    foreach ($os as $o) { $of = em_oferta($p, $o); $pr = (float) ($of ? $o['promo'] : $o['preco']); if ($min === null || $pr < $min) { $min = $pr; $de = $of ? (float) $o['preco'] : null; } }
    $planilha = $p['origem'] === 'planilha';
    $motivo = $p['visivel'] ? '' : (!$p['ativo'] ? 'Escondido por você' : (!$p['cat_site'] ? 'Categoria fora do site' : ($planilha && !$p['na_lista'] ? 'Saiu da lista' : ($p['sem_estoque'] ? 'Sem estoque' : ($min <= 0 ? 'Sem preço' : 'Falta a foto')))));
  ?>
  <li class="item<?= $p['visivel'] ? '' : ' item--pausado' ?>">
    <a class="item__link" href="produto.php?id=<?= (int) $p['id'] ?>">
      <span class="item__foto"><?php if ($p['foto']): ?><img src="uploads/<?= e($p['foto']) ?>" alt="" loading="lazy" width="72" height="72"><?php else: ?><img src="../assets/i-patinha.webp" alt="" loading="lazy" width="72" height="72" class="sem-foto"><?php endif; ?></span>
      <span class="item__txt">
        <b><?= e($p['nome']) ?></b>
        <small><?= e(implode(' · ', array_filter([$p['codigo'] ? 'cód. ' . $p['codigo'] : '', $p['cat_nome'] ?? '', count($os) > 1 ? count($os) . ' opções' : (($os[0]['estoque'] ?? null) !== null ? 'estoque ' . num_br($os[0]['estoque']) : '')]))) ?></small>
        <span class="item__preco"><?php if ($consulta): ?>Sob consulta<?php else: ?><?php if ($de): ?><s><?= dinheiro($de) ?></s> <?php endif; ?><?= count($os) > 1 ? 'a partir de ' : '' ?><?= dinheiro($min) ?><?= $p['unidade'] === 'kg' ? '/kg' : '' ?><?php endif; ?></span>
        <span class="selos">
          <?php if ($motivo): ?><em class="selo selo--cinza"><?= $motivo ?></em><?php endif; ?>
          <?php if ($p['oferta']): ?><em class="selo selo--laranja">Oferta<?= $p['promo_ate'] ? ' até ' . date('d/m', strtotime($p['promo_ate'])) : '' ?></em><?php endif; ?>
          <?php if ($p['visivel'] && $p['sem_estoque']): ?><em class="selo selo--vermelho">Esgotado</em><?php endif; ?>
        </span>
      </span>
    </a>
    <form method="post" action="acoes.php" class="item__acao">
      <?= campo_token() ?><input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="volta" value="<?= e($link()) ?>">
      <button class="interruptor" type="submit" role="switch" aria-checked="<?= $p['ativo'] ? 'true' : 'false' ?>" aria-label="Permitir no site: <?= e($p['nome']) ?>"><i></i></button>
      <small><?= $p['ativo'] ? 'Permitido' : 'Escondido' ?></small>
    </form>
  </li>
  <?php endforeach; ?>
</ul>
<?= paginas($pag, $pags, $link) ?>
<?php endif;
rodape($u);
