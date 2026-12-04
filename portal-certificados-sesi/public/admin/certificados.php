<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();

/* ---------- Ações: ativar / desativar / excluir ---------- */
if (metodo_post()) {
    exigir_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $acao = (string) ($_POST['acao'] ?? 'status');

    if ($acao === 'excluir') {
        $c = certificado_excluir($id);
        if ($c) {
            auditar('certificado_excluido', "Certificado #{$id} — {$c['nome']} (CPF " . (cpf_mascarar($c['cpf']) ?: '—') . ", curso {$c['curso']}"
                . ($c['turma'] ? ", turma {$c['turma']}" : '') . ')');
            flash('sucesso', "Cadastro #{$id} ({$c['nome']}) excluído.");
        } else {
            flash('aviso', 'Cadastro não encontrado.');
        }
    } else {
        $novo = ($_POST['status'] ?? '') === 'ativo' ? 'ativo' : 'inativo';
        $st = $pdo->prepare('UPDATE certificados SET status = ? WHERE id = ?');
        $st->execute([$novo, $id]);
        if ($st->rowCount() > 0) {
            auditar('certificado_' . ($novo === 'ativo' ? 'ativado' : 'desativado'), "Certificado #{$id}");
            flash('sucesso', 'Certificado #' . $id . ($novo === 'ativo' ? ' ativado.' : ' desativado.'));
        } else {
            flash('aviso', 'Nenhuma alteração realizada.');
        }
    }
    $volta = (string) ($_POST['voltar'] ?? '');
    redirecionar(url('admin/certificados.php') . (preg_match('/^[\w=&%.\-+@]*$/', $volta) && $volta !== '' ? '?' . $volta : ''));
}

/* ---------- Filtros ---------- */
$q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
$status = (string) ($_GET['status'] ?? '');
$arquivo = (string) ($_GET['arquivo'] ?? '');
$curso = trim(mb_substr((string) ($_GET['curso'] ?? ''), 0, 255));
$turma = trim(mb_substr((string) ($_GET['turma'] ?? ''), 0, 100));
$porPagina = in_array((int) ($_GET['pp'] ?? 25), [25, 50, 100], true) ? (int) ($_GET['pp'] ?? 25) : 25;
$pagina = max(1, (int) ($_GET['p'] ?? 1));

[$where, $params] = filtro_certificados($q, $status, $arquivo, $curso, $turma);
$st = $pdo->prepare("SELECT COUNT(*) FROM certificados c {$where}");
$st->execute($params);
$total = (int) $st->fetchColumn();
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * $porPagina;

$st = $pdo->prepare("SELECT c.id, c.nome, c.cpf, c.email, c.curso, c.turma, c.data_emissao, c.status, c.nome_arquivo, c.arquivo_caminho, c.gerado_em, c.email_enviado_em, c.polo, c.local,
                            COALESCE(cu.nome, c.curso) AS curso_nome
                       FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                       {$where}
                   ORDER BY c.nome ASC, c.id ASC
                      LIMIT {$porPagina} OFFSET {$offset}");
$st->execute($params);
$linhas = $st->fetchAll();

// Opções dos filtros (turmas restritas ao curso escolhido)
$cursos = $pdo->query('SELECT c.curso AS codigo, COALESCE(cu.nome, c.curso) AS nome, COUNT(*) AS total
                         FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                     GROUP BY c.curso, cu.nome ORDER BY nome')->fetchAll();
$stT = $pdo->prepare('SELECT turma, COUNT(*) AS total FROM certificados WHERE turma IS NOT NULL' . ($curso !== '' ? ' AND curso = ?' : '')
    . ' GROUP BY turma ORDER BY turma');
$stT->execute($curso !== '' ? [$curso] : []);
$turmas = $stT->fetchAll();

$filtrosAtivos = array_filter(['q' => $q, 'status' => $status, 'arquivo' => $arquivo, 'curso' => $curso, 'turma' => $turma, 'pp' => $porPagina !== 25 ? $porPagina : null]);
$query = http_build_query($filtrosAtivos + ($pagina > 1 ? ['p' => $pagina] : []));
$queryExport = http_build_query(array_diff_key($filtrosAtivos, ['pp' => 1]));

$titulo = 'Certificados';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1>Certificados</h1>
        <p><?= number_format($total, 0, ',', '.') ?> registro(s) encontrado(s).</p>
    </div>
    <div class="acoes-cabecalho">
        <a class="btn btn-secundario" href="<?= e(url('admin/exportar.php') . ($queryExport ? '?' . $queryExport : '')) ?>">
            <i class="fa-solid fa-file-export" aria-hidden="true"></i>
            <span>Exportar CSV</span>
        </a>
        <a class="btn btn-destaque" href="<?= e(url('admin/editar.php')) ?>">
            <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
            <span>Novo participante</span>
        </a>
    </div>
</div>

<section class="card">
    <form method="get" class="filtros filtros-completos" role="search">
        <div class="campo campo-busca">
            <label for="q">Pesquisar por nome, CPF, e-mail, matrícula ou ID</label>
            <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Ex.: Maria, 529.982, maria@...">
        </div>
        <div class="campo">
            <label for="curso">Curso</label>
            <select id="curso" name="curso" data-enviar-ao-mudar>
                <option value="">Todos os cursos</option>
                <?php foreach ($cursos as $c): ?>
                    <option value="<?= e($c['codigo']) ?>" <?= $curso === $c['codigo'] ? 'selected' : '' ?>><?= e($c['nome']) ?> (<?= (int) $c['total'] ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="turma">Turma</label>
            <select id="turma" name="turma">
                <option value="">Todas as turmas</option>
                <option value="__sem__" <?= $turma === '__sem__' ? 'selected' : '' ?>>Sem turma informada</option>
                <?php foreach ($turmas as $t): ?>
                    <option value="<?= e($t['turma']) ?>" <?= $turma === $t['turma'] ? 'selected' : '' ?>><?= e($t['turma']) ?> (<?= (int) $t['total'] ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="status">Situação</label>
            <select id="status" name="status">
                <option value="">Todas</option>
                <option value="ativo" <?= $status === 'ativo' ? 'selected' : '' ?>>Ativos</option>
                <option value="inativo" <?= $status === 'inativo' ? 'selected' : '' ?>>Inativos</option>
            </select>
        </div>
        <div class="campo">
            <label for="arquivo">PDF</label>
            <select id="arquivo" name="arquivo">
                <option value="">Todos</option>
                <option value="com" <?= $arquivo === 'com' ? 'selected' : '' ?>>Com PDF</option>
                <option value="sem" <?= $arquivo === 'sem' ? 'selected' : '' ?>>Sem PDF</option>
                <option value="nao_enviado" <?= $arquivo === 'nao_enviado' ? 'selected' : '' ?>>Com PDF, e-mail não enviado</option>
                <option value="enviado" <?= $arquivo === 'enviado' ? 'selected' : '' ?>>E-mail já enviado</option>
            </select>
        </div>
        <div class="filtros-botoes">
            <button type="submit" class="btn btn-primario"><i class="fa-solid fa-filter" aria-hidden="true"></i><span>Filtrar</span></button>
            <?php if ($filtrosAtivos): ?><a class="btn btn-claro" href="<?= e(url('admin/certificados.php')) ?>">Limpar</a><?php endif; ?>
        </div>
    </form>

    <?php if ($curso !== '' || $turma !== ''): ?>
        <div class="barra-lote">
            <div>
                <strong>Ações para <?= $turma !== '' ? 'a turma ' . e($turma === '__sem__' ? '(sem turma)' : $turma) : 'o curso ' . e($curso) ?></strong>
                <span class="texto-pequeno">Somente alunos ativos. Acompanhe o progresso na próxima tela.</span>
            </div>
            <div class="barra-lote-acoes">
                <form method="post" action="<?= e(url('admin/emissao.php')) ?>" data-carregando data-confirmar="Gerar os PDFs que faltam para estes alunos?">
                    <?= csrf_campo() ?><input type="hidden" name="acao" value="gerar_lote"><input type="hidden" name="escopo" value="sem_pdf">
                    <input type="hidden" name="curso" value="<?= e($curso) ?>"><input type="hidden" name="turma" value="<?= e($turma) ?>">
                    <input type="hidden" name="voltar" value="<?= e('certificados.php' . ($query ? '?' . $query : '')) ?>">
                    <button type="submit" class="btn btn-secundario btn-pequeno"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>Gerar PDFs que faltam</span></button>
                </form>
                <form method="post" action="<?= e(url('admin/emissao.php')) ?>" data-carregando data-confirmar="Enviar por e-mail os certificados ainda não enviados destes alunos?">
                    <?= csrf_campo() ?><input type="hidden" name="acao" value="enviar_lote"><input type="hidden" name="escopo" value="nao_enviados">
                    <input type="hidden" name="curso" value="<?= e($curso) ?>"><input type="hidden" name="turma" value="<?= e($turma) ?>">
                    <input type="hidden" name="voltar" value="<?= e('certificados.php' . ($query ? '?' . $query : '')) ?>">
                    <button type="submit" class="btn btn-destaque btn-pequeno"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Enviar e-mails pendentes</span></button>
                </form>
                <a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/emissao.php') . '?' . http_build_query(['curso' => $curso, 'turma' => $turma])) ?>"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Mais opções</span></a>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/emissao.php')) ?>" id="form-selecao" class="barra-selecao" hidden data-carregando
          data-confirmar="Gerar o PDF dos alunos selecionados?">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="gerar_lote">
        <input type="hidden" name="modo" value="selecionados">
        <strong class="barra-selecao-total" aria-live="polite">0 selecionado(s)</strong>
        <div class="barra-selecao-acoes">
            <button type="submit" class="btn btn-secundario btn-pequeno"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>Gerar PDF dos selecionados</span></button>
            <button type="button" class="btn btn-destaque btn-pequeno" data-ir-envio="<?= e(url('admin/emissao.php')) ?>"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>Enviar por e-mail…</span></button>
            <button type="button" class="btn btn-claro btn-pequeno" data-limpar-selecao><i class="fa-solid fa-eraser" aria-hidden="true"></i><span>Limpar</span></button>
        </div>
    </form>

    <div class="tabela-wrapper">
        <table class="tabela-certificados">
            <thead>
            <tr><th class="col-check"><input type="checkbox" data-marcar-todos aria-label="Selecionar todos desta página"></th><th>ID</th><th>Participante</th><th>CPF</th><th>Curso / turma</th><th>Emissão</th><th>PDF</th><th>Situação</th><th class="acoes">Ações</th></tr>
            </thead>
            <tbody>
            <?php if (!$linhas): ?>
                <tr><td colspan="9" class="vazio">Nenhum certificado encontrado.</td></tr>
            <?php endif; ?>
            <?php foreach ($linhas as $l): ?>
                <tr>
                    <td class="col-check"><?php if ($l['status'] === 'ativo'): ?><input type="checkbox" name="ids[]" value="<?= (int) $l['id'] ?>" form="form-selecao" data-selecao aria-label="Selecionar <?= e($l['nome']) ?>"><?php endif; ?></td>
                    <td class="mono"><?= (int) $l['id'] ?></td>
                    <td class="quebra"><strong><?= e($l['nome']) ?></strong><br><span class="texto-pequeno"><?= e($l['email'] ?? '—') ?></span></td>
                    <td class="mono"><?= e(cpf_formatar($l['cpf']) ?: '—') ?></td>
                    <td class="quebra">
                        <?= e($l['curso_nome']) ?><?php if ($l['curso_nome'] !== $l['curso']): ?> <span class="texto-pequeno">· <?= e($l['curso']) ?></span><?php endif; ?>
                        <?php if ($l['turma']): ?><br><span class="selo selo-info">Turma <?= e($l['turma']) ?></span><?php endif; ?>
                        <?php if ($l['polo'] || $l['local']): ?><br><span class="selo selo-polo" title="Polo / local no certificado"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?= e($l['polo'] ?: $l['local']) ?></span><?php endif; ?>
                    </td>
                    <td><?= e(data_br($l['data_emissao']) ?: '—') ?></td>
                    <td>
                        <?php if ($l['arquivo_caminho']): ?>
                            <span class="selo selo-ok" title="<?= e($l['arquivo_caminho']) ?>"><?= $l['gerado_em'] ? 'Gerado' : 'Vinculado' ?></span>
                        <?php else: ?>
                            <span class="selo selo-pendente">Pendente</span>
                        <?php endif; ?>
                        <?php if ($l['email_enviado_em']): ?><br><span class="selo selo-info" title="E-mail enviado em <?= e(data_hora_br($l['email_enviado_em'])) ?>">E-mail enviado</span><?php endif; ?>
                    </td>
                    <td><span class="selo <?= $l['status'] === 'ativo' ? 'selo-ok' : 'selo-inativo' ?>"><?= e(ucfirst($l['status'])) ?></span></td>
                    <td class="acoes">
                        <div class="grupo-acoes">
                            <a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/editar.php') . '?id=' . (int) $l['id'] . ($query ? '&voltar=' . rawurlencode($query) : '')) ?>" title="Editar"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>Editar</span></a>
                            <?php if ($l['status'] === 'ativo'): ?>
                                <form method="post" action="<?= e(url('admin/emissao.php')) ?>" data-carregando>
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="acao" value="<?= $l['arquivo_caminho'] ? 'enviar_um' : 'gerar_um' ?>">
                                    <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                                    <input type="hidden" name="voltar" value="<?= e('certificados.php' . ($query ? '?' . $query : '')) ?>">
                                    <?php if ($l['arquivo_caminho']): ?>
                                        <button type="submit" class="btn btn-pequeno btn-claro" <?= $l['email'] ? '' : 'disabled title="Sem e-mail cadastrado"' ?> data-confirmar-botao="Enviar o certificado por e-mail para <?= e($l['email'] ?? '') ?>?"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>Enviar</span></button>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-pequeno btn-secundario" title="Gerar o PDF a partir do modelo"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>Gerar</span></button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                            <form method="post" data-confirmar="<?= $l['status'] === 'ativo' ? 'Desativar este certificado? O participante deixará de conseguir baixá-lo.' : 'Reativar este certificado?' ?>">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                                <input type="hidden" name="voltar" value="<?= e($query) ?>">
                                <input type="hidden" name="status" value="<?= $l['status'] === 'ativo' ? 'inativo' : 'ativo' ?>">
                                <button type="submit" class="btn btn-pequeno <?= $l['status'] === 'ativo' ? 'btn-claro' : 'btn-secundario' ?>"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span><?= $l['status'] === 'ativo' ? 'Desativar' : 'Ativar' ?></span></button>
                            </form>
                            <form method="post" data-confirmar="Excluir definitivamente o cadastro de <?= e($l['nome']) ?>? Esta ação não pode ser desfeita. O arquivo PDF na pasta NÃO é apagado.">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                                <input type="hidden" name="acao" value="excluir">
                                <input type="hidden" name="voltar" value="<?= e($query) ?>">
                                <button type="submit" class="btn btn-perigo btn-pequeno btn-icone" title="Excluir" aria-label="Excluir cadastro de <?= e($l['nome']) ?>">
                                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="rodape-tabela">
        <form method="get" class="form-inline">
            <?php foreach (array_diff_key($filtrosAtivos, ['pp' => 1]) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
            <label for="pp" class="texto-pequeno">Por página</label>
            <select id="pp" name="pp" data-enviar-ao-mudar>
                <?php foreach ([25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $porPagina === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
            </select>
        </form>
        <?php if ($paginas > 1): ?>
            <nav class="paginacao" aria-label="Paginação">
                <?php $link = static fn (int $p) => e(url('admin/certificados.php') . '?' . http_build_query($filtrosAtivos + ['p' => $p])); ?>
                <?php if ($pagina > 1): ?><a href="<?= $link(1) ?>" aria-label="Primeira página">«</a><a href="<?= $link($pagina - 1) ?>">‹ Anterior</a><?php endif; ?>
                <?php for ($i = max(1, $pagina - 2); $i <= min($paginas, $pagina + 2); $i++): ?>
                    <?php if ($i === $pagina): ?><span aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= $link($i) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ($pagina < $paginas): ?><a href="<?= $link($pagina + 1) ?>">Próxima ›</a><a href="<?= $link($paginas) ?>" aria-label="Última página">»</a><?php endif; ?>
                <span class="texto-pequeno paginacao-info">Página <?= $pagina ?> de <?= number_format($paginas, 0, ',', '.') ?></span>
            </nav>
        <?php endif; ?>
    </div>
</section>
<?php require BASE_PATH . '/includes/footer.php'; ?>
