<?php
/* Liga/desliga a integração e mostra como usá-la. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/produtos.php';
require __DIR__ . '/inc/integracao.php';
$u = inicia_painel();

$chaveNova = null;
if (post()) {
    confere_token();
    if (($_POST['acao'] ?? '') === 'ligar') {
        $chaveNova = 'agp_' . bin2hex(random_bytes(24));
        salva_ajuste('integracao_chave', hash('sha256', $chaveNova));
    } elseif (($_POST['acao'] ?? '') === 'desligar') {
        salva_ajuste('integracao_chave', null);
        avisa('Integração desligada. A chave antiga deixou de funcionar.');
        vai('integracao.php');
    }
}
$ultima = json_decode((string) ajuste('integracao_ultima', ''), true);
$url = url_base() . '/api/importar.php';
topo('Integração', $u, 'conta');
?>
<div class="cab-pag"><div><a class="voltar" href="conta.php">← Conta</a><h1>Integração</h1>
<p class="sub">Permite que outro sistema (por exemplo, o da loja) mande preço e estoque direto para cá, usando o código de barras ou SKU de cada opção.</p></div></div>

<section class="cartao">
  <h2>Situação: <?= integracao_ligada() ? '<span class="selo selo--verde">ligada</span>' : '<span class="selo selo--cinza">desligada</span>' ?></h2>
  <?php if ($chaveNova): ?>
    <p>Copie a chave abaixo e guarde num lugar seguro. Ela <b>não aparece de novo</b>; se perder, é só gerar outra.</p>
    <p class="codigo-rec codigo-rec--chave"><?= e($chaveNova) ?></p>
  <?php endif; ?>
  <ul class="regras">
    <li>Atualiza só <b>preço normal e estoque</b> das opções que tiverem o mesmo código.</li>
    <li>Nunca mexe em foto, descrição, preço de oferta ou no que está publicado.</li>
    <li>Produto novo entra <b>pausado</b>, para você revisar antes de aparecer no site.</li>
  </ul>
  <?php if ($ultima): ?><p class="sub">Última atualização: <?= e(date('d/m/Y H:i', strtotime($ultima['quando']))) ?> · <?= (int) $ultima['atualizados'] ?> atualizados, <?= (int) $ultima['criados'] ?> novos, <?= (int) $ultima['ignorados'] ?> ignorados.</p><?php endif; ?>
  <form method="post" class="linha-botoes">
    <?= campo_token() ?>
    <?php if (integracao_ligada()): ?>
      <button class="btn btn--c" type="submit" name="acao" value="ligar">Gerar chave nova</button>
      <button class="btn btn--perigo-claro" type="submit" name="acao" value="desligar">Desligar</button>
    <?php else: ?>
      <button class="btn btn--p" type="submit" name="acao" value="ligar">Ligar e gerar chave</button>
    <?php endif; ?>
  </form>
</section>

<details class="cartao tecnico">
  <summary><h2>Para quem for programar a integração</h2></summary>
  <p>Endereço: <code><?= e($url) ?></code></p>
  <p>Método <code>POST</code>, cabeçalho <code>Authorization: Bearer &lt;chave&gt;</code> e corpo JSON:</p>
  <pre>{
  "itens": [
    { "codigo": "7891234567890", "nome": "Ração X 15 kg", "preco": 229.90, "estoque": 12 }
  ]
}</pre>
  <p>Resposta: <code>{"ok": true, "atualizados": 1, "criados": 0, "ignorados": 0, "erros": []}</code>. Até 5.000 itens por envio. Se der erro no meio, nada é alterado.</p>
</details>
<?php rodape($u);
