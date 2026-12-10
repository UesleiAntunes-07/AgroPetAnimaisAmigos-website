<?php
/* =========================================================
   Integração (desligada até o dono ligar no painel).
   Recebe itens de outro sistema e atualiza preço base e estoque
   pelo CÓDIGO (código de barras / SKU) de cada opção.
   Nunca mexe em foto, descrição, oferta ou publicação.
   Itens novos entram PAUSADOS, para o dono revisar antes de publicar.
   ========================================================= */
declare(strict_types=1);

function integracao_ligada(): bool { return ajuste('integracao_chave') !== null; }

/** @param array<int,array{codigo?:mixed,nome?:mixed,preco?:mixed,estoque?:mixed}> $itens */
function importa_itens(array $itens, string $origem = 'integracao'): array
{
    $r = ['atualizados' => 0, 'criados' => 0, 'ignorados' => 0, 'erros' => []];
    $agora = agora();
    db()->beginTransaction();
    try {
        foreach (array_slice($itens, 0, 5000) as $n => $it) {
            if (!is_array($it)) { $r['ignorados']++; continue; }
            $codigo = texto($it['codigo'] ?? '', 60);
            $nome = texto($it['nome'] ?? '', 140);
            $preco = is_numeric($it['preco'] ?? null) ? round((float) $it['preco'], 2) : le_valor($it['preco'] ?? '');
            $estoque = array_key_exists('estoque', $it) ? (is_numeric($it['estoque']) ? (float) $it['estoque'] : le_valor($it['estoque'])) : false;
            if ($codigo === '') { $r['ignorados']++; $r['erros'][] = 'Item ' . ($n + 1) . ': sem código.'; continue; }

            $op = um('SELECT * FROM opcoes WHERE codigo = ?', [$codigo]);
            if ($op) {
                $set = ['sincronizado_em = ?']; $par = [$agora];
                if ($preco !== null && $preco > 0) { $set[] = 'preco = ?'; $par[] = $preco; }
                if ($estoque !== false) { $set[] = 'estoque = ?'; $par[] = $estoque; }
                $par[] = $op['id'];
                exe('UPDATE opcoes SET ' . implode(', ', $set) . ' WHERE id = ?', $par);
                exe('UPDATE produtos SET sincronizado_em = ?, atualizado_em = ? WHERE id = ?', [$agora, $agora, $op['produto_id']]);
                $r['atualizados']++;
            } elseif ($nome !== '' && $preco !== null && $preco > 0) {
                exe('INSERT INTO produtos (nome, pet, ativo, origem, externo_id, sincronizado_em, criado_em, atualizado_em) VALUES (?, ?, 0, ?, ?, ?, ?, ?)', [$nome, '', $origem, $codigo, $agora, $agora, $agora]);
                $pid = (int) db()->lastInsertId();
                exe('INSERT INTO opcoes (produto_id, nome, codigo, preco, estoque, ordem, externo_id, sincronizado_em) VALUES (?, ?, ?, ?, ?, 0, ?, ?)', [$pid, '', $codigo, $preco, $estoque === false ? null : $estoque, $codigo, $agora]);
                $r['criados']++;
            } else {
                $r['ignorados']++; $r['erros'][] = "Código $codigo: produto novo sem nome ou preço.";
            }
        }
        db()->commit();
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }
    $r['erros'] = array_slice($r['erros'], 0, 50);
    salva_ajuste('integracao_ultima', json_encode(['quando' => $agora] + $r, JSON_UNESCAPED_UNICODE));
    marca_catalogo();
    return $r;
}
