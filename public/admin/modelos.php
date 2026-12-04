<?php
/**
 * Modelos de certificado.
 *  - Visual (recomendado): arte como imagem de fundo + caixas de texto posicionadas no editor. PDF em PHP puro.
 *  - Word (.docx): mala direta convertida pelo LibreOffice (somente onde ele estiver instalado).
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$modelo = $id ? modelo_buscar($id) : null;
if ($id && !$modelo) {
    pagina_erro(404, 'Modelo não encontrado', 'Este modelo não existe ou foi excluído.');
}
$visual = $modelo && ($modelo['tipo'] ?? 'docx') === 'visual';

/* ---------- Arquivos (GET): imagem de fundo, prévia, download ---------- */
if ($visual && isset($_GET['fundo'])) {
    $f = (string) $_GET['fundo'];
    if (!in_array($f, array_merge(modelo_fundos($modelo), modelo_imagens($modelo)), true)) {
        pagina_erro(404, 'Imagem não encontrada', 'Esta imagem não pertence ao modelo.');
    }
    $p = modelos_pasta() . DIRECTORY_SEPARATOR . $f;
    session_write_close();
    header('Content-Type: ' . (str_ends_with($f, '.png') ? 'image/png' : 'image/jpeg'));
    header('Content-Length: ' . filesize($p));
    header('Cache-Control: private, max-age=86400');
    readfile($p);
    exit;
}
if ($modelo && isset($_GET['previa'])) {
    session_write_close();
    try {
        $aluno = null;
        if (!empty($_GET['aluno'])) {
            $aluno = certificados_para_emissao([(int) $_GET['aluno']])[(int) $_GET['aluno']] ?? null;
        }
        $pdf = modelo_previa($modelo, $aluno);
    } catch (EmissaoException | PdfException $e) {
        pagina_erro(500, 'Prévia indisponível', $e->getMessage());
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="previa-certificado.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
}
if ($modelo && !$visual && isset($_GET['baixar'])) {
    $p = modelo_caminho($modelo);
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', (string) $modelo['nome_original']) . '"');
    header('Content-Length: ' . filesize($p));
    readfile($p);
    exit;
}

/** Mapeamento enviado pelo formulário (tipo[campo] + valor[campo][tipo]). */
$lerMapa = static function (array $campos): array {
    $mapa = [];
    foreach ($campos as $campo) {
        $k = chave_campo($campo);
        if (!isset($_POST['tipo'][$k])) {
            continue;
        }
        $tipo = (string) $_POST['tipo'][$k];
        $valor = mb_substr(trim((string) ($_POST['valor'][$k][$tipo] ?? '')), 0, 500);
        if ($tipo === 'dado' && !isset(EMISSAO_DADOS[$valor])) {
            [$tipo, $valor] = ['extra', $campo];
        }
        if (!in_array($tipo, ['dado', 'extra', 'fixo', 'vazio'], true)) {
            $tipo = 'extra';
        }
        if ($tipo === 'extra' && $valor === '') {
            $valor = $campo;
        }
        $mapa[$k] = ['tipo' => $tipo === 'vazio' ? 'fixo' : $tipo, 'valor' => $tipo === 'vazio' ? '' : $valor];
    }
    return $mapa;
};

/* ---------- Ações (POST) ---------- */
$erros = [];
if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    try {
        if ($acao === 'instalar_sesi') {
            $novo = modelo_instalar_sesi();
            auditar('modelo_enviado', "Modelo #{$novo} (SESI SST 2026, visual) instalado");
            flash('sucesso', 'Modelo SESI instalado. Confira de onde vêm os campos Polo, Local e Responsável técnico e veja a prévia.');
            redirecionar(url('admin/modelos.php') . '?id=' . $novo);
        }
        if ($acao === 'criar_visual') {
            $imgs = [];
            $f = $_FILES['fundos'] ?? null;
            if ($f && is_array($f['name'])) {
                foreach (array_keys($f['name']) as $i) {
                    if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'][$i]) && count($imgs) < 10) {
                        $imgs[] = ['tmp_name' => $f['tmp_name'][$i], 'name' => $f['name'][$i]];
                    }
                }
            }
            $novo = modelo_criar_visual($imgs, trim((string) ($_POST['nome'] ?? '')), (string) ($_POST['cursos'] ?? ''),
                !empty($_POST['padrao']) || !$pdo->query('SELECT COUNT(*) FROM modelos_certificado')->fetchColumn());
            auditar('modelo_enviado', "Modelo #{$novo} (visual) criado");
            flash('sucesso', 'Modelo criado. Arraste as caixas de texto para a posição certa e escreva o texto com os campos.');
            redirecionar(url('admin/modelos.php') . '?id=' . $novo);
        }
        if ($acao === 'enviar') {
            $novo = modelo_salvar_upload($_FILES['modelo'] ?? [], (string) ($_POST['nome'] ?? ''), (string) ($_POST['cursos'] ?? ''),
                !empty($_POST['padrao']) || !$pdo->query('SELECT COUNT(*) FROM modelos_certificado')->fetchColumn());
            auditar('modelo_enviado', "Modelo #{$novo} (Word) cadastrado");
            flash('sucesso', 'Modelo cadastrado. Confira de onde vem cada campo e gere uma prévia.');
            redirecionar(url('admin/modelos.php') . '?id=' . $novo);
        }
        if ($modelo && $acao === 'salvar') {
            $layout = null;
            if ($visual) {
                $layout = json_decode((string) ($_POST['layout'] ?? ''), true);
                if (!is_array($layout)) {
                    throw new ValidacaoException(['layout' => 'Não foi possível ler o modelo editado. Recarregue a página e tente novamente.']);
                }
            }
            $padrao = !empty($_POST['padrao']);
            if ($padrao) {
                $pdo->exec('UPDATE modelos_certificado SET padrao = 0');
            }
            $pdo->prepare('UPDATE modelos_certificado SET nome = ?, cursos = ?, padrao = ? WHERE id = ?')
                ->execute([mb_substr(trim((string) ($_POST['nome'] ?? '')) ?: $modelo['nome'], 0, 150), cursos_limpar((string) ($_POST['cursos'] ?? '')), $padrao ? 1 : 0, $id]);
            if ($visual) {
                modelo_salvar_layout($modelo, $layout, $lerMapa(json_decode((string) $modelo['campos'], true) ?: []));
            } else {
                $mapa = $lerMapa(json_decode((string) $modelo['campos'], true) ?: []);
                $pdo->prepare('UPDATE modelos_certificado SET mapeamento = ? WHERE id = ?')->execute([json_encode($mapa, JSON_UNESCAPED_UNICODE), $id]);
            }
            auditar('modelo_editado', "Modelo #{$id} atualizado");
            flash('sucesso', 'Modelo salvo.' . ($visual ? ' Use “Ver prévia em PDF” para conferir o resultado final.' : ''));
            redirecionar(url('admin/modelos.php') . '?id=' . $id . (isset($_POST['pagina']) ? '&pagina=' . (int) $_POST['pagina'] : ''));
        }
        if ($visual && $acao === 'fundo') {
            $img = $_FILES['fundo'] ?? [];
            if (($img['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($img['tmp_name'])) {
                throw new ValidacaoException(['fundo' => 'Selecione a imagem (JPG ou PNG).']);
            }
            $pagina = max(0, min(9, (int) ($_POST['pagina'] ?? 0)));
            modelo_trocar_fundo($modelo, $pagina, $img);
            auditar('modelo_editado', "Modelo #{$id}: imagem da página " . ($pagina + 1));
            flash('sucesso', 'Imagem da página ' . ($pagina + 1) . ' atualizada.');
            redirecionar(url('admin/modelos.php') . '?id=' . $id . '&pagina=' . $pagina);
        }
        if ($visual && $acao === 'responsavel') {
            modelo_responsavel_padrao($modelo);
            auditar('modelo_editado', "Modelo #{$id}: assinatura padrão do responsável técnico");
            flash('sucesso', 'Assinatura de Paulo Cézar Santos Silva Júnior incluída na página 1. Você pode mover, trocar ou remover no editor.');
            redirecionar(url('admin/modelos.php') . '?id=' . $id);
        }
        if ($visual && $acao === 'pagina2') {
            modelo_pagina2_editavel($modelo);
            auditar('modelo_editado', "Modelo #{$id}: página 2 editável (conteúdo do curso)");
            flash('sucesso', 'Página 2 atualizada: conteúdo programático e instrutor agora vêm de Cursos e conteúdos.');
            redirecionar(url('admin/modelos.php') . '?id=' . $id . '&pagina=1');
        }
        if ($visual && $acao === 'imagem') {
            $img = $_FILES['imagem'] ?? [];
            if (($img['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($img['tmp_name'])) {
                throw new ValidacaoException(['imagem' => 'Selecione a imagem da assinatura (PNG ou JPG).']);
            }
            $pagina = max(0, min(9, (int) ($_POST['pagina'] ?? 0)));
            $rotulo = mb_substr(trim((string) ($_POST['rotulo'] ?? '')), 0, 60);
            modelo_incluir_imagem($modelo, $pagina, $img, !empty($_POST['remover_fundo']), $rotulo);
            auditar('modelo_editado', "Modelo #{$id}: imagem incluída na página " . ($pagina + 1));
            flash('sucesso', 'Imagem incluída na página ' . ($pagina + 1) . '. Ajuste a posição e o tamanho arrastando no editor e clique em Salvar modelo.');
            redirecionar(url('admin/modelos.php') . '?id=' . $id . '&pagina=' . $pagina);
        }
        if ($modelo && !$visual && $acao === 'substituir') {
            $tmp = modelo_salvar_upload($_FILES['modelo'] ?? [], $modelo['nome'], (string) $modelo['cursos'], false);
            $novo = modelo_buscar($tmp);
            $antigo = json_decode((string) $modelo['mapeamento'], true) ?: [];
            $mapa = json_decode((string) $novo['mapeamento'], true) ?: [];
            foreach ($mapa as $k => $v) {
                $mapa[$k] = $antigo[$k] ?? $v;
            }
            $pdo->prepare('UPDATE modelos_certificado SET arquivo = ?, nome_original = ?, campos = ?, mapeamento = ? WHERE id = ?')
                ->execute([$novo['arquivo'], $novo['nome_original'], $novo['campos'], json_encode($mapa, JSON_UNESCAPED_UNICODE), $id]);
            $pdo->prepare('DELETE FROM modelos_certificado WHERE id = ?')->execute([$tmp]);
            @unlink(modelos_pasta() . DIRECTORY_SEPARATOR . $modelo['arquivo']);
            auditar('modelo_editado', "Modelo #{$id}: arquivo substituído");
            flash('sucesso', 'Arquivo do modelo substituído. O mapeamento dos campos foi mantido.');
            redirecionar(url('admin/modelos.php') . '?id=' . $id);
        }
        if ($modelo && $acao === 'excluir') {
            modelo_excluir($modelo);
            auditar('modelo_excluido', "Modelo #{$id} ({$modelo['nome']}) excluído");
            flash('sucesso', 'Modelo excluído. Os PDFs já gerados continuam na pasta.');
            redirecionar(url('admin/modelos.php'));
        }
    } catch (ValidacaoException $e) {
        $erros = $e->erros;
    } catch (EmissaoException | PdfException $e) {
        $erros = ['modelo' => $e->getMessage()];
    }
}

$modelos = modelos_listar();
$diag = emissao_diagnostico();
$cursos = $pdo->query('SELECT codigo, nome FROM cursos ORDER BY nome')->fetchAll();
$temSesi = (bool) array_filter($modelos, static fn ($m) => $m['nome_original'] === 'Modelo_Cerficado_-_Mala_Direta_2026' && $m['tipo'] === 'visual');
$titulo = $modelo ? 'Modelo: ' . $modelo['nome'] : 'Modelos de certificado';
$areaAdmin = true;
$scripts = $visual ? ['admin.js', 'editor-modelo.js'] : ['admin.js'];
require BASE_PATH . '/includes/header.php';

/** Tabela "De onde vem cada campo". */
$tabelaMapa = static function (array $campos, array $mapa, array $exemplos, bool $chaves): void { ?>
    <div class="tabela-wrapper">
        <table class="tabela-mapa">
            <thead><tr><th>Campo</th><th>Origem</th><th>Valor</th></tr></thead>
            <tbody>
            <?php if (!$campos): ?><tr><td colspan="3" class="vazio">Nenhum campo ainda. Escreva <code>{NOME}</code> em uma caixa de texto e salve.</td></tr><?php endif; ?>
            <?php foreach ($campos as $campo):
                $k = chave_campo($campo);
                $m = $mapa[$k] ?? modelo_mapeamento_sugerido([$campo])[$k];
                $tipo = ($m['tipo'] === 'fixo' && $m['valor'] === '') ? 'vazio' : $m['tipo']; ?>
                <tr data-mapa>
                    <td><code class="campo-word"><?= e($chaves ? '{' . $campo . '}' : '«' . $campo . '»') ?></code></td>
                    <td>
                        <select name="tipo[<?= e($k) ?>]" data-tipo-mapa aria-label="Origem do campo <?= e($campo) ?>">
                            <option value="dado" <?= $tipo === 'dado' ? 'selected' : '' ?>>Dado do aluno</option>
                            <option value="fixo" <?= $tipo === 'fixo' ? 'selected' : '' ?>>Texto fixo</option>
                            <option value="extra" <?= $tipo === 'extra' ? 'selected' : '' ?>>Coluna da planilha</option>
                            <option value="vazio" <?= $tipo === 'vazio' ? 'selected' : '' ?>>Deixar em branco</option>
                        </select>
                    </td>
                    <td>
                        <div data-valor="dado" <?= $tipo === 'dado' ? '' : 'hidden' ?>>
                            <select name="valor[<?= e($k) ?>][dado]" aria-label="Dado do aluno para <?= e($campo) ?>">
                                <?php foreach (EMISSAO_DADOS as $chave => $rotulo): ?>
                                    <option value="<?= e($chave) ?>" <?= ($tipo === 'dado' && $m['valor'] === $chave) ? 'selected' : '' ?>><?= e($rotulo) ?> — ex.: <?= e(mb_strimwidth($exemplos[$chave], 0, 40, '…')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div data-valor="fixo" <?= $tipo === 'fixo' ? '' : 'hidden' ?>>
                            <input type="text" name="valor[<?= e($k) ?>][fixo]" maxlength="500" value="<?= $tipo === 'fixo' ? e($m['valor']) : '' ?>" aria-label="Texto fixo para <?= e($campo) ?>" placeholder="Texto igual para todos os certificados">
                        </div>
                        <div data-valor="extra" <?= $tipo === 'extra' ? '' : 'hidden' ?>>
                            <input type="text" name="valor[<?= e($k) ?>][extra]" maxlength="60" value="<?= $tipo === 'extra' ? e($m['valor']) : e($campo) ?>" aria-label="Coluna da planilha para <?= e($campo) ?>">
                            <span class="ajuda">Nome da coluna no CSV (ou em “Dados extras” do aluno)</span>
                        </div>
                        <div data-valor="vazio" <?= $tipo === 'vazio' ? '' : 'hidden' ?>><span class="texto-pequeno">O campo some do certificado.</span></div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php };
?>
<p class="migalha"><a href="<?= e(url('admin/emissao.php')) ?>">Emissão de certificados</a> / <?= $modelo ? '<a href="' . e(url('admin/modelos.php')) . '">Modelos</a> / ' . e($modelo['nome']) : 'Modelos' ?></p>

<?php if ($erros): ?>
    <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true">!</span><p><?= e(implode(' ', $erros)) ?></p></div>
<?php endif; ?>

<?php if (!$modelo): /* ===================== LISTA ===================== */ ?>
    <div class="cabecalho-pagina">
        <div>
            <h1>Modelos de certificado</h1>
            <p>O modelo define a arte e onde cada dado do aluno aparece no certificado.</p>
        </div>
    </div>

    <?php if (!$temSesi): ?>
        <section class="card destaque-sesi">
            <div class="destaque-sesi-texto">
                <span class="selo selo-ok">Recomendado</span>
                <h2>Modelo SESI SST 2026 pronto para usar</h2>
                <p>A arte do seu certificado (mala direta 2026) com todos os campos já posicionados. Funciona em qualquer hospedagem — Hostinger, cPanel ou o seu computador — sem instalar nada.</p>
            </div>
            <form method="post" data-carregando>
                <?= csrf_campo() ?><input type="hidden" name="acao" value="instalar_sesi">
                <button type="submit" class="btn btn-destaque">
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Instalar modelo SESI</span>
                </button>
            </form>
        </section>
    <?php endif; ?>

    <div class="grade-2">
        <section class="card">
            <h2>Modelos cadastrados</h2>
            <?php if (!$modelos): ?><p class="vazio">Nenhum modelo ainda.</p><?php endif; ?>
            <ul class="lista-modelos">
                <?php foreach ($modelos as $m): $nCampos = count(json_decode((string) $m['campos'], true) ?: []); $mv = $m['tipo'] === 'visual'; ?>
                    <li>
                        <a href="<?= e(url('admin/modelos.php') . '?id=' . (int) $m['id']) ?>">
                            <span class="modelo-icone <?= $mv ? 'visual' : '' ?>" aria-hidden="true"><?= $mv ? 'PDF' : 'W' ?></span>
                            <span class="modelo-info">
                                <strong><?= e($m['nome']) ?></strong>
                                <span><?= $mv ? 'Modelo visual' : 'Word (.docx)' ?> · <?= $nCampos ?> campos · <?= $m['cursos'] ? 'Cursos: ' . e(str_replace(',', ', ', $m['cursos'])) : 'Todos os cursos' ?></span>
                            </span>
                            <?php if ($m['padrao']): ?><span class="selo selo-ok">Padrão</span><?php endif; ?>
                            <?php if (!$mv && !$diag['docx']): ?><span class="selo selo-pendente" title="Este servidor não tem LibreOffice">Sem conversor</span><?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card">
            <h2>Novo modelo</h2>
            <div class="abas-tipo" role="tablist">
                <button type="button" role="tab" aria-selected="true" data-aba="aba-visual">Modelo visual <span class="selo selo-ok">Qualquer hospedagem</span></button>
                <button type="button" role="tab" aria-selected="false" data-aba="aba-word">Word (.docx)</button>
            </div>

            <form method="post" enctype="multipart/form-data" data-carregando id="aba-visual">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="criar_visual">
                <div class="campo">
                    <label for="v-fundos">Arte do certificado (JPG ou PNG) — uma imagem por página</label>
                    <input type="file" id="v-fundos" name="fundos[]" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple required>
                    <p class="ajuda">No Word: apague os textos variáveis, salve como PDF e converta em imagem (ou exporte a arte em alta resolução). Ideal: 300 dpi (A4 = 3508 × 2480 pixels).</p>
                </div>
                <div class="campo"><label for="v-nome">Nome do modelo</label><input type="text" id="v-nome" name="nome" maxlength="150" placeholder="Ex.: Certificado NR-35"></div>
                <div class="campo">
                    <label for="v-cursos">Usar para os cursos (opcional)</label>
                    <input type="text" id="v-cursos" name="cursos" maxlength="500" list="lista-cursos" placeholder="Códigos separados por vírgula">
                </div>
                <label class="check-inline espaco-baixo"><input type="checkbox" name="padrao" value="1"> Modelo padrão</label>
                <button type="submit" class="btn btn-primario btn-bloco" <?= $diag['gd'] ? '' : 'disabled' ?>>Criar e abrir o editor</button>
                <?php if (!$diag['gd']): ?><p class="texto-pequeno txt-erro espaco-topo">Habilite a extensão GD do PHP para receber imagens.</p><?php endif; ?>
            </form>

            <form method="post" enctype="multipart/form-data" data-carregando id="aba-word" hidden>
                <?= csrf_campo() ?><input type="hidden" name="acao" value="enviar">
                <?php if (!$diag['docx']): ?>
                    <div class="alerta alerta-aviso"><span class="alerta-icone" aria-hidden="true">!</span>
                        <p>Este servidor não tem o LibreOffice<?= function_exists('proc_open') ? '' : ' (e a função proc_open está desativada)' ?>: modelos do Word não poderão gerar PDF aqui. Em hospedagens como a Hostinger, use o <strong>modelo visual</strong>.</p></div>
                <?php endif; ?>
                <div class="campo">
                    <label for="m-arq">Arquivo do Word (.docx)</label>
                    <input type="file" id="m-arq" name="modelo" accept=".docx" required>
                </div>
                <div class="campo"><label for="m-nome">Nome do modelo</label><input type="text" id="m-nome" name="nome" maxlength="150"></div>
                <div class="campo"><label for="m-cursos">Usar para os cursos (opcional)</label><input type="text" id="m-cursos" name="cursos" maxlength="500" list="lista-cursos"></div>
                <label class="check-inline espaco-baixo"><input type="checkbox" name="padrao" value="1"> Modelo padrão</label>
                <button type="submit" class="btn btn-secundario btn-bloco"><i class="fa-solid fa-file-word" aria-hidden="true"></i><span>Enviar modelo do Word</span></button>
            </form>
        </section>
    </div>
    <datalist id="lista-cursos"><?php foreach ($cursos as $c): ?><option value="<?= e($c['codigo']) ?>"><?= e($c['nome']) ?></option><?php endforeach; ?></datalist>

<?php else: /* ===================== DETALHE ===================== */
    $campos = json_decode((string) $modelo['campos'], true) ?: [];
    $mapa = json_decode((string) $modelo['mapeamento'], true) ?: [];
    $exAluno = aluno_exemplo();
    try {
        $cuEx = db()->query("SELECT * FROM cursos WHERE conteudo_programatico IS NOT NULL ORDER BY codigo LIMIT 1")->fetch();
        if ($cuEx) {
            $exAluno = aluno_exemplo_do_curso($cuEx);
        }
    } catch (Throwable) {
    }
    $exemplos = emissao_dados($exAluno);
    ?>
    <div class="cabecalho-pagina">
        <div>
            <h1><?= e($modelo['nome']) ?> <?php if ($modelo['padrao']): ?><span class="selo selo-ok">Padrão</span><?php endif; ?></h1>
            <p><?= $visual ? 'Modelo visual · gera o PDF no próprio sistema (qualquer hospedagem)' : 'Word: ' . e($modelo['nome_original']) ?> · <?= count($campos) ?> campos</p>
        </div>
        <div class="acoes-cabecalho">
            <?php if (!$visual): ?><a class="btn btn-claro" href="<?= e(url('admin/modelos.php') . '?id=' . (int) $id . '&baixar=1') ?>"><i class="fa-solid fa-file-word" aria-hidden="true"></i><span>Baixar .docx</span></a><?php endif; ?>
            <?php if ($visual || $diag['docx']): ?>
                <a class="btn btn-destaque" target="_blank" rel="noopener" href="<?= e(url('admin/modelos.php') . '?id=' . (int) $id . '&previa=1') ?>">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                    <span>Ver prévia em PDF</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!$visual && !$diag['docx']): ?>
        <div class="alerta alerta-aviso" role="status"><span class="alerta-icone" aria-hidden="true">!</span><p>Este servidor não consegue converter modelos do Word (LibreOffice indisponível). Para gerar aqui, crie um <a href="<?= e(url('admin/modelos.php')) ?>">modelo visual</a>.</p></div>
    <?php endif; ?>

    <?php if ($visual && modelo_sem_assinatura_responsavel($modelo)): ?>
        <section class="card destaque-sesi">
            <div class="destaque-sesi-texto">
                <span class="selo selo-info"><i class="fa-solid fa-signature" aria-hidden="true"></i> Assinatura padrão</span>
                <h2>Responsável técnico: Paulo Cézar Santos Silva Júnior</h2>
                <p>A página 1 ainda não tem assinatura. Inclua a assinatura padrão do responsável técnico, com nome, titulação (Técnico de Segurança do Trabalho) e registro (MTE 19901/BA). Tudo continua editável depois.</p>
            </div>
            <form method="post">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="responsavel">
                <button type="submit" class="btn btn-destaque"><i class="fa-solid fa-signature" aria-hidden="true"></i><span>Incluir assinatura padrão</span></button>
            </form>
        </section>
    <?php endif; ?>
    <?php if ($visual && isset(modelo_layout($modelo)['paginas'][1]) && !modelo_layout($modelo)['paginas'][1]['elementos']): ?>
        <section class="card destaque-sesi">
            <div class="destaque-sesi-texto">
                <span class="selo selo-info"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Novo</span>
                <h2>Página 2 editável: conteúdo programático e instrutor</h2>
                <p>A página 2 deste modelo é uma imagem fixa. Troque pela versão editável com as cores do SESI: o conteúdo, o(a) instrutor(a) e a assinatura passam a vir do cadastro de cada curso, em <a href="<?= e(url('admin/cursos.php')) ?>">Cursos e conteúdos</a>.</p>
            </div>
            <form method="post" data-confirmar="Trocar a página 2 pela versão editável?" data-confirmar-texto="A imagem fixa atual da página 2 será substituída. A página 1 não muda." data-confirmar-ok="Sim, atualizar página 2">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="pagina2">
                <button type="submit" class="btn btn-destaque"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Usar página 2 editável</span></button>
            </form>
        </section>
    <?php endif; ?>

    <form method="post" id="form-modelo">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="salvar">

        <?php if ($visual):
            $layout = modelo_layout($modelo);
            $fundosUrl = [];
            $fundosUrl[IMAGEM_ASSINATURA_INSTRUTOR] = asset('img/assinatura-exemplo.png');
            foreach (array_merge(modelo_fundos($modelo), modelo_imagens($modelo)) as $f) {
                $fundosUrl[$f] = url('admin/modelos.php') . '?id=' . (int) $id . '&fundo=' . rawurlencode($f);
            }
            $valoresExemplo = [];
            foreach (array_merge($campos, array_map('strtoupper', array_keys(EMISSAO_DADOS))) as $c) {
                $valoresExemplo[chave_campo($c)] = emissao_valor($c, $mapa, $exemplos, []);
            }
            $metricas = [];
            foreach (array_keys(FONTES_CERTIFICADO) as $fam) {
                $fr = fonte_familia($fam)[0];
                $metricas[$fam] = ['asc' => $fr->ascent / 1000, 'desc' => -$fr->descent / 1000, 'rotulo' => FONTES_CERTIFICADO[$fam]['rotulo']];
            }
            $dadosEditor = [
                'layout' => $layout, 'fundos' => $fundosUrl, 'exemplos' => $valoresExemplo, 'fontes' => $metricas,
                'campos' => array_values(array_unique(array_merge($campos, ['NOME', 'CURSO', 'TURMA', 'EMPRESA', 'POLO', 'LOCAL', 'CARGA_HORARIA_TEXTO', 'PERIODO', 'DATA_EMISSAO_EXTENSO',
                    'CONTEUDO_PROGRAMATICO|lista', 'INSTRUTOR', 'INSTRUTOR_CARGO', 'INSTRUTOR_TITULACAO', 'INSTRUTOR_REGISTRO']))),
                'pagina' => max(0, min(count($layout['paginas']) - 1, (int) ($_GET['pagina'] ?? 0))),
                'alinhamentos' => ALINHAMENTOS,
            ];
            ?>
            <?php $p2estatica = isset($layout['paginas'][1]) && !$layout['paginas'][1]['elementos']; ?>
            <input type="hidden" name="layout" id="campo-layout" value="">
            <input type="hidden" name="pagina" id="campo-pagina" value="0">
            <script type="application/json" id="dados-editor"><?= json_encode($dadosEditor, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

            <section class="card editor-card">
                <div class="editor-barra">
                    <div class="editor-paginas" id="ed-paginas" role="tablist" aria-label="Páginas do certificado"></div>
                    <label class="check-inline editor-condicao" title="Ex.: a página do conteúdo programático só entra para cursos que tenham conteúdo cadastrado">
                        <input type="checkbox" id="ed-exigir"> Só gerar esta página se o curso tiver conteúdo programático
                    </label>
                    <div class="editor-barra-acoes">
                        <button type="button" class="btn btn-claro btn-pequeno" id="ed-add"><i class="fa-solid fa-font" aria-hidden="true"></i><span>Caixa de texto</span></button>
                        <button type="button" class="btn btn-perigo btn-pequeno" id="ed-del" disabled><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>Remover</span></button>
                    </div>
                </div>
                <div class="editor-corpo">
                    <div class="editor-palco-wrap">
                        <div class="editor-palco" id="ed-palco" tabindex="0" aria-label="Página do certificado. Clique em uma caixa para editar; arraste para mover."></div>
                        <p class="texto-pequeno espaco-topo">Arraste as caixas para mover; puxe a alça da direita para mudar a largura e a de baixo para limitar a altura (o texto diminui sozinho se não couber). Setas do teclado movem 0,5 mm (com Shift, 5 mm). A prévia aqui é aproximada; a <strong>prévia em PDF</strong> mostra o resultado final.</p>
                    </div>
                    <aside class="editor-painel" id="ed-painel">
                        <p class="editor-vazio" id="ed-vazio">Selecione uma caixa de texto ou imagem na página, ou clique em <strong>+ Caixa de texto</strong>. Para incluir a assinatura, use o quadro <strong>Assinatura, carimbo ou selo</strong>, abaixo.</p>
                        <div id="ed-props-img" hidden>
                            <h3 class="titulo-painel" id="ed-img-rotulo">Imagem</h3>
                            <div class="ed-img-previa"><img id="ed-img-previa" alt=""></div>
                            <div class="grade-campos compacta">
                                <div class="campo"><label for="ed-ix">Esquerda (mm)</label><input type="number" id="ed-ix" step="0.5"></div>
                                <div class="campo"><label for="ed-iy">Topo (mm)</label><input type="number" id="ed-iy" step="0.5"></div>
                                <div class="campo"><label for="ed-il">Largura (mm)</label><input type="number" id="ed-il" min="2" step="0.5"></div>
                                <div class="campo"><label for="ed-ia">Altura (mm)</label><input type="number" id="ed-ia" min="2" step="0.5"></div>
                            </div>
                            <label class="check-inline espaco-baixo"><input type="checkbox" id="ed-iprop" checked> Manter a proporção</label>
                            <div class="acoes-form">
                                <button type="button" class="btn btn-claro btn-pequeno" id="ed-ifrente"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span>Trazer para a frente</span></button>
                                <button type="button" class="btn btn-claro btn-pequeno" id="ed-itras"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span>Enviar para trás</span></button>
                            </div>
                            <p class="ajuda espaco-topo">Arraste a imagem para posicionar; puxe o canto inferior direito para mudar o tamanho.</p>
                        </div>
                        <div id="ed-props" hidden>
                            <div class="campo">
                                <div class="rotulo-com-botoes">
                                    <label for="ed-texto">Texto</label>
                                    <span class="botoes-formato">
                                        <button type="button" class="btn-formato" data-marca="**" title="Negrito (Ctrl+B)"><b>N</b></button>
                                        <button type="button" class="btn-formato" data-marca="*" title="Itálico (Ctrl+I)"><i>I</i></button>
                                    </span>
                                </div>
                                <textarea id="ed-texto" rows="6" spellcheck="true"></textarea>
                                <p class="ajuda"><code>{CAMPO}</code> insere um dado · <code>{NOME|maiusculas}</code> em maiúsculas · <code>**negrito**</code> · <code>*itálico*</code></p>
                                <details class="detalhes-campos" open><summary>Inserir campo</summary><div class="chips-campos" id="ed-chips" aria-label="Inserir campo"></div></details>
                            </div>
                            <div class="grade-campos compacta">
                                <div class="campo campo-largo"><label for="ed-fonte">Fonte</label><select id="ed-fonte"></select></div>
                                <div class="campo"><label for="ed-tamanho">Tamanho (pt)</label><input type="number" id="ed-tamanho" min="4" max="120" step="0.5"></div>
                                <div class="campo"><label for="ed-entrelinha">Entrelinhas</label><input type="number" id="ed-entrelinha" min="0.8" max="3" step="0.05"></div>
                                <div class="campo"><label for="ed-cor">Cor</label><input type="color" id="ed-cor"></div>
                                <div class="campo"><label for="ed-alinhamento">Alinhamento</label><select id="ed-alinhamento"></select></div>
                                <div class="campo"><label for="ed-x">Esquerda (mm)</label><input type="number" id="ed-x" step="0.5"></div>
                                <div class="campo"><label for="ed-y">Topo (mm)</label><input type="number" id="ed-y" step="0.5"></div>
                                <div class="campo"><label for="ed-l">Largura (mm)</label><input type="number" id="ed-l" min="5" step="0.5"></div>
                                <div class="campo"><label for="ed-a">Altura máx. (mm)</label><input type="number" id="ed-a" min="0" step="0.5" title="0 = sem limite"></div>
                            </div>
                        </div>
                    </aside>
                </div>
            </section>
        <?php endif; ?>

        <section class="card">
            <div class="grade-campos">
                <div class="campo"><label for="m-nome">Nome do modelo</label><input type="text" id="m-nome" name="nome" maxlength="150" value="<?= e($modelo['nome']) ?>"></div>
                <div class="campo">
                    <label for="m-cursos">Usar para os cursos</label>
                    <input type="text" id="m-cursos" name="cursos" maxlength="500" list="lista-cursos" value="<?= e((string) $modelo['cursos']) ?>" placeholder="Todos os cursos">
                </div>
            </div>
            <label class="check-inline espaco-baixo"><input type="checkbox" name="padrao" value="1" <?= $modelo['padrao'] ? 'checked' : '' ?>> Modelo padrão (usado quando o curso não tem modelo próprio)</label>

            <h2 class="espaco-topo">De onde vem cada campo</h2>
            <p class="texto-pequeno">Os dados do aluno já vêm ligados. Para os demais, escolha um <strong>texto fixo</strong> (igual em todos os certificados) ou uma <strong>coluna da planilha</strong> (ex.: POLO, LOCAL).</p>
            <?php $tabelaMapa($campos, $mapa, $exemplos, $visual); ?>
            <div class="acoes-form">
                <button type="submit" class="btn btn-primario"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Salvar modelo</span></button>
                <a class="btn btn-claro" href="<?= e(url('admin/emissao.php')) ?>"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>Ir para a emissão</span></a>
            </div>
        </section>
    </form>

    <div class="grade-2">
        <?php if ($visual): ?>
            <section class="card card-assinatura">
                <h2>Assinatura, carimbo ou selo</h2>
                <p class="texto-pequeno">Envie a assinatura escaneada ou fotografada. O sistema tira o fundo branco do papel, corta as sobras e coloca a imagem sobre a linha de assinatura. Depois é só ajustar no editor.</p>
                <form method="post" enctype="multipart/form-data" data-carregando>
                    <?= csrf_campo() ?><input type="hidden" name="acao" value="imagem">
                    <div class="grade-campos">
                        <div class="campo">
                            <label for="i-pagina">Página</label>
                            <select id="i-pagina" name="pagina">
                                <?php foreach ($layout['paginas'] as $i => $pg): ?><option value="<?= $i ?>" <?= $i === $dadosEditor['pagina'] ? 'selected' : '' ?>>Página <?= $i + 1 ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo"><label for="i-rotulo">Descrição</label><input type="text" id="i-rotulo" name="rotulo" maxlength="60" placeholder="Ex.: Assinatura Juliana"></div>
                        <div class="campo campo-largo"><label for="i-arq">Imagem (PNG ou JPG)</label><input type="file" id="i-arq" name="imagem" accept=".png,.jpg,.jpeg,image/png,image/jpeg" required></div>
                    </div>
                    <label class="check-inline espaco-baixo"><input type="checkbox" name="remover_fundo" value="1" checked> Remover o fundo branco do papel</label>
                    <button type="submit" class="btn btn-destaque">
                        <i class="fa-solid fa-signature" aria-hidden="true"></i>
                        <span>Incluir assinatura</span>
                    </button>
                </form>
                <p class="texto-pequeno espaco-topo">Dica: fotografe a assinatura em papel branco, com caneta azul ou preta e boa luz. Uma imagem PNG com fundo transparente também funciona.</p>
            </section>
            <section class="card">
                <h2>Imagem de fundo</h2>
                <p class="texto-pequeno">Troque a arte de uma página ou acrescente uma página nova (ex.: conteúdo programático). JPG ou PNG.</p>
                <form method="post" enctype="multipart/form-data" data-carregando class="form-fundo">
                    <?= csrf_campo() ?><input type="hidden" name="acao" value="fundo">
                    <div class="grade-campos">
                        <div class="campo">
                            <label for="f-pagina">Página</label>
                            <select id="f-pagina" name="pagina">
                                <?php foreach ($layout['paginas'] as $i => $pg): ?><option value="<?= $i ?>" <?= $i === $dadosEditor['pagina'] ? 'selected' : '' ?>>Trocar a página <?= $i + 1 ?></option><?php endforeach; ?>
                                <?php if (count($layout['paginas']) < 10): ?><option value="<?= count($layout['paginas']) ?>">Adicionar página <?= count($layout['paginas']) + 1 ?></option><?php endif; ?>
                            </select>
                        </div>
                        <div class="campo"><label for="f-arq">Imagem</label><input type="file" id="f-arq" name="fundo" accept=".jpg,.jpeg,.png" required></div>
                    </div>
                    <button type="submit" class="btn btn-secundario"><i class="fa-solid fa-image" aria-hidden="true"></i><span>Enviar imagem</span></button>
                </form>
            </section>
        <?php else: ?>
            <section class="card">
                <h2>Substituir o arquivo do Word</h2>
                <p class="texto-pequeno">Alterou o layout? Envie a nova versão: o mapeamento dos campos é mantido.</p>
                <form method="post" enctype="multipart/form-data" data-carregando>
                    <?= csrf_campo() ?><input type="hidden" name="acao" value="substituir">
                    <div class="campo"><input type="file" name="modelo" accept=".docx" required aria-label="Novo arquivo .docx"></div>
                    <button type="submit" class="btn btn-secundario"><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i><span>Substituir arquivo</span></button>
                </form>
            </section>
        <?php endif; ?>
        <section class="card zona-perigo">
            <div><h2>Excluir modelo</h2><p class="texto-pequeno">Os PDFs já gerados continuam na pasta.</p></div>
            <form method="post" data-confirmar="Excluir o modelo “<?= e($modelo['nome']) ?>”?">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="excluir">
                <button type="submit" class="btn btn-perigo"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>Excluir</span></button>
            </form>
        </section>
    </div>
    <datalist id="lista-cursos"><?php foreach ($cursos as $c): ?><option value="<?= e($c['codigo']) ?>"><?= e($c['nome']) ?></option><?php endforeach; ?></datalist>
<?php endif; ?>
<?php require BASE_PATH . '/includes/footer.php'; ?>
