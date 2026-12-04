<?php
/**
 * Download protegido de anexos (PDF) do suporte.
 * Liberado para a equipe logada ou para o participante com acesso à solicitação.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$id = (int) ($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM suporte_anexos WHERE id = ?');
$st->execute([$id]);
$anexo = $st->fetch();

if (!$anexo || !suporte_anexo_autorizado($anexo)) {
    pagina_erro(403, 'Acesso não autorizado', 'Para abrir este anexo, acesse a solicitação com o protocolo e o e-mail informados.');
}

$pasta = realpath((string) config('suporte.anexos_pasta'));
$caminho = $pasta !== false && preg_match('#^\d{4}-\d{2}/[a-f0-9]{32}\.pdf$#', (string) $anexo['arquivo'])
    ? realpath($pasta . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $anexo['arquivo']))
    : false;
if ($caminho === false || !str_starts_with($caminho, $pasta . DIRECTORY_SEPARATOR) || !is_file($caminho)) {
    registrar_log('erro', "Anexo #{$id} não encontrado na pasta do suporte.");
    pagina_erro(404, 'Anexo indisponível', 'Este arquivo não está mais disponível.');
}

session_write_close();
$nome = preg_replace('/[^\pL\pN ._\-()]/u', '_', (string) $anexo['nome_original']) ?: 'anexo.pdf';
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header(sprintf('Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s',
    isset($_GET['ver']) ? 'inline' : 'attachment', str_replace('"', '', $nome), rawurlencode($nome)));
header('Content-Length: ' . filesize($caminho));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: frame-ancestors 'self'");
readfile($caminho);
exit;
