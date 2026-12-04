<?php
/**
 * Transmissão protegida do PDF a partir da pasta local de certificados (fora da raiz pública).
 * GET ?c=<token da sessão>[&modo=inline]
 * Só funciona para certificados liberados na sessão após a confirmação do código.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$token = (string) ($_GET['c'] ?? '');
$inline = ($_GET['modo'] ?? '') === 'inline';
$tipoLog = $inline ? 'visualizar' : 'download';

$cert = consulta_autorizar($token);
if ($cert === null) {
    log_consulta($tipoLog, 'negado');
    pagina_erro(403, 'Acesso não autorizado', 'Para acessar o certificado, faça a consulta e confirme o código enviado ao seu e-mail.');
}

try {
    // Bloqueia "../" e links para fora da pasta; confere extensão, MIME e assinatura %PDF-.
    $arquivo = certificados_repositorio()->arquivoValidado((string) $cert['arquivo_caminho']);
} catch (ArquivoNaoEncontradoException $e) {
    registrar_log('aviso', "Certificado #{$cert['id']}: arquivo ausente — " . $e->getMessage());
    log_consulta($tipoLog, 'arquivo_ausente', (int) $cert['id']);
    pagina_erro(404, 'Certificado indisponível no momento', 'O arquivo do seu certificado não está disponível agora. Tente novamente mais tarde ou entre em contato com o SESI.');
} catch (ArquivoInvalidoException $e) {
    registrar_log('erro', "Certificado #{$cert['id']}: arquivo inválido — " . $e->getMessage());
    log_consulta($tipoLog, 'arquivo_invalido', (int) $cert['id']);
    pagina_erro(422, 'Certificado indisponível no momento', 'Não foi possível abrir o arquivo do seu certificado. Entre em contato com o SESI.');
} catch (ArmazenamentoIndisponivelException $e) {
    registrar_log('erro', 'Pasta de certificados indisponível no download: ' . $e->getMessage());
    log_consulta($tipoLog, 'erro_pasta', (int) $cert['id']);
    pagina_erro(503, 'Serviço temporariamente indisponível', 'Não conseguimos acessar o repositório de certificados agora. Tente novamente em alguns minutos.');
}

$fp = @fopen($arquivo['caminho'], 'rb');
if ($fp === false) {
    registrar_log('erro', "Certificado #{$cert['id']}: falha ao abrir o arquivo para leitura.");
    pagina_erro(503, 'Serviço temporariamente indisponível', 'Não conseguimos acessar o repositório de certificados agora. Tente novamente em alguns minutos.');
}

$_SESSION['consulta']['acessos'] = (int) ($_SESSION['consulta']['acessos'] ?? 0) + 1;
session_write_close();
log_consulta($tipoLog, 'sucesso', (int) $cert['id']);

$nomeArquivo = nome_arquivo_certificado((string) $cert['nome']);

while (ob_get_level() > 0) {
    ob_end_clean();
}
set_time_limit(120);
header('Content-Type: application/pdf');
header(sprintf('Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s', $inline ? 'inline' : 'attachment', $nomeArquivo, rawurlencode($nomeArquivo)));
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
// O visualizador de PDF do navegador precisa de uma CSP própria; mantém o bloqueio de incorporação por terceiros.
header("Content-Security-Policy: frame-ancestors 'self'");
header('Content-Length: ' . $arquivo['tamanho']);

while (!feof($fp)) {
    echo fread($fp, 65536);
    flush();
}
fclose($fp);
exit;
