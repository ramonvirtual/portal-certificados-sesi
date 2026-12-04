<?php
/**
 * Processa emissões/envios em lote pela linha de comando (opcional).
 * Útil para turmas grandes ou para deixar no Agendador de Tarefas do Windows / cron:
 *   php bin/processar-tarefas.php          (processa todas as tarefas pendentes)
 *   php bin/processar-tarefas.php 12       (só a tarefa #12)
 * O painel também processa as tarefas sozinho enquanto a página de progresso estiver aberta.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/bootstrap.php';
set_time_limit(0);

$ids = isset($argv[1]) ? [(int) $argv[1]] : db()->query("SELECT id FROM tarefas WHERE status IN ('pendente','processando') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
if (!$ids) {
    echo "Nenhuma tarefa pendente.\n";
    exit(0);
}
foreach ($ids as $id) {
    $t = tarefa_buscar((int) $id);
    if (!$t) {
        fwrite(STDERR, "Tarefa #{$id} não encontrada.\n");
        continue;
    }
    echo "Tarefa #{$id}: {$t['descricao']}\n";
    do {
        $t = tarefa_processar((int) $id, 60);
        printf("  %d de %d (%d ok, %d com erro)\n", $t['processados'], $t['total'], $t['sucesso'], $t['falhas']);
    } while (($t['status'] ?? '') === 'processando');
    echo "  Situação: {$t['status']}\n";
}
