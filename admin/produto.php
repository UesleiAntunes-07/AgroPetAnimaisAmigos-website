<?php
/* Cadastro e edição de produto. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
require __DIR__ . '/inc/imagem.php';
require __DIR__ . '/inc/lista.php';
$u = inicia_painel();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$dup = (int) ($_GET['duplicar'] ?? 0);
$erros = [];
$planilha = false; // produto que vem da lista do sistema da loja
$vazio = ['id' => 0, 'codigo' => '', 'nome' => '', 'descricao' => '', 'categoria_id' => '', 'pet' => '', 'foto' => null, 'selo' => '', 'variacao' => '',
    'unidade' => 'un', 'passo' => 1, 'promo_ate' => '', 'destaque' => 0, 'esgotado' => 0, 'consulta' => 0, 'ativo' => 1, 'ordem' => 0, 'origem' => 'manual', 'sincronizado_em' => null];

if ($id) {
    $p = um('SELECT * FROM produtos WHERE id = ?', [$id]);
    if (!$p) { avisa('Esse produto não existe mais.', 'erro'); vai('index.php'); }
    $ops = opcoes_de($id);
    $planilha = $p['origem'] === 'planilha';
} elseif ($dup && ($orig = um('SELECT * FROM produtos WHERE id = ?', [$dup]))) {
    $p = array_merge($orig, ['id' => 0, 'codigo' => proximo_codigo(), 'nome' => $orig['nome'] . ' (cópia)', 'origem' => 'manual', 'externo_id' => null, 'sincronizado_em' => null, 'nome_loja' => null, 'na_lista' => 1]);
    $ops = array_map(fn($o) => array_merge($o, ['id' => 0, 'codigo' => null, 'loja_codigo' => null]), opcoes_de($dup));
} else {
    $p = $vazio + ['codigo' => proximo_codigo()];
    $p['codigo'] = proximo_codigo();
    $ops = [['id' => 0, 'nome' => '', 'codigo' => '', 'preco' => null, 'promo' => null, 'estoque' => null]];
}

if (post()) {
    confere_token();
    $antes = $p; $daLista = [];
    foreach ($ops as $o) if (!empty($o['loja_codigo'])) $daLista[(int) $o['id']] = $o;
    $p = array_merge($p, [
        'nome' => texto($_POST['nome'] ?? '', 140),
        'codigo' => texto($_POST['codigo'] ?? '', 40),
        'descricao' => texto($_POST['descricao'] ?? '', 1500),
        'categoria_id' => (int) ($_POST['categoria_id'] ?? 0) ?: null,
        'pet' => implode(',', array_intersect(['cao', 'gato'], (array) ($_POST['pet'] ?? []))),
        'selo' => texto($_POST['selo'] ?? '', 30),
        'variacao' => texto($_POST['variacao'] ?? '', 30),
        'unidade' => ($_POST['unidade'] ?? '') === 'kg' ? 'kg' : 'un',
        'promo_ate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['promo_ate'] ?? '')) ? $_POST['promo_ate'] : null,
        'destaque' => isset($_POST['destaque']) ? 1 : 0,
        'esgotado' => isset($_POST['esgotado']) ? 1 : 0,
        'consulta' => isset($_POST['consulta']) ? 1 : 0,
        'ativo' => isset($_POST['ativo']) ? 1 : 0,
        'ordem' => (int) ($_POST['ordem'] ?? 0),
    ]);
    $p['passo'] = $p['unidade'] === 'kg' ? max(0.1, min(5, (float) str_replace(',', '.', (string) ($_POST['passo'] ?? '0.5')))) : 1;

    $ops = [];
    foreach ((array) ($_POST['op'] ?? []) as $l) {
        $l = (array) $l;
        $linha = ['id' => (int) ($l['id'] ?? 0), 'nome' => texto($l['nome'] ?? '', 40), 'codigo' => texto($l['codigo'] ?? '', 60),
            'preco' => le_valor($l['preco'] ?? ''), 'promo' => le_valor($l['promo'] ?? ''), 'estoque' => le_valor($l['estoque'] ?? '')];
        if ($linha['nome'] === '' && $linha['preco'] === null && $linha['promo'] === null && $linha['codigo'] === '') continue;
        // preço, estoque e código do que vem da lista só mudam pela lista
        if ($l = $daLista[$linha['id']] ?? null) { $linha = array_merge($linha, ['preco' => (float) $l['preco'], 'estoque' => $l['estoque'] === null ? null : (float) $l['estoque'], 'codigo' => (string) $l['codigo'], 'loja_codigo' => $l['loja_codigo']]); unset($daLista[$linha['id']]); }
        $ops[] = $linha;
    }

    if (!$ops && $p['consulta']) $ops[] = ['id' => 0, 'nome' => '', 'codigo' => '', 'preco' => 0.0, 'promo' => null, 'estoque' => null];
    foreach ($daLista as $l) $ops[] = array_merge($l, ['preco' => (float) $l['preco'], 'promo' => null, 'estoque' => $l['estoque'] === null ? null : (float) $l['estoque'], 'codigo' => (string) $l['codigo']]);
    if ($planilha) {
        $auto = nome_bonito((string) $p['nome_loja']);
        if ($p['nome'] === '') $p['nome'] = $auto; // apagou o nome: volta ao da lista
        $p['nome_manual'] = $p['nome'] === $auto ? 0 : 1;
        if ((int) $p['categoria_id'] !== (int) $antes['categoria_id']) $p['cat_manual'] = 1;
        $p['codigo'] = $antes['codigo'];
    }
    if ($p['nome'] === '') $erros[] = 'Escreva o nome do produto.';
    if (!$ops) $erros[] = 'Coloque o preço do produto.';
    foreach ($ops as $i => $o) {
        $n = count($ops) > 1 ? ' na opção ' . ($o['nome'] ?: ($i + 1)) : '';
        if (count($ops) > 1 && $o['nome'] === '') $erros[] = 'Dê um nome para cada opção (ex.: 1 kg, 15 kg ou Frango).';
        if (!$p['consulta'] && (!$o['preco'] || $o['preco'] <= 0)) $erros[] = "Falta o preço$n.";
        if ($o['promo'] !== null && $o['preco'] && $o['promo'] >= $o['preco']) $erros[] = "O preço de oferta$n precisa ser menor que o preço normal.";
        if ($o['estoque'] !== null && $o['estoque'] < 0) $erros[] = "O estoque$n não pode ser negativo.";
    }
    if (!$planilha && $p['codigo'] !== '' && um('SELECT id FROM produtos WHERE codigo = ? AND id <> ?', [$p['codigo'], $id])) $erros[] = 'Esse código já é de outro produto. Se ele não aparece na lista, está em Produtos → Guardados, sem estoque.';
    if ($p['categoria_id'] && !um('SELECT id FROM categorias WHERE id = ?', [$p['categoria_id']])) $p['categoria_id'] = null;
    if (!$erros && $p['consulta']) foreach ($ops as &$o) { $o['preco'] = $o['preco'] ?? 0; } unset($o);

    $fotoNova = null; $usar = (string) ($_POST['foto_usar'] ?? '');
    if ($usar !== '' && !um('SELECT id FROM produtos WHERE foto = ?', [$usar])) $usar = '';
    if (!$erros && !empty($_FILES['foto']['name'])) {
        try { $fotoNova = salva_foto($_FILES['foto']); } catch (RuntimeException $ex) { $erros[] = $ex->getMessage(); }
    }

    if (!$erros) {
        $fotoVelha = $p['foto'];
        if ($fotoNova) $p['foto'] = $fotoNova;
        elseif ($usar !== '') $p['foto'] = $usar;
        elseif (isset($_POST['remover_foto'])) $p['foto'] = null;
        $campos = [$p['codigo'] ?: null, $p['nome'], $p['descricao'] ?: null, $p['categoria_id'], $p['pet'], $p['foto'], $p['selo'] ?: null, $p['variacao'] ?: null, $p['unidade'], $p['passo'], $p['promo_ate'], $p['destaque'], $p['esgotado'], $p['consulta'], $p['ativo'], $p['ordem'], agora()];
        db()->beginTransaction();
        try {
            if ($id) {
                exe('UPDATE produtos SET codigo=?, nome=?, descricao=?, categoria_id=?, pet=?, foto=?, selo=?, variacao=?, unidade=?, passo=?, promo_ate=?, destaque=?, esgotado=?, consulta=?, ativo=?, ordem=?, atualizado_em=? WHERE id=?', [...$campos, $id]);
            } else {
                exe('INSERT INTO produtos (codigo, nome, descricao, categoria_id, pet, foto, selo, variacao, unidade, passo, promo_ate, destaque, esgotado, consulta, ativo, ordem, atualizado_em, criado_em, origem) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$campos, agora(), 'manual']);
                $id = (int) db()->lastInsertId();
            }
            if ($planilha) exe('UPDATE produtos SET nome_manual = ?, cat_manual = ? WHERE id = ?', [$p['nome_manual'], $p['cat_manual'], $id]);
            grava_opcoes($id, $ops);
            db()->commit();
        } catch (Throwable $ex) {
            db()->rollBack();
            if ($fotoNova) @unlink(UPLOADS_DIR . '/' . $fotoNova);
            throw $ex;
        }
        if ($fotoVelha && $fotoVelha !== $p['foto']) apaga_foto($fotoVelha);
        marca_catalogo();
        avisa($p['ativo'] ? "“{$p['nome']}” salvo e publicado no site." : "“{$p['nome']}” salvo. Ele está pausado e não aparece no site.");
        vai(isset($_POST['e_novo']) ? 'produto.php' : 'index.php');
    } elseif ($fotoNova) {
        @unlink(UPLOADS_DIR . '/' . $fotoNova);
    }
}

$cats = categorias();
$pets = explode(',', (string) $p['pet']);
$titulo = $id ? 'Editar produto' : 'Novo produto';
topo($titulo, $u, 'produtos');
$campoOp = function (int $i, array $o): string {
    $v = fn($k) => e($o[$k] ?? '');
    $trava = !empty($o['loja_codigo']) ? ' readonly class="travado"' : '';
    return '<div class="op" data-op>
      <input type="hidden" name="op[' . $i . '][id]" value="' . (int) ($o['id'] ?? 0) . '">
      <label class="campo op__nome"><span>Opção</span><input name="op[' . $i . '][nome]" value="' . $v('nome') . '" maxlength="40" placeholder="Ex.: 15 kg"></label>
      <label class="campo"><span>Preço</span><input name="op[' . $i . '][preco]" value="' . e(preco_br($o['preco'] ?? null)) . '"' . $trava . ' inputmode="decimal" placeholder="0,00"></label>
      <label class="campo"><span>Oferta</span><input name="op[' . $i . '][promo]" value="' . e(preco_br($o['promo'] ?? null)) . '" inputmode="decimal" placeholder="opcional"></label>
      <label class="campo"><span>Estoque</span><input name="op[' . $i . '][estoque]" value="' . e(num_br($o['estoque'] ?? null)) . '"' . $trava . ' inputmode="decimal" placeholder="opcional"></label>
      <label class="campo op__cod"><span>Código de barras / SKU</span><input name="op[' . $i . '][codigo]" value="' . $v('codigo') . '"' . $trava . ' maxlength="60" placeholder="opcional"></label>
      ' . ($trava ? '<p class="sub op__nota">Preço e estoque vêm da lista</p>' : '<button class="op__tirar" type="button" data-tira-op aria-label="Remover esta opção">Remover</button>') . '
    </div>';
};
?>
<div class="cab-pag">
  <div><a class="voltar" href="index.php">← Produtos</a><h1><?= $titulo ?></h1></div>
  <?php if ($id): ?><a class="btn btn--c" href="produto.php?duplicar=<?= (int) $id ?>">Duplicar</a><?php endif; ?>
</div>
<?php if ($erros): ?><div class="aviso aviso--erro" role="alert"><?php foreach ($erros as $er) echo '<p>' . e($er) . '</p>'; ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="form form-produto" id="formProduto" novalidate>
  <?= campo_token() ?>
  <input type="hidden" name="id" value="<?= (int) $id ?>">

  <section class="cartao">
    <h2>Foto</h2>
    <div class="foto-campo">
      <div class="foto-prev" id="fotoPrev">
        <?php if ($p['foto']): ?><img src="uploads/<?= e($p['foto']) ?>" alt="Foto atual"><?php else: ?><span>Sem foto</span><?php endif; ?>
      </div>
      <div class="foto-acoes">
        <label class="btn btn--v"><input type="file" name="foto" id="foto" accept="image/jpeg,image/png,image/webp" hidden>Escolher foto</label>
        <label class="btn btn--c so-toque"><input type="file" id="fotoCam" accept="image/*" capture="environment" hidden>Tirar foto</label>
        <button class="btn btn--c" type="button" id="fotoSalva">Usar já salva</button><input type="hidden" name="foto_usar" id="fotoUsar" value="">
        <p class="sub">JPG, PNG ou WebP. Fundo claro e o produto centralizado ficam melhores no site.</p>
        <?php if ($p['foto']): ?><label class="check"><input type="checkbox" name="remover_foto"> Remover a foto atual</label><?php endif; ?>
      </div>
    </div>
  </section>

  <section class="cartao">
    <h2>Informações</h2>
    <label class="campo"><span>Nome do produto</span><input name="nome" value="<?= e($p['nome']) ?>" <?= $planilha ? '' : ' required' ?> maxlength="140" placeholder="Ex.: Ração Premium Cães Adultos"></label>
    <?php if ($planilha): ?><p class="sub">No sistema da loja: <b><?= e($p['nome_loja']) ?></b>. Pode trocar à vontade que a lista não desfaz. Se apagar, volta ao nome automático.</p><?php endif; ?>
    <div class="grade2">
      <label class="campo"><span>Categoria</span>
        <select name="categoria_id"><option value="">Sem categoria</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $p['categoria_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="campo"><span>Código no site</span><input name="codigo" value="<?= e($p['codigo']) ?>" maxlength="40"<?= $planilha ? ' readonly class="travado"' : '' ?>></label>
    </div>
    <fieldset class="campo"><legend>Para quem</legend>
      <div class="opcoes-linha">
        <label class="check"><input type="checkbox" name="pet[]" value="cao"<?= in_array('cao', $pets, true) ? ' checked' : '' ?>> Cães</label>
        <label class="check"><input type="checkbox" name="pet[]" value="gato"<?= in_array('gato', $pets, true) ? ' checked' : '' ?>> Gatos</label>
      </div>
    </fieldset>
    <label class="campo"><span>Descrição <small>(opcional)</small></span><textarea name="descricao" maxlength="1500" rows="3" placeholder="Para que serve, sabor, indicação..."><?= e($p['descricao']) ?></textarea></label>
    <label class="campo"><span>Selo <small>(opcional, aparece na foto)</small></span><input name="selo" value="<?= e($p['selo']) ?>" maxlength="30" placeholder="Ex.: Mais vendido" list="selos"></label>
    <datalist id="selos"><option value="Mais vendido"><option value="Favorito"><option value="Novidade"><option value="Últimas unidades"></datalist>
  </section>

  <section class="cartao">
    <h2>Preço, opções e estoque</h2>
    <p class="sub">Um produto pode ter vários tamanhos ou sabores, cada um com seu preço. O estoque é opcional: se chegar a zero, a opção aparece como esgotada no site.</p>
    <label class="campo"><span>Tipo de opção <small>(se tiver mais de uma)</small></span><input name="variacao" value="<?= e($p['variacao']) ?>" maxlength="30" placeholder="Ex.: Tamanho, Sabor" list="variacoes"></label>
    <datalist id="variacoes"><option value="Tamanho"><option value="Sabor"><option value="Peso"><option value="Cor"></datalist>
    <div class="ops" id="ops">
      <?php foreach (array_values($ops) as $i => $o) echo $campoOp($i, $o); ?>
    </div>
    <template id="modeloOp"><?= $campoOp(999, []) ?></template>
    <button class="btn btn--c" type="button" id="maisOp">+ Adicionar tamanho ou sabor</button>
    <div class="grade2 venda">
      <label class="campo"><span>Vendido por</span>
        <select name="unidade" id="unidade"><option value="un"<?= $p['unidade'] !== 'kg' ? ' selected' : '' ?>>Unidade</option><option value="kg"<?= $p['unidade'] === 'kg' ? ' selected' : '' ?>>Quilo (granel)</option></select>
      </label>
      <label class="campo" id="campoPasso"<?= $p['unidade'] === 'kg' ? '' : ' hidden' ?>><span>De quanto em quanto (kg)</span><input name="passo" value="<?= e(num_br($p['passo'])) ?>" inputmode="decimal"></label>
    </div>
  </section>

  <section class="cartao">
    <h2>Oferta</h2>
    <p class="sub">A oferta aparece no site enquanto houver preço de oferta e a data não tiver passado. Sem data, vale até você tirar.</p>
    <label class="campo"><span>Oferta válida até</span><input type="date" name="promo_ate" id="promoAte" value="<?= e($p['promo_ate'] ?? '') ?>"></label>
    <div class="opcoes-linha">
      <button class="chip" type="button" data-data="<?= e(proximo_dia(6)) ?>">Até sábado</button>
      <button class="chip" type="button" data-data="<?= e(proximo_dia(0)) ?>">Até domingo</button>
      <button class="chip" type="button" data-data="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>">Por 7 dias</button>
      <button class="chip" type="button" data-data="">Sem data</button>
    </div>
  </section>

  <section class="cartao">
    <h2>No site</h2>
    <label class="check grande"><input type="checkbox" name="ativo"<?= $p['ativo'] ? ' checked' : '' ?>> <span><b>Pode aparecer no site</b><small><?= $planilha ? 'Sai sozinho quando acabar o estoque. Desmarque para esconder sempre' : 'Aparece na vitrine do site' ?></small></span></label>
    <label class="check grande"><input type="checkbox" name="destaque"<?= $p['destaque'] ? ' checked' : '' ?>> <span><b>Destaque</b><small>Aparece entre os primeiros</small></span></label>
    <label class="check grande"><input type="checkbox" name="esgotado"<?= $p['esgotado'] ? ' checked' : '' ?>> <span><b>Esgotado</b><small>Fica no site, mas não dá para pôr no carrinho</small></span></label>
    <label class="check grande"><input type="checkbox" name="consulta"<?= $p['consulta'] ? ' checked' : '' ?>> <span><b>Preço sob consulta</b><small>Mostra "Consultar" no lugar do preço (ex.: medicamentos)</small></span></label>
    <label class="campo curto"><span>Ordem <small>(menor aparece antes)</small></span><input name="ordem" type="number" value="<?= (int) $p['ordem'] ?>" min="-999" max="999"></label>
    <?php if ($p['origem'] === 'integracao'): ?><p class="sub">Veio da integração<?= $p['sincronizado_em'] ? ', atualizado em ' . e(date('d/m H:i', strtotime((string) $p['sincronizado_em']))) : '' ?>. Foto, descrição e oferta continuam sendo suas.</p><?php endif; ?>
  </section>

  <div class="barra-salvar">
    <button class="btn btn--p btn--largo" type="submit">Salvar</button>
    <?php if (!$id): ?><button class="btn btn--c" type="submit" name="e_novo" value="1">Salvar e cadastrar outro</button><?php endif; ?>
  </div>
</form>

<?php if ($id && !($planilha && $p['na_lista'])): ?>
<details class="confirma-inline excluir">
  <summary class="btn btn--perigo-claro">Excluir produto</summary>
  <form method="post" action="acoes.php">
    <?= campo_token() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $id ?>">
    <p>Excluir “<?= e($p['nome']) ?>”? Ele sai do site e do painel, e não dá para desfazer. Para tirar só do site, desmarque “Pode aparecer no site”.</p>
    <button class="btn btn--perigo" type="submit">Sim, excluir</button>
  </form>
</details>
<?php endif;
galeria_html();
rodape($u);
