<?php
/**
 * Modelo visual de certificado: imagem de fundo (arte do Word exportada) + caixas de texto com campos.
 * Gera o PDF em PHP puro — funciona em qualquer hospedagem, sem LibreOffice.
 *
 * Marcação nas caixas de texto:
 *   {CAMPO}              valor do campo (mesmo mapeamento dos modelos do Word)
 *   {CAMPO|maiusculas}   também: minusculas, titulo
 *   {CAMPO|lista}        um item por linha, com marcador (ex.: conteúdo programático); {CAMPO|linhas} sem marcador
 *   **negrito**  *itálico*   e quebra de linha com Enter
 * Elementos de imagem (assinatura, carimbo, selo): PNG com fundo transparente, desenhados na posição definida.
 */
declare(strict_types=1);

/** Fontes incluídas (licença OFL, pasta includes/fontes). Métricas iguais às fontes do Office. */
const FONTES_CERTIFICADO = [
    'Carlito' => ['rotulo' => 'Carlito (mesmas medidas da Calibri)', 'arquivos' => ['Carlito-Regular.ttf', 'Carlito-Bold.ttf', 'Carlito-Italic.ttf', 'Carlito-BoldItalic.ttf']],
    'Caladea' => ['rotulo' => 'Caladea (mesmas medidas da Cambria)', 'arquivos' => ['Caladea-Regular.ttf', 'Caladea-Bold.ttf', 'Caladea-Italic.ttf', 'Caladea-BoldItalic.ttf']],
];
const ALINHAMENTOS = ['esquerda' => 'À esquerda', 'centro' => 'Centralizado', 'direita' => 'À direita', 'justificado' => 'Justificado'];
const MM_PT = 72 / 25.4;
/** Imagem que muda conforme o curso: a assinatura cadastrada para o(a) instrutor(a). */
const IMAGEM_ASSINATURA_INSTRUTOR = '{ASSINATURA_INSTRUTOR}';

/** As 4 variações (normal, negrito, itálico, negrito+itálico) de uma família de fontes. */
function fonte_familia(string $familia): array
{
    $f = FONTES_CERTIFICADO[$familia] ?? FONTES_CERTIFICADO['Carlito'];
    $dir = BASE_PATH . '/includes/fontes/';
    return array_map(static fn ($a) => FonteTTF::carregar($dir . $a), $f['arquivos']);
}

/** Layout de um modelo visual novo (A4 paisagem, uma caixa de texto central). */
function layout_novo(float $largura = 297, float $altura = 210): array
{
    return [
        'pagina' => ['largura' => $largura, 'altura' => $altura],
        'paginas' => [[
            'fundo' => null,
            'elementos' => [layout_elemento_padrao($largura)],
        ]],
    ];
}

function layout_elemento_padrao(float $largura = 297): array
{
    return [
        'texto' => 'Certificamos que **{NOME|maiusculas}** participou do curso **{CURSO}**, com carga horária de {CARGA_HORARIA}.',
        'x' => 25, 'y' => 90, 'l' => round($largura - 50, 1), 'a' => 40,
        'fonte' => 'Carlito', 'tamanho' => 18, 'entrelinha' => 1.45, 'cor' => '#000000', 'alinhamento' => 'justificado',
    ];
}

/** Valida e normaliza o layout recebido do editor (nunca confia nos valores enviados). */
function layout_normalizar(array $l, array $fundosPermitidos, array $imagensPermitidas = []): array
{
    $larg = max(50, min(1200, (float) ($l['pagina']['largura'] ?? 297)));
    $alt = max(50, min(1200, (float) ($l['pagina']['altura'] ?? 210)));
    $paginas = [];
    foreach (array_slice((array) ($l['paginas'] ?? []), 0, 10) as $p) {
        $fundo = is_string($p['fundo'] ?? null) && in_array($p['fundo'], $fundosPermitidos, true) ? $p['fundo'] : null;
        $els = [];
        foreach (array_slice((array) ($p['elementos'] ?? []), 0, 40) as $e) {
            if (($e['tipo'] ?? 'texto') === 'imagem') {
                if (!is_string($e['arquivo'] ?? null) || (!in_array($e['arquivo'], $imagensPermitidas, true) && $e['arquivo'] !== IMAGEM_ASSINATURA_INSTRUTOR
                    && $e['arquivo'] !== '{SELO_VALIDACAO}')) {
                    continue;
                }
                $els[] = [
                    'tipo' => 'imagem',
                    'arquivo' => $e['arquivo'],
                    'x' => round(max(-50, min($larg, (float) ($e['x'] ?? 0))), 2),
                    'y' => round(max(-50, min($alt, (float) ($e['y'] ?? 0))), 2),
                    'l' => round(max(2, min($larg * 2, (float) ($e['l'] ?? 50))), 2),
                    'a' => round(max(2, min($alt * 2, (float) ($e['a'] ?? 20))), 2),
                    'rotulo' => $e['arquivo'] === '{SELO_VALIDACAO}' ? 'Selo de validação (código + QR Code)' : mb_substr((string) ($e['rotulo'] ?? 'Imagem'), 0, 60),
                ];
                continue;
            }
            $cor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($e['cor'] ?? '')) ? strtolower($e['cor']) : '#000000';
            $els[] = [
                'tipo' => 'texto',
                'texto' => mb_substr(str_replace("\r", '', (string) ($e['texto'] ?? '')), 0, 3000),
                'x' => round(max(-50, min($larg, (float) ($e['x'] ?? 0))), 2),
                'y' => round(max(-50, min($alt, (float) ($e['y'] ?? 0))), 2),
                'l' => round(max(5, min($larg * 2, (float) ($e['l'] ?? 100))), 2),
                'a' => round(max(0, min($alt * 2, (float) ($e['a'] ?? 0))), 2),
                'fonte' => isset(FONTES_CERTIFICADO[$e['fonte'] ?? '']) ? $e['fonte'] : 'Carlito',
                'tamanho' => round(max(4, min(120, (float) ($e['tamanho'] ?? 12))), 2),
                'entrelinha' => round(max(0.8, min(3, (float) ($e['entrelinha'] ?? 1.2))), 2),
                'cor' => $cor,
                'alinhamento' => isset(ALINHAMENTOS[$e['alinhamento'] ?? '']) ? $e['alinhamento'] : 'esquerda',
            ];
        }
        $exigir = trim(mb_substr((string) ($p['exigir'] ?? ''), 0, 60));
        $paginas[] = ['fundo' => $fundo, 'elementos' => $els] + ($exigir !== '' && preg_match('/^[\p{L}\p{N}_ ]+$/u', $exigir) ? ['exigir' => $exigir] : []);
    }
    if (!$paginas) {
        $paginas[] = ['fundo' => null, 'elementos' => []];
    }
    return ['pagina' => ['largura' => round($larg, 2), 'altura' => round($alt, 2)], 'paginas' => $paginas];
}

/** Campos {CAMPO} usados no layout, na ordem em que aparecem. */
function layout_campos(array $layout): array
{
    $campos = [];
    foreach ($layout['paginas'] as $p) {
        if (!empty($p['exigir'])) {
            $campos[chave_campo($p['exigir'])] ??= $p['exigir'];
        }
        foreach ($p['elementos'] as $e) {
            if (($e['tipo'] ?? 'texto') !== 'texto') {
                continue;
            }
            preg_match_all('/\{\s*([^{}|]{1,60}?)\s*(?:\|[^{}]*)?\}/u', (string) $e['texto'], $m);
            foreach ($m[1] as $c) {
                $campos[chave_campo($c)] ??= trim($c);
            }
        }
    }
    return array_values($campos);
}

/** Transforma o texto com marcação em palavras formatadas: [[['t' => texto, 'e' => estilo 0..3], ...], ...]; null = quebra de linha. */
function layout_palavras(string $texto, callable $valor): array
{
    $segs = [];
    $b = false;
    $i = false;
    foreach (preg_split('/(\*\*|\*|\n|\{[^{}]{1,80}\})/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $tok) {
        if ($tok === '**') {
            $b = !$b;
        } elseif ($tok === '*') {
            $i = !$i;
        } elseif ($tok === "\n") {
            $segs[] = null;
        } else {
            if ($tok[0] === '{' && str_ends_with($tok, '}')) {
                $partes = explode('|', substr($tok, 1, -1), 2);
                $v = (string) $valor(trim($partes[0]));
                $opcao = texto_normalizar($partes[1] ?? '');
                if (in_array($opcao, ['lista', 'linhas', 'topicos'], true)) {
                    // Um item por linha (ex.: conteúdo programático), com marcador “•” na opção lista
                    $itens = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $v) ?: []), static fn ($x) => $x !== ''));
                    foreach ($itens as $n => $item) {
                        if ($n > 0) {
                            $segs[] = null;
                        }
                        $item = preg_replace('/^[•\-\*–]\s*/u', '', $item);
                        $segs[] = ['t' => ($opcao === 'linhas' ? '' : "•\u{00A0}\u{00A0}") . $item, 'e' => ($b ? 1 : 0) | ($i ? 2 : 0)];
                    }
                    continue;
                }
                $v = match ($opcao) {
                    'maiusculas', 'maiusculo', 'upper' => mb_strtoupper($v),
                    'minusculas', 'minusculo', 'lower' => mb_strtolower($v),
                    'titulo', 'caps' => mb_convert_case($v, MB_CASE_TITLE),
                    default => $v,
                };
                $tok = str_replace("\n", ' ', $v);
            }
            $segs[] = ['t' => $tok, 'e' => ($b ? 1 : 0) | ($i ? 2 : 0)];
        }
    }
    $palavras = [];
    $atual = [];
    foreach ($segs as $s) {
        if ($s === null) {
            if ($atual) {
                $palavras[] = $atual;
            }
            $palavras[] = null;
            $atual = [];
            continue;
        }
        foreach (preg_split('/( +)/u', $s['t'], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $pedaco) {
            if ($pedaco === '') {
                continue;
            }
            if (trim($pedaco) === '') {
                if ($atual) {
                    $palavras[] = $atual;
                }
                $atual = [];
            } else {
                $atual[] = ['t' => $pedaco, 'e' => $s['e']];
            }
        }
    }
    if ($atual) {
        $palavras[] = $atual;
    }
    return $palavras;
}

/** Quebra as palavras em linhas que cabem na largura (pontos). */
function layout_linhas(array $palavras, array $fontes, float $tam, float $largura): array
{
    $espaco = $fontes[0]->largura(' ', $tam);
    $linhas = [];
    $linha = [];
    $larg = 0.0;
    foreach ($palavras as $p) {
        if ($p === null) {
            $linhas[] = ['palavras' => $linha, 'largura' => $larg, 'forcada' => true];
            $linha = [];
            $larg = 0.0;
            continue;
        }
        $w = 0.0;
        foreach ($p as $k => $s) {
            $p[$k]['w'] = $fontes[$s['e']]->largura(pdf_winansi($s['t']), $tam);
            $w += $p[$k]['w'];
        }
        $novaLarg = $linha ? $larg + $espaco + $w : $w;
        if ($linha && $novaLarg > $largura + 0.01) {
            $linhas[] = ['palavras' => $linha, 'largura' => $larg, 'forcada' => false];
            $linha = [];
            $novaLarg = $w;
        }
        $linha[] = ['segs' => $p, 'w' => $w];
        $larg = $novaLarg;
    }
    $linhas[] = ['palavras' => $linha, 'largura' => $larg, 'forcada' => true];
    return $linhas;
}

/** Desenha uma caixa de texto (medidas em mm) com ajuste automático do tamanho se passar da altura máxima. */
function layout_desenhar_elemento(PdfDocumento $pdf, array $e, callable $valor): void
{
    $fontes = fonte_familia($e['fonte']);
    $palavras = layout_palavras($e['texto'], $valor);
    $largura = $e['l'] * MM_PT;
    $alturaMax = $e['a'] * MM_PT;
    $tam = (float) $e['tamanho'];
    $minimo = $tam * 0.55;
    do {
        $linhas = layout_linhas($palavras, $fontes, $tam, $largura);
        $altura = count($linhas) * $tam * $e['entrelinha'];
        if ($alturaMax <= 0 || $altura <= $alturaMax + 0.5 || $tam <= $minimo) {
            break;
        }
        $tam -= 0.25;
    } while (true);

    $hex = ltrim($e['cor'], '#');
    $cor = [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    $espaco = $fontes[0]->largura(' ', $tam);
    $x0 = $e['x'] * MM_PT;
    $base = $e['y'] * MM_PT + $fontes[0]->ascent / 1000 * $tam;
    foreach ($linhas as $ln) {
        $n = count($ln['palavras']);
        $folga = $largura - $ln['largura'];
        $gap = $espaco;
        $x = $x0;
        if ($e['alinhamento'] === 'centro') {
            $x += $folga / 2;
        } elseif ($e['alinhamento'] === 'direita') {
            $x += $folga;
        } elseif ($e['alinhamento'] === 'justificado' && !$ln['forcada'] && $n > 1) {
            $gap += $folga / ($n - 1);
        }
        foreach ($ln['palavras'] as $p) {
            foreach ($p['segs'] as $s) {
                $pdf->texto($fontes[$s['e']], $tam, $x, $base, $s['t'], $cor);
                $x += $s['w'];
            }
            $x += $gap;
        }
        $base += $tam * $e['entrelinha'];
    }
}

/** Gera o PDF de um modelo visual. $valor(campo) devolve o texto de cada campo. */
/**
 * $selo: dados do selo de validação (validacao_selo()); null = o selo não é desenhado (ex.: arte base sem textos).
 */
function layout_gerar_pdf(array $layout, string $pastaFundos, callable $valor, string $titulo = 'Certificado', ?callable $imagemDinamica = null, ?array $selo = null): string
{
    $lp = $layout['pagina']['largura'] * MM_PT;
    $ap = $layout['pagina']['altura'] * MM_PT;
    $pdf = new PdfDocumento($lp, $ap, $titulo);
    foreach ($layout['paginas'] as $p) {
        // Página condicional: só entra se o campo indicado tiver conteúdo (ex.: conteúdo programático do curso)
        if (!empty($p['exigir']) && trim((string) $valor($p['exigir'])) === '') {
            continue;
        }
        $pdf->novaPagina();
        if ($p['fundo']) {
            $arq = $pastaFundos . DIRECTORY_SEPARATOR . $p['fundo'];
            if (!is_file($arq)) {
                throw new PdfException('Imagem de fundo do modelo não encontrada. Envie a imagem novamente no editor do modelo.');
            }
            $pdf->fundo($arq);
        }
        foreach ($p['elementos'] as $e) {
            if (($e['tipo'] ?? 'texto') === 'imagem' && $e['arquivo'] === '{SELO_VALIDACAO}') {
                // Selo de validação: código + QR Code com o endereço público (desenhado em vetor)
                if ($selo !== null) {
                    validacao_desenhar_selo($pdf, $e, $selo);
                }
                continue;
            }
            if (($e['tipo'] ?? 'texto') === 'imagem' && $e['arquivo'] === IMAGEM_ASSINATURA_INSTRUTOR) {
                // Assinatura do(a) instrutor(a) do curso: cabe dentro da caixa, centralizada, sem distorcer
                $arq = $imagemDinamica ? $imagemDinamica($e['arquivo']) : null;
                if ($arq && is_file($arq) && ($inf = @getimagesize($arq))) {
                    $k = min($e['l'] / $inf[0], $e['a'] / $inf[1]);
                    $w = $inf[0] * $k;
                    $h = $inf[1] * $k;
                    $pdf->imagem($arq, ($e['x'] + ($e['l'] - $w) / 2) * MM_PT, ($e['y'] + $e['a'] - $h) * MM_PT, $w * MM_PT, $h * MM_PT);
                }
                continue;
            }
            if (($e['tipo'] ?? 'texto') === 'imagem') {
                $arq = $pastaFundos . DIRECTORY_SEPARATOR . $e['arquivo'];
                if (!is_file($arq)) {
                    throw new PdfException('A imagem "' . $e['rotulo'] . '" do modelo não foi encontrada. Envie-a novamente no editor.');
                }
                $pdf->imagem($arq, $e['x'] * MM_PT, $e['y'] * MM_PT, $e['l'] * MM_PT, $e['a'] * MM_PT);
                continue;
            }
            layout_desenhar_elemento($pdf, $e, $valor);
        }
    }
    if ($pdf->paginasCount() === 0) {
        throw new PdfException('O modelo não tem nenhuma página para gerar.');
    }
    return $pdf->gerar();
}

/**
 * Converte a imagem enviada (JPG ou PNG) em JPEG de alta qualidade na pasta de modelos.
 * Retorna [arquivo, largura_px, altura_px].
 */
function fundo_salvar(string $tmp, string $nomeOriginal, string $pasta, string $prefixo): array
{
    if (!function_exists('imagecreatefromstring')) {
        throw new EmissaoException('A extensão GD do PHP não está habilitada (necessária para receber imagens de fundo).');
    }
    $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if ($ext === 'pdf' || str_starts_with((string) @file_get_contents($tmp, false, null, 0, 5), '%PDF-')) {
        // O PDF é convertido em imagem no navegador antes do envio; chegou aqui sem converter (JavaScript desativado?).
        throw new ValidacaoException(['fundo' => 'Não foi possível converter o PDF no navegador. Atualize a página e selecione o PDF de novo, ou envie a arte em JPG ou PNG.']);
    }
    $info = @getimagesize($tmp);
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true) || !$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        throw new ValidacaoException(['fundo' => 'Envie a arte do certificado em PDF, JPG ou PNG.']);
    }
    if (filesize($tmp) > 15 * 1024 * 1024 || $info[0] * $info[1] > 40_000_000) {
        throw new ValidacaoException(['fundo' => 'A imagem deve ter até 15 MB e até 40 megapixels.']);
    }
    $img = @imagecreatefromstring((string) file_get_contents($tmp));
    if (!$img) {
        throw new ValidacaoException(['fundo' => 'Não foi possível ler a imagem enviada.']);
    }
    [$w, $h] = [imagesx($img), imagesy($img)];
    $max = 3508; // A4 a 300 dpi
    if (max($w, $h) > $max) {
        $k = $max / max($w, $h);
        $nova = imagescale($img, (int) round($w * $k), (int) round($h * $k), IMG_BICUBIC);
        imagedestroy($img);
        $img = $nova;
        [$w, $h] = [imagesx($img), imagesy($img)];
    }
    // Fundo branco para PNG com transparência
    $final = imagecreatetruecolor($w, $h);
    imagefill($final, 0, 0, imagecolorallocate($final, 255, 255, 255));
    imagecopy($final, $img, 0, 0, 0, 0, $w, $h);
    imagedestroy($img);
    $arquivo = $prefixo . '-' . bin2hex(random_bytes(4)) . '.jpg';
    if (!imagejpeg($final, $pasta . DIRECTORY_SEPARATOR . $arquivo, 90)) {
        throw new EmissaoException('Não foi possível gravar a imagem de fundo.');
    }
    imagedestroy($final);
    return [$arquivo, $w, $h];
}

/**
 * Prepara a imagem de uma assinatura (ou carimbo/selo) para o certificado:
 * - remove o fundo branco/claro do papel escaneado (fica transparente), se pedido;
 * - corta as margens vazias em volta do traço;
 * - limita o tamanho (até 1600 px) e grava como PNG com transparência.
 * Retorna [arquivo, largura_px, altura_px].
 */
function assinatura_salvar(string $tmp, string $nomeOriginal, string $pasta, string $prefixo, bool $removerFundo): array
{
    if (!function_exists('imagecreatefromstring')) {
        throw new EmissaoException('A extensão GD do PHP não está habilitada (necessária para imagens).');
    }
    $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if ($ext === 'pdf' || str_starts_with((string) @file_get_contents($tmp, false, null, 0, 5), '%PDF-')) {
        // O PDF é convertido em imagem no navegador antes do envio; chegou aqui sem converter (JavaScript desativado?).
        throw new ValidacaoException(['fundo' => 'Não foi possível converter o PDF no navegador. Atualize a página e selecione o PDF de novo, ou envie a arte em JPG ou PNG.']);
    }
    $info = @getimagesize($tmp);
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true) || !$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        throw new ValidacaoException(['imagem' => 'Envie a assinatura como imagem PNG (de preferência com fundo transparente) ou JPG.']);
    }
    if (filesize($tmp) > 10 * 1024 * 1024 || $info[0] * $info[1] > 25_000_000) {
        throw new ValidacaoException(['imagem' => 'A imagem deve ter até 10 MB.']);
    }
    $orig = @imagecreatefromstring((string) file_get_contents($tmp));
    if (!$orig) {
        throw new ValidacaoException(['imagem' => 'Não foi possível ler a imagem enviada.']);
    }
    $w = imagesx($orig);
    $h = imagesy($orig);
    $max = 1600;
    if (max($w, $h) > $max) {
        $k = $max / max($w, $h);
        $nw = max(1, (int) round($w * $k));
        $nh = max(1, (int) round($h * $k));
    } else {
        [$nw, $nh] = [$w, $h];
    }
    $img = imagecreatetruecolor($nw, $nh);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
    imagecopyresampled($img, $orig, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($orig);

    // Papel branco -> transparente (com transição suave para não serrilhar o traço)
    $minX = $nw;
    $minY = $nh;
    $maxX = -1;
    $maxY = -1;
    for ($y = 0; $y < $nh; $y++) {
        for ($x = 0; $x < $nw; $x++) {
            $c = imagecolorat($img, $x, $y);
            $a = ($c >> 24) & 0x7F;
            $r = ($c >> 16) & 0xFF;
            $g = ($c >> 8) & 0xFF;
            $b = $c & 0xFF;
            if ($removerFundo && $a < 127) {
                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                if ($lum >= 225) {
                    $a = 127;
                } elseif ($lum > 160) {
                    $a = max($a, (int) round(($lum - 160) / 65 * 127));
                }
                imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, $r, $g, $b, $a));
            }
            if ($a < 110) {
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }
    }
    if ($maxX < 0) {
        imagedestroy($img);
        throw new ValidacaoException(['imagem' => 'A imagem parece estar vazia (nenhum traço encontrado). Desmarque "remover fundo branco" se ela for clara.']);
    }
    // Corta as margens vazias, deixando uma pequena folga
    $folga = 4;
    $cx = max(0, $minX - $folga);
    $cy = max(0, $minY - $folga);
    $cw = min($nw, $maxX + $folga + 1) - $cx;
    $ch = min($nh, $maxY + $folga + 1) - $cy;
    $final = imagecreatetruecolor($cw, $ch);
    imagealphablending($final, false);
    imagesavealpha($final, true);
    imagecopy($final, $img, 0, 0, $cx, $cy, $cw, $ch);
    imagedestroy($img);
    $arquivo = $prefixo . '-' . bin2hex(random_bytes(4)) . '.png';
    if (!imagepng($final, $pasta . DIRECTORY_SEPARATOR . $arquivo, 6)) {
        throw new EmissaoException('Não foi possível gravar a imagem.');
    }
    imagedestroy($final);
    return [$arquivo, $cw, $ch];
}
