<?php
/**
 * Política de retenção (LGPD): anonimiza IPs antigos e remove códigos/limites expirados.
 * Uso: php bin/limpeza.php   (recomendado: cron diário)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$r = aplicar_retencao();
foreach ($r as $k => $v) {
    echo str_pad($k, 26) . ': ' . (int) $v . PHP_EOL;
}
