<?php
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
inicia_painel(false);
if (usuario()) vai('index.php');

$erro = '';
$email = '';
if (post()) {
    confere_token();
    $email = texto($_POST['email'] ?? '', 120);
    $senha = (string) ($_POST['senha'] ?? '');
    if (bloqueado($email)) {
        $erro = 'Muitas tentativas seguidas. Espere 15 minutos e tente de novo.';
    } else {
        $u = um('SELECT * FROM usuarios WHERE email = ?', [mb_strtolower($email)]);
        if ($u && password_verify($senha, $u['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION = ['uid' => (int) $u['id'], 'ultimo' => time()];
            if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) exe('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
            exe('UPDATE usuarios SET ultimo_acesso = ? WHERE id = ?', [agora(), $u['id']]);
            vai('index.php');
        }
        registra_falha($email);
        $erro = 'E-mail ou senha não conferem.';
    }
}

topo('Entrar');
?>
<section class="cartao estreito entrar">
  <img class="entrar__logo" src="../assets/logo.svg" width="140" height="140" alt="Agropet Animais Amigos">
  <h1>Painel da loja</h1>
  <p class="sub">Cadastre produtos e publique as ofertas da semana.</p>
  <?php if ($erro): ?><p class="aviso aviso--erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <form method="post" class="form">
    <?= campo_token() ?>
    <label class="campo"><span>E-mail</span><input name="email" type="email" value="<?= e($email) ?>" required autocomplete="username" autofocus></label>
    <label class="campo"><span>Senha</span><input name="senha" type="password" required autocomplete="current-password"></label>
    <button class="btn btn--p btn--largo" type="submit">Entrar</button>
  </form>
  <p class="rodape-form"><a href="recuperar.php">Esqueci a senha</a></p>
</section>
<?php rodape();
