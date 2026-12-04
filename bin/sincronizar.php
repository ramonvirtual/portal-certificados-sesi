<?php
/**
 * Sincronização agendada com a pasta de certificados (cron / Agendador de Tarefas do Windows).
 * Windows: php.exe C:\\portal-certificados-sesi\\bin\\sincronizar.php
 * Uso: php bin/sincronizar.php
 * Exemplo de cron (a cada hora): 0 * * * * /usr/bin/php /var/www/portal-certificados-sesi/bin/sincronizar.php >> /var/www/portal-certificados-sesi/logs/cron.log 2>&1
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/bootstrap.php';
@set_time_limit(0);
@ini_set('memory_limit', '1024M');

try {
    $r = sincronizar_certificados('cli');
    echo '[' . date('Y-m-d H:i:s') . '] OK: ' . $r['mensagem'] . PHP_EOL;
    exit(0);
} catch (SincronizacaoEmAndamentoException $e) {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
