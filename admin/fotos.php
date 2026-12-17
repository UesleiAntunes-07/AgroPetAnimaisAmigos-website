<?php
/* Fotos em sequência: um botão por produto, envia na hora. Também reaproveita foto de outro produto. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
require __DIR__ . '/inc/imagem.php';
$u = inicia_painel();

function responde(array $r, int $cod = 200): never { http_response_code($cod); header('Content-Type: application/json; charset=utf-8'); echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; }

if (post()) {
    confere_token();
    $p = um('SELECT id, nome, foto FROM produtos WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
    if (!$p) responde(['erro' => 'Esse produto não está mais no painel. Recarregue a página.'], 404);
    try {
        if (($_POST['acao'] ?? '') === 'usar') {
            $nova = (string) ($_POST['foto'] ?? '');
            if (!um('SELECT id FROM produtos WHERE foto = ?', [$nova])) throw new RuntimeException('Essa foto não existe mais.');
        } else $nova = salva_foto($_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    } catch (RuntimeException $ex) { responde(['erro' => $ex->getMessage()], 422); }
    exe('UPDATE produtos SET foto = ?, atualizado_em = ? WHERE id = ?', [$nova, agora(), $p['id']]);
    if ($p['foto'] && $p['foto'] !== $nova) apaga_foto($p['foto']);
    marca_catalogo();
    responde(['ok' => true, 'foto' => $nova]);
}

// Galeria das fotos já salvas, as de nome mais parecido primeiro
if (isset($_GET['galeria'])) {
    $q = texto($_GET['q'] ?? '', 80); $para = texto($_GET['galeria'], 140);
    $onde = 'foto IS NOT NULL'; $par = [];
    foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $t) { $onde .= ' AND (nome LIKE ? OR nome_loja LIKE ? OR codigo = ?)'; array_push($par, "%$t%", "%$t%", $t); }
    $fotos = [];
    foreach (todos("SELECT nome, foto FROM produtos WHERE $onde", $par) as $f) {
        similar_text(mb_strtolower($para), mb_strtolower($f['nome']), $pc);
        if (!isset($fotos[$f['foto']]) || $pc > $fotos[$f['foto']]['pc']) $fotos[$f['foto']] = $f + ['pc' => $pc];
    }
    usort($fotos, fn($a, $b) => $b['pc'] <=> $a['pc']);
    responde(['fotos' => array_map(fn($f) => ['foto' => $f['foto'], 'nome' => $f['nome']], array_slice($fotos, 0, 24))]);
}

$ver = ($_GET['ver'] ?? '') === 'com' ? 'com' : '';
$q = texto($_GET['q'] ?? '', 80); $cat = (int) ($_GET['cat'] ?? 0); $pag = max(1, (int) ($_GET['pag'] ?? 1));
$noPainel = 'NOT ' . sql_guardado(); $par = [];
$onde = $noPainel . ' AND p.foto IS ' . ($ver ? 'NOT NULL' : 'NULL');
foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $t) { $onde .= ' AND (p.nome LIKE ? OR p.nome_loja LIKE ? OR p.codigo = ? OR EXISTS (SELECT 1 FROM opcoes b WHERE b.produto_id = p.id AND b.codigo = ?))'; array_push($par, "%$t%", "%$t%", $t, $t); }
if ($cat) { $onde .= ' AND p.categoria_id = ?'; $par[] = $cat; }
$total = conta($onde, $par); $por = 30; $pags = max(1, (int) ceil($total / $por)); $pag = min($pag, $pags);
$lista = todos('SELECT p.id, p.nome, p.codigo, p.foto, c.nome AS cat_nome, (CASE WHEN ' . sql_oferta() . ' THEN 1 ELSE 0 END) AS oferta' . JUNTA
    . "WHERE $onde ORDER BY oferta DESC, (CASE WHEN p.codigo = ? THEN 0 ELSE 1 END), COALESCE(c.ordem, 999), p.nome LIMIT $por OFFSET " . ($pag - 1) * $por, [...$par, $q]);
$com = conta("$noPainel AND p.foto IS NOT NULL"); $tudo = conta($noPainel);
$url = fn(array $m = []) => 'fotos.php?' . http_build_query(array_filter(array_merge(['ver' => $ver, 'q' => $q, 'cat' => $cat ?: '', 'pag' => $pag > 1 ? $pag : ''], $m), fn($v) => $v !== ''));

topo('Fotos', $u, 'fotos');
?>
<div class="cab-pag"><div><h1>Fotos</h1><p class="sub"><?= $com ?> de <?= $tudo ?> produtos com foto. Cada foto é tirada uma vez só: fica guardada no código do produto, mesmo quando ele acaba e volta.</p></div></div>
<?php if ($tudo): ?><progress class="progresso" value="<?= $com ?>" max="<?= $tudo ?>" aria-label="Produtos com foto"></progress><?php endif; ?>

<form class="busca" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nome, código ou código de barras" aria-label="Buscar produto">
  <?php if ($ver): ?><input type="hidden" name="ver" value="com"><?php endif; ?>
  <select name="cat" aria-label="Categoria" data-envia><option value="">Todas as categorias</option>
    <?php foreach (categorias() as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $cat === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?></select>
  <button class="btn btn--c" type="submit">Buscar</button>
</form>
<nav class="filtros" aria-label="O que mostrar">
  <a class="chip" href="<?= e($url(['ver' => '', 'pag' => ''])) ?>"<?= $ver ? '' : ' aria-current="true"' ?>>Sem foto <b><?= $tudo - $com ?></b></a>
  <a class="chip" href="<?= e($url(['ver' => 'com', 'pag' => ''])) ?>"<?= $ver ? ' aria-current="true"' : '' ?>>Com foto <b><?= $com ?></b></a>
</nav>

<?php if (!$lista): ?>
<section class="vazio"><h2><?= $q !== '' || $cat ? 'Nada encontrado' : ($ver ? 'Nenhuma foto ainda' : ($tudo ? 'Todos os produtos têm foto' : 'Nenhum produto ainda')) ?></h2><p><?= $q !== '' || $cat ? 'Tente outra busca ou outra categoria.' : ($tudo ? '' : 'Envie a lista do sistema da loja primeiro.') ?></p></section>
<?php else: ?>
<ul class="lista" id="listaFotos" data-token="<?= e(token()) ?>">
  <?php foreach ($lista as $p): ?>
  <li class="item foto-item" data-id="<?= (int) $p['id'] ?>" data-nome="<?= e($p['nome']) ?>">
    <span class="item__foto"><img src="<?= $p['foto'] ? 'uploads/' . e($p['foto']) : '../assets/i-patinha.webp' ?>" alt="" loading="lazy" width="72" height="72"<?= $p['foto'] ? '' : ' class="sem-foto"' ?>></span>
    <span class="item__txt"><b><?= e($p['nome']) ?></b><small><?= e(implode(' · ', array_filter([$p['codigo'] ? 'cód. ' . $p['codigo'] : '', $p['cat_nome']]))) ?></small>
      <?php if ($p['oferta']): ?><span class="selos"><em class="selo selo--laranja">Em oferta</em></span><?php endif; ?><span class="foto-item__estado" role="status"></span></span>
    <span class="foto-item__acoes">
      <label class="btn btn--p so-toque"><input type="file" accept="image/*" capture="environment" hidden data-foto>Tirar foto</label>
      <label class="btn btn--c"><input type="file" accept="image/jpeg,image/png,image/webp" hidden data-foto>Escolher arquivo</label>
      <?php if ($com): ?><button class="btn btn--c" type="button" data-galeria>Usar já salva</button><?php endif; ?>
    </span>
  </li>
  <?php endforeach; ?>
</ul>
<?= paginas($pag, $pags, $url) ?>
<?php endif;
galeria_html();
rodape($u);
