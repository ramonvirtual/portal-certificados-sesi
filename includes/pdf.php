<?php
/**
 * Gerador de PDF em PHP puro (sem bibliotecas e sem programas externos).
 *
 * Funciona em qualquer hospedagem (Hostinger, cPanel, etc.): usa apenas as extensões zlib e mbstring/iconv.
 * Recursos: páginas de qualquer tamanho, imagem de fundo JPEG, fontes TrueType embutidas
 * (acentos do português via codificação WinAnsi) e texto em qualquer posição.
 */
declare(strict_types=1);

final class PdfException extends RuntimeException
{
}

/** Fonte TrueType (.ttf) lida diretamente do arquivo: métricas e larguras para a codificação WinAnsi. */
final class FonteTTF
{
    public string $dados;
    public string $nomePs = 'Fonte';
    public int $upm = 1000;
    /** @var array<int,int> código WinAnsi (32..255) => largura em 1/1000 de em */
    public array $larguras = [];
    public float $ascent = 750;
    public float $descent = -250;
    public float $capHeight = 700;
    public array $bbox = [0, -250, 1000, 750];
    public float $italicAngle = 0;
    public int $flags = 32;
    public int $stemV = 80;

    private static array $cache = [];

    public static function carregar(string $arquivo): self
    {
        return self::$cache[$arquivo] ??= new self($arquivo);
    }

    private function __construct(string $arquivo)
    {
        $d = @file_get_contents($arquivo);
        if ($d === false || strlen($d) < 12) {
            throw new PdfException('Fonte não encontrada: ' . basename($arquivo));
        }
        if (substr($d, 0, 4) === 'OTTO') {
            throw new PdfException('Use fontes TrueType (.ttf). Fontes OpenType CFF (.otf) não são suportadas.');
        }
        $this->dados = $d;
        $tab = [];
        $n = self::u16($d, 4);
        for ($i = 0; $i < $n; $i++) {
            $p = 12 + 16 * $i;
            $tab[substr($d, $p, 4)] = [self::u32($d, $p + 8), self::u32($d, $p + 12)];
        }
        foreach (['head', 'hhea', 'hmtx', 'cmap'] as $obrig) {
            if (!isset($tab[$obrig])) {
                throw new PdfException('Fonte TrueType incompleta (' . $obrig . '): ' . basename($arquivo));
            }
        }
        $h = $tab['head'][0];
        $this->upm = self::u16($d, $h + 18) ?: 1000;
        $k = 1000 / $this->upm;
        $this->bbox = [self::s16($d, $h + 36) * $k, self::s16($d, $h + 38) * $k, self::s16($d, $h + 40) * $k, self::s16($d, $h + 42) * $k];
        $macStyle = self::u16($d, $h + 44);

        $hh = $tab['hhea'][0];
        $this->ascent = self::s16($d, $hh + 4) * $k;
        $this->descent = self::s16($d, $hh + 6) * $k;
        $nMetricas = self::u16($d, $hh + 34);

        $peso = 400;
        $this->capHeight = $this->ascent * 0.9;
        if (isset($tab['OS/2'])) {
            $o = $tab['OS/2'][0];
            $peso = self::u16($d, $o + 4);
            if (self::u16($d, $o) >= 2 && $tab['OS/2'][1] >= 90) {
                $this->capHeight = self::s16($d, $o + 88) * $k ?: $this->capHeight;
            }
        }
        if (isset($tab['post'])) {
            $p = $tab['post'][0];
            $this->italicAngle = self::s16($d, $p + 4) + self::u16($d, $p + 6) / 65536;
        }
        $this->stemV = $peso >= 600 ? 140 : 80;
        $this->flags = 32 | (($this->italicAngle != 0 || ($macStyle & 2)) ? 64 : 0);
        $this->nomePs = $this->lerNome($d, $tab['name'] ?? null) ?: pathinfo($arquivo, PATHINFO_FILENAME);

        // Larguras (hmtx) dos glifos usados pela codificação WinAnsi (cmap 3,1 formato 4)
        $mapa = $this->lerCmap($d, $tab['cmap'][0]);
        $hm = $tab['hmtx'][0];
        $ultima = self::u16($d, $hm + 4 * ($nMetricas - 1));
        for ($c = 32; $c <= 255; $c++) {
            $u = mb_ord((string) mb_convert_encoding(chr($c), 'UTF-8', 'Windows-1252'), 'UTF-8');
            $g = $mapa[$u] ?? 0;
            $adv = $g < $nMetricas ? self::u16($d, $hm + 4 * $g) : $ultima;
            $this->larguras[$c] = (int) round($adv * $k);
        }
    }

    /** Largura do texto (já em WinAnsi) em pontos, no tamanho informado. */
    public function largura(string $win, float $tamanho): float
    {
        $s = 0;
        for ($i = 0, $n = strlen($win); $i < $n; $i++) {
            $s += $this->larguras[ord($win[$i])] ?? 500;
        }
        return $s * $tamanho / 1000;
    }

    private function lerCmap(string $d, int $base): array
    {
        $n = self::u16($d, $base + 2);
        $sub = null;
        for ($i = 0; $i < $n; $i++) {
            $p = $base + 4 + 8 * $i;
            $plat = self::u16($d, $p);
            $enc = self::u16($d, $p + 2);
            $off = $base + self::u32($d, $p + 4);
            if (self::u16($d, $off) === 4 && (($plat === 3 && $enc === 1) || $plat === 0)) {
                $sub = $off;
                if ($plat === 3) {
                    break;
                }
            }
        }
        if ($sub === null) {
            throw new PdfException('A fonte não tem tabela de caracteres Unicode compatível.');
        }
        $segX2 = self::u16($d, $sub + 6);
        $seg = intdiv($segX2, 2);
        $ends = $sub + 14;
        $starts = $ends + $segX2 + 2;
        $deltas = $starts + $segX2;
        $ranges = $deltas + $segX2;
        $mapa = [];
        for ($c = 32; $c <= 255; $c++) {
            $u = mb_ord((string) mb_convert_encoding(chr($c), 'UTF-8', 'Windows-1252'), 'UTF-8');
            for ($s = 0; $s < $seg; $s++) {
                if ($u > self::u16($d, $ends + 2 * $s)) {
                    continue;
                }
                $ini = self::u16($d, $starts + 2 * $s);
                if ($u < $ini) {
                    break;
                }
                $delta = self::s16($d, $deltas + 2 * $s);
                $ro = self::u16($d, $ranges + 2 * $s);
                if ($ro === 0) {
                    $g = ($u + $delta) & 0xFFFF;
                } else {
                    $g = self::u16($d, $ranges + 2 * $s + $ro + 2 * ($u - $ini));
                    $g = $g ? ($g + $delta) & 0xFFFF : 0;
                }
                $mapa[$u] = $g;
                break;
            }
        }
        return $mapa;
    }

    private function lerNome(string $d, ?array $t): string
    {
        if (!$t) {
            return '';
        }
        $b = $t[0];
        $n = self::u16($d, $b + 2);
        $strOff = $b + self::u16($d, $b + 4);
        for ($i = 0; $i < $n; $i++) {
            $p = $b + 6 + 12 * $i;
            if (self::u16($d, $p + 6) !== 6) {
                continue;
            }
            $s = substr($d, $strOff + self::u16($d, $p + 10), self::u16($d, $p + 8));
            if (self::u16($d, $p) === 3 || self::u16($d, $p) === 0) {
                $s = (string) mb_convert_encoding($s, 'UTF-8', 'UTF-16BE');
            }
            $s = (string) preg_replace('/[^A-Za-z0-9\-]/', '', $s);
            if ($s !== '') {
                return $s;
            }
        }
        return '';
    }

    private static function u16(string $d, int $p): int
    {
        return (ord($d[$p]) << 8) | ord($d[$p + 1]);
    }

    private static function s16(string $d, int $p): int
    {
        $v = self::u16($d, $p);
        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    private static function u32(string $d, int $p): int
    {
        return (int) unpack('N', substr($d, $p, 4))[1];
    }
}

/** Documento PDF simples: páginas com imagem de fundo e textos posicionados. Unidades em pontos (1/72"). */
final class PdfDocumento
{
    private array $paginas = [];
    private int $atual = -1;
    /** @var array<string,array{nome:string,fonte:FonteTTF}> */
    private array $fontes = [];
    /** @var array<string,array{nome:string,arquivo:string}> */
    private array $imagens = [];
    /** @var array<int,array<int,array{0:float,1:float,2:float,3:float,4:string}>> */
    private array $links = [];

    public function __construct(public readonly float $largura, public readonly float $altura, private string $titulo = '')
    {
    }

    public function paginasCount(): int
    {
        return count($this->paginas);
    }

    public function novaPagina(): void
    {
        $this->paginas[] = '';
        $this->atual = count($this->paginas) - 1;
    }

    /** Desenha uma imagem JPEG ocupando a página inteira. */
    public function fundo(string $jpeg): void
    {
        $this->imagem($jpeg, 0, 0, $this->largura, $this->altura);
    }

    /** Imagem JPEG ou PNG (com transparência) na posição (x, y a partir do topo), com largura e altura em pontos. */
    public function imagem(string $arquivo, float $x, float $y, float $l, float $a): void
    {
        $chave = realpath($arquivo) ?: $arquivo;
        if (!isset($this->imagens[$chave])) {
            $info = @getimagesize($arquivo);
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                throw new PdfException('Imagem inválida (use JPG ou PNG): ' . basename($arquivo));
            }
            $this->imagens[$chave] = ['nome' => 'Im' . (count($this->imagens) + 1), 'arquivo' => $arquivo, 'info' => $info];
        }
        $this->paginas[$this->atual] .= sprintf("q %.3F 0 0 %.3F %.3F %.3F cm /%s Do Q\n", $l, $a, $x, $this->altura - $y - $a, $this->imagens[$chave]['nome']);
    }

    /** Retângulos preenchidos [[x, y, largura, altura], ...] (y a partir do topo), em uma cor RGB 0..1. */
    public function retangulos(array $rets, array $cor): void
    {
        if (!$rets) {
            return;
        }
        $s = sprintf("q %.3F %.3F %.3F rg\n", $cor[0], $cor[1], $cor[2]);
        foreach ($rets as [$x, $y, $l, $a]) {
            $s .= sprintf("%.3F %.3F %.3F %.3F re\n", $x, $this->altura - $y - $a, $l, $a);
        }
        $this->paginas[$this->atual] .= $s . "f Q\n";
    }

    /** Área clicável que abre um endereço (ex.: o QR Code leva à página de validação). */
    public function link(float $x, float $y, float $l, float $a, string $url): void
    {
        if (!preg_match('#^https?://#i', $url)) {
            return;
        }
        $this->links[$this->atual][] = [$x, $this->altura - $y - $a, $x + $l, $this->altura - $y, $url];
    }

    /** Escreve um trecho de texto (UTF-8) com a linha de base em (x, y), y medido a partir do topo. */
    public function texto(FonteTTF $f, float $tamanho, float $x, float $yBase, string $utf8, array $cor = [0, 0, 0]): void
    {
        $win = pdf_winansi($utf8);
        if ($win === '') {
            return;
        }
        $nome = $this->registrarFonte($f);
        $esc = strtr($win, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r']);
        $this->paginas[$this->atual] .= sprintf("BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.3F %.3F Tm (%s) Tj ET\n",
            $nome, $tamanho, $cor[0], $cor[1], $cor[2], $x, $this->altura - $yBase, $esc);
    }

    public function registrarFonte(FonteTTF $f): string
    {
        $id = spl_object_id($f);
        return ($this->fontes[$id] ??= ['nome' => 'F' . (count($this->fontes) + 1), 'fonte' => $f])['nome'];
    }

    /** Gera o conteúdo binário do PDF. */
    public function gerar(): string
    {
        $obj = [];
        $novo = static function (string $corpo) use (&$obj): int {
            $obj[] = $corpo;
            return count($obj);
        };
        $stream = static function (string $dados, string $dic = '') use ($novo): int {
            $z = (string) gzcompress($dados, 6);
            return $novo('<< ' . $dic . ' /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n" . $z . "\nendstream");
        };

        $catalogo = $novo('');
        $raizPaginas = $novo('');
        $info = $novo('<< /Producer (Portal de Certificados SESI) /Title (' . strtr(pdf_winansi($this->titulo), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') /CreationDate (D:' . date('YmdHis') . ') >>');

        $recFontes = '';
        foreach ($this->fontes as $f) {
            $t = $f['fonte'];
            $arq = $stream($t->dados, '/Length1 ' . strlen($t->dados));
            $desc = $novo(sprintf('<< /Type /FontDescriptor /FontName /%s /Flags %d /FontBBox [%d %d %d %d] /ItalicAngle %.2F /Ascent %d /Descent %d /CapHeight %d /StemV %d /FontFile2 %d 0 R >>',
                $t->nomePs, $t->flags, ...array_map('intval', $t->bbox), ...[$t->italicAngle, (int) $t->ascent, (int) $t->descent, (int) $t->capHeight, $t->stemV, $arq]));
            $fid = $novo(sprintf('<< /Type /Font /Subtype /TrueType /BaseFont /%s /FirstChar 32 /LastChar 255 /Widths [%s] /Encoding /WinAnsiEncoding /FontDescriptor %d 0 R >>',
                $t->nomePs, implode(' ', $t->larguras), $desc));
            $recFontes .= '/' . $f['nome'] . ' ' . $fid . ' 0 R ';
        }
        $recImagens = '';
        foreach ($this->imagens as $im) {
            if ($im['info'][2] === IMAGETYPE_PNG) {
                // PNG: cores (RGB) + canal de transparência (SMask), compactados com Flate
                [$rgb, $alfa, $temAlfa] = pdf_png_decodificar($im['arquivo']);
                $mask = '';
                if ($temAlfa) {
                    $za = (string) gzcompress($alfa, 6);
                    $sm = $novo(sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream",
                        $im['info'][0], $im['info'][1], strlen($za), $za));
                    $mask = ' /SMask ' . $sm . ' 0 R';
                }
                $zr = (string) gzcompress($rgb, 6);
                $iid = $novo(sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode%s /Length %d >>\nstream\n%s\nendstream",
                    $im['info'][0], $im['info'][1], $mask, strlen($zr), $zr));
                $recImagens .= '/' . $im['nome'] . ' ' . $iid . ' 0 R ';
                continue;
            }
            $cs = ($im['info']['channels'] ?? 3) === 1 ? '/DeviceGray' : (($im['info']['channels'] ?? 3) === 4 ? '/DeviceCMYK /Decode [1 0 1 0 1 0 1 0]' : '/DeviceRGB');
            $dados = (string) file_get_contents($im['arquivo']);
            $iid = $novo(sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace %s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $im['info'][0], $im['info'][1], $cs, strlen($dados), $dados));
            $recImagens .= '/' . $im['nome'] . ' ' . $iid . ' 0 R ';
        }
        $recursos = '<< /ProcSet [/PDF /Text /ImageC /ImageB]' . ($recFontes ? ' /Font << ' . $recFontes . '>>' : '') . ($recImagens ? ' /XObject << ' . $recImagens . '>>' : '') . ' >>';

        $kids = [];
        foreach ($this->paginas as $n => $conteudo) {
            $c = $stream($conteudo);
            $annots = '';
            foreach ($this->links[$n] ?? [] as [$x1, $y1, $x2, $y2, $url]) {
                $u = strtr($url, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
                $annots .= $novo(sprintf('<< /Type /Annot /Subtype /Link /Rect [%.2F %.2F %.2F %.2F] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>', $x1, $y1, $x2, $y2, $u)) . ' 0 R ';
            }
            $kids[] = $novo(sprintf('<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R%s >>',
                $raizPaginas, $this->largura, $this->altura, $recursos, $c, $annots !== '' ? ' /Annots [' . $annots . ']' : ''));
        }
        $obj[$raizPaginas - 1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static fn ($k) => $k . ' 0 R', $kids)) . '] /Count ' . count($kids) . ' >>';
        $obj[$catalogo - 1] = '<< /Type /Catalog /Pages ' . $raizPaginas . ' 0 R /PageLayout /SinglePage >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($obj as $i => $corpo) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $corpo . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= 'trailer << /Size ' . (count($obj) + 1) . ' /Root ' . $catalogo . ' 0 R /Info ' . $info . " 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        return $pdf;
    }
}

/** Converte UTF-8 para WinAnsi (Windows-1252); caracteres sem equivalente viram aproximações. */
function pdf_winansi(string $utf8): string
{
    $utf8 = strtr($utf8, ["\u{2010}" => '-', "\u{2011}" => '-', "\u{00A0}" => ' ', "\u{2212}" => '-', "\t" => ' ']);
    $r = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
    if ($r === false) {
        $r = (string) mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8');
    }
    return (string) preg_replace('/[\x00-\x1F]/', '', $r);
}

/**
 * Decodifica um PNG (via GD) em bytes RGB e alfa (0 = transparente, 255 = opaco), para embutir no PDF.
 * O resultado fica em memória durante o processo: num lote, a mesma assinatura é lida uma vez só.
 * @return array{0:string,1:string,2:bool}
 */
function pdf_png_decodificar(string $arquivo): array
{
    static $cache = [];
    $k = $arquivo . '|' . @filemtime($arquivo);
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    if (!function_exists('imagecreatefrompng')) {
        throw new PdfException('A extensão GD do PHP é necessária para imagens PNG.');
    }
    $img = @imagecreatefrompng($arquivo);
    if (!$img) {
        throw new PdfException('Não foi possível ler a imagem PNG: ' . basename($arquivo));
    }
    if (!imageistruecolor($img)) {
        imagepalettetotruecolor($img);
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $rgb = '';
    $alfa = '';
    $temAlfa = false;
    for ($y = 0; $y < $h; $y++) {
        $linhaRgb = '';
        $linhaA = '';
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($img, $x, $y);
            $a = ($c >> 24) & 0x7F; // GD: 0 = opaco, 127 = transparente
            $linhaRgb .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
            $linhaA .= chr(255 - (int) round($a * 255 / 127));
            $temAlfa = $temAlfa || $a > 0;
        }
        $rgb .= $linhaRgb;
        $alfa .= $linhaA;
    }
    imagedestroy($img);
    if (count($cache) > 20) {
        $cache = [];
    }
    return $cache[$k] = [$rgb, $alfa, $temAlfa];
}
