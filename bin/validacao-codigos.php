<?php
/**
 * Gera os códigos de validação dos certificados anteriores ao módulo e registra o SHA-256 dos PDFs existentes.
 * Não altera nenhum PDF (para ter o QR Code impresso, reemita pelo painel).
 * Uso: php bin/validacao-codigos.php [--lote=500]
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$lote = 500;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--lote=(\d+)$/', $a, $m)) {
        $lote = max(1, min(5000, (int) $m[1]));
    }
}
$total = ['codigos' => 0, 'hashes' => 0];
do {
    $r = validacao_migrar_antigos($lote);
    $total['codigos'] += $r['codigos'];
    $total['hashes'] += $r['hashes'];
    echo "Lote: {$r['codigos']} código(s), {$r['hashes']} hash(es). Restantes: {$r['restantes']}" . PHP_EOL;
} while ($r['restantes'] > 0 && ($r['codigos'] + $r['hashes']) > 0);
auditar('validacao_migracao', "CLI — códigos: {$total['codigos']} · hashes: {$total['hashes']}");
echo "Concluído: {$total['codigos']} código(s) gerado(s), {$total['hashes']} PDF(s) com impressão digital registrada. Nenhum PDF foi alterado." . PHP_EOL;
