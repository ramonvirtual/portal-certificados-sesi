<?php
/**
 * Configurações do sistema: pastas onde ficam os certificados, os modelos e os anexos do suporte.
 * Ao mudar de servidor (ex.: XAMPP → Hostinger), basta informar o novo caminho aqui.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();

$pastas = [
    'certificados.pasta'    => ['rotulo' => 'Pasta dos certificados (PDF)', 'icone' => 'fa-folder-open', 'ext' => 'pdf', 'nome' => 'certificados_sesi',
        'ajuda' => 'Onde ficam os PDFs, organizados em <curso>/<turma>/. Os certificados gerados pelo sistema são salvos aqui.'],
    'emissao.modelos_pasta' => ['rotulo' => 'Pasta dos modelos de certificado', 'icone' => 'fa-palette', 'ext' => '', 'nome' => 'modelos_certificados',
        'ajuda' => 'Arte, assinaturas e arquivos do Word dos modelos.'],
    'suporte.anexos_pasta'  => ['rotulo' => 'Pasta dos anexos do suporte', 'icone' => 'fa-paperclip', 'ext' => '', 'nome' => 'anexos_suporte',
        'ajuda' => 'PDFs enviados nas solicitações de suporte e nas respostas da equipe.'],
];
$resultado = [];

if (metodo_post()) {
    exigir_csrf();
    $chave = (string) ($_POST['chave'] ?? '');
    $acao = (string) ($_POST['acao'] ?? '');
    if (!isset($pastas[$chave])) {
        pagina_erro(400, 'Configuração inválida', 'Recarregue a página e tente novamente.');
    }
    $info = $pastas[$chave];
    $atual = (string) config($chave);

    if ($acao === 'testar') {
        [$caminho, $problemas] = pasta_validar((string) ($_POST['caminho'] ?? ''), false);
        $resultado[$chave] = ['tipo' => $problemas ? 'erro' : 'ok', 'caminho' => $caminho, 'problemas' => $problemas,
            'info' => $caminho !== '' ? pasta_verificar($caminho, $info['ext']) : null];
    } elseif (!admin_confere_senha((int) $admin['id'], (string) ($_POST['senha'] ?? ''))) {
        auditar('configuracao_negada', "Senha incorreta ao alterar {$chave}");
        $resultado[$chave] = ['tipo' => 'erro', 'problemas' => ['Senha incorreta. Para alterar as pastas, confirme a sua senha de acesso.']];
    } elseif ($acao === 'restaurar') {
        configuracao_salvar($chave, null, (int) $admin['id']);
        auditar('configuracao_alterada', "{$chave}: voltou ao valor do .env");
        flash('sucesso', $info['rotulo'] . ': voltou ao caminho definido no .env.');
        redirecionar(url('admin/configuracoes.php'));
    } elseif ($acao === 'salvar') {
        [$caminho, $problemas] = pasta_validar((string) ($_POST['caminho'] ?? ''), !empty($_POST['criar']));
        if ($problemas) {
            $resultado[$chave] = ['tipo' => 'erro', 'caminho' => $caminho, 'problemas' => $problemas];
        } else {
            $copia = null;
            if (!empty($_POST['copiar']) && is_dir($atual)) {
                $copia = pasta_copiar($atual, $caminho, $info['ext']);
            }
            configuracao_salvar($chave, $caminho, (int) $admin['id']);
            auditar('configuracao_alterada', "{$chave}: {$caminho}" . ($copia ? " (copiados {$copia['copiados']}, já existiam {$copia['existentes']}, falhas {$copia['falhas']})" : ''));
            $msg = $info['rotulo'] . ' alterada para ' . $caminho . '.';
            if ($copia) {
                $msg .= " {$copia['copiados']} arquivo(s) copiado(s)" . ($copia['existentes'] ? ", {$copia['existentes']} já existiam" : '') . ($copia['falhas'] ? ", {$copia['falhas']} falharam" : '') . '.';
            }
            if ($chave === 'certificados.pasta') {
                $msg .= ' Rode a sincronização para conferir os vínculos.';
            }
            flash($copia && $copia['falhas'] ? 'aviso' : 'sucesso', $msg);
            redirecionar(url('admin/configuracoes.php'));
        }
    }
}

$sugestoes = static function (string $nome): array {
    $s = [dirname(BASE_PATH) . DIRECTORY_SEPARATOR . $nome, BASE_PATH . DIRECTORY_SEPARATOR . $nome];
    if (DIRECTORY_SEPARATOR === '\\') {
        array_unshift($s, 'C:\\SESI\\' . $nome);
    }
    return array_values(array_unique($s));
};

$titulo = 'Configurações';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1><i class="fa-solid fa-gear titulo-icone" aria-hidden="true"></i>Configurações do sistema</h1>
        <p>Pastas onde o sistema guarda os arquivos. Ao mudar de servidor, informe aqui os novos caminhos — não é preciso editar o .env.</p>
    </div>
</div>

<section class="card guia-migracao">
    <div class="card-cabecalho"><h2><i class="fa-solid fa-route" aria-hidden="true"></i>Como informar a pasta dos certificados</h2>
        <span class="texto-pequeno">Servidor atual: <strong><?= DIRECTORY_SEPARATOR === '\\' ? 'Windows (computador local)' : 'Linux (hospedagem/servidor)' ?></strong></span></div>
    <div class="guia-ambientes">
        <div class="guia-ambiente">
            <h3><i class="fa-solid fa-laptop" aria-hidden="true"></i>No computador (XAMPP / Windows)</h3>
            <ol>
                <li>Crie a pasta no Windows, por exemplo <code>C:\SESI\certificados_sesi</code>.</li>
                <li>Abra a pasta no Explorador, clique na barra de endereço e copie o caminho.</li>
                <li>Cole abaixo em <em>Novo caminho da pasta</em>, clique em <em>Testar pasta</em> e depois em <em>Salvar</em>.</li>
            </ol>
        </div>
        <div class="guia-ambiente">
            <h3><i class="fa-solid fa-cloud" aria-hidden="true"></i>Na hospedagem (Hostinger / web)</h3>
            <ol>
                <li>No Gerenciador de Arquivos, crie a pasta <strong>fora de public_html</strong>, por exemplo <code>/home/u123456789/certificados_sesi</code>.</li>
                <li>Envie os PDFs mantendo as subpastas de curso e turma (ou marque “Copiar os arquivos” se a pasta antiga estiver no mesmo servidor).</li>
                <li>Informe o caminho abaixo (use as <em>Sugestões</em>, que já mostram o início certo), teste, salve e depois <a href="<?= e(url('admin/sincronizar.php')) ?>">sincronize</a>.</li>
            </ol>
        </div>
    </div>
    <p class="texto-pequeno espaco-topo"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> O caminho salvo aqui vale mais que o <code>CERTIFICADOS_PATH</code> do arquivo .env. Os vínculos dos alunos usam caminhos relativos (<code>curso/turma/arquivo.pdf</code>), então basta a nova pasta ter a mesma organização.</p>
</section>

<?php foreach ($pastas as $chave => $p):
    $atual = (string) config($chave);
    $doPainel = configuracao_painel($chave) !== null;
    $info = pasta_verificar($atual, $p['ext']);
    $res = $resultado[$chave] ?? null;
    $id = str_replace('.', '-', $chave);
    $valorCampo = (string) ($_POST['chave'] ?? '') === $chave ? (string) ($_POST['caminho'] ?? '') : $atual; ?>
    <section class="card card-pasta" id="<?= e($id) ?>">
        <div class="pasta-topo">
            <span class="pasta-icone"><i class="fa-solid <?= e($p['icone']) ?>" aria-hidden="true"></i></span>
            <div class="pasta-titulo">
                <h2><?= e($p['rotulo']) ?></h2>
                <p class="texto-pequeno"><?= e($p['ajuda']) ?></p>
            </div>
            <span class="selo <?= $doPainel ? 'selo-info' : 'selo-inativo' ?>"><?= $doPainel ? 'Definida no painel' : 'Padrão do .env' ?></span>
        </div>

        <div class="pasta-atual">
            <code><?= e($info['caminho'] ?: $atual) ?></code>
            <div class="selos-linha">
                <?php if (!$info['existe']): ?>
                    <span class="selo selo-erro"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Pasta não encontrada</span>
                <?php else: ?>
                    <span class="selo <?= $info['gravacao'] ? 'selo-ok' : 'selo-erro' ?>"><i class="fa-solid <?= $info['gravacao'] ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i> <?= $info['gravacao'] ? 'Leitura e gravação' : 'Sem permissão de gravação' ?></span>
                    <span class="selo selo-info"><i class="fa-regular fa-file" aria-hidden="true"></i> <?= number_format($info['arquivos'], 0, ',', '.') ?><?= $info['limite'] ? '+' : '' ?> <?= $p['ext'] === 'pdf' ? 'PDF(s)' : 'arquivo(s)' ?></span>
                    <?php if ($info['publica']): ?><span class="selo selo-erro">Dentro de public/ — inseguro</span><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($res): ?>
            <div class="alerta alerta-<?= $res['tipo'] === 'ok' ? 'sucesso' : 'erro' ?>" role="status">
                <span class="alerta-icone" aria-hidden="true"><i class="fa-solid <?= $res['tipo'] === 'ok' ? 'fa-check' : 'fa-xmark' ?>"></i></span>
                <p><?php if ($res['tipo'] === 'ok'): ?>Pasta pronta para uso: <?= e($res['caminho']) ?> · <?= number_format((int) ($res['info']['arquivos'] ?? 0), 0, ',', '.') ?> <?= $p['ext'] === 'pdf' ? 'PDF(s)' : 'arquivo(s)' ?> encontrados.<?php else: ?><?= e(implode(' ', $res['problemas'])) ?><?php endif; ?></p>
            </div>
        <?php endif; ?>

        <form method="post" class="form-pasta" autocomplete="off">
            <?= csrf_campo() ?>
            <input type="hidden" name="chave" value="<?= e($chave) ?>">
            <div class="campo">
                <label for="c-<?= e($id) ?>">Novo caminho da pasta</label>
                <input type="text" id="c-<?= e($id) ?>" name="caminho" value="<?= e($valorCampo) ?>" class="mono" maxlength="500" spellcheck="false" required>
                <div class="sugestoes-pasta">
                    <span class="texto-pequeno">Sugestões:</span>
                    <?php foreach ($sugestoes($p['nome']) as $sg): ?>
                        <button type="button" class="chip-campo" data-preencher="c-<?= e($id) ?>" data-valor="<?= e($sg) ?>"><?= e($sg) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="pasta-opcoes">
                <label class="check-inline"><input type="checkbox" name="criar" value="1" checked> Criar a pasta se não existir</label>
                <label class="check-inline"><input type="checkbox" name="copiar" value="1" <?= $p['ext'] === 'pdf' ? 'checked' : '' ?>> Copiar os arquivos da pasta atual para a nova</label>
            </div>
            <div class="pasta-confirmar">
                <div class="campo">
                    <label for="s-<?= e($id) ?>">Sua senha <span class="opcional">(para salvar)</span></label>
                    <input type="password" id="s-<?= e($id) ?>" name="senha" autocomplete="current-password">
                </div>
                <div class="pasta-botoes">
                    <button type="submit" name="acao" value="testar" class="btn btn-claro" formnovalidate><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Testar pasta</span></button>
                    <button type="submit" name="acao" value="salvar" class="btn btn-primario" data-confirmar-botao="Alterar a <?= e(mb_strtolower($p['rotulo'])) ?>?" data-confirmar-ok="Sim, alterar"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Salvar</span></button>
                    <?php if ($doPainel): ?>
                        <button type="submit" name="acao" value="restaurar" class="btn btn-claro" data-confirmar-botao="Voltar a usar o caminho definido no .env?" data-confirmar-ok="Sim, voltar"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Usar o .env</span></button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </section>
<?php endforeach; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
