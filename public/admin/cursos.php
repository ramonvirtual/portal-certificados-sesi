<?php
/**
 * Cursos e conteúdos: nome do curso, conteúdo programático e dados do(a) instrutor(a) — usados na página 2 do certificado.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();
$codigo = trim(mb_substr((string) ($_GET['codigo'] ?? ''), 0, 50));
$curso = $codigo !== '' ? curso_buscar($codigo) : null;
if ($codigo !== '' && $codigo !== '__novo__' && !$curso) {
    pagina_erro(404, 'Curso não encontrado', 'Este curso não existe ou foi removido.');
}
$assinaturaArq = static fn (?array $c): ?string => $c && preg_match('/^curso-[a-f0-9]{16}\.png$/', (string) $c['instrutor_assinatura'])
    ? modelos_pasta() . DIRECTORY_SEPARATOR . $c['instrutor_assinatura'] : null;

/* ---------- Arquivos: assinatura e prévia ---------- */
if ($curso && isset($_GET['assinatura'])) {
    $arq = $assinaturaArq($curso);
    if (!$arq || !is_file($arq)) {
        pagina_erro(404, 'Assinatura não encontrada', 'Este curso não tem assinatura cadastrada.');
    }
    session_write_close();
    header('Content-Type: image/png');
    header('Cache-Control: private, no-store');
    readfile($arq);
    exit;
}
if ($curso && isset($_GET['previa'])) {
    session_write_close();
    $modelo = modelo_para_curso($curso['codigo'], modelos_listar());
    try {
        if (!$modelo) {
            throw new EmissaoException('Nenhum modelo de certificado para este curso. Instale o modelo SESI em Modelos.');
        }
        $pdf = modelo_previa($modelo, aluno_exemplo_do_curso($curso));
    } catch (EmissaoException | PdfException $e) {
        pagina_erro(500, 'Prévia indisponível', $e->getMessage());
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="previa-' . preg_replace('/[^A-Za-z0-9_-]/', '', $curso['codigo']) . '.pdf"');
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
}

/* ---------- Salvar ---------- */
$erros = [];
if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    $t = static fn (string $k, int $max) => trim(mb_substr(str_replace("\r", '', (string) ($_POST[$k] ?? '')), 0, $max));
    if ($acao === 'salvar') {
        $novo = $curso === null;
        $cod = $novo ? mb_strtoupper(preg_replace('/\s+/', '', $t('codigo', 50))) : $curso['codigo'];
        $nome = $t('nome', 255);
        if ($novo && !preg_match('/^[\p{L}\p{N}._-]{2,50}$/u', $cod)) {
            $erros['codigo'] = 'Use de 2 a 50 letras, números, ponto, hífen ou sublinhado (ex.: SESIBA002).';
        } elseif ($novo && curso_buscar($cod)) {
            $erros['codigo'] = 'Já existe um curso com este código.';
        }
        if (mb_strlen($nome) < 3) {
            $erros['nome'] = 'Informe o nome do curso como deve sair no certificado.';
        }
        // Conteúdo: um tópico por linha; remove marcadores digitados e linhas vazias
        $linhas = array_values(array_filter(array_map(static fn ($l) => trim((string) preg_replace('/^[•\-\*–]\s*/u', '', trim($l))), explode("\n", $t('conteudo', 8000))), static fn ($l) => $l !== ''));
        if (count($linhas) > 40) {
            $erros['conteudo'] = 'Use no máximo 40 tópicos.';
        }
        if (!$erros) {
            $vals = [$nome, $linhas ? implode("\n", $linhas) : null, $t('instrutor_nome', 150) ?: null, $t('instrutor_cargo', 80) ?: null,
                $t('instrutor_titulacao', 150) ?: null, $t('instrutor_registro', 80) ?: null];
            if ($novo) {
                $pdo->prepare('INSERT INTO cursos (nome, conteudo_programatico, instrutor_nome, instrutor_cargo, instrutor_titulacao, instrutor_registro, codigo) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([...$vals, $cod]);
            } else {
                $pdo->prepare('UPDATE cursos SET nome = ?, conteudo_programatico = ?, instrutor_nome = ?, instrutor_cargo = ?, instrutor_titulacao = ?, instrutor_registro = ? WHERE codigo = ?')
                    ->execute([...$vals, $cod]);
            }
            $img = $_FILES['assinatura'] ?? [];
            if (($img['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($img['tmp_name'])) {
                try {
                    [$arq] = assinatura_salvar($img['tmp_name'], (string) $img['name'], modelos_pasta(), 'curso', !empty($_POST['remover_fundo']));
                    $final = 'curso-' . bin2hex(random_bytes(8)) . '.png';
                    rename(modelos_pasta() . DIRECTORY_SEPARATOR . $arq, modelos_pasta() . DIRECTORY_SEPARATOR . $final);
                    if ($antiga = $assinaturaArq(curso_buscar($cod))) {
                        @unlink($antiga);
                    }
                    $pdo->prepare('UPDATE cursos SET instrutor_assinatura = ? WHERE codigo = ?')->execute([$final, $cod]);
                } catch (ValidacaoException $e) {
                    flash('aviso', 'Curso salvo, mas a assinatura não foi aceita: ' . implode(' ', $e->erros));
                }
            } elseif (!empty($_POST['remover_assinatura']) && ($antiga = $assinaturaArq(curso_buscar($cod)))) {
                @unlink($antiga);
                $pdo->prepare('UPDATE cursos SET instrutor_assinatura = NULL WHERE codigo = ?')->execute([$cod]);
            }
            auditar('curso_salvo', "Curso {$cod} " . ($novo ? 'cadastrado' : 'atualizado'));
            flash('sucesso', 'Curso ' . $cod . ' salvo. Use “Ver prévia do certificado” para conferir a página 2.');
            redirecionar(url('admin/cursos.php') . '?codigo=' . rawurlencode($cod));
        }
    }
}

$lista = $pdo->query("SELECT cu.*, COUNT(c.id) AS alunos, COUNT(DISTINCT c.turma) AS turmas
                        FROM cursos cu LEFT JOIN certificados c ON c.curso = cu.codigo
                    GROUP BY cu.codigo ORDER BY cu.nome")->fetchAll();
$v = [
    'codigo' => (string) ($_POST['codigo'] ?? ''),
    'nome' => (string) ($_POST['nome'] ?? $curso['nome'] ?? ''),
    'conteudo' => (string) ($_POST['conteudo'] ?? $curso['conteudo_programatico'] ?? ''),
    'instrutor_nome' => (string) ($_POST['instrutor_nome'] ?? $curso['instrutor_nome'] ?? ''),
    'instrutor_cargo' => (string) ($_POST['instrutor_cargo'] ?? $curso['instrutor_cargo'] ?? ''),
    'instrutor_titulacao' => (string) ($_POST['instrutor_titulacao'] ?? $curso['instrutor_titulacao'] ?? ''),
    'instrutor_registro' => (string) ($_POST['instrutor_registro'] ?? $curso['instrutor_registro'] ?? ''),
];
$editando = $curso !== null || $codigo === '__novo__';
$msg = static fn (string $c) => isset($erros[$c]) ? '<p class="erro-campo">' . e($erros[$c]) . '</p>' : '';

$titulo = $curso ? 'Curso ' . $curso['codigo'] : 'Cursos e conteúdos';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1><i class="fa-solid fa-book-open titulo-icone" aria-hidden="true"></i>Cursos e conteúdos</h1>
        <p>Conteúdo programático e instrutor(a) de cada curso. Esses dados preenchem a página 2 do certificado.</p>
    </div>
    <a class="btn btn-secundario" href="<?= e(url('admin/cursos.php') . '?codigo=__novo__') ?>"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>Novo curso</span></a>
</div>

<div class="grade-cursos">
    <section class="card lista-cursos-card">
        <div class="card-cabecalho"><h2><i class="fa-solid fa-layer-group" aria-hidden="true"></i>Cursos</h2><span class="texto-pequeno"><?= count($lista) ?></span></div>
        <?php if (!$lista): ?><p class="vazio-suave">Nenhum curso ainda. Eles são criados ao importar a planilha ou em “Novo curso”.</p><?php endif; ?>
        <ul class="lista-cursos">
            <?php foreach ($lista as $c): $ok = trim((string) $c['conteudo_programatico']) !== '' && trim((string) $c['instrutor_nome']) !== ''; ?>
                <li>
                    <a href="<?= e(url('admin/cursos.php') . '?codigo=' . rawurlencode($c['codigo'])) ?>" <?= $curso && $curso['codigo'] === $c['codigo'] ? 'aria-current="page"' : '' ?>>
                        <span class="curso-codigo"><?= e($c['codigo']) ?></span>
                        <strong><?= e($c['nome']) ?></strong>
                        <span class="curso-meta">
                            <span><i class="fa-solid fa-user-graduate" aria-hidden="true"></i> <?= (int) $c['alunos'] ?> aluno(s) · <?= (int) $c['turmas'] ?> turma(s)</span>
                            <span class="selo <?= $ok ? 'selo-ok' : 'selo-pendente' ?>"><i class="fa-solid <?= $ok ? 'fa-check' : 'fa-pen' ?>" aria-hidden="true"></i> <?= $ok ? 'Página 2 completa' : 'Falta conteúdo/instrutor' ?></span>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <?php if (!$editando): ?>
        <section class="card vazio-editor">
            <i class="fa-solid fa-book-open" aria-hidden="true"></i>
            <h2>Selecione um curso</h2>
            <p>Escolha um curso na lista para editar o conteúdo programático e os dados do(a) instrutor(a).</p>
        </section>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data" class="card form-curso" data-carregando>
            <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
            <div class="card-cabecalho">
                <h2><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><?= $curso ? e($curso['codigo']) : 'Novo curso' ?></h2>
                <?php if ($curso): ?>
                    <a class="btn btn-destaque btn-pequeno" target="_blank" rel="noopener" href="<?= e(url('admin/cursos.php') . '?codigo=' . rawurlencode($curso['codigo']) . '&previa=1') ?>"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>Ver prévia do certificado</span></a>
                <?php endif; ?>
            </div>

            <fieldset class="bloco-form">
                <legend><i class="fa-solid fa-book" aria-hidden="true"></i> Curso</legend>
                <div class="grade-campos">
                    <?php if (!$curso): ?>
                        <div class="campo">
                            <label for="codigo">Código</label>
                            <input type="text" id="codigo" name="codigo" value="<?= e($v['codigo']) ?>" maxlength="50" required placeholder="Ex.: SESIBA002"<?= isset($erros['codigo']) ? ' aria-invalid="true"' : '' ?>>
                            <?= $msg('codigo') ?>
                        </div>
                    <?php endif; ?>
                    <div class="campo campo-largo">
                        <label for="nome">Nome do curso <span class="opcional">(sai no certificado)</span></label>
                        <input type="text" id="nome" name="nome" value="<?= e($v['nome']) ?>" maxlength="255" required<?= isset($erros['nome']) ? ' aria-invalid="true"' : '' ?>>
                        <?= $msg('nome') ?>
                    </div>
                </div>
            </fieldset>

            <fieldset class="bloco-form">
                <legend><i class="fa-solid fa-list-ul" aria-hidden="true"></i> Conteúdo programático</legend>
                <div class="campo">
                    <label for="conteudo">Um tópico por linha</label>
                    <textarea id="conteudo" name="conteudo" rows="8" maxlength="8000" placeholder="Aplicação: Quando usar EPI;&#10;Responsabilidades do empregado e do empregador;&#10;Tipos de EPI;"<?= isset($erros['conteudo']) ? ' aria-invalid="true"' : '' ?>><?= e($v['conteudo']) ?></textarea>
                    <?= $msg('conteudo') ?>
                    <p class="ajuda">Cada linha vira um item com marcador na página 2. Se ficar vazio, a página 2 não é gerada para este curso. Textos longos diminuem automaticamente para caber.</p>
                </div>
            </fieldset>

            <fieldset class="bloco-form">
                <legend><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i> Instrutor(a)</legend>
                <div class="grade-campos">
                    <div class="campo"><label for="instrutor_nome">Nome</label><input type="text" id="instrutor_nome" name="instrutor_nome" value="<?= e($v['instrutor_nome']) ?>" maxlength="150" placeholder="Juliana Santos da Silva"></div>
                    <div class="campo"><label for="instrutor_cargo">Função</label><input type="text" id="instrutor_cargo" name="instrutor_cargo" value="<?= e($v['instrutor_cargo']) ?>" maxlength="80" list="lista-cargos" placeholder="Instrutora"></div>
                    <div class="campo"><label for="instrutor_titulacao">Titulação</label><input type="text" id="instrutor_titulacao" name="instrutor_titulacao" value="<?= e($v['instrutor_titulacao']) ?>" maxlength="150" placeholder="Técnica de Segurança do Trabalho"></div>
                    <div class="campo"><label for="instrutor_registro">Registro profissional</label><input type="text" id="instrutor_registro" name="instrutor_registro" value="<?= e($v['instrutor_registro']) ?>" maxlength="80" placeholder="MTE 0013645/BA"></div>
                </div>
                <div class="assinatura-instrutor">
                    <div class="assinatura-previa">
                        <?php if ($curso && $assinaturaArq($curso) && is_file((string) $assinaturaArq($curso))): ?>
                            <img src="<?= e(url('admin/cursos.php') . '?codigo=' . rawurlencode($curso['codigo']) . '&assinatura=1') ?>" alt="Assinatura cadastrada">
                        <?php else: ?>
                            <span><i class="fa-solid fa-signature" aria-hidden="true"></i> Sem assinatura</span>
                        <?php endif; ?>
                    </div>
                    <div class="campo">
                        <label for="assinatura">Assinatura do(a) instrutor(a) <span class="opcional">(PNG ou JPG, opcional)</span></label>
                        <input type="file" id="assinatura" name="assinatura" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
                        <label class="check-inline"><input type="checkbox" name="remover_fundo" value="1" checked> Remover o fundo branco do papel</label>
                        <?php if ($curso && $curso['instrutor_assinatura']): ?><label class="check-inline"><input type="checkbox" name="remover_assinatura" value="1"> Remover a assinatura atual</label><?php endif; ?>
                    </div>
                </div>
            </fieldset>
            <div class="acoes-form">
                <button type="submit" class="btn btn-primario"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Salvar curso</span></button>
                <a class="btn btn-claro" href="<?= e(url('admin/cursos.php')) ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i><span>Cancelar</span></a>
            </div>
        </form>
    <?php endif; ?>
</div>
<datalist id="lista-cargos"><option value="Instrutora"><option value="Instrutor"><option value="Facilitadora"><option value="Facilitador"><option value="Palestrante"></datalist>
<?php require BASE_PATH . '/includes/footer.php'; ?>
