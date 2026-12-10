<?php
/* Cabeçalho e rodapé das páginas do painel. */
declare(strict_types=1);

function topo(string $titulo, ?array $u = null, string $ativo = ''): void
{
    $aviso = pega_aviso();
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1f2a1a">
<title><?= e($titulo) ?> · Painel Agropet</title>
<link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400..1000&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/painel.css?v=1">
<script src="assets/painel.js?v=1" defer></script>
</head>
<body class="<?= $u ? 'logado' : 'fora' ?>">
<?php if ($u): ?>
<header class="barra-topo">
  <a class="marca" href="index.php"><img src="../assets/logo-horizontal.svg" width="170" height="44" alt="Agropet Animais Amigos"><span>Painel</span></a>
  <nav class="menu" aria-label="Painel">
    <a href="index.php"<?= $ativo === 'produtos' ? ' aria-current="page"' : '' ?>>Produtos</a>
    <a href="categorias.php"<?= $ativo === 'categorias' ? ' aria-current="page"' : '' ?>>Categorias</a>
    <a href="conta.php"<?= $ativo === 'conta' ? ' aria-current="page"' : '' ?>>Conta</a>
    <a class="menu__site" href="../#ofertas" target="_blank" rel="noopener">Ver o site</a>
  </nav>
</header>
<?php endif; ?>
<main class="pagina">
<?php if ($aviso): ?><p class="aviso aviso--<?= e($aviso[0]) ?>" role="status"><?= e($aviso[1]) ?></p><?php endif; ?>
<?php
}

function rodape(?array $u = null): void
{
    ?></main>
<?php if ($u): ?>
<nav class="abas-baixo" aria-label="Atalhos do painel">
  <a href="index.php">Produtos</a>
  <a class="abas-baixo__novo" href="produto.php">+ Novo</a>
  <a href="conta.php">Conta</a>
</nav>
<?php endif; ?>
</body>
</html>
<?php
}
