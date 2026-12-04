<?php
/**
 * Emissão automática: gerar PDFs a partir do modelo do Word e enviar por e-mail (individual ou por turma).
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();

$voltarSeguro = static function (string $v): string {
    return preg_match('/^[a-z_\-]+\.php(\?[\w=&%.\-+@]*)?$/', $v) ? url('admin/' . $v) : url('admin/emissao.php');
};

/* ---------- Ver o PDF de um aluno (somente equipe) ---------- */
if (isset($_GET['ver'])) {
    $c = certificados_para_emissao([(int) $_GET['ver']])[(int) $_GET['ver']] ?? null;
    try {
        if (!$c || !$c['arquivo_caminho']) {
            throw new ArquivoNaoEncontradoException('sem arquivo');
        }
        $arq = certificados_repositorio()->arquivoValidado((string) $c['arquivo_caminho']);
    } catch (Throwable) {
        pagina_erro(404, 'PDF não encontrado', 'Este aluno ainda não tem certificado em PDF na pasta.');
    }
    session_write_close();
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . nome_arquivo_certificado((string) $c['nome']) . '"');
    header('Content-Length: ' . $arq['tamanho']);
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: frame-ancestors 'self'");
    readfile($arq['caminho']);
    exit;
}

/* ---------- Lista de alunos para seleção (JSON, somente equipe) ---------- */
if (isset($_GET['alunos'])) {
    session_write_close();
    $curso = trim(mb_substr((string) ($_GET['curso'] ?? ''), 0, 255));
    $turma = trim(mb_substr((string) ($_GET['turma'] ?? ''), 0, 100));
    $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
    $idsGet = array_slice(array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? '')))), 0, 2000);
    if ($idsGet) {
        $where = 'WHERE c.id IN (' . implode(',', array_fill(0, count($idsGet), '?')) . ') AND c.status = ?';
        $params = [...$idsGet, 'ativo'];
    } else {
        [$where, $params] = filtro_certificados($q, 'ativo', '', $curso, $turma);
    }
    $st = $pdo->prepare("SELECT c.id, c.nome, c.email, c.turma, c.curso, c.arquivo_caminho IS NOT NULL AS pdf, c.email_enviado_em
                           FROM certificados c {$where} ORDER BY c.nome, c.id LIMIT 501");
    $st->execute($params);
    $lista = [];
    foreach ($st->fetchAll() as $l) {
        $lista[] = ['id' => (int) $l['id'], 'nome' => $l['nome'], 'email' => (string) $l['email'], 'turma' => (string) $l['turma'], 'curso' => $l['curso'],
            'pdf' => (bool) $l['pdf'], 'enviado' => $l['email_enviado_em'] ? data_hora_br($l['email_enviado_em']) : null];
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['alunos' => array_slice($lista, 0, 500), 'mais' => count($lista) > 500], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- Ações ---------- */
if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    $voltar = $voltarSeguro((string) ($_POST['voltar'] ?? ''));

    try {
        if ($acao === 'gerar_um' || $acao === 'enviar_um') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($acao === 'gerar_um') {
                $r = gerar_certificados([$id])[$id] ?? ['status' => 'erro', 'mensagem' => 'Sem resultado'];
                auditar('certificado_gerado', "Certificado #{$id}: {$r['status']} — {$r['mensagem']}");
                flash($r['status'] === 'ok' ? 'sucesso' : 'erro', $r['status'] === 'ok' ? 'PDF gerado: ' . $r['mensagem'] : 'Não foi possível gerar: ' . $r['mensagem']);
            } else {
                $c = certificados_para_emissao([$id])[$id] ?? null;
                if (!$c) {
                    throw new EmissaoException('Cadastro não encontrado');
                }
                enviar_certificado_email($c);
                auditar('certificado_enviado', "Certificado #{$id} enviado para " . email_mascarar((string) $c['email']));
                flash('sucesso', 'Certificado enviado para ' . $c['email'] . '.');
            }
            redirecionar($voltar);
        }

        if ($acao === 'gerar_lote' || $acao === 'enviar_lote') {
            $curso = trim(mb_substr((string) ($_POST['curso'] ?? ''), 0, 255));
            $turma = trim(mb_substr((string) ($_POST['turma'] ?? ''), 0, 100));
            $selecionados = ($_POST['modo'] ?? '') === 'selecionados';
            if ($selecionados) {
                // Alunos escolhidos um a um (lista de IDs), sem filtro de curso/turma
                $idsSel = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
                $idsSel = array_slice($idsSel, 0, 5000);
                if (!$idsSel) {
                    throw new ValidacaoException(['ids' => 'Selecione pelo menos um aluno na lista.']);
                }
                $where = 'WHERE c.id IN (' . implode(',', array_fill(0, count($idsSel), '?')) . ") AND c.status = 'ativo'";
                $params = $idsSel;
                $_POST['escopo'] = 'todos';
            } else {
                [$where, $params] = filtro_certificados('', 'ativo', '', $curso, $turma);
            }
            $extra = $acao === 'enviar_lote' ? " AND c.arquivo_caminho IS NOT NULL AND c.email IS NOT NULL" : '';
            if ($acao === 'enviar_lote' && ($_POST['escopo'] ?? '') !== 'todos') {
                $extra .= ' AND c.email_enviado_em IS NULL';
            }
            if ($acao === 'gerar_lote' && ($_POST['escopo'] ?? '') !== 'todos') {
                $extra .= ' AND c.arquivo_caminho IS NULL';
            }
            $st = $pdo->prepare("SELECT c.id FROM certificados c {$where}{$extra} ORDER BY c.nome, c.id");
            $st->execute($params);
            $ids = $st->fetchAll(PDO::FETCH_COLUMN);
            $alvo = $selecionados
                ? count($ids) . ' aluno(s) selecionado(s)'
                : ($curso !== '' ? $curso : 'todos os cursos') . ($turma !== '' ? ' · turma ' . ($turma === '__sem__' ? 'sem turma' : $turma) : '');
            if ($selecionados && !$ids) {
                throw new ValidacaoException(['ids' => $acao === 'enviar_lote'
                    ? 'Nenhum dos alunos selecionados pode receber: é preciso estar ativo, ter e-mail e ter o PDF gerado.'
                    : 'Nenhum dos alunos selecionados está ativo.']);
            }
            if ($acao === 'gerar_lote') {
                $modeloId = (int) ($_POST['modelo_id'] ?? 0) ?: null;
                $tid = tarefa_criar('gerar', 'Gerar certificados — ' . $alvo, ['modelo_id' => $modeloId, 'somente_sem_pdf' => false], $ids, (int) $admin['id']);
            } else {
                $assunto = trim(mb_substr((string) ($_POST['assunto'] ?? ''), 0, 200)) ?: EMAIL_CERT_ASSUNTO;
                $mensagem = trim(mb_substr((string) ($_POST['mensagem'] ?? ''), 0, 5000)) ?: EMAIL_CERT_MENSAGEM;
                $tid = tarefa_criar('enviar', 'Enviar por e-mail — ' . $alvo,
                    ['assunto' => $assunto, 'mensagem' => $mensagem, 'somente_nao_enviados' => ($_POST['escopo'] ?? '') !== 'todos'], $ids, (int) $admin['id']);
            }
            auditar('tarefa_criada', "Tarefa #{$tid}: " . ($acao === 'gerar_lote' ? 'gerar' : 'enviar') . " — {$alvo} (" . count($ids) . ' alunos)');
            redirecionar(url('admin/tarefa.php') . '?id=' . $tid);
        }
    } catch (ValidacaoException $e) {
        flash('aviso', implode(' ', $e->erros) ?: $e->getMessage());
        redirecionar($voltar);
    } catch (EmissaoException | ArquivoNaoEncontradoException | ArquivoInvalidoException | ArmazenamentoIndisponivelException | EmailException $e) {
        flash('erro', 'Não foi possível concluir: ' . $e->getMessage());
        redirecionar($voltar);
    }
    redirecionar(url('admin/emissao.php'));
}

/* ---------- Página ---------- */
$diag = emissao_diagnostico();
$infoPasta = pasta_verificar((string) config('certificados.pasta'));
$pastaOk = $infoPasta['existe'] && $infoPasta['gravacao'] && !$infoPasta['publica'];
$modelos = modelos_listar();
$ind = $pdo->query("SELECT SUM(gerado_em IS NOT NULL) AS gerados,
                           SUM(status = 'ativo' AND arquivo_caminho IS NULL) AS sem_pdf,
                           SUM(email_enviado_em IS NOT NULL) AS enviados,
                           SUM(status = 'ativo' AND arquivo_caminho IS NOT NULL AND email IS NOT NULL AND email_enviado_em IS NULL) AS a_enviar
                      FROM certificados")->fetch();
$cursos = $pdo->query('SELECT c.curso AS codigo, COALESCE(cu.nome, c.curso) AS nome, COUNT(*) AS total
                         FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                     GROUP BY c.curso, cu.nome ORDER BY nome')->fetchAll();
$turmas = $pdo->query('SELECT curso, turma, COUNT(*) AS total FROM certificados WHERE turma IS NOT NULL GROUP BY curso, turma ORDER BY turma')->fetchAll();
$tarefas = $pdo->query('SELECT t.*, a.nome AS admin_nome FROM tarefas t LEFT JOIN administradores a ON a.id = t.admin_id ORDER BY t.id DESC LIMIT 15')->fetchAll();
$textos = email_cert_textos();
$cursoSel = (string) ($_GET['curso'] ?? '');
$preSel = implode(',', array_slice(array_filter(array_map('intval', explode(',', (string) ($_GET['sel'] ?? '')))), 0, 2000));
$turmaSel = (string) ($_GET['turma'] ?? '');

$opcoesTurma = static function () use ($turmas, $turmaSel): string {
    $h = '<option value="">Todas as turmas</option><option value="__sem__">Sem turma informada</option>';
    foreach ($turmas as $t) {
        $h .= '<option value="' . e($t['turma']) . '" data-curso="' . e($t['curso']) . '"' . ($turmaSel === $t['turma'] ? ' selected' : '') . '>'
            . e($t['turma']) . ' (' . (int) $t['total'] . ')</option>';
    }
    return $h;
};
$opcoesCurso = static function () use ($cursos, $cursoSel): string {
    $h = '<option value="">Todos os cursos</option>';
    foreach ($cursos as $c) {
        $h .= '<option value="' . e($c['codigo']) . '"' . ($cursoSel === $c['codigo'] ? ' selected' : '') . '>' . e($c['nome']) . ' (' . (int) $c['total'] . ')</option>';
    }
    return $h;
};

$seletor = static function (string $para, string $preSel): string {
    $id = 'sel-' . $para;
    ob_start(); ?>
    <fieldset class="destinatarios" data-seletor="<?= e($para) ?>" data-url="<?= e(url('admin/emissao.php')) ?>" data-pre="<?= e($preSel) ?>">
        <legend><?= $para === 'enviar' ? 'Para quem enviar' : 'Quais alunos' ?></legend>
        <div class="modo-alunos" role="radiogroup">
            <label><input type="radio" name="modo" value="filtro" <?= $preSel === '' ? 'checked' : '' ?>> <span><strong>Turma ou curso inteiro</strong><small>Usa o curso e a turma escolhidos acima</small></span></label>
            <label><input type="radio" name="modo" value="selecionados" <?= $preSel !== '' ? 'checked' : '' ?>> <span><strong>Escolher alunos</strong><small>Um ou mais, marcando na lista</small></span></label>
        </div>
        <div class="seletor-alunos" id="<?= e($id) ?>" hidden>
            <div class="seletor-topo">
                <input type="search" class="seletor-busca" placeholder="Buscar por nome, e-mail ou CPF…" aria-label="Buscar aluno">
                <span class="seletor-contador" aria-live="polite">0 selecionado(s)</span>
            </div>
            <div class="seletor-acoes">
                <button type="button" class="link-botao" data-marcar="todos">Marcar todos da lista</button>
                <button type="button" class="link-botao" data-marcar="nenhum">Limpar seleção</button>
            </div>
            <ul class="seletor-lista" aria-label="Alunos"><li class="seletor-vazio">Escolha o curso e a turma acima ou faça uma busca.</li></ul>
        </div>
    </fieldset>
    <?php return (string) ob_get_clean();
};

$titulo = 'Emissão de certificados';
$areaAdmin = true;
$scripts = ['admin.js', 'emissao.js'];
require BASE_PATH . '/includes/header.php';
?>
<?php
$abaEnviar = $preSel !== '' || ($_GET['aba'] ?? '') === 'enviar';
$temWord = (bool) array_filter($modelos, static fn ($m) => $m['tipo'] === 'docx');
$podeGerar = $diag['pronto'] && $modelos;
?>
<div class="cabecalho-pagina">
    <div>
        <h1>Emissão de certificados</h1>
        <p>Dois passos: gere os PDFs da turma e, depois, envie por e-mail. Cada passo fica na sua aba.</p>
    </div>
    <div class="cabecalho-acoes">
        <a class="btn btn-claro" href="<?= e(url('admin/cursos.php')) ?>"><i class="fa-solid fa-book-open" aria-hidden="true"></i><span>Cursos e conteúdos</span></a>
        <a class="btn btn-secundario" href="<?= e(url('admin/modelos.php')) ?>"><i class="fa-solid fa-palette" aria-hidden="true"></i><span>Modelos (<?= count($modelos) ?>)</span></a>
    </div>
</div>

<?php if (!$pastaOk): ?>
    <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true"><i class="fa-solid fa-folder-minus"></i></span>
        <p><strong>A pasta dos certificados não está acessível:</strong> <code><?= e((string) config('certificados.pasta')) ?></code>. Isso acontece ao mudar de computador ou para a hospedagem.
            <a href="<?= e(url('admin/configuracoes.php')) ?>#certificados-pasta">Informe o caminho correto em Configurações</a>.</p>
    </div>
<?php endif; ?>
<?php if (!$modelos): ?>
    <div class="alerta alerta-info" role="status"><span class="alerta-icone" aria-hidden="true">i</span>
        <p>Comece pelo modelo do certificado: em <a href="<?= e(url('admin/modelos.php')) ?>">Modelos</a>, clique em <strong>Instalar modelo SESI</strong> (pronto, com a arte 2026) ou crie o seu.</p>
    </div>
<?php elseif ($temWord && !$diag['docx']): ?>
    <div class="alerta alerta-aviso" role="status"><span class="alerta-icone" aria-hidden="true">!</span>
        <p>Há modelos do Word (.docx), mas este servidor não tem o LibreOffice para convertê-los. Use um <a href="<?= e(url('admin/modelos.php')) ?>">modelo visual</a> — funciona em qualquer hospedagem.</p>
    </div>
<?php endif; ?>

<section class="fluxo-emissao" aria-label="Situação da emissão">
    <ol class="fluxo-etapas">
        <li class="fluxo-etapa aguardando"><span class="fluxo-icone"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i></span>
            <span class="fluxo-txt"><strong><?= (int) $ind['sem_pdf'] ?></strong><small>Alunos sem PDF</small></span></li>
        <li class="fluxo-etapa"><span class="fluxo-icone"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></span>
            <span class="fluxo-txt"><strong><?= (int) $ind['gerados'] ?></strong><small>PDFs gerados</small></span></li>
        <li class="fluxo-etapa aguardando"><span class="fluxo-icone"><i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i></span>
            <span class="fluxo-txt"><strong><?= (int) $ind['a_enviar'] ?></strong><small>Prontos para enviar</small></span></li>
        <li class="fluxo-etapa concluida"><span class="fluxo-icone"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
            <span class="fluxo-txt"><strong><?= (int) $ind['enviados'] ?></strong><small>E-mails enviados</small></span></li>
    </ol>
    <div class="fluxo-status">
        <span class="status-chip <?= $diag['pronto'] ? 'ok' : 'erro' ?>"><i class="fa-solid fa-gears" aria-hidden="true"></i> Gerador de PDF: <strong><?= $diag['pronto'] ? 'Pronto' : 'Pendente' ?></strong></span>
        <span class="status-chip <?= $pastaOk ? 'ok' : 'erro' ?>"><i class="fa-solid fa-folder" aria-hidden="true"></i> Pasta: <strong><?= $pastaOk ? 'acessível' : 'não encontrada' ?></strong></span>
        <span class="status-chip <?= $modelos ? 'ok' : 'erro' ?>"><i class="fa-solid fa-palette" aria-hidden="true"></i> Modelos: <strong><?= count($modelos) ?></strong></span>
    </div>
</section>

<div class="emissao-abas" role="tablist" aria-label="Passos da emissão">
    <button type="button" role="tab" id="aba-gerar" data-aba="painel-gerar" aria-controls="painel-gerar" aria-selected="<?= $abaEnviar ? 'false' : 'true' ?>">
        <span class="passo-num">1</span>
        <span class="emissao-aba-txt"><strong>Gerar certificados</strong><small>Cria os PDFs na pasta do curso e da turma</small></span>
        <span class="emissao-aba-conta"><?= (int) $ind['sem_pdf'] ?> sem PDF</span>
    </button>
    <button type="button" role="tab" id="aba-enviar" data-aba="painel-enviar" aria-controls="painel-enviar" aria-selected="<?= $abaEnviar ? 'true' : 'false' ?>">
        <span class="passo-num verde">2</span>
        <span class="emissao-aba-txt"><strong>Enviar por e-mail</strong><small>PDF em anexo e link do portal</small></span>
        <span class="emissao-aba-conta"><?= (int) $ind['a_enviar'] ?> para enviar</span>
    </button>
</div>

<section class="card painel-emissao" id="painel-gerar" role="tabpanel" aria-labelledby="aba-gerar" <?= $abaEnviar ? 'hidden' : '' ?>>
    <form method="post" data-carregando data-confirmar="Gerar os certificados agora?" data-confirmar-texto="Os PDFs serão criados na pasta do curso e da turma e ficarão disponíveis no portal. Você acompanha o progresso na próxima tela." data-confirmar-ok="Sim, gerar certificados">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="gerar_lote">
        <div class="emissao-layout">
            <div class="emissao-principal">
                <div class="etapa-form">
                    <h3><span class="etapa-n">1</span> Curso e turma</h3>
                    <div class="grade-campos">
                        <div class="campo"><label for="g-curso">Curso</label><select id="g-curso" name="curso" data-filtra-turmas="g-turma"><?= $opcoesCurso() ?></select></div>
                        <div class="campo"><label for="g-turma">Turma</label><select id="g-turma" name="turma"><?= $opcoesTurma() ?></select></div>
                    </div>
                </div>
                <div class="etapa-form">
                    <h3><span class="etapa-n">2</span> Alunos</h3>
                    <?= $seletor('gerar', '') ?>
                    <fieldset class="escopo opcoes-cartao" data-so-filtro>
                        <legend class="sr-only">Quais alunos da turma</legend>
                        <label><input type="radio" name="escopo" value="sem_pdf" checked> <span><strong>Só quem ainda não tem PDF</strong><small>Recomendado</small></span></label>
                        <label><input type="radio" name="escopo" value="todos"> <span><strong>Todos da turma</strong><small>Gera de novo e substitui os PDFs</small></span></label>
                    </fieldset>
                </div>
                <div class="etapa-form">
                    <h3><span class="etapa-n">3</span> Modelo do certificado</h3>
                    <div class="campo">
                        <label for="g-modelo" class="sr-only">Modelo</label>
                        <select id="g-modelo" name="modelo_id">
                            <option value="">Automático (modelo do curso ou o padrão)</option>
                            <?php foreach ($modelos as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['nome']) ?><?= $m['padrao'] ? ' — padrão' : '' ?></option><?php endforeach; ?>
                        </select>
                        <p class="ajuda">A página 2 usa o conteúdo e o instrutor de <a href="<?= e(url('admin/cursos.php')) ?>">Cursos e conteúdos</a>.</p>
                    </div>
                </div>
            </div>
            <aside class="emissao-lateral">
                <div class="caixa-pasta <?= $pastaOk ? '' : 'com-erro' ?>">
                    <div class="caixa-pasta-topo">
                        <strong><i class="fa-solid fa-folder-tree" aria-hidden="true"></i> Onde os PDFs são salvos</strong>
                        <span class="selo <?= $pastaOk ? 'selo-ok' : 'selo-erro' ?>"><i class="fa-solid <?= $pastaOk ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i> <?= $pastaOk ? 'Pasta pronta' : 'Pasta não encontrada' ?></span>
                    </div>
                    <code><?= e(rtrim((string) config('certificados.pasta'), '\\/')) ?><?= DIRECTORY_SEPARATOR ?>&lt;curso&gt;<?= DIRECTORY_SEPARATOR ?>&lt;turma&gt;<?= DIRECTORY_SEPARATOR ?>Certificado - Nome do Aluno.pdf</code>
                    <a class="link-acao" href="<?= e(url('admin/configuracoes.php')) ?>#certificados-pasta"><i class="fa-solid fa-pen" aria-hidden="true"></i> Alterar a pasta dos certificados</a>
                </div>
                <ul class="lista-info">
                    <li><i class="fa-solid fa-link" aria-hidden="true"></i> <span>Cada PDF já fica liberado para o aluno baixar no portal.</span></li>
                    <li><i class="fa-solid fa-layer-group" aria-hidden="true"></i> <span>Turmas grandes são processadas em etapas, com barra de progresso.</span></li>
                    <li><i class="fa-solid fa-arrow-right" aria-hidden="true"></i> <span>Depois, envie por e-mail na aba <strong>2</strong>.</span></li>
                </ul>
                <button type="submit" class="btn btn-primario btn-bloco btn-grande" <?= $podeGerar ? '' : 'disabled' ?>>
                    <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                    <span>Gerar certificados</span>
                </button>
            </aside>
        </div>
    </form>
</section>

<section class="card painel-emissao" id="painel-enviar" role="tabpanel" aria-labelledby="aba-enviar" <?= $abaEnviar ? '' : 'hidden' ?>>
    <form method="post" data-carregando data-confirmar="Enviar os certificados por e-mail?" data-confirmar-texto="Cada aluno recebe o PDF em anexo e o link do portal, no e-mail cadastrado. Você acompanha o envio na próxima tela." data-confirmar-ok="Sim, enviar e-mails">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="enviar_lote">
        <div class="emissao-layout">
            <div class="emissao-principal">
                <div class="etapa-form">
                    <h3><span class="etapa-n verde">1</span> Curso e turma</h3>
                    <div class="grade-campos">
                        <div class="campo"><label for="e-curso">Curso</label><select id="e-curso" name="curso" data-filtra-turmas="e-turma"><?= $opcoesCurso() ?></select></div>
                        <div class="campo"><label for="e-turma">Turma</label><select id="e-turma" name="turma"><?= $opcoesTurma() ?></select></div>
                    </div>
                </div>
                <div class="etapa-form">
                    <h3><span class="etapa-n verde">2</span> Destinatários</h3>
                    <?= $seletor('enviar', $preSel) ?>
                    <fieldset class="escopo opcoes-cartao" data-so-filtro>
                        <legend class="sr-only">Quais alunos da turma</legend>
                        <label><input type="radio" name="escopo" value="nao_enviados" checked> <span><strong>Só quem ainda não recebeu</strong><small>Recomendado</small></span></label>
                        <label><input type="radio" name="escopo" value="todos"> <span><strong>Todos da turma</strong><small>Reenvia para quem já recebeu</small></span></label>
                    </fieldset>
                </div>
                <div class="etapa-form">
                    <h3><span class="etapa-n verde">3</span> Mensagem</h3>
                    <div class="campo"><label for="e-assunto">Assunto</label><input type="text" id="e-assunto" name="assunto" maxlength="200" value="<?= e($textos['assunto']) ?>"></div>
                    <div class="campo">
                        <label for="e-mensagem">Texto do e-mail</label>
                        <textarea id="e-mensagem" name="mensagem" rows="7" maxlength="5000"><?= e($textos['mensagem']) ?></textarea>
                        <div class="chips-variaveis" data-inserir-em="e-mensagem">
                            <span>Inserir:</span>
                            <?php foreach (['nome' => 'Nome', 'primeiro_nome' => 'Primeiro nome', 'curso' => 'Curso', 'turma' => 'Turma', 'link_portal' => 'Link do portal'] as $v => $r): ?>
                                <button type="button" class="chip-var" data-var="{<?= e($v) ?>}" title="Insere {<?= e($v) ?>}"><?= e($r) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <aside class="emissao-lateral">
                <div class="caixa-regras">
                    <strong><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Quem recebe</strong>
                    <ul class="lista-info">
                        <li><i class="fa-solid fa-user-check" aria-hidden="true"></i> <span>Alunos <strong>ativos</strong></span></li>
                        <li><i class="fa-solid fa-at" aria-hidden="true"></i> <span>Com <strong>e-mail</strong> cadastrado</span></li>
                        <li><i class="fa-solid fa-file-circle-check" aria-hidden="true"></i> <span>Com o <strong>PDF já gerado</strong> (aba 1)</span></li>
                    </ul>
                    <p class="texto-pequeno">Contas Gmail enviam no máximo cerca de 500 e-mails por dia.</p>
                </div>
                <button type="submit" class="btn btn-destaque btn-bloco btn-grande">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                    <span>Enviar certificados</span>
                </button>
            </aside>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-titulo-linha"><h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Histórico de emissões e envios</h2><span class="texto-pequeno">Últimas 15 tarefas</span></div>
    <div class="tabela-wrapper">
        <table>
            <thead><tr><th>Início</th><th>Tarefa</th><th class="col-progresso">Progresso</th><th>Resultado</th><th>Situação</th><th class="acoes"></th></tr></thead>
            <tbody>
            <?php if (!$tarefas): ?><tr><td colspan="6" class="vazio">Nenhuma emissão ou envio realizado ainda.</td></tr><?php endif; ?>
            <?php foreach ($tarefas as $t):
                $pct = $t['total'] ? (int) floor(100 * $t['processados'] / $t['total']) : 0; ?>
                <tr>
                    <td class="texto-pequeno"><?= e(data_hora_br($t['created_at'])) ?><br><?= e($t['admin_nome'] ?? '') ?></td>
                    <td class="quebra"><span class="selo <?= $t['tipo'] === 'gerar' ? 'selo-info' : 'selo-ok' ?>"><?= $t['tipo'] === 'gerar' ? 'Geração' : 'E-mail' ?></span><br><?= e($t['descricao']) ?></td>
                    <td><progress class="progresso" max="100" value="<?= $pct ?>"><?= $pct ?>%</progress><br><span class="texto-pequeno"><?= (int) $t['processados'] ?> de <?= (int) $t['total'] ?></span></td>
                    <td class="texto-pequeno"><?= (int) $t['sucesso'] ?> ok<?= $t['falhas'] ? ' · <strong class="txt-erro">' . (int) $t['falhas'] . ' com erro</strong>' : '' ?></td>
                    <td><span class="selo <?= ['concluida' => 'selo-ok', 'cancelada' => 'selo-inativo'][$t['status']] ?? 'selo-pendente' ?>"><?= e(['pendente' => 'Na fila', 'processando' => 'Em andamento', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada'][$t['status']]) ?></span></td>
                    <td class="acoes"><a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/tarefa.php') . '?id=' . (int) $t['id']) ?>">Abrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require BASE_PATH . '/includes/footer.php'; ?>
