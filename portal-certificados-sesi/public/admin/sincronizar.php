<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();

if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');

    if ($acao === 'sincronizar') {
        @set_time_limit(600);
        @ini_set('memory_limit', '512M');
        try {
            $r = sincronizar_certificados('painel', $admin['id']);
            auditar('sincronizacao', $r['mensagem']);
            flash($r['sem_correspondencia'] > 0 || $r['por_similaridade'] > 0 ? 'aviso' : 'sucesso', 'Sincronização concluída: ' . $r['mensagem']);
        } catch (SincronizacaoEmAndamentoException $e) {
            flash('aviso', $e->getMessage());
        } catch (RuntimeException $e) {
            auditar('sincronizacao_erro', $e->getMessage());
            flash('erro', 'A sincronização falhou: ' . $e->getMessage());
        }
    } elseif ($acao === 'vincular') {
        try {
            $msg = vincular_arquivo_manual((int) ($_POST['orfao_id'] ?? 0), (int) ($_POST['certificado_id'] ?? 0));
            auditar('vinculo_manual', $msg);
            flash('sucesso', $msg);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
    }
    redirecionar(url('admin/sincronizar.php'));
}

$historico = $pdo->query('SELECT s.*, a.nome AS admin_nome FROM sincronizacoes s LEFT JOIN administradores a ON a.id = s.admin_id
                           ORDER BY s.id DESC LIMIT 30')->fetchAll();
$orfaos = $pdo->query('SELECT id, arquivo_caminho, nome_arquivo, motivo, detectado_em FROM arquivos_sem_correspondencia ORDER BY nome_arquivo LIMIT 500')->fetchAll();
$repo = certificados_repositorio();
$pastaOk = $repo->disponivel();
$pastaErro = '';
if (!$pastaOk) {
    try {
        $repo->listarPdfs();
    } catch (ArmazenamentoIndisponivelException $e) {
        $pastaErro = $e->getMessage();
    }
}

$titulo = 'Sincronização dos certificados';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1>Sincronização dos certificados</h1>
        <p>Lê os PDFs da pasta <code><?= e($repo->caminhoConfigurado()) ?></code> e associa cada arquivo ao participante cadastrado.</p>
    </div>
    <form method="post" data-carregando>
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="sincronizar">
        <button type="submit" class="btn btn-primario" <?= $pastaOk ? '' : 'disabled' ?>>
            <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>
            <span>Sincronizar agora</span>
        </button>
    </form>
</div>

<?php if (!$pastaOk): ?>
    <div class="alerta alerta-aviso" role="status"><span class="alerta-icone" aria-hidden="true">!</span>
        <p><?= e($pastaErro) ?> Crie a pasta, confira <code>CERTIFICADOS_PATH</code> no arquivo .env e a permissão de leitura do servidor web.</p>
    </div>
<?php endif; ?>

<section class="card">
    <h2>Como a associação funciona</h2>
    <p class="texto-pequeno">Para cada PDF novo, o sistema procura um participante <strong>ainda sem arquivo</strong>, nesta ordem:
        (1) nome do arquivo informado na coluna <code>arquivo_pdf</code> da planilha;
        (2) CPF presente no nome do arquivo;
        (3) matrícula presente no nome do arquivo;
        (4) nome completo do participante presente no nome do arquivo (ou da subpasta);
        (5) similaridade: primeiro nome e pelo menos 3 nomes do participante no arquivo.
        Se mais de um participante corresponder, o arquivo vai para a lista abaixo para vínculo manual. O conteúdo dos PDFs não é lido.</p>
</section>

<section class="card">
    <h2>Arquivos sem correspondência cadastral (<?= count($orfaos) ?>)</h2>
    <?php if (!$orfaos): ?>
        <p class="texto-suave">Nenhum arquivo pendente.</p>
    <?php else: ?>
        <p class="texto-pequeno">Importe a planilha com os participantes e sincronize novamente, ou informe o ID do certificado (veja em <a href="<?= e(url('admin/certificados.php?arquivo=sem')) ?>">Certificados sem PDF</a>) para vincular manualmente.</p>
        <div class="tabela-wrapper">
            <table>
                <thead><tr><th>Arquivo</th><th>Motivo</th><th>Detectado em</th><th class="acoes">Vincular ao certificado</th></tr></thead>
                <tbody>
                <?php foreach ($orfaos as $o): ?>
                    <tr>
                        <td class="quebra"><?= e($o['arquivo_caminho']) ?></td>
                        <td class="texto-pequeno"><?= e($o['motivo']) ?></td>
                        <td class="texto-pequeno"><?= e(data_hora_br($o['detectado_em'])) ?></td>
                        <td class="acoes">
                            <form method="post" class="form-inline">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="acao" value="vincular">
                                <input type="hidden" name="orfao_id" value="<?= (int) $o['id'] ?>">
                                <label class="sr-only" for="cert-<?= (int) $o['id'] ?>">ID do certificado</label>
                                <input type="number" min="1" id="cert-<?= (int) $o['id'] ?>" name="certificado_id" placeholder="ID" required>
                                <button type="submit" class="btn btn-secundario btn-pequeno"><i class="fa-solid fa-link" aria-hidden="true"></i><span>Vincular</span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Registros de sincronização</h2>
    <div class="tabela-wrapper">
        <table>
            <thead><tr><th>Início</th><th>Origem</th><th>Situação</th><th>Lidos</th><th>Novos</th><th>Atualiz.</th><th>Removidos</th><th>Sem corresp.</th><th>Mensagem</th></tr></thead>
            <tbody>
            <?php if (!$historico): ?>
                <tr><td colspan="9" class="vazio">Nenhuma sincronização registrada.</td></tr>
            <?php endif; ?>
            <?php foreach ($historico as $h): ?>
                <tr>
                    <td class="texto-pequeno"><?= e(data_hora_br($h['iniciado_em'])) ?></td>
                    <td class="texto-pequeno"><?= e($h['origem'] === 'cli' ? 'Agendada (CLI)' : ($h['admin_nome'] ?? 'Painel')) ?></td>
                    <td><span class="selo <?= $h['status'] === 'sucesso' ? 'selo-ok' : ($h['status'] === 'erro' ? 'selo-erro' : 'selo-pendente') ?>"><?= e(ucfirst($h['status'])) ?></span></td>
                    <td><?= (int) $h['arquivos_lidos'] ?></td>
                    <td><?= (int) $h['novos'] ?></td>
                    <td><?= (int) $h['atualizados'] ?></td>
                    <td><?= (int) $h['removidos'] ?></td>
                    <td><?= (int) $h['sem_correspondencia'] ?></td>
                    <td class="texto-pequeno quebra"><?= e($h['mensagem']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require BASE_PATH . '/includes/footer.php'; ?>
