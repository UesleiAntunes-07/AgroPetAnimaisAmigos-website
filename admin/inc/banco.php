<?php
/* =========================================================
   Estrutura do banco. Usada pelo instalador.
   Pensada para integração futura com o sistema da loja:
   - cada OPÇÃO (tamanho/sabor) tem o próprio código (SKU ou código
     de barras), preço base e estoque: é o que um sistema externo manda;
   - foto, descrição, oferta e visibilidade ficam no PRODUTO e são
     decididos só pelo dono no painel, nunca sobrescritos pela integração;
   - origem / externo_id / sincronizado_em registram de onde veio cada dado.
   ========================================================= */
declare(strict_types=1);

function cria_tabelas(PDO $pdo, string $driver): void
{
    $mysql = $driver !== 'sqlite';
    $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $fim = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $sql = [
        "CREATE TABLE IF NOT EXISTS usuarios (
            id $id,
            nome VARCHAR(80) NOT NULL,
            email VARCHAR(120) NOT NULL UNIQUE,
            senha_hash VARCHAR(255) NOT NULL,
            recuperacao_hash VARCHAR(255) NULL,
            criado_em DATETIME NOT NULL,
            ultimo_acesso DATETIME NULL
        )$fim",
        "CREATE TABLE IF NOT EXISTS tentativas (
            id $id,
            chave VARCHAR(170) NOT NULL,
            quando DATETIME NOT NULL
        )$fim",
        "CREATE TABLE IF NOT EXISTS ajustes (
            chave VARCHAR(60) NOT NULL PRIMARY KEY,
            valor TEXT NULL
        )$fim",
        "CREATE TABLE IF NOT EXISTS categorias (
            id $id,
            slug VARCHAR(60) NOT NULL UNIQUE,
            nome VARCHAR(60) NOT NULL,
            ordem INT NOT NULL DEFAULT 0
        )$fim",
        "CREATE TABLE IF NOT EXISTS produtos (
            id $id,
            codigo VARCHAR(40) NULL,
            nome VARCHAR(140) NOT NULL,
            descricao TEXT NULL,
            categoria_id $fk NULL,
            pet VARCHAR(20) NOT NULL DEFAULT '',
            foto VARCHAR(200) NULL,
            selo VARCHAR(30) NULL,
            variacao VARCHAR(30) NULL,
            unidade VARCHAR(5) NOT NULL DEFAULT 'un',
            passo DECIMAL(6,2) NOT NULL DEFAULT 1,
            promo_ate DATE NULL,
            destaque TINYINT NOT NULL DEFAULT 0,
            esgotado TINYINT NOT NULL DEFAULT 0,
            consulta TINYINT NOT NULL DEFAULT 0,
            ativo TINYINT NOT NULL DEFAULT 1,
            ordem INT NOT NULL DEFAULT 0,
            origem VARCHAR(20) NOT NULL DEFAULT 'manual',
            externo_id VARCHAR(80) NULL,
            sincronizado_em DATETIME NULL,
            criado_em DATETIME NOT NULL,
            atualizado_em DATETIME NOT NULL,
            FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE SET NULL
        )$fim",
        "CREATE TABLE IF NOT EXISTS opcoes (
            id $id,
            produto_id $fk NOT NULL,
            nome VARCHAR(40) NOT NULL DEFAULT '',
            codigo VARCHAR(60) NULL,
            preco DECIMAL(10,2) NOT NULL DEFAULT 0,
            promo DECIMAL(10,2) NULL,
            estoque DECIMAL(10,2) NULL,
            ordem INT NOT NULL DEFAULT 0,
            externo_id VARCHAR(80) NULL,
            sincronizado_em DATETIME NULL,
            FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE
        )$fim",
    ];
    foreach ($sql as $s) $pdo->exec($s);
    foreach (['CREATE INDEX idx_opcoes_codigo ON opcoes (codigo)', 'CREATE INDEX idx_produtos_ativo ON produtos (ativo)', 'CREATE INDEX idx_tentativas ON tentativas (chave, quando)'] as $s) {
        try { $pdo->exec($s); } catch (PDOException $e) { /* índice já existe */ }
    }
}

function categorias_iniciais(PDO $pdo): void
{
    $n = (int) $pdo->query('SELECT COUNT(*) FROM categorias')->fetchColumn();
    if ($n) return;
    $st = $pdo->prepare('INSERT INTO categorias (slug, nome, ordem) VALUES (?, ?, ?)');
    foreach (['Rações', 'Petiscos', 'Higiene', 'Acessórios', 'Brinquedos', 'Saúde'] as $i => $nome) $st->execute([slug($nome), $nome, $i]);
}

/** Atualiza bancos já instalados. Cada passo roda uma vez só; repetir não faz mal. */
function migra(): void
{
    $v = (int) ajuste('versao_banco', '1');
    if ($v >= 2) return;
    $pdo = db();
    foreach ([
        'ALTER TABLE categorias ADD COLUMN no_site TINYINT NOT NULL DEFAULT 1',
        'ALTER TABLE categorias ADD COLUMN consulta TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE produtos ADD COLUMN nome_loja VARCHAR(200) NULL',
        'ALTER TABLE produtos ADD COLUMN nome_manual TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE produtos ADD COLUMN cat_manual TINYINT NOT NULL DEFAULT 0',
        'ALTER TABLE produtos ADD COLUMN na_lista TINYINT NOT NULL DEFAULT 1',
        'ALTER TABLE produtos ADD COLUMN subcategoria VARCHAR(80) NULL',
        'ALTER TABLE opcoes ADD COLUMN loja_codigo VARCHAR(40) NULL',
        'CREATE INDEX idx_opcoes_loja ON opcoes (loja_codigo)',
        'CREATE INDEX idx_opcoes_produto ON opcoes (produto_id)',
    ] as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) {
            if (!preg_match('/duplicate (column|key)|already exists/i', $e->getMessage())) throw $e;
        }
    }
    $mysql = cfg('driver') !== 'sqlite';
    $pdo->exec('CREATE TABLE IF NOT EXISTS categorias_loja (nome VARCHAR(100) NOT NULL PRIMARY KEY, categoria_id ' . ($mysql ? 'INT UNSIGNED' : 'INTEGER') . ' NULL)' . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
    salva_ajuste('versao_banco', '2');
}
