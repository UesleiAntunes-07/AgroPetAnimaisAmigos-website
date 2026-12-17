<?php
/* =========================================================
   Regras de produto: leitura, gravação e formato do catálogo.
   ========================================================= */
declare(strict_types=1);

function categorias(): array { return todos('SELECT * FROM categorias ORDER BY ordem, nome'); }
function opcoes_de(int $id): array { return todos('SELECT * FROM opcoes WHERE produto_id = ? ORDER BY ordem, id', [$id]); }

/** Oferta valendo hoje? (tem preço de oferta menor e a data não passou) */
function em_oferta(array $p, array $o): bool
{
    return $o['promo'] !== null && (float) $o['promo'] > 0 && (float) $o['promo'] < (float) $o['preco']
        && (empty($p['promo_ate']) || $p['promo_ate'] >= date('Y-m-d'));
}
function opcao_esgotada(array $o): bool { return $o['estoque'] !== null && (float) $o['estoque'] <= 0; }
function produto_esgotado(array $p, array $ops): bool
{
    if ((int) $p['esgotado']) return true;
    if (!$ops) return false;
    foreach ($ops as $o) if (!opcao_esgotada($o)) return false;
    return true;
}

/* ---------- As mesmas regras em SQL (listas grandes). Usam p = produtos e c = categorias ---------- */
const JUNTA = ' FROM produtos p LEFT JOIN categorias c ON c.id = p.categoria_id ';
/** Aparece no site? Produto da lista sai sozinho quando acaba o estoque ou some da lista. */
function sql_visivel(): string
{
    $foto = ajuste('mostrar_sem_foto', '1') === '1' ? '' : ' AND p.foto IS NOT NULL';
    return "(p.ativo = 1 AND COALESCE(c.no_site, 1) = 1 AND (p.origem <> 'planilha' OR (p.na_lista = 1$foto
        AND EXISTS (SELECT 1 FROM opcoes v WHERE v.produto_id = p.id AND v.preco > 0 AND (v.estoque IS NULL OR v.estoque >= p.passo)))))";
}
function sql_oferta(): string
{
    return "(p.consulta = 0 AND COALESCE(c.consulta, 0) = 0 AND (p.promo_ate IS NULL OR p.promo_ate >= '" . date('Y-m-d') . "')
        AND EXISTS (SELECT 1 FROM opcoes f WHERE f.produto_id = p.id AND f.promo > 0 AND f.promo < f.preco))";
}
function sql_sem_estoque(): string
{
    return "(p.esgotado = 1 OR NOT EXISTS (SELECT 1 FROM opcoes s WHERE s.produto_id = p.id AND (s.estoque IS NULL OR s.estoque >= p.passo)))";
}
/** Produto da lista sem estoque: sai do painel, mas a foto e as edições ficam guardadas no código dele. */
function sql_guardado(): string
{
    return "(p.origem = 'planilha' AND (p.na_lista = 0 OR NOT EXISTS (SELECT 1 FROM opcoes g WHERE g.produto_id = p.id AND (g.estoque IS NULL OR g.estoque >= p.passo))))";
}
function conta(string $onde, array $par = []): int { return (int) um('SELECT COUNT(*) n' . JUNTA . 'WHERE ' . $onde, $par)['n']; }
/** Opções de vários produtos de uma vez, agrupadas por produto. */
function opcoes_dos(array $ids): array
{
    if (!$ids) return [];
    $r = [];
    foreach (todos('SELECT * FROM opcoes WHERE produto_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY ordem, id') as $o) $r[(int) $o['produto_id']][] = $o;
    return $r;
}

/** Próximo código livre para produto cadastrado à mão (M001, M002...). Os da lista usam o código do sistema. */
function proximo_codigo(): string
{
    $max = 0;
    foreach (todos("SELECT codigo FROM produtos WHERE codigo LIKE 'M%'") as $l) if (ctype_digit(substr($l['codigo'], 1))) $max = max($max, (int) substr($l['codigo'], 1));
    return 'M' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
}

/** Grava as opções do produto (apaga as antigas e cria de novo, mantendo ids de integração). */
function grava_opcoes(int $pid, array $linhas): void
{
    $antigas = [];
    foreach (opcoes_de($pid) as $o) $antigas[(int) $o['id']] = $o;
    exe('DELETE FROM opcoes WHERE produto_id = ?', [$pid]);
    $st = db()->prepare('INSERT INTO opcoes (produto_id, nome, codigo, preco, promo, estoque, ordem, externo_id, sincronizado_em, loja_codigo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($linhas) as $i => $l) {
        $velha = $antigas[(int) ($l['id'] ?? 0)] ?? null;
        $st->execute([$pid, $l['nome'], $l['codigo'] ?: null, $l['preco'], $l['promo'], $l['estoque'], $i, $velha['externo_id'] ?? null, $velha['sincronizado_em'] ?? null, $velha['loja_codigo'] ?? null]);
    }
}

/** Catálogo público no formato que a vitrine do site lê. */
function catalogo_publico(): array
{
    $base = url_base();
    $cats = categorias();
    $porId = [];
    foreach ($cats as $c) $porId[(int) $c['id']] = $c['slug'];
    $prods = todos('SELECT p.*, COALESCE(c.consulta, 0) AS cat_consulta' . JUNTA . 'WHERE ' . sql_visivel() . ' ORDER BY p.ordem, COALESCE(c.ordem, 999), p.nome');
    $ops = opcoes_dos(array_column($prods, 'id'));
    $saida = [];
    foreach ($prods as $p) {
        $lista = $ops[(int) $p['id']] ?? [];
        if (!$lista) continue;
        $saida[] = [
            'id' => 'p' . $p['id'],
            'codigo' => $p['codigo'] ?: null,
            'nome' => $p['nome'],
            'descricao' => $p['descricao'] ?: '',
            'categoria' => $porId[(int) $p['categoria_id']] ?? '',
            'pet' => array_values(array_filter(explode(',', $p['pet']))),
            'foto' => $p['foto'] ? $base . '/uploads/' . rawurlencode($p['foto']) : null,
            'selo' => $p['selo'] ?: null,
            'variacao' => $p['variacao'] ?: null,
            'unidade' => $p['unidade'] === 'kg' ? 'kg' : 'un',
            'passo' => (float) $p['passo'],
            'promo_ate' => $p['promo_ate'] ?: null,
            'destaque' => (bool) $p['destaque'],
            'esgotado' => produto_esgotado($p, $lista),
            'consulta' => $p['consulta'] || $p['cat_consulta'],
            'ordem' => (int) $p['ordem'],
            'opcoes' => array_map(fn($o) => [
                'nome' => $o['nome'],
                'preco' => (float) $o['preco'],
                'promo' => $o['promo'] !== null ? (float) $o['promo'] : null,
                'esgotado' => opcao_esgotada($o),
            ], $lista),
        ];
    }
    return [
        'exemplo' => false,
        'atualizado' => ajuste('catalogo_atualizado'),
        'categorias' => array_map(fn($c) => ['id' => $c['slug'], 'nome' => $c['nome']], $cats),
        'produtos' => $saida,
    ];
}
function marca_catalogo(): void { salva_ajuste('catalogo_atualizado', agora()); }
