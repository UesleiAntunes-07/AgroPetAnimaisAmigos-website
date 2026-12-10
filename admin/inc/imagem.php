<?php
/* =========================================================
   Fotos: aceita JPG, PNG ou WebP, redimensiona e regrava em WebP.
   Regravar a imagem descarta qualquer conteúdo escondido no arquivo
   (e os dados de localização do celular).
   ========================================================= */
declare(strict_types=1);

function salva_foto(array $arq): string
{
    if (($arq['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException($arq['error'] === UPLOAD_ERR_INI_SIZE || $arq['error'] === UPLOAD_ERR_FORM_SIZE ? 'A foto é grande demais (máximo 12 MB).' : 'A foto não chegou inteira. Tente de novo.');
    }
    if ($arq['size'] > 12 * 1024 * 1024) throw new RuntimeException('A foto é grande demais (máximo 12 MB).');
    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($arq['tmp_name']);
    $abre = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'][$tipo] ?? null;
    if (!$abre || !function_exists($abre)) throw new RuntimeException('Envie a foto em JPG, PNG ou WebP.');
    $info = @getimagesize($arq['tmp_name']);
    if (!$info || $info[0] < 50 || $info[1] < 50 || $info[0] * $info[1] > 40000000) throw new RuntimeException('Não consegui ler essa imagem.');
    $img = @$abre($arq['tmp_name']);
    if (!$img) throw new RuntimeException('Não consegui ler essa imagem.');

    // gira conforme o celular gravou (só JPG tem essa informação)
    if ($tipo === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($arq['tmp_name']);
        $ang = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
        if ($ang) $img = imagerotate($img, $ang, 0);
    }
    $w = imagesx($img); $h = imagesy($img);
    $max = 1000;
    $k = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $k)); $nh = max(1, (int) round($h * $k));
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

    if (!is_dir(UPLOADS_DIR)) mkdir(UPLOADS_DIR, 0755, true);
    $nome = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.webp';
    if (!imagewebp($dst, UPLOADS_DIR . '/' . $nome, 82)) throw new RuntimeException('Não consegui salvar a foto.');
    return $nome;
}

function apaga_foto(?string $nome): void
{
    if (!$nome || !preg_match('/^[\w-]+\.webp$/', $nome)) return;
    // só apaga se nenhum outro produto usa a mesma foto (ex.: produto duplicado)
    $r = um('SELECT COUNT(*) n FROM produtos WHERE foto = ?', [$nome]);
    if ((int) $r['n'] === 0) @unlink(UPLOADS_DIR . '/' . $nome);
}
