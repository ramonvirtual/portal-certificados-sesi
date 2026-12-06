<?php
/**
 * Gerador de QR Code (ISO/IEC 18004) em PHP puro, sem serviços externos.
 * Modo byte (UTF-8), níveis de correção L/M/Q/H, versões 1 a 40, escolha automática da máscara.
 * Implementação baseada no algoritmo de referência de Project Nayuki (licença MIT).
 *
 * Uso:
 *   $m = QrCodigo::gerar('https://exemplo/validar.php?codigo=...', 'M');  // matriz bool[linha][coluna]
 *   qr_svg($m) / qr_desenhar_pdf($pdf, $m, x, y, tamanho)
 */
declare(strict_types=1);

final class QrCodigo
{
    private const ECC_POR_BLOCO = [
        'L' => [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];
    private const BLOCOS = [
        'L' => [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];
    private const BITS_FORMATO = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    private int $tam;
    /** @var array<int,array<int,bool>> */
    private array $mod = [];
    /** @var array<int,array<int,bool>> */
    private array $func = [];

    private function __construct(private int $versao, private string $ecc)
    {
        $this->tam = $versao * 4 + 17;
        $linha = array_fill(0, $this->tam, false);
        $this->mod = array_fill(0, $this->tam, $linha);
        $this->func = array_fill(0, $this->tam, $linha);
    }

    /**
     * Gera a matriz do QR Code. $mascara: -1 = escolhe a de menor penalidade (padrão).
     * @return array<int,array<int,bool>> true = módulo escuro
     */
    public static function gerar(string $texto, string $ecc = 'M', int $mascara = -1): array
    {
        $ecc = strtoupper($ecc);
        if (!isset(self::BITS_FORMATO[$ecc])) {
            throw new InvalidArgumentException('Nível de correção inválido.');
        }
        $bytes = array_values(unpack('C*', $texto) ?: []);
        $versao = 0;
        for ($v = 1; $v <= 40; $v++) {
            $bitsContagem = $v <= 9 ? 8 : 16;
            $necessarios = 4 + $bitsContagem + 8 * count($bytes);
            if (count($bytes) < (1 << $bitsContagem) && $necessarios <= self::codigosDados($v, $ecc) * 8) {
                $versao = $v;
                break;
            }
        }
        if ($versao === 0) {
            throw new InvalidArgumentException('Texto longo demais para um QR Code.');
        }
        // Sobe o nível de correção se ainda couber na mesma versão (mais resistente a sujeira/dobras)
        foreach (['M', 'Q', 'H'] as $melhor) {
            if (array_search($melhor, ['L', 'M', 'Q', 'H'], true) > array_search($ecc, ['L', 'M', 'Q', 'H'], true)
                && 4 + ($versao <= 9 ? 8 : 16) + 8 * count($bytes) <= self::codigosDados($versao, $melhor) * 8) {
                $ecc = $melhor;
            }
        }

        // Sequência de bits: modo byte (0100), contagem, dados, terminador e preenchimento
        $bits = [];
        $add = static function (int $valor, int $n) use (&$bits): void {
            for ($i = $n - 1; $i >= 0; $i--) {
                $bits[] = ($valor >> $i) & 1;
            }
        };
        $add(4, 4);
        $add(count($bytes), $versao <= 9 ? 8 : 16);
        foreach ($bytes as $b) {
            $add($b, 8);
        }
        $capacidade = self::codigosDados($versao, $ecc) * 8;
        $add(0, min(4, $capacidade - count($bits)));
        $add(0, (8 - count($bits) % 8) % 8);
        for ($p = 0xEC; count($bits) < $capacidade; $p ^= 0xEC ^ 0x11) {
            $add($p, 8);
        }
        $dados = [];
        foreach (array_chunk($bits, 8) as $oct) {
            $v = 0;
            foreach ($oct as $b) {
                $v = ($v << 1) | $b;
            }
            $dados[] = $v;
        }

        $qr = new self($versao, $ecc);
        $qr->desenharPadroes();
        $qr->desenharCodigos($qr->adicionarCorrecao($dados));
        if ($mascara < 0) {
            $menor = PHP_INT_MAX;
            for ($m = 0; $m < 8; $m++) {
                $qr->aplicarMascara($m);
                $qr->desenharFormato($m);
                $pen = $qr->penalidade();
                if ($pen < $menor) {
                    $mascara = $m;
                    $menor = $pen;
                }
                $qr->aplicarMascara($m);   // desfaz (XOR)
            }
        }
        $qr->aplicarMascara($mascara);
        $qr->desenharFormato($mascara);
        return $qr->mod;
    }

    private static function modulosDados(int $v): int
    {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $n = intdiv($v, 7) + 2;
            $r -= (25 * $n - 10) * $n - 55;
            if ($v >= 7) {
                $r -= 36;
            }
        }
        return $r;
    }

    private static function codigosDados(int $v, string $ecc): int
    {
        return intdiv(self::modulosDados($v), 8) - self::ECC_POR_BLOCO[$ecc][$v] * self::BLOCOS[$ecc][$v];
    }

    private function set(int $x, int $y, bool $escuro): void
    {
        $this->mod[$y][$x] = $escuro;
        $this->func[$y][$x] = true;
    }

    private function desenharPadroes(): void
    {
        for ($i = 0; $i < $this->tam; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->tam - 4, 3], [3, $this->tam - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $this->tam && $y >= 0 && $y < $this->tam) {
                        $d = max(abs($dx), abs($dy));
                        $this->set($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = $this->posicoesAlinhamento();
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->desenharFormato(0);   // reserva a área (valor definitivo depois da máscara)
        if ($this->versao >= 7) {
            $rem = $this->versao;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($this->versao << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $b = (($bits >> $i) & 1) === 1;
                $a = $this->tam - 11 + $i % 3;
                $c = intdiv($i, 3);
                $this->set($a, $c, $b);
                $this->set($c, $a, $b);
            }
        }
    }

    /** @return int[] */
    private function posicoesAlinhamento(): array
    {
        if ($this->versao === 1) {
            return [];
        }
        $n = intdiv($this->versao, 7) + 2;
        $passo = $this->versao === 32 ? 26 : intdiv($this->versao * 4 + $n * 2 + 1, $n * 2 - 2) * 2;
        $r = [6];
        for ($i = 0, $p = $this->tam - 7; $i < $n - 1; $i++, $p -= $passo) {
            array_splice($r, 1, 0, [$p]);
        }
        return $r;
    }

    private function desenharFormato(int $mascara): void
    {
        $dado = (self::BITS_FORMATO[$this->ecc] << 3) | $mascara;
        $rem = $dado;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($dado << 10) | $rem) ^ 0x5412;
        $b = static fn (int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $b($i));
        }
        $this->set(8, 7, $b(6));
        $this->set(8, 8, $b(7));
        $this->set(7, 8, $b(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $b($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->tam - 1 - $i, 8, $b($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->tam - 15 + $i, $b($i));
        }
        $this->set(8, $this->tam - 8, true);
    }

    /** @param int[] $dados @return int[] */
    private function adicionarCorrecao(array $dados): array
    {
        $nBlocos = self::BLOCOS[$this->ecc][$this->versao];
        $eccLen = self::ECC_POR_BLOCO[$this->ecc][$this->versao];
        $brutos = intdiv(self::modulosDados($this->versao), 8);
        $curtos = $nBlocos - $brutos % $nBlocos;
        $lenCurto = intdiv($brutos, $nBlocos);
        $divisor = self::rsDivisor($eccLen);
        $blocos = [];
        for ($i = 0, $k = 0; $i < $nBlocos; $i++) {
            $tam = $lenCurto - $eccLen + ($i < $curtos ? 0 : 1);
            $dat = array_slice($dados, $k, $tam);
            $k += $tam;
            $ecc = self::rsResto($dat, $divisor);
            if ($i < $curtos) {
                $dat[] = 0;
            }
            $blocos[] = array_merge($dat, $ecc);
        }
        $r = [];
        $len = count($blocos[0]);
        for ($i = 0; $i < $len; $i++) {
            foreach ($blocos as $j => $bl) {
                if ($i !== $lenCurto - $eccLen || $j >= $curtos) {
                    $r[] = $bl[$i];
                }
            }
        }
        return $r;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    /** @return int[] */
    private static function rsDivisor(int $grau): array
    {
        $r = array_fill(0, $grau, 0);
        $r[$grau - 1] = 1;
        $raiz = 1;
        for ($i = 0; $i < $grau; $i++) {
            for ($j = 0; $j < $grau; $j++) {
                $r[$j] = self::gfMul($r[$j], $raiz);
                if ($j + 1 < $grau) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $raiz = self::gfMul($raiz, 0x02);
        }
        return $r;
    }

    /** @param int[] $dados @param int[] $divisor @return int[] */
    private static function rsResto(array $dados, array $divisor): array
    {
        $r = array_fill(0, count($divisor), 0);
        foreach ($dados as $b) {
            $f = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($divisor as $i => $c) {
                $r[$i] ^= self::gfMul($c, $f);
            }
        }
        return $r;
    }

    /** @param int[] $dados */
    private function desenharCodigos(array $dados): void
    {
        $i = 0;
        $total = count($dados) * 8;
        for ($dir = $this->tam - 1; $dir >= 1; $dir -= 2) {
            if ($dir === 6) {
                $dir = 5;
            }
            for ($v = 0; $v < $this->tam; $v++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $dir - $j;
                    $sobe = (($dir + 1) & 2) === 0;
                    $y = $sobe ? $this->tam - 1 - $v : $v;
                    if (!$this->func[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($dados[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function aplicarMascara(int $m): void
    {
        for ($y = 0; $y < $this->tam; $y++) {
            for ($x = 0; $x < $this->tam; $x++) {
                if ($this->func[$y][$x]) {
                    continue;
                }
                $inv = match ($m) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    7 => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($inv) {
                    $this->mod[$y][$x] = !$this->mod[$y][$x];
                }
            }
        }
    }

    /** Penalidade da norma (regras N1 a N4). */
    private function penalidade(): int
    {
        $t = $this->tam;
        $p = 0;
        $escuros = 0;
        for ($eixo = 0; $eixo < 2; $eixo++) {
            for ($a = 0; $a < $t; $a++) {
                $linha = '';
                for ($b = 0; $b < $t; $b++) {
                    $linha .= ($eixo === 0 ? $this->mod[$a][$b] : $this->mod[$b][$a]) ? '1' : '0';
                }
                if ($eixo === 0) {
                    $escuros += substr_count($linha, '1');
                }
                preg_match_all('/0{5,}|1{5,}/', $linha, $runs);
                foreach ($runs[0] as $r) {
                    $p += 3 + strlen($r) - 5;
                }
                $p += 40 * (substr_count('0000' . $linha . '0000', '10111010000') + substr_count('0000' . $linha . '0000', '00001011101'));
            }
        }
        for ($y = 0; $y < $t - 1; $y++) {
            for ($x = 0; $x < $t - 1; $x++) {
                $c = $this->mod[$y][$x];
                if ($c === $this->mod[$y][$x + 1] && $c === $this->mod[$y + 1][$x] && $c === $this->mod[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $total = $t * $t;
        $k = intdiv(abs($escuros * 20 - $total * 10) + $total - 1, $total) - 1;
        return $p + max(0, $k) * 10;
    }
}

/** QR Code em SVG (para telas). Margem de 4 módulos, como pede a norma. */
function qr_svg(array $matriz, int $pixels = 220, string $cor = '#10213f', string $titulo = 'QR Code'): string
{
    $n = count($matriz);
    $tot = $n + 8;
    $caminho = '';
    foreach ($matriz as $y => $linha) {
        $x = 0;
        while ($x < $n) {
            if (!$linha[$x]) {
                $x++;
                continue;
            }
            $ini = $x;
            while ($x < $n && $linha[$x]) {
                $x++;
            }
            $caminho .= 'M' . ($ini + 4) . ' ' . ($y + 4) . 'h' . ($x - $ini) . 'v1h-' . ($x - $ini) . 'z';
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $tot . ' ' . $tot . '" width="' . $pixels . '" height="' . $pixels
        . '" role="img" aria-label="' . e($titulo) . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="' . e($cor) . '" d="' . $caminho . '"/></svg>';
}

/** Desenha o QR Code no PDF como vetores (nítido em qualquer impressão), com fundo branco e margem. Medidas em pontos. */
function qr_desenhar_pdf(PdfDocumento $pdf, array $matriz, float $x, float $y, float $tamanho, array $cor = [0.063, 0.129, 0.247]): void
{
    $n = count($matriz);
    $margem = 2;   // módulos de margem branca em volta (o fundo do certificado já é claro)
    $m = $tamanho / ($n + 2 * $margem);
    $pdf->retangulos([[$x, $y, $tamanho, $tamanho]], [1, 1, 1]);
    $rets = [];
    foreach ($matriz as $l => $linha) {
        $c = 0;
        while ($c < $n) {
            if (!$linha[$c]) {
                $c++;
                continue;
            }
            $ini = $c;
            while ($c < $n && $linha[$c]) {
                $c++;
            }
            // pequena sobreposição evita linhas finas entre módulos em alguns leitores de PDF
            $rets[] = [$x + ($ini + $margem) * $m, $y + ($l + $margem) * $m, ($c - $ini) * $m + 0.02, $m + 0.02];
        }
    }
    $pdf->retangulos($rets, $cor);
}
