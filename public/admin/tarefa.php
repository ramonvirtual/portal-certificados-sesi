<?php
/**
 * Acompanhamento de uma emissão/envio em lote, com barra de progresso.
 * A página chama a si mesma (POST ?processar) em sequência até terminar; pode ser fechada e retomada a qualquer momento.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$t = tarefa_buscar($id);
if (!$t) {
    pagina_erro(404, 'Tarefa não encontrada', 'Esta emissão não existe ou foi removida.');
}

if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    if ($acao === 'processar') {
        session_write_close();
        $t = tarefa_processar($id, 15);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => $t['status'], 'total' => (int) $t['total'], 'processados' => (int) $t['processados'],
            'sucesso' => (int) $t['sucesso'], 'falhas' => (int) $t['falhas'],
        ]);
        exit;
    }
    if ($acao === 'cancelar' && in_array($t['status'], ['pendente', 'processando'], true)) {
        $pdo->prepare("UPDATE tarefas SET status = 'cancelada', concluida_em = NOW() WHERE id = ?")->execute([$id]);
        $pdo->prepare("UPDATE tarefa_itens SET status = 'ignorado', mensagem = 'Cancelado', processado_em = NOW() WHERE tarefa_id = ? AND status = 'pendente'")->execute([$id]);
        auditar('tarefa_cancelada', "Tarefa #{$id} cancelada");
        flash('aviso', 'Tarefa cancelada. Os itens já processados foram mantidos.');
    }
    if ($acao === 'refazer_erros') {
        $st = $pdo->prepare("SELECT certificado_id FROM tarefa_itens WHERE tarefa_id = ? AND status = 'erro'");
        $st->execute([$id]);
        $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        if ($ids) {
            $p = json_decode((string) $t['parametros'], true) ?: [];
            $p['somente_nao_enviados'] = false;
            $p['somente_sem_pdf'] = false;
            $novo = tarefa_criar($t['tipo'], 'Repetir com erro — ' . $t['descricao'], $p, $ids, (int) $admin['id']);
            auditar('tarefa_criada', "Tarefa #{$novo}: repetição de #{$id} (" . count($ids) . ' itens)');
            redirecionar(url('admin/tarefa.php') . '?id=' . $novo);
        }
    }
    redirecionar(url('admin/tarefa.php') . '?id=' . $id);
}

$filtroItem = in_array($_GET['itens'] ?? '', ['erro', 'ok', 'ignorado', 'pendente'], true) ? $_GET['itens'] : '';
$sql = 'SELECT i.*, c.nome, c.email, c.turma, c.arquivo_caminho FROM tarefa_itens i LEFT JOIN certificados c ON c.id = i.certificado_id WHERE i.tarefa_id = ?'
    . ($filtroItem !== '' ? ' AND i.status = ?' : '') . " ORDER BY FIELD(i.status, 'erro', 'pendente', 'ok', 'ignorado'), i.id LIMIT 300";
$st = $pdo->prepare($sql);
$st->execute($filtroItem !== '' ? [$id, $filtroItem] : [$id]);
$itens = $st->fetchAll();
$pct = $t['total'] ? (int) floor(100 * $t['processados'] / $t['total']) : 0;
$ativa = in_array($t['status'], ['pendente', 'processando'], true);
$gerar = $t['tipo'] === 'gerar';

$titulo = $gerar ? 'Geração de certificados' : 'Envio por e-mail';
$areaAdmin = true;
$scripts = ['admin.js', 'tarefa.js'];
require BASE_PATH . '/includes/header.php';
?>
<p class="migalha"><a href="<?= e(url('admin/emissao.php')) ?>">Emissão de certificados</a> / Tarefa #<?= (int) $id ?></p>
<div class="cabecalho-pagina">
    <div>
        <h1><?= e($titulo) ?></h1>
        <p><?= e($t['descricao']) ?></p>
    </div>
    <?php if ($ativa): ?>
        <form method="post" data-confirmar="Cancelar esta tarefa? Os itens já processados serão mantidos.">
            <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $id ?>"><input type="hidden" name="acao" value="cancelar">
            <button type="submit" class="btn btn-claro"><i class="fa-solid fa-xmark" aria-hidden="true"></i><span>Cancelar</span></button>
        </form>
    <?php elseif ($t['falhas'] > 0): ?>
        <form method="post">
            <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $id ?>"><input type="hidden" name="acao" value="refazer_erros">
            <button type="submit" class="btn btn-secundario">Tentar novamente os <?= (int) $t['falhas'] ?> com erro</button>
        </form>
    <?php endif; ?>
</div>

<section class="card card-progresso" id="painel-tarefa"
         data-tarefa="<?= (int) $id ?>" data-ativa="<?= $ativa ? '1' : '0' ?>"
         data-url="<?= e(url('admin/tarefa.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
    <div class="progresso-topo">
        <div>
            <span class="progresso-rotulo" id="t-situacao"><?= e(['pendente' => 'Na fila', 'processando' => 'Em andamento…', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada'][$t['status']]) ?></span>
            <strong class="progresso-pct" id="t-pct"><?= $pct ?>%</strong>
        </div>
        <div class="progresso-numeros">
            <span><strong id="t-proc"><?= (int) $t['processados'] ?></strong> de <strong><?= (int) $t['total'] ?></strong> processados</span>
            <span class="ok"><strong id="t-ok"><?= (int) $t['sucesso'] ?></strong> <?= $gerar ? 'gerados' : 'enviados' ?></span>
            <span class="erro"><strong id="t-erro"><?= (int) $t['falhas'] ?></strong> com erro</span>
        </div>
    </div>
    <progress class="progresso progresso-grande" id="t-barra" max="100" value="<?= $pct ?>"><?= $pct ?>%</progress>
    <p class="texto-pequeno espaco-topo" id="t-dica">
        <?php if ($ativa): ?>Mantenha esta página aberta. Se fechar, a tarefa continua de onde parou quando você voltar.<?php
        elseif ($t['status'] === 'concluida'): ?>Concluída em <?= e(data_hora_br($t['concluida_em'])) ?>.<?php
        else: ?>Tarefa cancelada.<?php endif; ?>
        <?php if ($gerar): ?> Os PDFs ficam em <code>&lt;pasta dos certificados&gt;/&lt;curso&gt;/&lt;turma&gt;/</code>.<?php endif; ?>
    </p>
    <div class="progresso-fim" id="t-fim" <?= $ativa ? 'hidden' : '' ?>>
        <a class="btn btn-claro" href="<?= e(url('admin/tarefa.php') . '?id=' . (int) $id) ?>">Atualizar lista</a>
        <?php if ($gerar): ?>
            <a class="btn btn-destaque" href="<?= e(url('admin/emissao.php')) ?>?aba=enviar">Próximo passo: enviar por e-mail</a>
        <?php else: ?>
            <a class="btn btn-primario" href="<?= e(url('admin/emissao.php')) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Voltar à emissão</span></a>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <div class="titulo-com-filtros">
        <h2>Alunos desta tarefa</h2>
        <nav class="filtro-pilulas" aria-label="Filtrar itens">
            <?php foreach (['' => 'Todos', 'erro' => 'Com erro', 'ok' => $gerar ? 'Gerados' : 'Enviados', 'ignorado' => 'Ignorados', 'pendente' => 'Na fila'] as $k => $rot): ?>
                <a href="<?= e(url('admin/tarefa.php') . '?id=' . (int) $id . ($k !== '' ? '&itens=' . $k : '')) ?>" <?= $filtroItem === $k ? 'aria-current="page"' : '' ?>><?= e($rot) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <div class="tabela-wrapper">
        <table>
            <thead><tr><th>Aluno</th><th>Turma</th><th>Situação</th><th>Detalhe</th><th class="acoes"></th></tr></thead>
            <tbody>
            <?php if (!$itens): ?><tr><td colspan="5" class="vazio">Nenhum item com este filtro.</td></tr><?php endif; ?>
            <?php foreach ($itens as $i): ?>
                <tr>
                    <td><strong><?= e($i['nome'] ?? 'Cadastro excluído') ?></strong><br><span class="texto-pequeno"><?= e($i['email'] ?? '') ?></span></td>
                    <td><?= e($i['turma'] ?? '—') ?></td>
                    <td><span class="selo <?= ['ok' => 'selo-ok', 'erro' => 'selo-erro', 'ignorado' => 'selo-inativo'][$i['status']] ?? 'selo-pendente' ?>"><?= e(['ok' => $gerar ? 'Gerado' : 'Enviado', 'erro' => 'Erro', 'ignorado' => 'Ignorado', 'pendente' => 'Na fila'][$i['status']]) ?></span></td>
                    <td class="quebra texto-pequeno"><?= e((string) $i['mensagem']) ?></td>
                    <td class="acoes">
                        <?php if ($i['nome'] !== null): ?>
                            <?php if ($i['arquivo_caminho']): ?><a class="btn btn-claro btn-pequeno" target="_blank" rel="noopener" href="<?= e(url('admin/emissao.php') . '?ver=' . (int) $i['certificado_id']) ?>"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>PDF</span></a><?php endif; ?>
                            <a class="btn btn-claro btn-pequeno" href="<?= e(url('admin/editar.php') . '?id=' . (int) $i['certificado_id']) ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>Editar</span></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($itens) === 300): ?><p class="texto-pequeno espaco-topo">Mostrando os primeiros 300 itens (erros primeiro).</p><?php endif; ?>
</section>
<?php require BASE_PATH . '/includes/footer.php'; ?>
