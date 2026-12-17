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
<link rel="stylesheet" href="assets/painel.css?v=4">
<script src="assets/painel.js?v=4" defer></script>
</head>
<body class="<?= $u ? 'logado' : 'fora' ?>">
<?php if ($u): ?>
<header class="barra-topo">
  <a class="marca" href="index.php"><img src="../assets/logo-horizontal.svg" width="170" height="44" alt="Agropet Animais Amigos"><span>Painel</span></a>
  <nav class="menu" aria-label="Painel">
    <a href="index.php"<?= $ativo === 'produtos' ? ' aria-current="page"' : '' ?>>Produtos</a>
    <a href="ofertas.php"<?= $ativo === 'ofertas' ? ' aria-current="page"' : '' ?>>Ofertas</a>
    <a href="fotos.php"<?= $ativo === 'fotos' ? ' aria-current="page"' : '' ?>>Fotos</a>
    <a href="lista.php"<?= $ativo === 'lista' ? ' aria-current="page"' : '' ?>>Atualizar lista</a>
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

/** Navegação de páginas. $url recebe ['pag' => n]. */
function paginas(int $pag, int $pags, callable $url): string
{
    if ($pags < 2) return '';
    $a = fn(int $n, string $t) => $n < 1 || $n > $pags ? '<span></span>' : '<a class="btn btn--c" href="' . e($url(['pag' => $n > 1 ? $n : ''])) . '">' . $t . '</a>';
    return '<nav class="paginas" aria-label="Páginas">' . $a($pag - 1, '← Anterior') . "<span>$pag de $pags</span>" . $a($pag + 1, 'Próxima →') . '</nav>';
}

/** Janela para escolher uma foto já enviada (aberta pelo painel.js). */
function galeria_html(): void
{
    echo '<dialog class="galeria" id="galeria" aria-labelledby="galTit"><div class="galeria__topo"><h2 id="galTit">Usar foto já salva</h2><button class="btn-ic" type="button" data-fecha aria-label="Fechar">×</button></div><p class="sub">Bom para o mesmo produto em outro tamanho. As mais parecidas vêm primeiro.</p><input type="search" id="galBusca" placeholder="Buscar pelo nome ou código" aria-label="Buscar foto"><div class="galeria__grade" id="galGrade"></div></dialog>';
}

function rodape(?array $u = null): void
{
    ?></main>
<?php if ($u): ?>
<nav class="abas-baixo" aria-label="Atalhos do painel">
  <a href="index.php">Produtos</a>
  <a href="ofertas.php">Ofertas</a>
  <a href="fotos.php">Fotos</a>
  <a class="abas-baixo__novo" href="lista.php">Lista</a>
  <a href="conta.php">Conta</a>
</nav>
<?php endif; ?>
</body>
</html>
<?php
}
