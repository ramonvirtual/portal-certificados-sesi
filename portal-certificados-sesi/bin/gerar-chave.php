<?php
/**
 * Gera uma APP_KEY aleatória (64 caracteres hexadecimais).
 * Uso: php bin/gerar-chave.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL;
