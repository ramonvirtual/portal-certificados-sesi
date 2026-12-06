<?php
/**
 * Inicialização comum a todas as páginas e scripts de linha de comando.
 */
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/config/config.php';
require_once BASE_PATH . '/includes/functions.php';
require_once BASE_PATH . '/includes/seguranca.php';
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/config/armazenamento.php';
require_once BASE_PATH . '/includes/mailer.php';
require_once BASE_PATH . '/includes/certificados.php';
require_once BASE_PATH . '/includes/suporte.php';
require_once BASE_PATH . '/includes/pdf.php';
require_once BASE_PATH . '/includes/certificado_visual.php';
require_once BASE_PATH . '/includes/validacao.php';
require_once BASE_PATH . '/includes/emissao.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/configuracoes.php';

date_default_timezone_set(config('app.timezone'));
mb_internal_encoding('UTF-8');
registrar_tratamento_erros();

if (strlen((string) config('app.key')) < 32) {
    registrar_log('erro', 'APP_KEY ausente ou curta demais. Gere uma com: php bin/gerar-chave.php');
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "APP_KEY ausente ou curta. Execute: php bin/gerar-chave.php\n");
        exit(1);
    }
    pagina_erro(500, 'Portal não configurado', 'O portal ainda não foi configurado corretamente. Contate o administrador.');
}

if (PHP_SAPI !== 'cli') {
    exigir_https();
    enviar_cabecalhos_seguranca();
    iniciar_sessao();
}
