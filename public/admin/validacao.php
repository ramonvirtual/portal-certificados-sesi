<?php
/**
 * Painel › VALIDAÇÃO DE CERTIFICADOS
 *  ?ver=lista (padrão)      lista com filtros (curso, turma, período, situação, código, nome)
 *  ?id=N                    detalhes: QR Code, endereço público, integridade, histórico, cancelar/reativar, reemitir
 *  ?ver=consultas           histórico e relatório das consultas públicas
 *  ?ver=config              configurações (endereço público, prefixo, QR Code, download público, instituição)
 *  ?id=N&qr=svg|png          QR Code para baixar
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();
$ver = (string) ($_GET['ver'] ?? 'lista');
$id = (int) ($_GET['id'] ?? 0);
$erros = [];

/* ---------- QR Code para download ---------- */
if ($id && isset($_GET['qr'])) {
    $st = $pdo->prepare('SELECT codigo_validacao FROM certificados WHERE id = ?');
    $st->execute([$id]);
    $cod = (string) $st->fetchColumn();
    if ($cod === '') {
        pagina_erro(404, 'Sem código', 'Este certificado ainda não tem código de validação.');
    }
    $svg = qr_svg(QrCodigo::gerar(validacao_url($cod), 'M'), 600, '#000000', 'QR Code de validação ' . $cod);
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="QR-' . $cod . '.svg"');
    header('Cache-Control: private, no-store');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg;
    exit;
}

/* ---------- Ações ---------- */
if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    $pid = (int) ($_POST['id'] ?? 0);
    try {
        if ($acao === 'migrar') {
            $r = validacao_migrar_antigos(1000);
            auditar('validacao_migracao', "Códigos gerados: {$r['codigos']} · hashes: {$r['hashes']} · restantes: {$r['restantes']}");
            flash('sucesso', "Certificados anteriores: {$r['codigos']} código(s) gerado(s) e {$r['hashes']} PDF(s) com impressão digital registrada."
                . ($r['restantes'] ? " Faltam {$r['restantes']}: clique de novo para continuar." : ' Nenhum PDF foi alterado.'));
            redirecionar(url('admin/validacao.php'));
        }
        if ($acao === 'gerar_codigo' && $pid) {
            $cod = validacao_garantir_codigo($pid);
            validacao_hash_atualizar_se_falta($pid);
            auditar('validacao_codigo', "Certificado #{$pid}: código {$cod}");
            flash('sucesso', "Código de validação gerado: {$cod}.");
            redirecionar(url('admin/validacao.php') . '?id=' . $pid);
        }
        if ($acao === 'cancelar' && $pid) {
            if (!admin_confere_senha((int) $admin['id'], (string) ($_POST['senha'] ?? ''))) {
                auditar('certificado_cancelamento_negado', "Certificado #{$pid}: senha incorreta");
                throw new ValidacaoException(['senha' => 'Senha incorreta. Para cancelar um certificado, confirme a sua senha.']);
            }
            validacao_cancelar($pid, (string) ($_POST['motivo'] ?? ''), (int) $admin['id']);
            flash('sucesso', 'Certificado cancelado. A consulta pública agora mostra “Certificado cancelado” e o download foi bloqueado.');
            redirecionar(url('admin/validacao.php') . '?id=' . $pid);
        }
        if ($acao === 'reativar' && $pid) {
            if (!admin_confere_senha((int) $admin['id'], (string) ($_POST['senha'] ?? ''))) {
                throw new ValidacaoException(['senha' => 'Senha incorreta.']);
            }
            validacao_reativar($pid, (string) ($_POST['motivo'] ?? ''), (int) $admin['id']);
            flash('sucesso', 'Certificado reativado: volta a ser válido na consulta pública.');
            redirecionar(url('admin/validacao.php') . '?id=' . $pid);
        }
        if ($acao === 'reemitir' && $pid) {
            $r = gerar_certificados([$pid], null, false)[$pid] ?? ['status' => 'erro', 'mensagem' => 'Falha'];
            auditar('certificado_reemitido', "Certificado #{$pid}: {$r['status']} — {$r['mensagem']}");
            flash($r['status'] === 'ok' ? 'sucesso' : 'erro', $r['status'] === 'ok'
                ? 'PDF reemitido com o código e o QR Code de validação. O código continua o mesmo.' : 'Não foi possível reemitir: ' . $r['mensagem']);
            redirecionar(url('admin/validacao.php') . '?id=' . $pid);
        }
        if ($acao === 'config') {
            validacao_config_salvar($_POST, (int) $admin['id']);
            flash('sucesso', 'Configurações da validação salvas.');
            redirecionar(url('admin/validacao.php') . '?ver=config');
        }
    } catch (ValidacaoException $e) {
        $erros = $e->erros;
        if ($pid) {
            $id = $pid;
        }
        if ($acao === 'config') {
            $ver = 'config';
        }
    } catch (Throwable $e) {
        registrar_log('erro', 'Validação (painel): ' . $e->getMessage());
        $erros['geral'] = $e instanceof EmissaoException || $e instanceof RuntimeException ? $e->getMessage() : 'Não foi possível concluir a ação.';
        if ($pid) {
            $id = $pid;
        }
    }
}

/** Para um certificado antigo: registra o hash do PDF existente se ainda não houver. */
function validacao_hash_atualizar_se_falta(int $id): void
{
    $st = db()->prepare('SELECT hash_pdf, arquivo_caminho FROM certificados WHERE id = ?');
    $st->execute([$id]);
    $l = $st->fetch();
    if ($l && !$l['hash_pdf'] && $l['arquivo_caminho']) {
        validacao_hash_atualizar($id);
    }
}

$ind = validacao_indicadores();
$base = validacao_url_base();
$baseOk = (bool) preg_match('#^https://#i', $base) || preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/#i', $base);
$cfgAtiva = (bool) validacao_config('ativa');

$titulo = 'Validação de certificados';
$areaAdmin = true;
$scripts = ['admin.js', 'validacao.js'];

/* ================= DETALHES ================= */
if ($id) {
    $st = $pdo->prepare("SELECT c.*, COALESCE(cu.nome, c.curso) AS curso_nome, a.nome AS cancelado_por_nome
                           FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso LEFT JOIN administradores a ON a.id = c.cancelado_por
                          WHERE c.id = ?");
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) {
        pagina_erro(404, 'Certificado não encontrado', 'O certificado informado não existe.');
    }
    $integridade = $c['codigo_validacao'] ? validacao_integridade($c) : null;
    $st = $pdo->prepare('SELECT e.*, a.nome AS admin_nome FROM validacao_eventos e LEFT JOIN administradores a ON a.id = e.admin_id WHERE e.certificado_id = ? ORDER BY e.id DESC LIMIT 50');
    $st->execute([$id]);
    $eventos = $st->fetchAll();
    $consultas = validacao_consultas(['certificado_id' => $id], 50);
    $urlPublica = $c['codigo_validacao'] ? validacao_url((string) $c['codigo_validacao']) : '';
    $titulo = 'Validação · ' . $c['nome'];
    require BASE_PATH . '/includes/header.php';
    ?>
    <p class="trilha-pagina"><a href="<?= e(url('admin/validacao.php')) ?>">Validação de certificados</a> / <?= e($c['nome']) ?></p>
    <div class="cabecalho-pagina">
        <div>
            <h1><?= e($c['nome']) ?></h1>
            <p><?= e($c['curso_nome']) ?><?= $c['turma'] ? ' · Turma ' . e($c['turma']) : '' ?> · Cadastro #<?= (int) $c['id'] ?></p>
        </div>
        <div class="acoes-cabecalho">
            <a class="btn btn-claro" href="<?= e(url('admin/editar.php') . '?id=' . (int) $c['id']) ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>Editar cadastro</span></a>
        </div>
    </div>
    <?php if (isset($erros['geral'])): ?><div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true">!</span><p><?= e($erros['geral']) ?></p></div><?php endif; ?>

    <div class="val-detalhe">
        <section class="card val-cartao-qr">
            <?php if ($c['codigo_validacao']): ?>
                <div class="val-situacao-grande <?= $c['status_validacao'] === 'cancelado' ? 'cancelado' : ($c['status'] !== 'ativo' ? 'inativo' : 'valido') ?>">
                    <i class="fa-solid <?= $c['status_validacao'] === 'cancelado' ? 'fa-ban' : ($c['status'] !== 'ativo' ? 'fa-eye-slash' : 'fa-circle-check') ?>" aria-hidden="true"></i>
                    <span><?= $c['status_validacao'] === 'cancelado' ? 'Cancelado' : ($c['status'] !== 'ativo' ? 'Inativo no portal (consulta mostra “não encontrado”)' : 'Válido') ?></span>
                </div>
                <div class="val-qr"><?= qr_svg(QrCodigo::gerar($urlPublica, 'M'), 220, '#10213f', 'QR Code de validação') ?></div>
                <code class="val-codigo-grande"><?= e($c['codigo_validacao']) ?></code>
                <div class="val-url">
                    <input type="text" readonly value="<?= e($urlPublica) ?>" id="val-url" aria-label="Endereço público de validação">
                    <button type="button" class="btn btn-claro btn-pequeno" data-copiar="val-url"><i class="fa-solid fa-copy" aria-hidden="true"></i><span>Copiar endereço</span></button>
                </div>
                <div class="val-qr-acoes">
                    <a class="btn btn-claro btn-pequeno" href="<?= e($urlPublica) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span>Abrir página pública</span></a>
                    <a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/validacao.php') . '?id=' . (int) $c['id'] . '&qr=svg') ?>"><i class="fa-solid fa-qrcode" aria-hidden="true"></i><span>Baixar QR Code</span></a>
                </div>
            <?php else: ?>
                <div class="vazio-editor">
                    <i class="fa-solid fa-qrcode" aria-hidden="true"></i>
                    <h2>Sem código de validação</h2>
                    <p>Certificado anterior à validação. Gere o código (o PDF atual não muda) ou reemita o PDF já com o QR Code.</p>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="gerar_codigo"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="btn btn-primario"><i class="fa-solid fa-key" aria-hidden="true"></i><span>Gerar código</span></button></form>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Situação do documento</h2>
            <dl class="val-lista-dados">
                <div><dt>Participante</dt><dd><?= e($c['nome']) ?></dd></div>
                <div><dt>Curso</dt><dd><?= e($c['curso_nome']) ?></dd></div>
                <div><dt>Carga horária</dt><dd><?= e($c['carga_horaria'] ?: '—') ?><?= ctype_digit((string) $c['carga_horaria']) ? ' h' : '' ?></dd></div>
                <div><dt>Emissão</dt><dd><?= e(data_br($c['data_emissao'] ?: $c['data_conclusao']) ?: '—') ?></dd></div>
                <div><dt>Código gerado em</dt><dd><?= e($c['data_validacao'] ? data_hora_br($c['data_validacao']) : '—') ?></dd></div>
                <div><dt>PDF</dt><dd>
                    <?php if (!$c['arquivo_caminho']): ?><span class="selo selo-pendente">Ainda sem PDF</span>
                    <?php elseif ((int) $c['validacao_no_pdf'] === 1): ?><span class="selo selo-ok"><i class="fa-solid fa-qrcode" aria-hidden="true"></i> Com código e QR Code</span>
                    <?php else: ?><span class="selo selo-pendente">PDF anterior, sem QR Code</span><?php endif; ?>
                </dd></div>
                <div><dt>Integridade (SHA-256)</dt><dd>
                    <?php $rot = ['confirmada' => ['selo-ok', 'Arquivo confere com o emitido'], 'divergente' => ['selo-erro', 'Arquivo DIFERENTE do emitido'], 'indisponivel' => ['selo-pendente', 'Arquivo indisponível'], 'sem_registro' => ['selo-pendente', 'Sem impressão digital registrada']]; ?>
                    <?php if ($integridade): ?><span class="selo <?= $rot[$integridade][0] ?>"><?= e($rot[$integridade][1]) ?></span><?php else: ?>—<?php endif; ?>
                    <?php if ($c['hash_pdf']): ?><br><code class="val-hash" title="SHA-256"><?= e($c['hash_pdf']) ?></code><?php endif; ?>
                </dd></div>
                <?php if ($c['status_validacao'] === 'cancelado'): ?>
                    <div><dt>Cancelamento</dt><dd><?= e(data_hora_br($c['cancelado_em'])) ?> por <?= e($c['cancelado_por_nome'] ?? '—') ?><br><span class="texto-pequeno"><?= e($c['cancelamento_motivo']) ?></span></dd></div>
                <?php endif; ?>
            </dl>
            <div class="val-acoes-admin">
                <?php if ($c['status'] === 'ativo' && $c['status_validacao'] !== 'cancelado'): ?>
                    <form method="post" data-carregando data-confirmar="<?= (int) $c['validacao_no_pdf'] === 1 ? 'Gerar o PDF de novo?' : 'Reemitir o PDF com o código e o QR Code?' ?>"
                          data-confirmar-texto="O PDF atual será substituído por um novo, gerado pelo modelo do curso, com o mesmo código de validação. Os dados do participante não mudam." data-confirmar-ok="Sim, reemitir">
                        <?= csrf_campo() ?><input type="hidden" name="acao" value="reemitir"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="btn btn-secundario"><i class="fa-solid fa-rotate" aria-hidden="true"></i><span><?= (int) $c['validacao_no_pdf'] === 1 ? 'Gerar PDF de novo' : 'Reemitir com QR Code' ?></span></button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <?php if ($c['codigo_validacao']): ?>
    <section class="card <?= $c['status_validacao'] === 'cancelado' ? '' : 'zona-perigo' ?>" id="cancelamento">
        <?php if ($c['status_validacao'] !== 'cancelado'): ?>
            <h2><i class="fa-solid fa-ban" aria-hidden="true"></i> Cancelar este certificado</h2>
            <p class="texto-pequeno">O registro <strong>não é excluído</strong>: só a situação muda. A consulta pública passa a mostrar “Certificado cancelado”, o download é bloqueado e o e-mail deixa de ser enviado. Pode ser desfeito (reativar).</p>
            <form method="post" class="form-cancelar" data-confirmar="Cancelar o certificado de <?= e($c['nome']) ?>?" data-confirmar-texto="O documento deixará de ser válido na consulta pública." data-confirmar-ok="Sim, cancelar certificado">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <div class="campo"><label for="c-motivo">Motivo do cancelamento</label>
                    <textarea id="c-motivo" name="motivo" rows="2" maxlength="500" required placeholder="Ex.: emitido com dados incorretos; substituído pelo certificado #123"><?= e((string) ($_POST['motivo'] ?? '')) ?></textarea>
                    <?php if (isset($erros['motivo'])): ?><p class="erro-campo"><?= e($erros['motivo']) ?></p><?php endif; ?></div>
                <div class="campo"><label for="c-senha">Sua senha (confirmação)</label><input type="password" id="c-senha" name="senha" required autocomplete="current-password">
                    <?php if (isset($erros['senha'])): ?><p class="erro-campo"><?= e($erros['senha']) ?></p><?php endif; ?></div>
                <button type="submit" class="btn btn-perigo"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>Cancelar certificado</span></button>
            </form>
        <?php else: ?>
            <h2><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reativar certificado</h2>
            <p class="texto-pequeno">Use se o cancelamento foi feito por engano. Fica registrado no histórico.</p>
            <form method="post" class="form-cancelar" data-confirmar="Reativar o certificado de <?= e($c['nome']) ?>?" data-confirmar-ok="Sim, reativar">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="reativar"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <div class="campo"><label for="r-motivo">Motivo</label><textarea id="r-motivo" name="motivo" rows="2" maxlength="500" required></textarea>
                    <?php if (isset($erros['motivo'])): ?><p class="erro-campo"><?= e($erros['motivo']) ?></p><?php endif; ?></div>
                <div class="campo"><label for="r-senha">Sua senha (confirmação)</label><input type="password" id="r-senha" name="senha" required autocomplete="current-password">
                    <?php if (isset($erros['senha'])): ?><p class="erro-campo"><?= e($erros['senha']) ?></p><?php endif; ?></div>
                <button type="submit" class="btn btn-secundario"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Reativar certificado</span></button>
            </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <div class="val-detalhe">
        <section class="card">
            <h2>Histórico do documento</h2>
            <?php if (!$eventos): ?><p class="texto-suave">Nenhum evento registrado.</p><?php endif; ?>
            <ol class="val-linha-tempo">
                <?php $rotEv = ['codigo_gerado' => ['fa-key', 'Código gerado'], 'pdf_emitido' => ['fa-file-pdf', 'PDF emitido com QR Code'], 'cancelado' => ['fa-ban', 'Cancelado'], 'reativado' => ['fa-rotate-left', 'Reativado']]; ?>
                <?php foreach ($eventos as $ev): ?>
                    <li class="ev-<?= e($ev['acao']) ?>"><i class="fa-solid <?= $rotEv[$ev['acao']][0] ?>" aria-hidden="true"></i>
                        <div><strong><?= e($rotEv[$ev['acao']][1]) ?></strong> <span class="texto-pequeno"><?= e(data_hora_br($ev['criado_em'])) ?><?= $ev['admin_nome'] ? ' · ' . e($ev['admin_nome']) : '' ?></span>
                            <?php if ($ev['detalhe'] && $ev['acao'] !== 'pdf_emitido'): ?><p class="texto-pequeno"><?= e($ev['detalhe']) ?></p><?php endif; ?></div></li>
                <?php endforeach; ?>
            </ol>
        </section>
        <section class="card">
            <h2>Consultas públicas deste certificado</h2>
            <p class="texto-pequeno"><?= count($consultas['itens']) ?> consulta(s) recente(s). Não guardamos IP nem dados de quem consultou.</p>
            <ul class="val-consultas-mini">
                <?php foreach (array_slice($consultas['itens'], 0, 12) as $q): ?>
                    <li><span class="selo <?= $q['resultado'] === 'valido' ? 'selo-ok' : ($q['resultado'] === 'cancelado' ? 'selo-erro' : 'selo-pendente') ?>"><?= e(VALIDACAO_RESULTADOS[$q['resultado']]) ?></span>
                        <span><?= e(data_hora_br($q['consultado_em'])) ?></span><span class="texto-pequeno"><?= $q['origem'] === 'qrcode' ? 'QR Code' : 'Digitado' ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
    <?php
    require BASE_PATH . '/includes/footer.php';
    exit;
}

require BASE_PATH . '/includes/header.php';
$abas = ['lista' => ['fa-list', 'Certificados'], 'consultas' => ['fa-chart-column', 'Consultas e relatório'], 'config' => ['fa-gear', 'Configurações']];
?>
<div class="cabecalho-pagina">
    <div>
        <h1>Validação de certificados</h1>
        <p>Código único e QR Code em cada certificado, com consulta pública em <a href="<?= e($base) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#', '', $base)) ?></a>.</p>
    </div>
    <div class="acoes-cabecalho">
        <a class="btn btn-claro" href="<?= e($base) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span>Página pública</span></a>
    </div>
</div>

<?php if (!$cfgAtiva): ?>
    <div class="alerta alerta-aviso" role="status"><span class="alerta-icone" aria-hidden="true">!</span><p>A validação está <strong>desativada</strong>: novos PDFs saem sem código e a página pública não responde. Ative em <a href="<?= e(url('admin/validacao.php') . '?ver=config') ?>">Configurações</a>.</p></div>
<?php elseif (!$baseOk): ?>
    <div class="alerta alerta-aviso" role="status"><span class="alerta-icone" aria-hidden="true">!</span><p>O endereço público (<code><?= e($base) ?></code>) não usa https. Informe o endereço definitivo em <a href="<?= e(url('admin/validacao.php') . '?ver=config') ?>">Configurações</a> antes de emitir certificados: ele fica impresso no QR Code.</p></div>
<?php endif; ?>
<?php if ($ind['sem_codigo'] > 0): ?>
    <section class="card destaque-sesi">
        <div class="destaque-sesi-texto">
            <span class="selo selo-info"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Certificados anteriores</span>
            <h2><?= number_format($ind['sem_codigo'], 0, ',', '.') ?> certificado(s) ainda sem código de validação</h2>
            <p>Gere os códigos dos registros existentes. Os PDFs atuais <strong>não são alterados</strong>: a impressão digital (SHA-256) de cada um é registrada. Para ter o QR Code impresso, reemita depois (individualmente ou em Gerar e enviar › Todos).</p>
        </div>
        <form method="post" data-carregando data-confirmar="Gerar os códigos dos certificados anteriores?" data-confirmar-texto="Nenhum PDF é modificado. Até 1.000 por vez." data-confirmar-ok="Sim, gerar códigos">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="migrar">
            <button type="submit" class="btn btn-destaque"><i class="fa-solid fa-key" aria-hidden="true"></i><span>Gerar códigos dos anteriores</span></button>
        </form>
    </section>
<?php endif; ?>

<section class="kpis" aria-label="Indicadores da validação">
    <a class="kpi verde" href="<?= e(url('admin/validacao.php') . '?situacao=valido') ?>"><span class="kpi-icone"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Com código de validação</span><strong><?= number_format($ind['com_codigo'], 0, ',', '.') ?></strong><small>de <?= number_format($ind['total'], 0, ',', '.') ?> cadastros</small></span></a>
    <a class="kpi" href="<?= e(url('admin/validacao.php') . '?situacao=pdf_antigo') ?>"><span class="kpi-icone"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>PDFs com QR Code</span><strong><?= number_format($ind['com_qr'], 0, ',', '.') ?></strong><small><?= number_format($ind['pdf_antigo'], 0, ',', '.') ?> PDF(s) anteriores, sem QR</small></span></a>
    <a class="kpi" href="<?= e(url('admin/validacao.php') . '?situacao=cancelado') ?>"><span class="kpi-icone"><i class="fa-solid fa-ban" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Cancelados</span><strong><?= number_format($ind['cancelados'], 0, ',', '.') ?></strong><small>sem validade na consulta</small></span></a>
    <a class="kpi" href="<?= e(url('admin/validacao.php') . '?ver=consultas') ?>"><span class="kpi-icone"><i class="fa-solid fa-magnifying-glass-chart" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Consultas públicas</span><strong><?= number_format($ind['consultas'], 0, ',', '.') ?></strong><small><?= number_format($ind['consultas_mes'], 0, ',', '.') ?> nos últimos 30 dias</small></span></a>
</section>

<nav class="abas" aria-label="Seções da validação">
    <?php foreach ($abas as $k => [$ic, $rot]): ?>
        <a href="<?= e(url('admin/validacao.php') . ($k === 'lista' ? '' : '?ver=' . $k)) ?>" class="<?= $ver === $k ? 'ativa' : '' ?>" <?= $ver === $k ? 'aria-current="page"' : '' ?>><i class="fa-solid <?= $ic ?>" aria-hidden="true"></i> <?= e($rot) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($ver === 'config'): ?>
    <section class="card">
        <h2>Configurações da validação</h2>
        <form method="post" class="form-config-validacao">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="config">
            <div class="campo">
                <label for="cv-url">Endereço público da página de validação</label>
                <input type="url" id="cv-url" name="url" maxlength="300" value="<?= e((string) ($_POST['url'] ?? validacao_config('url'))) ?>" placeholder="<?= e(url_absoluta('validar.php')) ?>">
                <p class="ajuda">Vai impresso no QR Code de cada certificado novo. Deixe em branco para usar o endereço do portal (<code><?= e(url_absoluta('validar.php')) ?></code>). Na hospedagem: <code>https://SEU-DOMINIO/validar.php</code>.</p>
                <?php if (isset($erros['url'])): ?><p class="erro-campo"><?= e($erros['url']) ?></p><?php endif; ?>
            </div>
            <div class="grade-campos">
                <div class="campo">
                    <label for="cv-prefixo">Prefixo dos códigos</label>
                    <input type="text" id="cv-prefixo" name="prefixo" maxlength="32" value="<?= e((string) ($_POST['prefixo'] ?? validacao_prefixo())) ?>" class="mono">
                    <p class="ajuda">Ex.: <code><?= e(validacao_prefixo()) ?>-<?= date('Y') ?>-A8F92C71B5D3</code>. Códigos já emitidos não mudam.</p>
                    <?php if (isset($erros['prefixo'])): ?><p class="erro-campo"><?= e($erros['prefixo']) ?></p><?php endif; ?>
                </div>
                <div class="campo">
                    <label for="cv-inst">Instituição emissora (exibida na validação)</label>
                    <input type="text" id="cv-inst" name="instituicao" maxlength="150" value="<?= e((string) ($_POST['instituicao'] ?? validacao_config('instituicao'))) ?>">
                    <?php if (isset($erros['instituicao'])): ?><p class="erro-campo"><?= e($erros['instituicao']) ?></p><?php endif; ?>
                </div>
            </div>
            <div class="campo">
                <label for="cv-texto">Informação institucional complementar</label>
                <input type="text" id="cv-texto" name="texto" maxlength="200" value="<?= e((string) ($_POST['texto'] ?? validacao_config('texto'))) ?>">
            </div>
            <fieldset class="opcoes-cartao val-opcoes">
                <legend class="sr-only">Opções</legend>
                <label><input type="checkbox" name="ativa" value="1" <?= validacao_config('ativa') ? 'checked' : '' ?>> <span><strong>Validação ativa</strong><small>Gera códigos e responde na página pública</small></span></label>
                <label><input type="checkbox" name="qrcode" value="1" <?= validacao_config('qrcode') ? 'checked' : '' ?>> <span><strong>QR Code no certificado</strong><small>Desligado: só o código e o endereço</small></span></label>
                <label><input type="checkbox" name="download_publico" value="1" <?= validacao_config('download_publico') ? 'checked' : '' ?>> <span><strong>Botão de download na validação</strong><small>Quem tem o código vê e baixa o PDF original</small></span></label>
            </fieldset>
            <button type="submit" class="btn btn-primario"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Salvar configurações</span></button>
        </form>
    </section>
<?php elseif ($ver === 'consultas'):
    $fc = ['resultado' => (string) ($_GET['resultado'] ?? ''), 'codigo' => (string) ($_GET['codigo'] ?? ''), 'de' => (string) ($_GET['de'] ?? ''), 'ate' => (string) ($_GET['ate'] ?? '')];
    $cons = validacao_consultas($fc, 300);
    $totC = array_sum($cons['resumo']);
    ?>
    <section class="card">
        <form method="get" class="filtros filtros-completos" role="search">
            <input type="hidden" name="ver" value="consultas">
            <div class="campo"><label for="fc-codigo">Código</label><input type="search" id="fc-codigo" name="codigo" value="<?= e($fc['codigo']) ?>" class="mono"></div>
            <div class="campo"><label for="fc-res">Resultado</label><select id="fc-res" name="resultado"><option value="">Todos</option>
                <?php foreach (VALIDACAO_RESULTADOS as $k => $r): ?><option value="<?= e($k) ?>" <?= $fc['resultado'] === $k ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="fc-de">De</label><input type="date" id="fc-de" name="de" value="<?= e($fc['de']) ?>"></div>
            <div class="campo"><label for="fc-ate">Até</label><input type="date" id="fc-ate" name="ate" value="<?= e($fc['ate']) ?>"></div>
            <div class="campo campo-botao"><button type="submit" class="btn btn-secundario"><i class="fa-solid fa-filter" aria-hidden="true"></i><span>Filtrar</span></button></div>
        </form>
        <div class="val-relatorio">
            <?php foreach (VALIDACAO_RESULTADOS as $k => $r): $n = $cons['resumo'][$k]; ?>
                <div class="val-rel-item rel-<?= e($k) ?>"><strong><?= number_format($n, 0, ',', '.') ?></strong><span><?= e($r) ?></span>
                    <progress class="val-rel-barra" max="100" value="<?= $totC ? round($n / $totC * 100) : 0 ?>"></progress></div>
            <?php endforeach; ?>
        </div>
        <div class="tabela-wrapper">
            <table>
                <thead><tr><th>Data e hora</th><th>Código consultado</th><th>Resultado</th><th>Origem</th><th>Certificado</th></tr></thead>
                <tbody>
                <?php if (!$cons['itens']): ?><tr><td colspan="5" class="vazio">Nenhuma consulta registrada.</td></tr><?php endif; ?>
                <?php foreach ($cons['itens'] as $q): ?>
                    <tr>
                        <td><?= e(data_hora_br($q['consultado_em'])) ?></td>
                        <td class="mono"><?= e($q['codigo']) ?></td>
                        <td><span class="selo <?= $q['resultado'] === 'valido' ? 'selo-ok' : ($q['resultado'] === 'cancelado' ? 'selo-erro' : 'selo-pendente') ?>"><?= e(VALIDACAO_RESULTADOS[$q['resultado']]) ?></span></td>
                        <td><?= $q['origem'] === 'qrcode' ? '<i class="fa-solid fa-qrcode" aria-hidden="true"></i> QR Code' : '<i class="fa-solid fa-keyboard" aria-hidden="true"></i> Digitado' ?></td>
                        <td><?php if ($q['certificado_id']): ?><a href="<?= e(url('admin/validacao.php') . '?id=' . (int) $q['certificado_id']) ?>"><?= e($q['nome'] ?? '#' . $q['certificado_id']) ?></a><?php else: ?>—<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="texto-pequeno">Consultas guardadas por <?= (int) validacao_config('retencao_dias') ?> dias, sem IP nem dados de quem consultou (LGPD). Mostrando as 300 mais recentes.</p>
    </section>
<?php else:
    $f = ['q' => trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100)), 'curso' => (string) ($_GET['curso'] ?? ''), 'turma' => (string) ($_GET['turma'] ?? ''),
        'de' => (string) ($_GET['de'] ?? ''), 'ate' => (string) ($_GET['ate'] ?? ''), 'situacao' => (string) ($_GET['situacao'] ?? '')];
    $lista = validacao_listar($f, (int) ($_GET['p'] ?? 1));
    $opc = certificados_opcoes_filtro();
    $opc['turmas'] = $pdo->query('SELECT DISTINCT curso, turma FROM certificados WHERE turma IS NOT NULL ORDER BY turma')->fetchAll();
    $filtrosAtivos = array_filter($f);
    ?>
    <section class="card">
        <form method="get" class="filtros filtros-completos" role="search">
            <div class="campo campo-busca"><label for="v-q">Participante, curso ou código</label>
                <input type="search" id="v-q" name="q" value="<?= e($f['q']) ?>" placeholder="Ex.: Maria, NR-35, <?= e(validacao_prefixo()) ?>-<?= date('Y') ?>-…"></div>
            <div class="campo"><label for="v-curso">Curso</label><select id="v-curso" name="curso" data-filtra-turmas="v-turma"><option value="">Todos</option>
                <?php foreach ($opc['cursos'] as $cu): ?><option value="<?= e($cu['codigo']) ?>" <?= $f['curso'] === $cu['codigo'] ? 'selected' : '' ?>><?= e($cu['nome']) ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="v-turma">Turma</label><select id="v-turma" name="turma"><option value="">Todas</option>
                <?php foreach ($opc['turmas'] as $t): ?><option value="<?= e($t['turma']) ?>" data-curso="<?= e($t['curso']) ?>" <?= $f['turma'] === $t['turma'] ? 'selected' : '' ?>><?= e($t['turma']) ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="v-sit">Situação</label><select id="v-sit" name="situacao"><option value="">Todas</option>
                <?php foreach (['valido' => 'Válidos', 'cancelado' => 'Cancelados', 'sem_codigo' => 'Sem código', 'pdf_antigo' => 'PDF sem QR Code', 'inativo' => 'Inativos no portal'] as $k => $r): ?>
                    <option value="<?= $k ?>" <?= $f['situacao'] === $k ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="v-de">Emitidos de</label><input type="date" id="v-de" name="de" value="<?= e($f['de']) ?>"></div>
            <div class="campo"><label for="v-ate">até</label><input type="date" id="v-ate" name="ate" value="<?= e($f['ate']) ?>"></div>
            <div class="campo campo-botao"><button type="submit" class="btn btn-secundario"><i class="fa-solid fa-filter" aria-hidden="true"></i><span>Filtrar</span></button>
                <?php if ($filtrosAtivos): ?><a class="link-acao" href="<?= e(url('admin/validacao.php')) ?>">Limpar</a><?php endif; ?></div>
        </form>
        <p class="texto-pequeno"><?= number_format($lista['total'], 0, ',', '.') ?> certificado(s).</p>
        <div class="tabela-wrapper">
            <table class="tabela-validacao">
                <thead><tr><th>Participante</th><th>Curso / turma</th><th>Código de validação</th><th>Emissão</th><th>PDF</th><th>Situação</th><th>Consultas</th><th class="acoes">Ações</th></tr></thead>
                <tbody>
                <?php if (!$lista['itens']): ?><tr><td colspan="8" class="vazio">Nenhum certificado encontrado.</td></tr><?php endif; ?>
                <?php foreach ($lista['itens'] as $l): $urlL = $l['codigo_validacao'] ? validacao_url((string) $l['codigo_validacao']) : ''; ?>
                    <tr>
                        <td class="quebra"><strong><?= e($l['nome']) ?></strong></td>
                        <td class="quebra"><?= e($l['curso_nome']) ?><?php if ($l['turma']): ?><br><span class="selo selo-info">Turma <?= e($l['turma']) ?></span><?php endif; ?></td>
                        <td><?php if ($l['codigo_validacao']): ?><code class="val-codigo-tabela"><?= e($l['codigo_validacao']) ?></code><?php else: ?><span class="selo selo-pendente">Sem código</span><?php endif; ?></td>
                        <td><?= e(data_br($l['data_emissao'] ?: $l['data_conclusao']) ?: '—') ?></td>
                        <td><?php if (!$l['arquivo_caminho']): ?><span class="selo selo-pendente">Sem PDF</span>
                            <?php elseif ((int) $l['validacao_no_pdf'] === 1): ?><span class="selo selo-ok" title="PDF com código e QR Code"><i class="fa-solid fa-qrcode" aria-hidden="true"></i> QR</span>
                            <?php else: ?><span class="selo selo-pendente" title="PDF anterior à validação">Anterior</span><?php endif; ?></td>
                        <td><?php if ($l['status_validacao'] === 'cancelado'): ?><span class="selo selo-erro">Cancelado</span>
                            <?php elseif ($l['status'] !== 'ativo'): ?><span class="selo selo-inativo">Inativo</span>
                            <?php elseif ($l['codigo_validacao']): ?><span class="selo selo-ok">Válido</span><?php else: ?>—<?php endif; ?></td>
                        <td class="mono"><?= (int) $l['consultas'] ?></td>
                        <td class="acoes"><div class="grupo-acoes">
                            <a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/validacao.php') . '?id=' . (int) $l['id']) ?>"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Detalhes</span></a>
                            <?php if ($urlL): ?>
                                <input type="hidden" id="u-<?= (int) $l['id'] ?>" value="<?= e($urlL) ?>">
                                <button type="button" class="btn btn-claro btn-pequeno btn-icone" data-copiar="u-<?= (int) $l['id'] ?>" title="Copiar endereço público" aria-label="Copiar endereço público de validação"><i class="fa-solid fa-link" aria-hidden="true"></i></button>
                            <?php endif; ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($lista['paginas'] > 1): $link = static fn (int $p) => e(url('admin/validacao.php') . '?' . http_build_query($filtrosAtivos + ['p' => $p])); ?>
            <nav class="paginacao" aria-label="Paginação">
                <?php if ($lista['pagina'] > 1): ?><a href="<?= $link($lista['pagina'] - 1) ?>">‹ Anterior</a><?php endif; ?>
                <span aria-current="page"><?= $lista['pagina'] ?></span>
                <?php if ($lista['pagina'] < $lista['paginas']): ?><a href="<?= $link($lista['pagina'] + 1) ?>">Próxima ›</a><?php endif; ?>
                <span class="texto-pequeno paginacao-info">Página <?= $lista['pagina'] ?> de <?= $lista['paginas'] ?></span>
            </nav>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
