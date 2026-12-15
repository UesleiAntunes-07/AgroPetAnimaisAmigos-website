<?php
/* Conta: trocar senha, backup, integração e sair. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
$u = inicia_painel();

$erro = '';
if (post()) {
    confere_token();
    $atual = (string) ($_POST['atual'] ?? '');
    $nova = (string) ($_POST['nova'] ?? '');
    $l = um('SELECT senha_hash FROM usuarios WHERE id = ?', [$u['id']]);
    if (!password_verify($atual, $l['senha_hash'])) $erro = 'A senha atual não confere.';
    elseif (mb_strlen($nova) < 10) $erro = 'A senha nova precisa ter pelo menos 10 caracteres.';
    elseif ($nova !== (string) ($_POST['nova2'] ?? '')) $erro = 'As duas senhas novas estão diferentes.';
    else {
        exe('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        avisa('Senha trocada.');
        vai('conta.php');
    }
}
topo('Conta', $u, 'conta');
?>
<div class="cab-pag"><div><h1>Conta</h1><p class="sub"><?= e($u['nome']) ?> · <?= e($u['email']) ?></p></div></div>

<section class="cartao">
  <h2>Categorias</h2>
  <p class="sub">Escolha quais aparecem no site, quais ficam sob consulta e em que ordem.</p>
  <a class="btn btn--c" href="categorias.php">Abrir categorias</a>
</section>

<section class="cartao">
  <h2>Trocar senha</h2>
  <?php if ($erro): ?><p class="aviso aviso--erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <form method="post" class="form">
    <?= campo_token() ?>
    <input type="text" name="usuario" value="<?= e($u['email']) ?>" autocomplete="username" hidden>
    <label class="campo"><span>Senha atual</span><input name="atual" type="password" required autocomplete="current-password"></label>
    <label class="campo"><span>Senha nova <small>(mínimo 10 caracteres)</small></span><input name="nova" type="password" required minlength="10" autocomplete="new-password"></label>
    <label class="campo"><span>Repita a senha nova</span><input name="nova2" type="password" required minlength="10" autocomplete="new-password"></label>
    <button class="btn btn--p" type="submit">Trocar senha</button>
  </form>
</section>

<section class="cartao">
  <h2>Cópia de segurança</h2>
  <p class="sub">Baixa um arquivo com todos os produtos, opções e categorias. A Hostinger também faz backup da hospedagem.</p>
  <a class="btn btn--v" href="backup.php">Baixar cópia dos produtos</a>
</section>

<section class="cartao">
  <h2>Integração com o sistema da loja</h2>
  <p class="sub">Para quando houver um jeito de mandar produtos, preços e estoque de outro sistema direto para cá.</p>
  <a class="btn btn--c" href="integracao.php">Ver integração</a>
</section>

<form method="post" action="sair.php" class="cartao">
  <?= campo_token() ?>
  <button class="btn btn--perigo-claro" type="submit">Sair do painel</button>
</form>
<?php rodape($u);
