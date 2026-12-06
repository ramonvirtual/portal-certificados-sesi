<?php
/**
 * Página pública de VALIDAÇÃO DE CERTIFICADOS.
 *  GET ?codigo=RSC-SESI-2026-XXXXXXXXXXXX            → acesso pelo QR Code (origem "qrcode")
 *  GET ?codigo=...&f=1                                → código digitado no formulário
 *  GET ?codigo=...&arquivo=ver|baixar                 → PDF original (se o download público estiver ativo e o certificado for válido)
 *
 * Só exibe dados autorizados (nome, curso, instituição, carga horária, data de emissão, código).
 * Não revela se um código inexistente "quase" existe, limita consultas por IP e registra cada consulta sem IP.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$ativa = (bool) validacao_config('ativa');
$bruto = mb_substr((string) ($_GET['codigo'] ?? ''), 0, 80);
$arquivo = (string) ($_GET['arquivo'] ?? '');

/* ---------- PDF original (download público) ---------- */
if ($ativa && $bruto !== '' && in_array($arquivo, ['ver', 'baixar'], true)) {
    $codigo = validacao_normalizar_codigo($bruto);
    $janela = max(1, (int) validacao_config('janela_min')) * 60;
    if (limite_registrar('validacao_pdf_ip', ip_cliente(), max(3, (int) validacao_config('limite_ip')), $janela)) {
        pagina_erro(429, 'Muitas solicitações', 'Aguarde alguns minutos e tente novamente.');
    }
    $c = $codigo ? validacao_buscar($codigo) : null;
    if (!validacao_config('download_publico') || !$c || $c['status'] !== 'ativo' || $c['status_validacao'] !== 'valido' || empty($c['arquivo_caminho'])) {
        pagina_erro(404, 'Arquivo indisponível', 'O arquivo deste certificado não está disponível para download nesta página.');
    }
    if (validacao_integridade($c) === 'divergente') {
        registrar_log('erro', "Validação: PDF do certificado #{$c['id']} difere do hash registrado — download público bloqueado.");
        pagina_erro(409, 'Arquivo indisponível', 'Não foi possível confirmar a integridade do arquivo. Entre em contato com o SESI.');
    }
    try {
        $arq = certificados_repositorio()->arquivoValidado((string) $c['arquivo_caminho']);
    } catch (Throwable $e) {
        pagina_erro(404, 'Arquivo indisponível', 'O arquivo deste certificado não está disponível agora.');
    }
    session_write_close();
    log_consulta($arquivo === 'ver' ? 'visualizar' : 'download', 'validacao', (int) $c['id']);
    $nome = nome_arquivo_certificado((string) $c['nome']);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header(sprintf('Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s', $arquivo === 'ver' ? 'inline' : 'attachment', $nome, rawurlencode($nome)));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('Content-Length: ' . $arq['tamanho']);
    readfile($arq['caminho']);
    exit;
}

/* ---------- Consulta ---------- */
$res = null;
if ($ativa && $bruto !== '') {
    $res = validacao_consultar($bruto, isset($_GET['f']) ? 'digitado' : 'qrcode');
}
$c = $res['certificado'] ?? null;
$integridade = $c && $res['resultado'] === 'valido' ? validacao_integridade($c) : null;
$podeBaixar = $c && $res['resultado'] === 'valido' && validacao_config('download_publico') && !empty($c['arquivo_caminho']) && $integridade !== 'divergente';
$carga = $c ? (ctype_digit((string) $c['carga_horaria']) ? ((int) $c['carga_horaria'] === 1 ? '1 hora' : (int) $c['carga_horaria'] . ' horas') : (string) ($c['carga_horaria'] ?: '—')) : '';
$urlPdf = static fn (string $modo) => url('validar.php') . '?codigo=' . rawurlencode((string) ($res['codigo'] ?? '')) . '&arquivo=' . $modo;

$titulo = 'Validação de certificados';
$naoIndexar = true;
$scripts = ['validacao.js'];
require BASE_PATH . '/includes/header.php';
?>
<section class="hero hero-compacto hero-validacao">
    <div class="container estreito-medio">
        <span class="hero-selo"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Autenticidade de documentos</span>
        <h1>VALIDAÇÃO DE CERTIFICADOS</h1>
        <p class="subtitulo">Consulte a autenticidade de certificados emitidos pelo Portal de Certificados SESI.</p>
    </div>
</section>

<div class="container estreito-medio validacao-pagina">
<?php if (!$ativa): ?>
    <section class="card card-elevado card-sobreposto val-resultado val-neutro" role="status">
        <div class="val-selo"><i class="fa-solid fa-circle-pause" aria-hidden="true"></i></div>
        <h2>Validação online indisponível</h2>
        <p>A consulta de autenticidade está temporariamente desativada. Para confirmar um certificado, entre em contato com o SESI.</p>
    </section>
<?php else: ?>
    <section class="card card-elevado card-sobreposto val-busca">
        <form method="get" action="<?= e(url('validar.php')) ?>" class="val-form" role="search">
            <input type="hidden" name="f" value="1">
            <label for="val-codigo">Digite o código de validação</label>
            <div class="val-linha">
                <span class="val-campo-icone" aria-hidden="true"><i class="fa-solid fa-qrcode"></i></span>
                <input id="val-codigo" name="codigo" type="text" required maxlength="60" autocomplete="off" autocapitalize="characters" spellcheck="false"
                       placeholder="Ex.: <?= e(validacao_prefixo()) ?>-<?= date('Y') ?>-A8F92C71B5D3" value="<?= e($res['codigo'] ?? strtoupper($bruto)) ?>"
                       aria-describedby="val-ajuda">
                <button type="submit" class="btn btn-primario"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>VERIFICAR CERTIFICADO</span></button>
            </div>
            <p class="ajuda" id="val-ajuda">O código está no rodapé do certificado, ao lado do QR Code. Você também pode apontar a câmera do celular para o QR Code.</p>
        </form>
    </section>

    <?php if ($res !== null): ?>
        <?php if ($res['resultado'] === 'valido'): ?>
            <section class="card val-resultado val-valido" aria-labelledby="val-titulo" tabindex="-1" id="resultado">
                <div class="val-cabeca">
                    <div class="val-selo"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                    <div>
                        <span class="val-etiqueta">Resultado da consulta</span>
                        <h2 id="val-titulo">CERTIFICADO VÁLIDO</h2>
                        <p>A autenticidade deste certificado foi confirmada em nossa base de dados.</p>
                    </div>
                </div>
                <dl class="val-dados">
                    <div class="val-destaque"><dt>Participante</dt><dd><?= e($c['nome']) ?></dd></div>
                    <div class="val-destaque"><dt>Curso</dt><dd><?= e($c['curso_nome']) ?></dd></div>
                    <div><dt>Instituição emissora</dt><dd><?= e((string) validacao_config('instituicao')) ?><?php if (trim((string) validacao_config('texto')) !== ''): ?><small><?= e((string) validacao_config('texto')) ?></small><?php endif; ?></dd></div>
                    <div><dt>Carga horária</dt><dd><?= e($carga) ?></dd></div>
                    <div><dt>Data de emissão</dt><dd><?= e(data_br($c['data_emissao'] ?: $c['data_conclusao']) ?: data_br(substr((string) $c['gerado_em'], 0, 10)) ?: '—') ?></dd></div>
                    <div><dt>Data da consulta</dt><dd><?= e(date('d/m/Y \à\s H:i')) ?></dd></div>
                    <div class="val-codigo-linha"><dt>Código de validação</dt><dd><code><?= e($res['codigo']) ?></code></dd></div>
                </dl>

                <div class="val-integridade val-int-<?= e((string) $integridade) ?>">
                    <?php if ($integridade === 'confirmada'): ?>
                        <i class="fa-solid fa-fingerprint" aria-hidden="true"></i>
                        <p><strong>Arquivo original íntegro.</strong> O PDF guardado no portal é o mesmo emitido (impressão digital SHA-256 conferida).</p>
                    <?php elseif ($integridade === 'divergente'): ?>
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <p><strong>Não foi possível confirmar a integridade do arquivo armazenado.</strong> Os dados acima continuam válidos; para obter o PDF, contate o SESI.</p>
                    <?php else: ?>
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        <p>Os dados do certificado foram confirmados. O arquivo original não está disponível para conferência de integridade nesta página.</p>
                    <?php endif; ?>
                </div>

                <?php if ($podeBaixar): ?>
                    <div class="val-acoes">
                        <a class="btn btn-primario" href="<?= e($urlPdf('ver')) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>Visualizar certificado original</span></a>
                        <a class="btn btn-secundario" href="<?= e($urlPdf('baixar')) ?>"><i class="fa-solid fa-download" aria-hidden="true"></i><span>Baixar PDF</span></a>
                    </div>
                <?php endif; ?>

                <?php if (!empty($c['hash_pdf'])): ?>
                    <details class="val-conferir" data-hash="<?= e((string) $c['hash_pdf']) ?>">
                        <summary><i class="fa-solid fa-file-shield" aria-hidden="true"></i> Conferir uma cópia em PDF que você recebeu</summary>
                        <p class="texto-pequeno">Um código válido confirma que o certificado existe; não prova que um arquivo apresentado é o original.
                            Selecione o PDF: a conferência é feita <strong>no seu navegador</strong> (o arquivo não é enviado) comparando a impressão digital SHA-256 com a do original.</p>
                        <label class="btn btn-claro val-arquivo">
                            <i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>Selecionar PDF</span>
                            <input type="file" accept="application/pdf,.pdf" data-conferir-pdf>
                        </label>
                        <p class="val-conferir-resultado" role="status" aria-live="polite"></p>
                    </details>
                <?php endif; ?>
            </section>
        <?php elseif ($res['resultado'] === 'cancelado'): ?>
            <section class="card val-resultado val-cancelado" aria-labelledby="val-titulo" tabindex="-1" id="resultado">
                <div class="val-cabeca">
                    <div class="val-selo"><i class="fa-solid fa-ban" aria-hidden="true"></i></div>
                    <div>
                        <span class="val-etiqueta">Resultado da consulta</span>
                        <h2 id="val-titulo">CERTIFICADO CANCELADO</h2>
                        <p>Este documento foi cancelado pela instituição emissora e <strong>não possui validade</strong> no sistema.</p>
                    </div>
                </div>
                <dl class="val-dados">
                    <div class="val-codigo-linha"><dt>Código de validação</dt><dd><code><?= e($res['codigo']) ?></code></dd></div>
                    <?php if (!empty($c['cancelado_em'])): ?><div><dt>Cancelado em</dt><dd><?= e(data_br(substr((string) $c['cancelado_em'], 0, 10))) ?></dd></div><?php endif; ?>
                    <div><dt>Data da consulta</dt><dd><?= e(date('d/m/Y \à\s H:i')) ?></dd></div>
                </dl>
                <p class="texto-pequeno">Em caso de dúvida, entre em contato com o SESI.</p>
            </section>
        <?php elseif ($res['resultado'] === 'limite'): ?>
            <section class="card val-resultado val-neutro" role="alert" id="resultado" tabindex="-1">
                <div class="val-cabeca">
                    <div class="val-selo"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i></div>
                    <div><h2>Muitas consultas em pouco tempo</h2><p>Por segurança, aguarde alguns minutos e tente novamente.</p></div>
                </div>
            </section>
        <?php else: ?>
            <section class="card val-resultado val-nao-encontrado" role="alert" id="resultado" tabindex="-1">
                <div class="val-cabeca">
                    <div class="val-selo"><i class="fa-solid fa-magnifying-glass-minus" aria-hidden="true"></i></div>
                    <div>
                        <span class="val-etiqueta">Resultado da consulta</span>
                        <h2>Certificado não encontrado</h2>
                        <p>Não encontramos um certificado correspondente ao código informado. Verifique o código e tente novamente.</p>
                    </div>
                </div>
                <?php if ($res['resultado'] === 'invalido'): ?><p class="texto-pequeno">O código tem o formato <code><?= e(validacao_prefixo()) ?>-ANO-XXXXXXXXXXXX</code> (letras de A a F e números).</p><?php endif; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <ol class="passos val-passos" aria-label="Como validar">
        <li><span class="passo-num">1</span><div><strong>Localize o código</strong><p>No rodapé do certificado, ao lado do QR Code.</p></div></li>
        <li><span class="passo-num">2</span><div><strong>Digite ou escaneie</strong><p>Informe o código ou aponte a câmera para o QR Code.</p></div></li>
        <li><span class="passo-num">3</span><div><strong>Confira a situação</strong><p>Válido ou cancelado, com os dados do documento.</p></div></li>
    </ol>
<?php endif; ?>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
