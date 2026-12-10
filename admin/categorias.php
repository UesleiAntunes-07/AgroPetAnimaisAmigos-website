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
    } elseif ($acao === 'excluir' && $id) {
        $n = um('SELECT COUNT(*) n FROM produtos WHERE categoria_id = ?', [$id]);
        if ((int) $n['n'] > 0) avisa('Essa categoria tem produtos. Mude os produtos de categoria antes de excluir.', 'erro');
        else { exe('DELETE FROM categorias WHERE id = ?', [$id]); avisa('Categoria excluída.'); }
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
<?php rodape($u);
