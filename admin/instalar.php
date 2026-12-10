<?php
/* =========================================================
   Instalação do painel (roda uma vez só).
   Cria as tabelas, o primeiro acesso e o arquivo config.php.
   Depois de instalado, esta página fica bloqueada.
   ========================================================= */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/banco.php';
require __DIR__ . '/inc/layout.php';

cabecalhos_seguros();
inicia_sessao();

if (instalado()) {
    topo('Painel já instalado');
    echo '<section class="cartao estreito"><h1>O painel já está instalado</h1><p>Por segurança, a instalação só roda uma vez.</p><a class="btn btn--p" href="entrar.php">Ir para o login</a></section>';
    rodape();
    exit;
}

// O modo "arquivo local" só existe no computador de quem desenvolve. Na internet,
// só instala quem souber os dados do banco MySQL da hospedagem.
$local = in_array(ip(), ['127.0.0.1', '::1'], true);
$erros = [];
$v = ['driver' => 'mysql', 'db_host' => 'localhost', 'db_nome' => '', 'db_usuario' => '', 'nome' => '', 'email' => ''];
$codigo = null;

if (post()) {
    confere_token();
    foreach ($v as $k => $_) $v[$k] = texto($_POST[$k] ?? '', 120);
    $senhaDb = (string) ($_POST['db_senha'] ?? '');
    $senha = (string) ($_POST['senha'] ?? '');
    $driver = $v['driver'] === 'sqlite' && $local ? 'sqlite' : 'mysql';

    if ($v['nome'] === '') $erros[] = 'Escreva o seu nome.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'O e-mail não parece válido.';
    if (mb_strlen($senha) < 10) $erros[] = 'A senha precisa ter pelo menos 10 caracteres.';
    if ($senha !== (string) ($_POST['senha2'] ?? '')) $erros[] = 'As duas senhas estão diferentes.';
    if ($driver === 'mysql' && ($v['db_nome'] === '' || $v['db_usuario'] === '')) $erros[] = 'Preencha o nome e o usuário do banco de dados (estão no painel da Hostinger, em Bancos de dados).';

    if (!$erros) {
        $config = ['driver' => $driver];
        if ($driver === 'sqlite') {
            if (!is_dir(ADMIN_DIR . '/dados')) mkdir(ADMIN_DIR . '/dados', 0750, true);
            file_put_contents(ADMIN_DIR . '/dados/.htaccess', "Require all denied\n");
            $config['sqlite_arquivo'] = 'dados/agropet.sqlite';
        } else {
            $config += ['db_host' => $v['db_host'] ?: 'localhost', 'db_porta' => 3306, 'db_nome' => $v['db_nome'], 'db_usuario' => $v['db_usuario'], 'db_senha' => $senhaDb];
        }
        try {
            $op = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
            $pdo = $driver === 'sqlite'
                ? new PDO('sqlite:' . ADMIN_DIR . '/' . $config['sqlite_arquivo'], null, null, $op)
                : new PDO(sprintf('mysql:host=%s;port=3306;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_nome']), $config['db_usuario'], $senhaDb, $op);
            if ($driver === 'sqlite') $pdo->exec('PRAGMA foreign_keys = ON');
            cria_tabelas($pdo, $driver);
            categorias_iniciais($pdo);
            $codigo = implode('-', str_split(strtoupper(bin2hex(random_bytes(8))), 4));
            $st = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, recuperacao_hash, criado_em) VALUES (?, ?, ?, ?, ?)');
            $st->execute([$v['nome'], mb_strtolower($v['email']), password_hash($senha, PASSWORD_DEFAULT), password_hash($codigo, PASSWORD_DEFAULT), agora()]);
            $config['chave_app'] = bin2hex(random_bytes(16));
            $php = "<?php\n// Gerado pela instalação em " . agora() . ". Não envie este arquivo para o GitHub.\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents(CONFIG_ARQ, $php, LOCK_EX) === false) throw new RuntimeException('Não consegui gravar o arquivo config.php. Confira a permissão da pasta admin.');
            @chmod(CONFIG_ARQ, 0640);
        } catch (Throwable $ex) {
            $codigo = null;
            $msg = $ex->getMessage();
            $erros[] = str_contains($msg, 'Access denied') ? 'O banco recusou o usuário ou a senha. Confira os dados em Bancos de dados, na Hostinger.'
                : (str_contains($msg, 'Unknown database') ? 'Esse banco de dados não existe. Confira o nome completo (ele costuma começar com u123456789_).'
                : 'Não deu para concluir: ' . $msg);
        }
    }
}

topo('Instalar o painel');
if ($codigo): ?>
<section class="cartao estreito">
  <h1>Pronto, painel instalado</h1>
  <p>Guarde o <b>código de recuperação</b> abaixo num lugar seguro. Ele é a única forma de criar uma senha nova se ela for esquecida, e não aparece de novo.</p>
  <p class="codigo-rec"><?= e($codigo) ?></p>
  <a class="btn btn--p" href="entrar.php">Entrar no painel</a>
</section>
<?php else: ?>
<section class="cartao estreito">
  <h1>Instalar o painel</h1>
  <p class="sub">Isso é feito uma vez só, logo depois de enviar os arquivos para a hospedagem.</p>
  <?php if ($erros): ?><div class="aviso aviso--erro" role="alert"><?php foreach ($erros as $er) echo '<p>' . e($er) . '</p>'; ?></div><?php endif; ?>
  <form method="post" class="form" autocomplete="off">
    <?= campo_token() ?>
    <fieldset>
      <legend>1. Banco de dados</legend>
      <?php if ($local): ?>
      <label class="campo"><span>Tipo</span>
        <select name="driver" id="driver">
          <option value="mysql"<?= $v['driver'] !== 'sqlite' ? ' selected' : '' ?>>MySQL (Hostinger)</option>
          <option value="sqlite"<?= $v['driver'] === 'sqlite' ? ' selected' : '' ?>>Arquivo local (só para teste)</option>
        </select>
      </label>
      <?php else: ?><input type="hidden" name="driver" value="mysql"><p class="sub">Use os dados do banco criado em <b>Bancos de dados</b>, no painel da Hostinger.</p><?php endif; ?>
      <div data-mysql>
        <label class="campo"><span>Servidor</span><input name="db_host" value="<?= e($v['db_host']) ?>"></label>
        <label class="campo"><span>Nome do banco</span><input name="db_nome" value="<?= e($v['db_nome']) ?>" placeholder="u123456789_agropet"></label>
        <label class="campo"><span>Usuário do banco</span><input name="db_usuario" value="<?= e($v['db_usuario']) ?>" placeholder="u123456789_painel"></label>
        <label class="campo"><span>Senha do banco</span><input name="db_senha" type="password"></label>
      </div>
    </fieldset>
    <fieldset>
      <legend>2. Seu acesso ao painel</legend>
      <label class="campo"><span>Seu nome</span><input name="nome" value="<?= e($v['nome']) ?>" required maxlength="80" autocomplete="name"></label>
      <label class="campo"><span>E-mail</span><input name="email" type="email" value="<?= e($v['email']) ?>" required autocomplete="email"></label>
      <label class="campo"><span>Senha <small>(mínimo 10 caracteres)</small></span><input name="senha" type="password" required minlength="10" autocomplete="new-password"></label>
      <label class="campo"><span>Repita a senha</span><input name="senha2" type="password" required minlength="10" autocomplete="new-password"></label>
    </fieldset>
    <button class="btn btn--p btn--largo" type="submit">Instalar</button>
  </form>
</section>
<?php endif;
rodape();
