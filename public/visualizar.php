<?php
/**
 * Visualização do certificado no navegador, com retorno à consulta e opção de download.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$token = (string) ($_GET['c'] ?? '');
$cert = consulta_autorizar($token);
if ($cert === null) {
    log_consulta('visualizar', 'negado');
    pagina_erro(403, 'Acesso não autorizado', 'Para visualizar o certificado, faça a consulta e confirme o código enviado ao seu e-mail.');
}

$titulo = 'Visualizar certificado';
$classeBody = 'pagina-visualizar';
$srcInline = url('download.php') . '?c=' . rawurlencode($token) . '&modo=inline';
$srcDownload = url('download.php') . '?c=' . rawurlencode($token);
require BASE_PATH . '/includes/header.php';
?>
<div class="container">
    <div class="barra-visualizar">
        <a class="btn btn-claro" href="<?= e(url('')) ?>">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M15 18 9 12l6-6"/></svg>
            <span>Voltar à consulta</span>
        </a>
        <div class="barra-titulo">
            <strong><?= e($cert['nome']) ?></strong>
            <span><?= e(nome_arquivo_certificado($cert['nome'])) ?></span>
        </div>
        <div class="barra-acoes">
            <a class="btn btn-secundario" href="<?= e($srcInline) ?>" target="_blank" rel="noopener">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
                <span>Tela cheia</span>
            </a>
            <a class="btn btn-primario" href="<?= e($srcDownload) ?>">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 3v12m0 0-5-5m5 5 5-5M4 21h16"/></svg>
                <span>Baixar PDF</span>
            </a>
        </div>
    </div>
    <div class="moldura-pdf">
        <iframe src="<?= e($srcInline) ?>" title="Certificado de <?= e($cert['nome']) ?>" loading="eager"></iframe>
        <p class="aviso-pdf">Não conseguiu visualizar? Alguns celulares não exibem PDF dentro da página —
            use <a href="<?= e($srcDownload) ?>">Baixar PDF</a> ou <a href="<?= e($srcInline) ?>" target="_blank" rel="noopener">abrir em tela cheia</a>.</p>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
