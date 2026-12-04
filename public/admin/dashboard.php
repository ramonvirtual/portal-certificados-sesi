<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();

// Política de retenção (LGPD): executada no máximo uma vez por dia a partir do painel.
$marcador = config('paths.logs') . '/.retencao-' . date('Y-m-d');
if (!is_file($marcador)) {
    try {
        aplicar_retencao();
        @touch($marcador);
    } catch (Throwable $e) {
        registrar_log('erro', 'Retenção automática falhou: ' . $e->getMessage());
    }
}

$tot = $pdo->query("SELECT COUNT(*) AS total,
                           SUM(status = 'ativo') AS ativos,
                           SUM(status = 'inativo') AS inativos,
                           SUM(status = 'ativo' AND arquivo_caminho IS NOT NULL) AS com_arquivo,
                           SUM(status = 'ativo' AND arquivo_caminho IS NULL) AS pendentes,
                           SUM(status = 'ativo' AND (email IS NULL OR email = '')) AS sem_email,
                           SUM(email_enviado_em IS NOT NULL) AS enviados,
                           SUM(status = 'ativo' AND arquivo_caminho IS NOT NULL AND email IS NOT NULL AND email_enviado_em IS NULL) AS a_enviar,
                           COUNT(DISTINCT CONCAT(curso, '|', COALESCE(turma, ''))) AS turmas
                      FROM certificados")->fetch();
$tot = array_map('intval', $tot);
$orfaos = (int) $pdo->query('SELECT COUNT(*) FROM arquivos_sem_correspondencia')->fetchColumn();
$suporte = suporte_pendentes();
$ultimaSync = $pdo->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
$tarefas = $pdo->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 5')->fetchAll();
$modelos = (int) $pdo->query('SELECT COUNT(*) FROM modelos_certificado')->fetchColumn();

$consultas = $pdo->query("SELECT resultado, COUNT(*) AS qtd FROM logs_consultas
                           WHERE criado_em >= NOW() - INTERVAL 24 HOUR GROUP BY resultado ORDER BY qtd DESC LIMIT 6")->fetchAll();
$maxConsulta = max(1, ...array_map(static fn ($c) => (int) $c['qtd'], $consultas ?: [['qtd' => 1]]));
$downloads7 = (int) $pdo->query("SELECT COUNT(*) FROM logs_consultas WHERE tipo_consulta = 'download' AND resultado = 'sucesso'
                                  AND criado_em >= NOW() - INTERVAL 7 DAY")->fetchColumn();

$rotulos = [
    'codigo_enviado' => 'Código enviado', 'nao_encontrado' => 'Não encontrado', 'invalido' => 'Dado inválido',
    'bloqueado' => 'Bloqueado (limite)', 'verificado' => 'Identidade confirmada', 'codigo_invalido' => 'Código incorreto',
    'expirado' => 'Código expirado', 'sem_email' => 'Sem e-mail cadastrado', 'inativo' => 'Certificado inativo',
    'sucesso' => 'Visualização/download', 'negado' => 'Acesso negado', 'arquivo_ausente' => 'Arquivo ausente na pasta',
    'erro_pasta' => 'Pasta de certificados inacessível', 'suporte_aberto' => 'Solicitação de suporte aberta', 'arquivo_invalido' => 'Arquivo inválido',
];
$corConsulta = static fn (string $r) => in_array($r, ['sucesso', 'verificado', 'codigo_enviado'], true) ? 'verde'
    : (in_array($r, ['bloqueado', 'negado', 'erro_pasta', 'arquivo_ausente', 'arquivo_invalido'], true) ? 'vermelho' : '');
$pct = static fn (int $a, int $b) => $b > 0 ? (int) round(100 * $a / $b) : 0;
$hora = (int) date('G');
$saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$hoje = $dias[(int) date('w')] . ', ' . (int) date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y');

$pend = [];
$infoPasta = pasta_verificar((string) config('certificados.pasta'));
if (!$infoPasta['existe'] || !$infoPasta['gravacao']) {
    $pend[] = ['admin/configuracoes.php#certificados-pasta', 'fa-folder-minus', 'p-aviso', 'Pasta dos certificados não encontrada — ajuste o caminho', null];
}
if (!$modelos) {
    $pend[] = ['admin/modelos.php', 'fa-palette', 'p-info', 'Nenhum modelo de certificado. Instale o modelo SESI', null];
}
if ($tot['pendentes']) {
    $pend[] = ['admin/certificados.php?status=ativo&arquivo=sem', 'fa-file-circle-exclamation', 'p-aviso', 'Alunos ativos sem PDF', $tot['pendentes']];
}
if ($tot['a_enviar']) {
    $pend[] = ['admin/emissao.php?aba=enviar', 'fa-envelope', 'p-info', 'Certificados prontos para enviar por e-mail', $tot['a_enviar']];
}
if ($tot['sem_email']) {
    $pend[] = ['admin/certificados.php?status=ativo', 'fa-at', 'p-aviso', 'Alunos ativos sem e-mail cadastrado', $tot['sem_email']];
}
if ($orfaos) {
    $pend[] = ['admin/sincronizar.php', 'fa-file-circle-question', 'p-aviso', 'PDFs da pasta sem aluno correspondente', $orfaos];
}
if ($suporte) {
    $pend[] = ['admin/suporte.php', 'fa-headset', 'p-aviso', 'Suporte pendente', $suporte];
}

$titulo = 'Painel';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="saudacao">
    <div>
        <h1><?= e($saudacao) ?>, <?= e(explode(' ', $admin['nome'])[0]) ?></h1>
        <p><?= e(ucfirst($hoje)) ?> · visão geral do portal de certificados</p>
    </div>
    <div class="saudacao-acoes">
        <a class="btn btn-secundario" href="<?= e(url('admin/importar.php')) ?>"><i class="fa-solid fa-file-csv" aria-hidden="true"></i><span>Importar planilha</span></a>
        <a class="btn btn-destaque" href="<?= e(url('admin/emissao.php')) ?>"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Gerar e enviar</span></a>
    </div>
</div>

<section class="kpis" aria-label="Indicadores">
    <a class="kpi" href="<?= e(url('admin/certificados.php')) ?>">
        <span class="kpi-icone"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Certificados cadastrados</span><strong><?= number_format($tot['total'], 0, ',', '.') ?></strong>
            <small><?= number_format($tot['ativos'], 0, ',', '.') ?> ativos · <?= number_format($tot['inativos'], 0, ',', '.') ?> inativos · <?= $tot['turmas'] ?> turma(s)</small></span>
    </a>
    <a class="kpi verde" href="<?= e(url('admin/certificados.php') . '?status=ativo&arquivo=sem') ?>">
        <span class="kpi-icone"><i class="fa-solid fa-file-circle-check" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Com PDF disponível</span><strong><?= $pct($tot['com_arquivo'], $tot['ativos']) ?>%</strong>
            <small><?= number_format($tot['com_arquivo'], 0, ',', '.') ?> de <?= number_format($tot['ativos'], 0, ',', '.') ?> ativos</small>
            <span class="kpi-barra"><progress max="100" value="<?= $pct($tot['com_arquivo'], $tot['ativos']) ?>"></progress></span></span>
    </a>
    <a class="kpi" href="<?= e(url('admin/emissao.php')) ?>?aba=enviar">
        <span class="kpi-icone"><i class="fa-solid fa-envelope-circle-check" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Enviados por e-mail</span><strong><?= number_format($tot['enviados'], 0, ',', '.') ?></strong>
            <small><?= number_format($tot['a_enviar'], 0, ',', '.') ?> pronto(s) para enviar</small></span>
    </a>
    <a class="kpi <?= $suporte ? 'amarelo' : 'verde' ?>" href="<?= e(url('admin/suporte.php')) ?>">
        <span class="kpi-icone"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
        <span class="kpi-texto"><span>Suporte pendente</span><strong><?= $suporte ?></strong>
            <small><?= $suporte ? 'Aguardando resposta da equipe' : 'Nenhuma solicitação aguardando' ?></small></span>
    </a>
</section>

<div class="dash-grade">
    <div class="dash-col">
        <section class="card">
            <div class="card-cabecalho"><h2><i class="fa-solid fa-bolt" aria-hidden="true"></i>Atalhos</h2></div>
            <div class="atalhos">
                <a class="atalho" href="<?= e(url('admin/importar.php')) ?>"><i class="fa-solid fa-file-csv" aria-hidden="true"></i><strong>Importar planilha</strong><span>Cadastrar ou atualizar uma turma pelo CSV</span></a>
                <a class="atalho" href="<?= e(url('admin/emissao.php')) ?>"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><strong>Gerar certificados</strong><span>PDFs da turma no modelo SESI</span></a>
                <a class="atalho" href="<?= e(url('admin/emissao.php')) ?>?aba=enviar"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><strong>Enviar por e-mail</strong><span>Turma inteira ou alunos escolhidos</span></a>
                <a class="atalho" href="<?= e(url('admin/editar.php')) ?>"><i class="fa-solid fa-user-plus" aria-hidden="true"></i><strong>Novo participante</strong><span>Cadastro manual, sem planilha</span></a>
                <a class="atalho" href="<?= e(url('admin/modelos.php')) ?>"><i class="fa-solid fa-palette" aria-hidden="true"></i><strong>Modelos</strong><span>Arte, campos e assinatura</span></a>
                <a class="atalho" href="<?= e(url('admin/sincronizar.php')) ?>"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><strong>Sincronizar pasta</strong><span>Vincular PDFs feitos fora do sistema</span></a>
            </div>
        </section>

        <section class="card">
            <div class="card-cabecalho"><h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>Atividade recente</h2><a href="<?= e(url('admin/emissao.php')) ?>">Ver histórico <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
            <?php if (!$tarefas && !$ultimaSync): ?>
                <p class="vazio-suave">Nenhuma emissão, envio ou sincronização ainda.</p>
            <?php else: ?>
                <ul class="linha-tempo">
                    <?php foreach ($tarefas as $t): $ok = $t['status'] === 'concluida' && !$t['falhas']; ?>
                        <li class="<?= $ok ? 'ok' : ($t['falhas'] ? 'erro' : '') ?>">
                            <i class="fa-solid <?= $t['tipo'] === 'gerar' ? 'fa-file-pdf' : 'fa-paper-plane' ?>" aria-hidden="true"></i>
                            <div>
                                <a href="<?= e(url('admin/tarefa.php') . '?id=' . (int) $t['id']) ?>"><strong><?= e($t['descricao']) ?></strong></a>
                                <small><?= e(data_hora_br($t['created_at'])) ?> · <?= (int) $t['sucesso'] ?> ok<?= $t['falhas'] ? ' · ' . (int) $t['falhas'] . ' com erro' : '' ?> · <?= e(['pendente' => 'na fila', 'processando' => 'em andamento', 'concluida' => 'concluída', 'cancelada' => 'cancelada'][$t['status']]) ?></small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($ultimaSync): ?>
                        <li class="<?= $ultimaSync['status'] === 'sucesso' ? 'ok' : ($ultimaSync['status'] === 'erro' ? 'erro' : '') ?>">
                            <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>
                            <div><a href="<?= e(url('admin/sincronizar.php')) ?>"><strong>Última sincronização da pasta</strong></a>
                                <small><?= e(data_hora_br($ultimaSync['iniciado_em'])) ?> · <?= e(mb_strimwidth((string) $ultimaSync['mensagem'], 0, 120, '…')) ?></small></div>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <div class="dash-col">
        <section class="card">
            <div class="card-cabecalho"><h2><i class="fa-solid fa-list-check" aria-hidden="true"></i>Pendências</h2></div>
            <ul class="pendencias">
                <?php if (!$pend): ?>
                    <li><div class="p-ok"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Tudo em dia. Nenhuma pendência.</span></div></li>
                <?php endif; ?>
                <?php foreach ($pend as [$href, $ic, $cls, $txt, $n]): ?>
                    <li><a class="<?= $cls ?>" href="<?= e(url($href)) ?>"><i class="fa-solid <?= $ic ?>" aria-hidden="true"></i><span><?= e($txt) ?></span><?php if ($n !== null): ?><b><?= number_format((int) $n, 0, ',', '.') ?></b><?php endif; ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card">
            <div class="card-cabecalho"><h2><i class="fa-solid fa-chart-simple" aria-hidden="true"></i>Consultas em 24 horas</h2></div>
            <?php if ($consultas): ?>
                <div class="barras">
                    <?php foreach ($consultas as $c): ?>
                        <div class="barra-linha <?= $corConsulta($c['resultado']) ?>">
                            <span><?= e($rotulos[$c['resultado']] ?? $c['resultado']) ?></span><strong><?= (int) $c['qtd'] ?></strong>
                            <progress max="<?= $maxConsulta ?>" value="<?= (int) $c['qtd'] ?>"></progress>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="vazio-suave">Nenhuma consulta registrada nas últimas 24 horas.</p>
            <?php endif; ?>
            <p class="texto-pequeno espaco-topo"><i class="fa-solid fa-download" aria-hidden="true"></i> Certificados visualizados/baixados em 7 dias: <strong><?= $downloads7 ?></strong></p>
        </section>
    </div>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
