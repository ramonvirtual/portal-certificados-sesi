<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

/* ---------- Ações ---------- */
if (metodo_post()) {
    exigir_csrf();
    $chamado = suporte_buscar($id);
    if (!$chamado) {
        flash('erro', 'Solicitação não encontrada.');
        redirecionar(url('admin/suporte.php'));
    }
    $acao = (string) ($_POST['acao'] ?? '');
    if ($acao === 'responder') {
        try {
            $notificar = !empty($_POST['notificar']);
            $novo = (string) ($_POST['status'] ?? 'respondido');
            suporte_responder_equipe($chamado, (int) $admin['id'], (string) ($_POST['resposta'] ?? ''), $novo, $notificar, $_FILES['anexos'] ?? null);
            auditar('suporte_resposta', "Protocolo {$chamado['protocolo']} → {$novo}" . ($notificar ? ' (e-mail enviado)' : ''));
            flash('sucesso', 'Resposta registrada' . ($notificar ? ' e enviada por e-mail ao participante.' : '.'));
        } catch (ValidacaoException $e) {
            flash('erro', $e->erros['anexos'] ?? $e->erros['resposta'] ?? $e->getMessage());
        }
    } elseif ($acao === 'status') {
        $novo = (string) ($_POST['status'] ?? '');
        if (suporte_alterar_status($id, $novo)) {
            auditar('suporte_status', "Protocolo {$chamado['protocolo']} → {$novo}");
            flash('sucesso', 'Situação alterada para "' . SUPORTE_STATUS[$novo] . '".');
        }
    }
    redirecionar(url('admin/suporte.php') . '?id=' . $id);
}

$titulo = 'Suporte';
$areaAdmin = true;
$scripts = ['admin.js'];

/* ---------- Detalhe ---------- */
if ($id > 0) {
    $chamado = suporte_buscar($id);
    if (!$chamado) {
        flash('erro', 'Solicitação não encontrada.');
        redirecionar(url('admin/suporte.php'));
    }
    if ($chamado['status'] === 'aberto') {
        suporte_alterar_status($id, 'em_andamento');
        $chamado['status'] = 'em_andamento';
    }
    $mensagens = suporte_mensagens($id);
    $anexos = suporte_anexos_do_chamado($id);
    $chaveBusca = $chamado['cpf'] ?: $chamado['email'];
    $st = $pdo->prepare('SELECT c.id, c.nome, c.email, c.status, c.arquivo_caminho, COALESCE(cu.nome, c.curso) AS curso_nome
                           FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                          WHERE (c.cpf IS NOT NULL AND c.cpf = ?) OR c.email = ? ORDER BY c.id LIMIT 20');
    $st->execute([$chamado['cpf'] ?? '', $chamado['email']]);
    $relacionados = $st->fetchAll();

    $titulo = 'Suporte ' . $chamado['protocolo'];
    require BASE_PATH . '/includes/header.php';
    ?>
    <div class="cabecalho-pagina">
        <div>
            <p class="migalha"><a href="<?= e(url('admin/suporte.php')) ?>">← Solicitações de suporte</a></p>
            <h1><?= e($chamado['protocolo']) ?> <span class="selo <?= suporte_status_classe($chamado['status']) ?>"><?= e(SUPORTE_STATUS[$chamado['status']]) ?></span></h1>
            <p><?= e(SUPORTE_ASSUNTOS[$chamado['assunto']] ?? $chamado['assunto']) ?> · aberta em <?= e(data_hora_br($chamado['created_at'])) ?></p>
        </div>
        <form method="post" class="form-inline">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int) $id ?>">
            <input type="hidden" name="acao" value="status">
            <label for="status-rapido" class="sr-only">Alterar situação</label>
            <select id="status-rapido" name="status">
                <?php foreach (SUPORTE_STATUS as $k => $r): ?>
                    <option value="<?= e($k) ?>" <?= $chamado['status'] === $k ? 'selected' : '' ?>><?= e($r) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-claro btn-pequeno">Alterar situação</button>
        </form>
    </div>

    <div class="grade-detalhe">
        <section class="card">
            <h2>Conversa</h2>
            <div class="conversa">
                <?php foreach ($mensagens as $m): ?>
                    <article class="mensagem mensagem-<?= e($m['autor']) ?>">
                        <header>
                            <strong><?= $m['autor'] === 'equipe' ? e($m['admin_nome'] ?? 'Equipe') . ' (equipe)' : e($chamado['nome']) ?></strong>
                            <time><?= e(data_hora_br($m['created_at'])) ?></time>
                        </header>
                        <p><?= nl2br(e($m['mensagem'])) ?></p>
                        <?= suporte_anexos_html($anexos[(int) $m['id']] ?? []) ?>
                    </article>
                <?php endforeach; ?>
            </div>

            <form method="post" class="form-resposta" enctype="multipart/form-data" data-carregando>
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= (int) $id ?>">
                <input type="hidden" name="acao" value="responder">
                <div class="campo">
                    <label for="resposta">Responder ao participante</label>
                    <textarea id="resposta" name="resposta" rows="5" maxlength="5000" required
                              placeholder="Ex.: Localizamos seu cadastro e o certificado já está disponível. Consulte novamente pelo CPF."></textarea>
                </div>
                <?= suporte_campo_anexos('anexos') ?>
                <div class="linha-acoes">
                    <label class="check-inline"><input type="checkbox" name="notificar" value="1" checked> Enviar por e-mail para <?= e($chamado['email']) ?></label>
                    <label class="check-inline">Situação após responder:
                        <select name="status">
                            <option value="respondido">Respondido</option>
                            <option value="em_andamento">Em análise</option>
                            <option value="resolvido">Concluído</option>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primario">Enviar resposta</button>
                </div>
            </form>
        </section>

        <aside>
            <section class="card">
                <h2>Participante</h2>
                <dl class="lista-dados">
                    <div><dt>Nome</dt><dd><?= e($chamado['nome']) ?></dd></div>
                    <div><dt>E-mail</dt><dd><a href="mailto:<?= e($chamado['email']) ?>"><?= e($chamado['email']) ?></a></dd></div>
                    <div><dt>CPF</dt><dd class="mono"><?= e(cpf_formatar($chamado['cpf']) ?: '—') ?></dd></div>
                    <div><dt>Telefone</dt><dd><?= e($chamado['telefone'] ?: '—') ?></dd></div>
                    <div><dt>Curso</dt><dd><?= e($chamado['curso'] ?: '—') ?></dd></div>
                    <div><dt>Data do curso</dt><dd><?= e($chamado['data_curso'] ?: '—') ?></dd></div>
                </dl>
            </section>
            <section class="card">
                <h2>Certificados deste participante</h2>
                <?php if (!$relacionados): ?>
                    <p class="texto-suave texto-pequeno">Nenhum cadastro com este CPF ou e-mail. Inclua o participante na planilha e importe, ou corrija o e-mail.</p>
                <?php else: ?>
                    <ul class="lista-relacionados">
                        <?php foreach ($relacionados as $r): ?>
                            <li>
                                <strong>#<?= (int) $r['id'] ?> · <?= e($r['nome']) ?></strong>
                                <span class="texto-pequeno"><?= e($r['curso_nome']) ?></span>
                                <span class="texto-pequeno"><?= e($r['email'] ?? 'sem e-mail') ?></span>
                                <span>
                                    <span class="selo <?= $r['status'] === 'ativo' ? 'selo-ok' : 'selo-inativo' ?>"><?= e(ucfirst($r['status'])) ?></span>
                                    <span class="selo <?= $r['arquivo_caminho'] ? 'selo-ok' : 'selo-pendente' ?>"><?= $r['arquivo_caminho'] ? 'PDF vinculado' : 'Sem PDF' ?></span>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="espaco-topo"><a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/certificados.php') . '?q=' . rawurlencode((string) $chaveBusca)) ?>">Abrir em Certificados</a></p>
            </section>
        </aside>
    </div>
    <?php
    require BASE_PATH . '/includes/footer.php';
    exit;
}

/* ---------- Lista ---------- */
$filtro = (string) ($_GET['status'] ?? 'pendentes');
$q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
$where = [];
$params = [];
if ($filtro === 'pendentes') {
    $where[] = "s.status IN ('aberto','em_andamento')";
} elseif (isset(SUPORTE_STATUS[$filtro])) {
    $where[] = 's.status = ?';
    $params[] = $filtro;
}
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $partes = ['s.protocolo LIKE ?', 's.nome LIKE ?', 's.email LIKE ?'];
    array_push($params, $like, $like, $like);
    if (strlen(somente_digitos($q)) >= 3) {
        $partes[] = 's.cpf LIKE ?';
        $params[] = '%' . somente_digitos($q) . '%';
    }
    $where[] = '(' . implode(' OR ', $partes) . ')';
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$porPagina = 50;
$stC = $pdo->prepare("SELECT COUNT(*) FROM suporte_chamados s {$sqlWhere}");
$stC->execute($params);
$totalLista = (int) $stC->fetchColumn();
$paginas = max(1, (int) ceil($totalLista / $porPagina));
$pagina = min(max(1, (int) ($_GET['p'] ?? 1)), $paginas);
$offset = ($pagina - 1) * $porPagina;
$st = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM suporte_mensagens m WHERE m.chamado_id = s.id) AS qtd_msg,
                            (SELECT m.autor FROM suporte_mensagens m WHERE m.chamado_id = s.id ORDER BY m.id DESC LIMIT 1) AS ultimo_autor
                       FROM suporte_chamados s {$sqlWhere}
                   ORDER BY FIELD(s.status, 'aberto', 'em_andamento', 'respondido', 'resolvido'), s.updated_at DESC
                      LIMIT {$porPagina} OFFSET {$offset}");
$st->execute($params);
$lista = $st->fetchAll();
$contagem = $pdo->query('SELECT status, COUNT(*) AS n FROM suporte_chamados GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1>Solicitações de suporte</h1>
        <p>Pedidos enviados pelos participantes. Responda por aqui — o participante recebe a resposta por e-mail.</p>
    </div>
</div>

<div class="abas" role="tablist">
    <?php
    $abas = ['pendentes' => 'Pendentes', 'aberto' => 'Aguardando', 'em_andamento' => 'Em análise', 'respondido' => 'Respondidas', 'resolvido' => 'Concluídas', 'todas' => 'Todas'];
    foreach ($abas as $k => $rot):
        $n = match ($k) {
            'pendentes' => ($contagem['aberto'] ?? 0) + ($contagem['em_andamento'] ?? 0),
            'todas' => array_sum($contagem),
            default => $contagem[$k] ?? 0,
        };
        ?>
        <a role="tab" href="<?= e(url('admin/suporte.php') . '?status=' . $k) ?>" <?= $filtro === $k ? 'aria-selected="true" class="ativa"' : '' ?>><?= e($rot) ?> <span><?= (int) $n ?></span></a>
    <?php endforeach; ?>
</div>

<section class="card">
    <form method="get" class="filtros filtros-simples" role="search">
        <input type="hidden" name="status" value="<?= e($filtro) ?>">
        <div class="campo">
            <label for="q">Pesquisar por protocolo, nome, e-mail ou CPF</label>
            <input type="search" id="q" name="q" value="<?= e($q) ?>">
        </div>
        <button type="submit" class="btn btn-primario">Pesquisar</button>
    </form>
    <div class="tabela-wrapper">
        <table>
            <thead><tr><th>Protocolo</th><th>Participante</th><th>Assunto</th><th>Situação</th><th>Atualizada</th><th class="acoes"></th></tr></thead>
            <tbody>
            <?php if (!$lista): ?>
                <tr><td colspan="6" class="vazio">Nenhuma solicitação aqui.</td></tr>
            <?php endif; ?>
            <?php foreach ($lista as $c): ?>
                <tr class="<?= $c['ultimo_autor'] === 'participante' && $c['status'] !== 'resolvido' ? 'linha-destaque' : '' ?>">
                    <td class="mono"><a href="<?= e(url('admin/suporte.php') . '?id=' . (int) $c['id']) ?>"><?= e($c['protocolo']) ?></a></td>
                    <td class="quebra"><strong><?= e($c['nome']) ?></strong><br><span class="texto-pequeno"><?= e($c['email']) ?></span></td>
                    <td class="quebra"><?= e(SUPORTE_ASSUNTOS[$c['assunto']] ?? $c['assunto']) ?><br><span class="texto-pequeno"><?= (int) $c['qtd_msg'] ?> mensagem(ns)</span></td>
                    <td><span class="selo <?= suporte_status_classe($c['status']) ?>"><?= e(SUPORTE_STATUS[$c['status']]) ?></span></td>
                    <td class="texto-pequeno"><?= e(data_hora_br($c['updated_at'])) ?></td>
                    <td class="acoes"><a class="btn btn-secundario btn-pequeno" href="<?= e(url('admin/suporte.php') . '?id=' . (int) $c['id']) ?>">Atender</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($paginas > 1): ?>
        <nav class="paginacao" aria-label="Paginação">
            <?php $link = static fn (int $p) => e(url('admin/suporte.php') . '?' . http_build_query(array_filter(['status' => $filtro, 'q' => $q, 'p' => $p]))); ?>
            <?php if ($pagina > 1): ?><a href="<?= $link($pagina - 1) ?>">‹ Anterior</a><?php endif; ?>
            <?php for ($i = max(1, $pagina - 2); $i <= min($paginas, $pagina + 2); $i++): ?>
                <?php if ($i === $pagina): ?><span aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= $link($i) ?>"><?= $i ?></a><?php endif; ?>
            <?php endfor; ?>
            <?php if ($pagina < $paginas): ?><a href="<?= $link($pagina + 1) ?>">Próxima ›</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
<?php require BASE_PATH . '/includes/footer.php'; ?>
