<?php
/* =========================================================
   Painel Agropet – núcleo: configuração, banco, sessão,
   proteção de formulários e funções de apoio.
   ========================================================= */
declare(strict_types=1);

define('ADMIN_DIR', dirname(__DIR__));
define('CONFIG_ARQ', ADMIN_DIR . '/config.php');
define('UPLOADS_DIR', ADMIN_DIR . '/uploads');
date_default_timezone_set('America/Sao_Paulo');

function cfg(string $chave, $padrao = null)
{
    static $c = null;
    if ($c === null) $c = is_file(CONFIG_ARQ) ? (require CONFIG_ARQ) : [];
    return $c[$chave] ?? $padrao;
}
function instalado(): bool { return is_file(CONFIG_ARQ); }

/* ---------- Banco ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $op = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if (cfg('driver') === 'sqlite') {
        $pdo = new PDO('sqlite:' . ADMIN_DIR . '/' . cfg('sqlite_arquivo', 'dados/agropet.sqlite'), null, null, $op);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', cfg('db_host', 'localhost'), (int) cfg('db_porta', 3306), cfg('db_nome'));
        $pdo = new PDO($dsn, cfg('db_usuario'), cfg('db_senha'), $op);
    }
    return $pdo;
}
function um(string $sql, array $p = []): ?array { $s = db()->prepare($sql); $s->execute($p); $r = $s->fetch(); return $r ?: null; }
function todos(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function exe(string $sql, array $p = []): int { $s = db()->prepare($sql); $s->execute($p); return $s->rowCount(); }
function agora(): string { return date('Y-m-d H:i:s'); }
function ajuste(string $chave, ?string $padrao = null): ?string { $r = um('SELECT valor FROM ajustes WHERE chave = ?', [$chave]); return $r['valor'] ?? $padrao; }
function salva_ajuste(string $chave, ?string $valor): void
{
    exe('DELETE FROM ajustes WHERE chave = ?', [$chave]);
    if ($valor !== null) exe('INSERT INTO ajustes (chave, valor) VALUES (?, ?)', [$chave, $valor]);
}

/* ---------- Cabeçalhos de segurança ---------- */
function cabecalhos_seguros(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Cache-Control: no-store');
}

/* ---------- Sessão ---------- */
function https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function inicia_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('agropet_painel');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    // expira após 8 horas sem uso
    if (isset($_SESSION['ultimo']) && time() - $_SESSION['ultimo'] > 8 * 3600) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['ultimo'] = time();
}
function usuario(): ?array
{
    if (empty($_SESSION['uid'])) return null;
    static $u = false;
    if ($u === false) $u = um('SELECT id, nome, email FROM usuarios WHERE id = ?', [$_SESSION['uid']]);
    return $u;
}
function exige_login(): array
{
    $u = usuario();
    if (!$u) vai('entrar.php');
    return $u;
}

/* ---------- Formulários (CSRF) ---------- */
function token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function campo_token(): string { return '<input type="hidden" name="_t" value="' . e(token()) . '">'; }
function confere_token(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_t'] ?? ''))) {
        http_response_code(400);
        exit('O formulário expirou. Volte, recarregue a página e tente de novo.');
    }
}
function post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

/* ---------- Tentativas de login ---------- */
function ip(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 45); }
function bloqueado(string $email): bool
{
    $desde = date('Y-m-d H:i:s', time() - 15 * 60);
    exe('DELETE FROM tentativas WHERE quando < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    // até 5 erros por e-mail e 10 por conexão a cada 15 minutos
    $porIp = um('SELECT COUNT(*) n FROM tentativas WHERE quando >= ? AND chave = ?', [$desde, 'ip:' . ip()]);
    $porEmail = um('SELECT COUNT(*) n FROM tentativas WHERE quando >= ? AND chave = ?', [$desde, 'email:' . mb_strtolower($email)]);
    return (int) $porIp['n'] >= 10 || (int) $porEmail['n'] >= 5;
}
function registra_falha(string $email): void
{
    exe('INSERT INTO tentativas (chave, quando) VALUES (?, ?)', ['ip:' . ip(), agora()]);
    if ($email !== '') exe('INSERT INTO tentativas (chave, quando) VALUES (?, ?)', ['email:' . mb_strtolower($email), agora()]);
}

/* ---------- Apoio ---------- */
function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function vai(string $url): never { header('Location: ' . $url); exit; }
function avisa(string $msg, string $tipo = 'ok'): void { $_SESSION['aviso'] = [$tipo, $msg]; }
function pega_aviso(): ?array { $a = $_SESSION['aviso'] ?? null; unset($_SESSION['aviso']); return $a; }
function dinheiro(?float $v): string { return $v === null ? '' : 'R$ ' . number_format($v, 2, ',', '.'); }
function preco_br($v): string { return $v === null || $v === '' ? '' : number_format((float) $v, 2, ',', ''); }
function num_br($v): string { return $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ','); }
/** Lê "59,90", "1.234,50" ou "59.90". Vazio vira null. */
function le_valor($v): ?float
{
    $v = trim((string) $v);
    if ($v === '') return null;
    $v = str_replace(['R$', ' '], '', $v);
    if (str_contains($v, ',')) $v = str_replace(['.', ','], ['', '.'], $v);
    return is_numeric($v) ? round((float) $v, 2) : null;
}
function texto($v, int $max): string { return mb_substr(trim((string) $v), 0, $max); }
function slug(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'õ' => 'o', 'ô' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string) $s, '-') ?: 'item';
}
function url_base(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (basename($dir) === 'api') $dir = dirname($dir);
    return (https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}
/** Data da próxima ocorrência do dia da semana (0 = domingo ... 6 = sábado), incluindo hoje. */
function proximo_dia(int $dia): string
{
    $hoje = (int) date('w');
    return date('Y-m-d', strtotime('+' . (($dia - $hoje + 7) % 7) . ' days'));
}

/* ---------- Início de toda página do painel ---------- */
function inicia_painel(bool $precisaLogin = true): ?array
{
    cabecalhos_seguros();
    if (!instalado()) vai('instalar.php');
    require_once __DIR__ . '/banco.php';
    migra();
    inicia_sessao();
    return $precisaLogin ? exige_login() : null;
}
