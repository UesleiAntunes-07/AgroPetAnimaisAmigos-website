<?php
/* =========================================================
   Atualização pela lista do sistema da loja (relatório de produtos em CSV).

   Quem manda em quê:
   - a LISTA manda em preço, estoque, código de barras e existência do produto;
   - o DONO manda em nome no site, categoria (se trocar), foto, descrição,
     selo, oferta e no que fica escondido. A lista nunca desfaz isso.
   Cada produto é reconhecido pelo código do sistema (opcoes.loja_codigo).
   ========================================================= */
declare(strict_types=1);

/* ---------- Leitura do arquivo ---------- */
function sem_acento(string $s): string
{
    return strtr(mb_strtoupper($s), ['Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Õ' => 'O', 'Ô' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ç' => 'C']);
}
function limpa_espacos(string $s): string { return trim((string) preg_replace('/\s+/u', ' ', $s)); }

/** Lê o CSV e devolve ['linhas' => [codigo => [...]], 'puladas' => n, 'repetidas' => n]. */
function le_lista(string $arquivo): array
{
    $t = (string) file_get_contents($arquivo);
    if (str_starts_with($t, "PK") || str_starts_with($t, "\xD0\xCF")) throw new RuntimeException('Esse arquivo é uma planilha do Excel. No sistema da loja, exporte o relatório de produtos em CSV.');
    if (str_starts_with($t, '%PDF')) throw new RuntimeException('Esse arquivo é um PDF. No sistema da loja, exporte o relatório de produtos em CSV.');
    if (str_starts_with($t, "\xEF\xBB\xBF")) $t = substr($t, 3);
    if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
    $primeira = strtok($t, "\r\n") ?: '';
    $sep = ','; foreach ([';', "\t"] as $s) if (substr_count($primeira, $s) > substr_count($primeira, $sep)) $sep = $s;

    $f = fopen('php://temp', 'r+'); fwrite($f, $t); rewind($f);
    $cab = fgetcsv($f, null, $sep, '"', '') ?: [];
    $apelidos = [
        'codigo' => ['CODIGO', 'COD'], 'nome' => ['PRODUTO', 'NOME', 'DESCRICAO'], 'apresentacao' => ['APRESENTACAO', 'UNIDADE'],
        'barras' => ['BARRAS', 'CODIGO DE BARRAS', 'EAN'], 'preco' => ['VENDA', 'PRECO', 'PRECO DE VENDA', 'VALOR DE VENDA', 'PRECO VENDA'],
        'estoque' => ['ESTOQUE', 'QUANTIDADE', 'QTD', 'ESTOQUE ATUAL'], 'categoria' => ['CATEGORIA'], 'sub' => ['SUB CATEGORIA', 'SUBCATEGORIA'],
    ];
    $col = [];
    foreach ($cab as $i => $c) { $c = limpa_espacos(sem_acento((string) $c)); foreach ($apelidos as $k => $l) if (!isset($col[$k]) && in_array($c, $l, true)) $col[$k] = $i; }
    $falta = array_diff(['codigo', 'nome', 'preco', 'estoque'], array_keys($col));
    if ($falta) {
        $nomes = ['codigo' => 'Código', 'nome' => 'Produto', 'preco' => 'Venda', 'estoque' => 'Estoque'];
        throw new RuntimeException('Não achei a coluna ' . implode(', ', array_map(fn($k) => "“{$nomes[$k]}”", $falta)) . ' nesse arquivo. Confira se é o relatório de produtos em CSV.');
    }

    $linhas = []; $puladas = 0; $repetidas = 0;
    while (($r = fgetcsv($f, null, $sep, '"', '')) !== false) {
        if ($r === [null]) continue;
        $v = fn(string $k) => isset($col[$k]) ? limpa_espacos((string) ($r[$col[$k]] ?? '')) : '';
        $cod = mb_substr($v('codigo'), 0, 40); $preco = le_valor($v('preco')); $est = le_valor($v('estoque'));
        if ($cod === '' || $v('nome') === '' || $preco === null) { $puladas++; continue; }
        if (isset($linhas[$cod])) { $repetidas++; continue; }
        $granel = str_contains(sem_acento($v('apresentacao')), 'GRANEL');
        $linhas[$cod] = [
            'codigo' => $cod, 'nome' => mb_substr($v('nome'), 0, 200), 'barras' => mb_substr($v('barras'), 0, 60), 'preco' => max(0, $preco),
            'estoque' => max(0, $est ?? 0), 'categoria' => mb_substr($v('categoria') ?: 'Outros', 0, 100), 'sub' => mb_substr($v('sub'), 0, 80), 'granel' => $granel,
        ];
        if (count($linhas) > 20000) throw new RuntimeException('A lista tem mais de 20 mil produtos.');
    }
    if (!$linhas) throw new RuntimeException('A lista está vazia.');
    return ['linhas' => $linhas, 'puladas' => $puladas, 'repetidas' => $repetidas];
}

/* ---------- Nome mais bonito para o site ---------- */
function nome_bonito(string $s): string
{
    $s = mb_strtoupper(limpa_espacos($s));
    $s = preg_replace(['/\s+\d{8,14}$/', '/\bCONJ\.\s*/u', '/\bRPEQ\b\.?/u'], ['', 'CONJUNTO ', 'RAÇAS PEQUENAS'], $s); // código de barras no fim do nome etc.
    $s = preg_replace(['/\bC\/\s*(?=\w{2}|\d)/u', '/\bP\/\s*(?=\w{2})/u', '/\bS\/\s*(?=\w{2})/u', '/\bB\.\s?DOCE\b/u'], ['COM ', 'PARA ', 'SEM ', 'BATATA-DOCE'], $s);
    $troca = ['CAES' => 'CÃES', 'CAO' => 'CÃO', 'RACAO' => 'RAÇÃO', 'RACAS' => 'RAÇAS', 'FGO' => 'FRANGO', 'SALMAO' => 'SALMÃO', 'CAST' => 'CASTRADO', 'CASTR' => 'CASTRADO',
        'AD' => 'ADULTO', 'PEQ' => 'PEQUENAS', 'CONJ' => 'CONJUNTO', 'SACH' => 'SACHÊ', 'SACHE' => 'SACHÊ', 'COMPRIM' => 'COMPRIMIDOS', 'SENIOR' => 'SÊNIOR', 'HIGIENICA' => 'HIGIÊNICA',
        'HIGIENICO' => 'HIGIÊNICO', 'PELUCIA' => 'PELÚCIA', 'ALGODAO' => 'ALGODÃO', 'LATEX' => 'LÁTEX', 'SABAO' => 'SABÃO', 'PECAS' => 'PEÇAS', 'SUETER' => 'SUÉTER', 'CAMURCA' => 'CAMURÇA', 'PASSARO' => 'PÁSSARO', 'PASSAROS' => 'PÁSSAROS'];
    $s = preg_replace_callback('/(?<![\w.])([A-Z]+)(\.?)(?![\w])/u', fn($m) => isset($troca[$m[1]]) ? $troca[$m[1]] : $m[0], $s);
    $s = mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    $s = preg_replace_callback('/(?<=\s)(De|Da|Do|Das|Dos|E|Com|Para|Sem|Em|Ao)(?=\s)/u', fn($m) => mb_strtolower($m[1]), $s);
    $un = ['kg' => 'kg', 'g' => 'g', 'gr' => 'g', 'grs' => 'g', 'ml' => 'ml', 'l' => 'L', 'lt' => 'L', 'cm' => 'cm', 'mm' => 'mm', 'mg' => 'mg', 'un' => 'un', 'und' => 'un'];
    $s = preg_replace_callback('/(\d)\s*(kg|grs?|g|ml|lt|l|cm|mm|mg|und|un)\b/iu', fn($m) => $m[1] . ' ' . $un[mb_strtolower($m[2])], $s);
    $s = preg_replace_callback('/\b(Pp|Gg|Xx?g|Egg|M\.b)\b/u', fn($m) => mb_strtoupper($m[1]), $s);
    $s = preg_replace(['/(?<=\d) A (?=\d)/u', '/(?<=\d)( cm| mm)?\s?X\s?(?=\d)/u'], [' a ', '$1 x '], $s);
    return mb_substr(limpa_espacos(str_replace(' ,', ',', $s)), 0, 140);
}
function adivinha_pet(string $nome, string $categoria): string
{
    $n = sem_acento($nome); $c = sem_acento($categoria);
    if (preg_match('/PEIXE|ROEDOR|PASSARO/', $c)) return '';
    $pets = [];
    if (preg_match('/CATDOG|DOGS?\b|CA(O|ES)\b|CACHORRO|CANIN/', $n)) $pets[] = 'cao';
    if (preg_match('/CATDOG|\w*CATS?\b|GAT(O|OS|A|INHO)\b|FELIN/', $n)) $pets[] = 'gato';
    return implode(',', $pets);
}

/* ---------- Categorias da lista -> categorias do site ---------- */
function garante_categorias(array $nomes): void
{
    $grupo = [ // sugestão inicial; o dono pode trocar em Categorias
        'Rações' => 'Rações', 'Ossinhos e Petiscos' => 'Petiscos', 'Higiene e Limpeza' => 'Higiene', 'Shampoos e Cosméticos' => 'Higiene', 'Caixa de Areia e Limpeza' => 'Higiene',
        'Adestramento e Comportamento' => 'Coleiras e guias', 'Roupas e Acessórios' => 'Roupas', 'Bijuterias' => 'Roupas', 'Brinquedos' => 'Brinquedos',
        'Caminhas, Arranhadores e Outros' => 'Caminhas e casinhas', 'Casinhas e Acessórios' => 'Caminhas e casinhas', 'Acessórios para Alimentação' => 'Comedouros',
        'Caixas e Bolsas de Transporte' => 'Transporte', 'Medicina e Saúde' => 'Saúde', 'Peixes' => 'Outros pets', 'Roedores' => 'Outros pets', 'Passaros' => 'Outros pets',
    ];
    foreach (array_unique($nomes) as $n) {
        if (um('SELECT nome FROM categorias_loja WHERE nome = ?', [$n])) continue;
        $alvo = $grupo[$n] ?? mb_substr($n, 0, 60); $s = slug($alvo);
        $c = um('SELECT id FROM categorias WHERE slug = ?', [$s]);
        if (!$c) {
            $max = um('SELECT MAX(ordem) m FROM categorias');
            exe('INSERT INTO categorias (slug, nome, ordem, no_site) VALUES (?, ?, ?, ?)', [$s, $alvo, (int) ($max['m'] ?? 0) + 1, $n === 'Outros' ? 0 : 1]);
            $c = ['id' => db()->lastInsertId()];
        }
        // remédios começam "sob consulta": sem preço e fora do carrinho, até o dono decidir
        if ($n === 'Medicina e Saúde') exe('UPDATE categorias SET consulta = 1 WHERE id = ?', [$c['id']]);
        exe('INSERT INTO categorias_loja (nome, categoria_id) VALUES (?, ?)', [$n, $c['id']]);
    }
}
function mapa_categorias(): array { $m = []; foreach (todos('SELECT * FROM categorias_loja') as $l) $m[$l['nome']] = $l['categoria_id'] === null ? null : (int) $l['categoria_id']; return $m; }

/* ---------- Comparação com o que já está no painel ---------- */
function opcoes_da_lista(): array
{
    $r = [];
    foreach (todos('SELECT o.id, o.produto_id, o.loja_codigo, o.codigo AS barras, o.preco, o.promo, o.estoque, p.nome, p.nome_loja, p.nome_manual, p.cat_manual, p.categoria_id, p.na_lista, p.origem, p.passo, p.promo_ate
        FROM opcoes o JOIN produtos p ON p.id = o.produto_id WHERE o.loja_codigo IS NOT NULL') as $o) $r[$o['loja_codigo']] = $o;
    return $r;
}
function compara_lista(array $linhas): array
{
    $tem = opcoes_da_lista();
    $c = ['total' => count($linhas), 'com_estoque' => 0, 'fora' => 0, 'novos' => 0, 'precos' => [], 'voltaram' => [], 'acabaram' => [], 'sumiram' => [], 'ofertas_caem' => [], 'ja_tinha' => 0];
    foreach ($linhas as $cod => $l) {
        $min = $l['granel'] ? 0.5 : 1;
        $l['estoque'] >= $min ? $c['com_estoque']++ : $c['fora']++;
        $o = $tem[$cod] ?? null;
        if (!$o) { if ($l['estoque'] >= $min) $c['novos']++; continue; }
        if ($l['estoque'] >= $min && abs((float) $o['preco'] - $l['preco']) >= 0.005) $c['precos'][] = [$o['nome'], (float) $o['preco'], $l['preco']];
        $antes = $o['na_lista'] && (float) $o['estoque'] >= $min; $agora = $l['estoque'] >= $min;
        if (!$antes && $agora) $c['voltaram'][] = $o['nome'];
        if ($antes && !$agora) $c['acabaram'][] = $o['nome'];
        if ((float) $o['promo'] > 0 && (float) $o['promo'] < (float) $o['preco'] && (float) $o['promo'] >= $l['preco']) $c['ofertas_caem'][] = $o['nome'];
    }
    foreach ($tem as $cod => $o) if ($o['na_lista']) { $c['ja_tinha']++; if (!isset($linhas[$cod])) $c['sumiram'][] = $o['nome']; }
    return $c;
}

/** Grava a lista. Tudo ou nada. */
function aplica_lista(array $linhas, bool $tiraSumidos): array
{
    $tem = opcoes_da_lista(); $mapa = mapa_categorias(); $agora = agora();
    $r = ['quando' => $agora, 'total' => count($linhas), 'novos' => 0, 'atualizados' => 0, 'precos' => 0, 'tirados' => 0, 'fora' => 0, 'limpos' => 0];
    // produto cadastrado à mão com o mesmo código (do sistema ou de barras) passa a ser atualizado pela lista
    $porBarras = []; $porCodigo = [];
    foreach (todos("SELECT p.codigo AS pcod, p.id AS produto_id, MIN(o.id) AS id, MIN(o.codigo) AS codigo, MIN(o.preco) AS preco FROM produtos p JOIN opcoes o ON o.produto_id = p.id WHERE p.origem = 'manual' AND p.codigo IS NOT NULL GROUP BY p.id, p.codigo HAVING COUNT(*) = 1 AND MAX(o.loja_codigo) IS NULL") as $o) $porCodigo[$o['pcod']] = $o;
    foreach (todos("SELECT o.id, o.produto_id, o.codigo, o.preco, p.passo FROM opcoes o JOIN produtos p ON p.id = o.produto_id WHERE o.loja_codigo IS NULL AND o.codigo IS NOT NULL AND o.codigo <> ''") as $o) $porBarras[$o['codigo']] = $o;

    $pdo = db(); $pdo->beginTransaction();
    try {
        $insP = $pdo->prepare("INSERT INTO produtos (codigo, nome, nome_loja, subcategoria, categoria_id, pet, unidade, passo, ativo, na_lista, origem, externo_id, sincronizado_em, criado_em, atualizado_em) VALUES (?,?,?,?,?,?,?,?,1,1,'planilha',?,?,?,?)");
        $insO = $pdo->prepare("INSERT INTO opcoes (produto_id, nome, codigo, loja_codigo, preco, estoque, ordem, sincronizado_em) VALUES (?, '', ?, ?, ?, ?, 0, ?)");
        $updO = $pdo->prepare('UPDATE opcoes SET loja_codigo = ?, codigo = ?, preco = ?, estoque = ?, sincronizado_em = ? WHERE id = ?');
        $updP = $pdo->prepare('UPDATE produtos SET nome = ?, nome_loja = ?, subcategoria = ?, categoria_id = ?, na_lista = 1, sincronizado_em = ? WHERE id = ?');
        $marca = $pdo->prepare('UPDATE produtos SET sincronizado_em = ? WHERE id = ?');

        if ($tiraSumidos) {
            $zera = $pdo->prepare('UPDATE opcoes SET estoque = 0 WHERE id = ?');
            $fora = $pdo->prepare("UPDATE produtos SET na_lista = 0 WHERE id = ? AND origem = 'planilha'");
            foreach ($tem as $cod => $o) if ($o['na_lista'] && !isset($linhas[$cod])) { $zera->execute([$o['id']]); $fora->execute([$o['produto_id']]); $r['tirados']++; }
        }
        foreach ($linhas as $cod => $l) {
            $cod = (string) $cod; $cat = $mapa[$l['categoria']] ?? null;
            if ($o = $tem[$cod] ?? null) {
                if (abs((float) $o['preco'] - $l['preco']) >= 0.005) $r['precos']++;
                $updO->execute([$cod, $l['barras'] ?: $o['barras'], $l['preco'], $l['estoque'], $agora, $o['id']]);
                if ($o['origem'] === 'planilha') $updP->execute([$o['nome_manual'] ? $o['nome'] : nome_bonito($l['nome']), $l['nome'], $l['sub'] ?: null, $o['cat_manual'] ? $o['categoria_id'] : $cat, $agora, $o['produto_id']]);
                else $marca->execute([$agora, $o['produto_id']]);
                $r['atualizados']++;
            } elseif ($o = $porCodigo[$cod] ?? ($l['barras'] !== '' ? $porBarras[$l['barras']] ?? null : null)) {
                if (abs((float) $o['preco'] - $l['preco']) >= 0.005) $r['precos']++;
                $updO->execute([$cod, $l['barras'] ?: $o['codigo'], $l['preco'], $l['estoque'], $agora, $o['id']]);
                $marca->execute([$agora, $o['produto_id']]);
                unset($porBarras[$l['barras']]);
                $r['atualizados']++;
            } elseif ($l['estoque'] < ($l['granel'] ? 0.5 : 1)) {
                $r['fora']++; // sem estoque e sem nada guardado: nem entra
            } else {
                $insP->execute([$cod, nome_bonito($l['nome']), $l['nome'], $l['sub'] ?: null, $cat, adivinha_pet($l['nome'], $l['categoria']), $l['granel'] ? 'kg' : 'un', $l['granel'] ? 0.5 : 1, $cod, $agora, $agora, $agora]);
                $insO->execute([(int) $pdo->lastInsertId(), $l['barras'] ?: null, $cod, $l['preco'], $l['estoque'], $agora]);
                $r['novos']++;
            }
        }
        $r['limpos'] = limpa_sem_estoque();
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    salva_ajuste('lista_ultima', json_encode($r));
    marca_catalogo();
    return $r;
}

/**
 * Apaga os produtos da lista que estão sem estoque e em que o dono nunca mexeu.
 * Quem tem foto, oferta ou qualquer edição fica guardado (some do painel) e volta igual quando o estoque voltar.
 */
function limpa_sem_estoque(): int
{
    $ids = array_column(todos('SELECT p.id FROM produtos p WHERE ' . sql_guardado() . ' AND p.foto IS NULL AND p.ativo = 1 AND p.atualizado_em = p.criado_em'), 'id');
    foreach (array_chunk($ids, 300) as $l) {
        $in = implode(',', array_map('intval', $l));
        exe("DELETE FROM opcoes WHERE produto_id IN ($in)");
        exe("DELETE FROM produtos WHERE id IN ($in)");
    }
    return count($ids);
}

/* ---------- Arquivo à espera da conferência ---------- */
function pasta_dados(): string
{
    $d = ADMIN_DIR . '/dados';
    if (!is_dir($d)) mkdir($d, 0750, true);
    if (!is_file("$d/.htaccess")) file_put_contents("$d/.htaccess", "Require all denied\n");
    foreach (glob("$d/lista-*.json") ?: [] as $f) if (filemtime($f) < time() - 86400) @unlink($f);
    return $d;
}
function guarda_lista(array $lida): void
{
    descarta_lista();
    $n = 'lista-' . bin2hex(random_bytes(16)) . '.json';
    if (file_put_contents(pasta_dados() . "/$n", json_encode($lida, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Não consegui guardar a lista no servidor.');
    $_SESSION['lista'] = $n;
}
function lista_guardada(): ?array
{
    $n = (string) ($_SESSION['lista'] ?? '');
    if (!preg_match('/^lista-[a-f0-9]{32}\.json$/', $n) || !is_file(pasta_dados() . "/$n")) return null;
    return json_decode((string) file_get_contents(pasta_dados() . "/$n"), true);
}
function descarta_lista(): void
{
    $n = (string) ($_SESSION['lista'] ?? '');
    if (preg_match('/^lista-[a-f0-9]{32}\.json$/', $n)) @unlink(pasta_dados() . "/$n");
    unset($_SESSION['lista']);
}
