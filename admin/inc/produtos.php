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

/** Próximo código livre (001, 002...). */
function proximo_codigo(): string
{
    $r = todos("SELECT codigo FROM produtos WHERE codigo IS NOT NULL AND codigo <> ''");
    $max = 0;
    foreach ($r as $l) if (ctype_digit($l['codigo'])) $max = max($max, (int) $l['codigo']);
    return str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
}

/** Grava as opções do produto (apaga as antigas e cria de novo, mantendo ids de integração). */
function grava_opcoes(int $pid, array $linhas): void
{
    $antigas = [];
    foreach (opcoes_de($pid) as $o) $antigas[(int) $o['id']] = $o;
    exe('DELETE FROM opcoes WHERE produto_id = ?', [$pid]);
    $st = db()->prepare('INSERT INTO opcoes (produto_id, nome, codigo, preco, promo, estoque, ordem, externo_id, sincronizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($linhas) as $i => $l) {
        $velha = $antigas[(int) ($l['id'] ?? 0)] ?? null;
        $st->execute([$pid, $l['nome'], $l['codigo'] ?: null, $l['preco'], $l['promo'], $l['estoque'], $i, $velha['externo_id'] ?? null, $velha['sincronizado_em'] ?? null]);
    }
}

/** Catálogo público no formato que a vitrine do site lê. */
function catalogo_publico(): array
{
    $base = url_base();
    $cats = categorias();
    $porId = [];
    foreach ($cats as $c) $porId[(int) $c['id']] = $c['slug'];
    $prods = todos('SELECT * FROM produtos WHERE ativo = 1 ORDER BY ordem, nome');
    $ops = [];
    if ($prods) {
        foreach (todos('SELECT o.* FROM opcoes o JOIN produtos p ON p.id = o.produto_id WHERE p.ativo = 1 ORDER BY o.ordem, o.id') as $o) $ops[(int) $o['produto_id']][] = $o;
    }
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
            'consulta' => (bool) $p['consulta'],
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
