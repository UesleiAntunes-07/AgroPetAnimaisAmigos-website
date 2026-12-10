<?php
/* Cria uma senha nova usando o código de recuperação mostrado na instalação. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
inicia_painel(false);

$erro = '';
$novoCodigo = null;
$email = '';
if (post()) {
    confere_token();
    $email = texto($_POST['email'] ?? '', 120);
    $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['codigo'] ?? '')));
    $codigo = implode('-', str_split($codigo, 4));
    $senha = (string) ($_POST['senha'] ?? '');
    if (bloqueado($email)) {
        $erro = 'Muitas tentativas seguidas. Espere 15 minutos e tente de novo.';
    } elseif (mb_strlen($senha) < 10) {
        $erro = 'A senha nova precisa ter pelo menos 10 caracteres.';
    } else {
        $u = um('SELECT * FROM usuarios WHERE email = ?', [mb_strtolower($email)]);
        if ($u && $u['recuperacao_hash'] && password_verify($codigo, $u['recuperacao_hash'])) {
            $novoCodigo = implode('-', str_split(strtoupper(bin2hex(random_bytes(8))), 4));
            exe('UPDATE usuarios SET senha_hash = ?, recuperacao_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), password_hash($novoCodigo, PASSWORD_DEFAULT), $u['id']]);
        } else {
            registra_falha($email);
            $erro = 'E-mail ou código de recuperação não conferem.';
        }
    }
}

topo('Criar senha nova');
if ($novoCodigo): ?>
<section class="cartao estreito">
  <h1>Senha nova criada</h1>
  <p>O código antigo deixou de valer. Guarde este <b>código de recuperação novo</b>:</p>
  <p class="codigo-rec"><?= e($novoCodigo) ?></p>
  <a class="btn btn--p" href="entrar.php">Entrar com a senha nova</a>
</section>
<?php else: ?>
<section class="cartao estreito">
  <h1>Esqueci a senha</h1>
  <p class="sub">Use o código de recuperação que apareceu quando o painel foi instalado.</p>
  <?php if ($erro): ?><p class="aviso aviso--erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <form method="post" class="form" autocomplete="off">
    <?= campo_token() ?>
    <label class="campo"><span>E-mail</span><input name="email" type="email" value="<?= e($email) ?>" required autocomplete="username"></label>
    <label class="campo"><span>Código de recuperação</span><input name="codigo" required placeholder="XXXX-XXXX-XXXX-XXXX" autocapitalize="characters"></label>
    <label class="campo"><span>Senha nova <small>(mínimo 10 caracteres)</small></span><input name="senha" type="password" required minlength="10" autocomplete="new-password"></label>
    <button class="btn btn--p btn--largo" type="submit">Criar senha nova</button>
  </form>
  <p class="rodape-form"><a href="entrar.php">Voltar para o login</a></p>
</section>
<?php endif;
rodape();
