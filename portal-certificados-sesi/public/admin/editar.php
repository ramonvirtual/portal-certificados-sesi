<?php
/**
 * Inclusão e edição de participante/certificado pelo painel.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0) ?: null;
$voltar = (string) ($_GET['voltar'] ?? $_POST['voltar'] ?? '');
$voltar = preg_match('/^[\w=&%.\-+@]*$/', $voltar) ? $voltar : '';
$urlLista = url('admin/certificados.php') . ($voltar !== '' ? '?' . $voltar : '');

$registro = null;
if ($id !== null) {
    $st = $pdo->prepare('SELECT * FROM certificados WHERE id = ?');
    $st->execute([$id]);
    $registro = $st->fetch();
    if (!$registro) {
        flash('erro', 'Cadastro não encontrado.');
        redirecionar($urlLista);
    }
}

$erros = [];
$v = [
    'nome' => $registro['nome'] ?? '',
    'cpf' => cpf_formatar($registro['cpf'] ?? ''),
    'email' => $registro['email'] ?? '',
    'matricula' => $registro['matricula'] ?? '',
    'curso' => $registro['curso'] ?? (string) ($_GET['curso'] ?? ''),
    'turma' => $registro['turma'] ?? (string) ($_GET['turma'] ?? ''),
    'carga_horaria' => $registro['carga_horaria'] ?? '',
    'empresa' => $registro['empresa'] ?? '',
    'polo' => $registro['polo'] ?? '',
    'local' => $registro['local'] ?? '',
    'data_inicio' => data_br($registro['data_inicio'] ?? null),
    'data_conclusao' => data_br($registro['data_conclusao'] ?? null),
    'data_emissao' => data_br($registro['data_emissao'] ?? null),
    'arquivo_pdf' => $registro['arquivo_esperado'] ?? '',
    'arquivo_caminho' => $registro['arquivo_caminho'] ?? '',
    'status' => $registro['status'] ?? 'ativo',
    'nome_curso' => '',
    'extras_texto' => implode("\n", array_map(static fn ($k, $val) => $k . '=' . $val, array_keys($ex = certificado_extras($registro ?? [])), $ex)),
];

if (metodo_post()) {
    exigir_csrf();
    if (($_POST['acao'] ?? '') === 'excluir' && $id !== null) {
        $c = certificado_excluir($id);
        if ($c) {
            auditar('certificado_excluido', "Certificado #{$id} — {$c['nome']} (CPF " . (cpf_mascarar($c['cpf']) ?: '—') . ", curso {$c['curso']})");
            flash('sucesso', "Cadastro #{$id} ({$c['nome']}) excluído.");
        }
        redirecionar($urlLista);
    }
    foreach (array_keys($v) as $k) {
        $v[$k] = mb_substr((string) ($_POST[$k] ?? ''), 0, $k === 'extras_texto' ? 8000 : 500);
    }
    try {
        $novoId = certificado_salvar($_POST, $id);
        $nomeCurso = trim(mb_substr($v['nome_curso'], 0, 255));
        if ($nomeCurso !== '' && mb_strlen(trim($v['curso'])) <= 50) {
            $pdo->prepare('INSERT INTO cursos (codigo, nome) VALUES (?, ?) ON DUPLICATE KEY UPDATE nome = VALUES(nome)')->execute([trim($v['curso']), $nomeCurso]);
        }
        auditar($id === null ? 'certificado_criado' : 'certificado_editado', "Certificado #{$novoId} — " . trim($v['nome']));
        flash('sucesso', $id === null ? "Participante cadastrado (#{$novoId})." : "Cadastro #{$novoId} atualizado.");
        redirecionar($id === null ? url('admin/certificados.php') . '?q=' . $novoId : $urlLista);
    } catch (ValidacaoException $e) {
        $erros = $e->erros;
    }
}

$cursos = $pdo->query('SELECT DISTINCT c.curso AS codigo, COALESCE(cu.nome, c.curso) AS nome FROM certificados c
                       LEFT JOIN cursos cu ON cu.codigo = c.curso
                       UNION SELECT codigo, nome FROM cursos ORDER BY nome')->fetchAll();
$turmas = $pdo->query('SELECT DISTINCT turma FROM certificados WHERE turma IS NOT NULL ORDER BY turma LIMIT 500')->fetchAll(PDO::FETCH_COLUMN);
$orfaos = $pdo->query('SELECT arquivo_caminho FROM arquivos_sem_correspondencia ORDER BY arquivo_caminho LIMIT 500')->fetchAll(PDO::FETCH_COLUMN);
$nomeCursoAtual = '';
if ($v['curso'] !== '') {
    $st = $pdo->prepare('SELECT nome FROM cursos WHERE codigo = ?');
    $st->execute([$v['curso']]);
    $nomeCursoAtual = (string) $st->fetchColumn();
}

$campoErro = static fn (string $c) => isset($erros[$c]) ? ' aria-invalid="true"' : '';
$msgErro = static fn (string $c) => isset($erros[$c])
    ? '<p class="erro-campo">' . e(str_starts_with($c, 'data_') ? 'Data inválida. Use o formato dd/mm/aaaa.' : mb_strtoupper(mb_substr($erros[$c], 0, 1)) . mb_substr($erros[$c], 1) . '.') . '</p>'
    : '';

$titulo = $id === null ? 'Novo participante' : 'Editar cadastro #' . $id;
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <p class="migalha"><a href="<?= e($urlLista) ?>">← Certificados</a></p>
        <h1><?= $id === null ? 'Novo participante' : 'Editar cadastro' ?> <?php if ($id !== null): ?><span class="selo selo-info">#<?= (int) $id ?></span><?php endif; ?></h1>
        <p><?= $id === null ? 'Inclua um participante manualmente (sem planilha).' : 'Altere os dados do participante e do certificado.' ?></p>
    </div>
</div>

<?php if ($erros): ?>
    <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true">!</span><p>Corrija os campos destacados.</p></div>
<?php endif; ?>

<form method="post" class="form-edicao" novalidate data-carregando>
    <?= csrf_campo() ?>
    <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
    <?php if ($id !== null): ?><input type="hidden" name="id" value="<?= (int) $id ?>"><?php endif; ?>

    <div class="grade-detalhe">
        <div class="coluna-principal">
            <section class="card">
                <h2>Participante</h2>
                <div class="grade-campos">
                    <div class="campo campo-largo">
                        <label for="nome">Nome completo <span class="obrigatorio">*</span></label>
                        <input type="text" id="nome" name="nome" value="<?= e($v['nome']) ?>" maxlength="255" required<?= $campoErro('nome') ?>>
                        <?= $msgErro('nome') ?>
                        <p class="ajuda">Use exatamente o nome que aparece no nome do arquivo PDF, para a associação automática.</p>
                    </div>
                    <div class="campo">
                        <label for="cpf">CPF</label>
                        <input type="text" id="cpf" name="cpf" value="<?= e($v['cpf']) ?>" inputmode="numeric" maxlength="14" data-mascara="cpf"<?= $campoErro('cpf') ?>>
                        <?= $msgErro('cpf') ?>
                    </div>
                    <div class="campo">
                        <label for="email">E-mail <span class="opcional">(recebe o código)</span></label>
                        <input type="email" id="email" name="email" value="<?= e($v['email']) ?>" maxlength="254"<?= $campoErro('email') ?>>
                        <?= $msgErro('email') ?>
                    </div>
                    <div class="campo">
                        <label for="matricula">Matrícula</label>
                        <input type="text" id="matricula" name="matricula" value="<?= e($v['matricula']) ?>" maxlength="50">
                    </div>
                    <div class="campo">
                        <label for="empresa">Empresa</label>
                        <input type="text" id="empresa" name="empresa" value="<?= e($v['empresa']) ?>" maxlength="255">
                    </div>
                    <div class="campo">
                        <label for="polo">Polo <span class="opcional">(sai no certificado)</span></label>
                        <input type="text" id="polo" name="polo" value="<?= e($v['polo']) ?>" maxlength="120" list="lista-polos" placeholder="Ex.: Ilhéus">
                    </div>
                    <div class="campo">
                        <label for="local">Local <span class="opcional">(cidade da emissão)</span></label>
                        <input type="text" id="local" name="local" value="<?= e($v['local']) ?>" maxlength="120" list="lista-polos" placeholder="Ex.: Ilhéus">
                    </div>
                </div>
            </section>

            <section class="card">
                <h2>Curso e turma</h2>
                <div class="grade-campos">
                    <div class="campo">
                        <label for="curso">Curso (código) <span class="obrigatorio">*</span></label>
                        <input type="text" id="curso" name="curso" value="<?= e($v['curso']) ?>" maxlength="255" list="lista-cursos" required<?= $campoErro('curso') ?>>
                        <datalist id="lista-cursos">
                            <?php foreach ($cursos as $c): ?><option value="<?= e($c['codigo']) ?>"><?= e($c['nome']) ?></option><?php endforeach; ?>
                        </datalist>
                        <?= $msgErro('curso') ?>
                    </div>
                    <div class="campo">
                        <label for="turma">Turma</label>
                        <input type="text" id="turma" name="turma" value="<?= e($v['turma']) ?>" maxlength="100" list="lista-turmas" placeholder="Ex.: 2026-11-A">
                        <datalist id="lista-turmas">
                            <?php foreach ($turmas as $t): ?><option value="<?= e($t) ?>"></option><?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="campo campo-largo">
                        <label for="nome_curso">Nome do curso exibido ao participante <span class="opcional">(opcional — vale para todos deste código)</span></label>
                        <input type="text" id="nome_curso" name="nome_curso" value="<?= e($v['nome_curso'] !== '' ? $v['nome_curso'] : $nomeCursoAtual) ?>" maxlength="255">
                    </div>
                    <div class="campo">
                        <label for="carga_horaria">Carga horária (horas)</label>
                        <input type="text" id="carga_horaria" name="carga_horaria" value="<?= e($v['carga_horaria']) ?>" maxlength="20" inputmode="numeric">
                    </div>
                    <div class="campo">
                        <label for="data_inicio">Data de início</label>
                        <input type="text" id="data_inicio" name="data_inicio" value="<?= e($v['data_inicio']) ?>" placeholder="dd/mm/aaaa" maxlength="10"<?= $campoErro('data_inicio') ?>>
                        <?= $msgErro('data_inicio') ?>
                    </div>
                    <div class="campo">
                        <label for="data_conclusao">Data de conclusão</label>
                        <input type="text" id="data_conclusao" name="data_conclusao" value="<?= e($v['data_conclusao']) ?>" placeholder="dd/mm/aaaa" maxlength="10"<?= $campoErro('data_conclusao') ?>>
                        <?= $msgErro('data_conclusao') ?>
                    </div>
                    <div class="campo">
                        <label for="data_emissao">Data de emissão</label>
                        <input type="text" id="data_emissao" name="data_emissao" value="<?= e($v['data_emissao']) ?>" placeholder="dd/mm/aaaa" maxlength="10"<?= $campoErro('data_emissao') ?>>
                        <?= $msgErro('data_emissao') ?>
                        <p class="ajuda">Se vazia, usa a data de conclusão.</p>
                    </div>
                </div>
            </section>

            <section class="card">
                <h2>Dados extras para o certificado</h2>
                <div class="campo">
                    <label for="extras_texto">Um por linha, no formato <code>CAMPO=valor</code></label>
                    <textarea id="extras_texto" name="extras_texto" rows="4" placeholder="POLO=Salvador&#10;LOCAL=Salvador&#10;RESPONSÁVEL_TÉCNICO=Juliana Santos da Silva"<?= $campoErro('extras_texto') ?>><?= e($v['extras_texto']) ?></textarea>
                    <?= $msgErro('extras_texto') ?>
                    <p class="ajuda">Valores usados pelos campos do modelo do Word que não são dados padrão do aluno. Também podem vir como colunas extras da planilha CSV.</p>
                </div>
            </section>
        </div>

        <aside>
            <section class="card">
                <h2>Certificado</h2>
                <div class="campo">
                    <label for="status">Situação</label>
                    <select id="status" name="status"<?= $campoErro('status') ?>>
                        <option value="ativo" <?= $v['status'] === 'ativo' ? 'selected' : '' ?>>Ativo — pode ser baixado</option>
                        <option value="inativo" <?= $v['status'] === 'inativo' ? 'selected' : '' ?>>Inativo — bloqueado</option>
                    </select>
                </div>
                <div class="campo">
                    <label for="arquivo_caminho">Arquivo PDF vinculado</label>
                    <input type="text" id="arquivo_caminho" name="arquivo_caminho" value="<?= e($v['arquivo_caminho']) ?>" maxlength="500" list="lista-orfaos" placeholder="Deixe vazio para associar na sincronização"<?= $campoErro('arquivo_caminho') ?>>
                    <datalist id="lista-orfaos">
                        <?php foreach ($orfaos as $o): ?><option value="<?= e($o) ?>"></option><?php endforeach; ?>
                    </datalist>
                    <?= $msgErro('arquivo_caminho') ?>
                    <p class="ajuda">Caminho dentro da pasta de certificados (ex.: <code>SESIBA001/Nome Completo.pdf</code>). A lista sugere os PDFs ainda sem correspondência. Apague o texto para desvincular.</p>
                </div>
                <div class="campo">
                    <label for="arquivo_pdf">Nome esperado do arquivo <span class="opcional">(opcional)</span></label>
                    <input type="text" id="arquivo_pdf" name="arquivo_pdf" value="<?= e($v['arquivo_pdf']) ?>" maxlength="255">
                    <p class="ajuda">Usado pela sincronização para encontrar o PDF com certeza.</p>
                </div>
                <?php if ($registro): ?>
                    <p class="texto-pequeno">Cadastrado em <?= e(data_hora_br($registro['created_at'])) ?> · atualizado em <?= e(data_hora_br($registro['updated_at'])) ?></p>
                <?php endif; ?>
            </section>
            <div class="acoes-formulario">
                <button type="submit" class="btn btn-primario btn-bloco"><?= $id === null ? 'Cadastrar participante' : 'Salvar alterações' ?></button>
                <a class="btn btn-claro btn-bloco" href="<?= e($urlLista) ?>">Cancelar</a>
            </div>
        </aside>
    </div>
</form>

<?php if ($id !== null): ?>
    <section class="card painel-emissao">
        <div class="painel-emissao-info">
            <h2>Certificado digital</h2>
            <div class="selos-linha">
                <?php if ($registro['gerado_em']): ?>
                    <span class="selo selo-ok">PDF gerado em <?= e(data_hora_br($registro['gerado_em'])) ?></span>
                <?php elseif ($registro['arquivo_caminho']): ?>
                    <span class="selo selo-ok">PDF vinculado</span>
                <?php else: ?>
                    <span class="selo selo-pendente">Sem PDF</span>
                <?php endif; ?>
                <?php if ($registro['email_enviado_em']): ?>
                    <span class="selo selo-info">E-mail enviado em <?= e(data_hora_br($registro['email_enviado_em'])) ?><?= (int) $registro['email_envios'] > 1 ? ' (' . (int) $registro['email_envios'] . 'x)' : '' ?></span>
                <?php else: ?>
                    <span class="selo selo-inativo">E-mail não enviado</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="painel-emissao-acoes">
            <form method="post" action="<?= e(url('admin/emissao.php')) ?>" data-carregando>
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="gerar_um">
                <input type="hidden" name="id" value="<?= (int) $id ?>">
                <input type="hidden" name="voltar" value="<?= e('editar.php?id=' . $id . ($voltar !== '' ? '&voltar=' . rawurlencode($voltar) : '')) ?>">
                <button type="submit" class="btn btn-secundario"><?= $registro['arquivo_caminho'] ? 'Gerar PDF novamente' : 'Gerar PDF' ?></button>
            </form>
            <form method="post" action="<?= e(url('admin/emissao.php')) ?>" data-carregando data-confirmar="Enviar o certificado para <?= e($registro['email'] ?? '') ?>?">
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="enviar_um">
                <input type="hidden" name="id" value="<?= (int) $id ?>">
                <input type="hidden" name="voltar" value="<?= e('editar.php?id=' . $id . ($voltar !== '' ? '&voltar=' . rawurlencode($voltar) : '')) ?>">
                <button type="submit" class="btn btn-primario" <?= ($registro['arquivo_caminho'] && $registro['email']) ? '' : 'disabled' ?>>Enviar por e-mail</button>
            </form>
            <?php if ($registro['arquivo_caminho']): ?>
                <a class="btn btn-claro" href="<?= e(url('admin/emissao.php') . '?ver=' . (int) $id) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>Ver PDF</span></a>
            <?php endif; ?>
        </div>
    </section>

    <section class="card zona-perigo">
        <div>
            <h2>Excluir cadastro</h2>
            <p class="texto-pequeno">Remove o participante e este certificado do portal. O arquivo PDF na pasta não é apagado e voltará a aparecer como "sem correspondência" na próxima sincronização.</p>
        </div>
        <form method="post" data-confirmar="Excluir definitivamente o cadastro de <?= e($v['nome']) ?>? Esta ação não pode ser desfeita.">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int) $id ?>">
            <input type="hidden" name="acao" value="excluir">
            <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
            <button type="submit" class="btn btn-perigo">Excluir cadastro</button>
        </form>
    </section>
<?php endif; ?>
<datalist id="lista-polos"><?php foreach (db()->query("SELECT DISTINCT p FROM (SELECT polo AS p FROM certificados UNION SELECT local FROM certificados) x WHERE p IS NOT NULL AND p <> '' ORDER BY p LIMIT 200")->fetchAll(PDO::FETCH_COLUMN) as $pl): ?><option value="<?= e($pl) ?>"><?php endforeach; ?></datalist>
<?php require BASE_PATH . '/includes/footer.php'; ?>
