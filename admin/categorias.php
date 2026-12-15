<?php
/* Categorias: criar, renomear, ordenar e excluir. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
$u = inicia_painel();

if (post()) {
    confere_token();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $nome = texto($_POST['nome'] ?? '', 60);
    if ($acao === 'nova' && $nome !== '') {
        $s = slug($nome); $base = $s; $i = 2;
        while (um('SELECT id FROM categorias WHERE slug = ?', [$s])) $s = $base . '-' . $i++;
        $max = um('SELECT MAX(ordem) m FROM categorias');
        exe('INSERT INTO categorias (slug, nome, ordem) VALUES (?, ?, ?)', [$s, $nome, (int) ($max['m'] ?? 0) + 1]);
        avisa("Categoria “{$nome}” criada.");
    } elseif ($acao === 'renomear' && $id && $nome !== '') {
        exe('UPDATE categorias SET nome = ? WHERE id = ?', [$nome, $id]);
        avisa('Nome atualizado.');
    } elseif (($acao === 'subir' || $acao === 'descer') && $id) {
        $lista = categorias();
        $pos = array_search($id, array_map(fn($c) => (int) $c['id'], $lista), true);
        $alvo = $acao === 'subir' ? $pos - 1 : $pos + 1;
        if ($pos !== false && isset($lista[$alvo])) {
            [$lista[$pos], $lista[$alvo]] = [$lista[$alvo], $lista[$pos]];
            foreach ($lista as $i => $c) exe('UPDATE categorias SET ordem = ? WHERE id = ?', [$i, $c['id']]);
        }
    } elseif ($acao === 'site') {
        foreach (categorias() as $c) exe('UPDATE categorias SET no_site = ?, consulta = ? WHERE id = ?', [isset($_POST['no_site'][$c['id']]) ? 1 : 0, isset($_POST['consulta'][$c['id']]) ? 1 : 0, $c['id']]);
        avisa('Site atualizado.');
    } elseif ($acao === 'mapa') {
        foreach (todos('SELECT nome, categoria_id FROM categorias_loja') as $i => $l) {
            $novo = (int) ($_POST['mapa'][md5($l['nome'])] ?? 0);
            if (!$novo || $novo === (int) $l['categoria_id'] || !um('SELECT id FROM categorias WHERE id = ?', [$novo])) continue;
            exe('UPDATE categorias_loja SET categoria_id = ? WHERE nome = ?', [$novo, $l['nome']]);
        }
        avisa('Salvo. Vale a partir da próxima lista que você enviar.');
    } elseif ($acao === 'excluir' && $id) {
        $n = um('SELECT COUNT(*) n FROM produtos WHERE categoria_id = ?', [$id]);
        if ((int) $n['n'] > 0) avisa('Essa categoria tem produtos. Mude os produtos de categoria antes de excluir.', 'erro');
        else { exe('DELETE FROM categorias WHERE id = ?', [$id]); exe('DELETE FROM categorias_loja WHERE categoria_id = ?', [$id]); avisa('Categoria excluída.'); }
    }
    marca_catalogo();
    vai('categorias.php');
}

$cats = todos('SELECT c.*, (SELECT COUNT(*) FROM produtos p WHERE p.categoria_id = c.id) AS n FROM categorias c ORDER BY c.ordem, c.nome');
topo('Categorias', $u, 'categorias');
?>
<div class="cab-pag"><div><h1>Categorias</h1><p class="sub">Viram os filtros da vitrine do site, nesta ordem.</p></div></div>

<form method="post" class="cartao linha-form">
  <?= campo_token() ?><input type="hidden" name="acao" value="nova">
  <label class="campo"><span>Nova categoria</span><input name="nome" maxlength="60" required placeholder="Ex.: Farmácia"></label>
  <button class="btn btn--p" type="submit">Criar</button>
</form>

<ul class="cats">
  <?php foreach ($cats as $i => $c): ?>
  <li class="cartao cat">
    <form method="post" class="cat__nome">
      <?= campo_token() ?><input type="hidden" name="acao" value="renomear"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      <label class="campo"><span class="sr"><?= e($c['nome']) ?></span><input name="nome" value="<?= e($c['nome']) ?>" maxlength="60" required></label>
      <button class="btn btn--c" type="submit">Salvar</button>
    </form>
    <small><?= (int) $c['n'] ?> produto(s)</small>
    <div class="cat__acoes">
      <form method="post"><?= campo_token() ?><input type="hidden" name="acao" value="subir"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn-ic" type="submit" aria-label="Subir <?= e($c['nome']) ?>"<?= $i === 0 ? ' disabled' : '' ?>>↑</button></form>
      <form method="post"><?= campo_token() ?><input type="hidden" name="acao" value="descer"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn-ic" type="submit" aria-label="Descer <?= e($c['nome']) ?>"<?= $i === count($cats) - 1 ? ' disabled' : '' ?>>↓</button></form>
      <?php if (!(int) $c['n']): ?>
      <details class="confirma-inline"><summary class="btn-ic perigo" aria-label="Excluir <?= e($c['nome']) ?>">×</summary>
        <form method="post"><?= campo_token() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn--perigo" type="submit">Excluir “<?= e($c['nome']) ?>”</button></form>
      </details>
      <?php endif; ?>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
<form method="post" class="cartao">
  <?= campo_token() ?><input type="hidden" name="acao" value="site">
  <h2>O que aparece no site</h2>
  <p class="sub">“Sob consulta” mostra os produtos sem preço e fora do carrinho.</p>
  <div class="tabela-cats"><div class="tc tc--cab"><span>Categoria</span><span>No site</span><span>Sob consulta</span></div>
  <?php foreach ($cats as $c): $cid = (int) $c['id']; ?><div class="tc"><span><b><?= e($c['nome']) ?></b></span>
    <label><input type="checkbox" name="no_site[<?= $cid ?>]" aria-label="Mostrar <?= e($c['nome']) ?> no site"<?= $c['no_site'] ? ' checked' : '' ?>></label>
    <label><input type="checkbox" name="consulta[<?= $cid ?>]" aria-label="<?= e($c['nome']) ?> sob consulta"<?= $c['consulta'] ? ' checked' : '' ?>></label></div><?php endforeach; ?></div>
  <button class="btn btn--p" type="submit">Salvar</button>
</form>
<?php if ($doSistema = todos('SELECT * FROM categorias_loja ORDER BY nome')): ?>
<details class="cartao dobra"><summary><h2>Categorias do sistema da loja</h2></summary>
  <form method="post" class="form"><?= campo_token() ?><input type="hidden" name="acao" value="mapa">
  <p class="sub">Em qual categoria do site entra cada categoria que vem na lista.</p>
  <?php foreach ($doSistema as $l): ?><label class="campo"><span><?= e($l['nome']) ?></span><select name="mapa[<?= md5($l['nome']) ?>]"><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $l['categoria_id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
  <button class="btn btn--p" type="submit">Salvar</button></form></details>
<?php endif; ?>
<?php rodape($u);
