<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();

$relatorio = $_SESSION['ultimo_relatorio_importacao'] ?? null;
unset($_SESSION['ultimo_relatorio_importacao']);

if (metodo_post()) {
    exigir_csrf();
    $arq = $_FILES['planilha'] ?? null;
    $maxBytes = (int) config('admin.upload_max_mb') * 1024 * 1024;

    try {
        if (!$arq || !is_array($arq) || ($arq['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Selecione um arquivo CSV válido.');
        }
        if (!is_uploaded_file($arq['tmp_name'])) {
            throw new RuntimeException('Upload inválido.');
        }
        if ($arq['size'] <= 0 || $arq['size'] > $maxBytes) {
            throw new RuntimeException('O arquivo deve ter no máximo ' . config('admin.upload_max_mb') . ' MB.');
        }
        if (strtolower(pathinfo((string) $arq['name'], PATHINFO_EXTENSION)) !== 'csv') {
            throw new RuntimeException('Envie um arquivo com extensão .csv (no Excel: Salvar como › CSV UTF-8 ou CSV separado por ponto e vírgula).');
        }
        // Um CSV é texto puro: recusa binários (planilhas .xlsx renomeadas, executáveis, imagens etc.).
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($arq['tmp_name']);
        $amostra = (string) file_get_contents($arq['tmp_name'], false, null, 0, 8192);
        $mimeTexto = str_starts_with($mime, 'text/') || in_array($mime, ['application/csv', 'application/vnd.ms-excel'], true);
        if (!$mimeTexto || str_contains($amostra, "\0")) {
            throw new RuntimeException('O conteúdo do arquivo não é um CSV de texto (tipo detectado: ' . $mime . '). No Excel, use Salvar como › CSV.');
        }

        $rel = importar_csv($arq['tmp_name']);
        auditar('importacao_csv', sprintf('Arquivo %s: %d inseridos, %d atualizados, %d ignorados',
            mb_substr(basename((string) $arq['name']), 0, 120), $rel['inseridos'], $rel['atualizados'], $rel['ignorados']));
        $_SESSION['ultimo_relatorio_importacao'] = $rel;
        flash($rel['ignorados'] ? 'aviso' : 'sucesso', sprintf('Importação concluída: %d novo(s), %d atualizado(s), %d linha(s) ignorada(s).',
            $rel['inseridos'], $rel['atualizados'], $rel['ignorados']));
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(url('admin/importar.php'));
}

$titulo = 'Importar planilha';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1>Importar planilha de participantes</h1>
        <p>Cadastre ou atualize participantes para associá-los aos PDFs da pasta de certificados.</p>
    </div>
</div>

<?php if ($relatorio && $relatorio['erros']): ?>
    <section class="card">
        <h2>Linhas ignoradas</h2>
        <ul class="lista-erros">
            <?php foreach ($relatorio['erros'] as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($relatorio && ($relatorio['inseridos'] || $relatorio['atualizados'])): ?>
    <div class="alerta alerta-info" role="status"><span class="alerta-icone" aria-hidden="true">i</span>
        <p>Próximo passo: <a href="<?= e(url('admin/sincronizar.php')) ?>">sincronize a pasta de certificados</a> para vincular os PDFs aos participantes importados.</p>
    </div>
<?php endif; ?>

<div class="grade-2">
    <section class="card">
        <h2>Enviar arquivo CSV</h2>
        <form method="post" enctype="multipart/form-data" data-carregando>
            <?= csrf_campo() ?>
            <div class="campo">
                <label for="planilha">Planilha (.csv, até <?= (int) config('admin.upload_max_mb') ?> MB)</label>
                <input type="file" id="planilha" name="planilha" accept=".csv,text/csv" required>
                <p class="ajuda">Separador ponto e vírgula (;) ou vírgula. Datas no formato dd/mm/aaaa.</p>
            </div>
            <button type="submit" class="btn btn-primario"><i class="fa-solid fa-file-import" aria-hidden="true"></i><span>Importar planilha</span></button>
        </form>
    </section>

    <section class="card">
        <h2>Formato esperado</h2>
        <p class="texto-pequeno">Primeira linha com os cabeçalhos (a ordem não importa):</p>
        <pre class="codigo-bloco">nome_aluno;cpf;email;matricula;curso;turma;
carga_horaria;data_inicio;data_conclusao;empresa</pre>
        <ul class="texto-pequeno lista-formato">
            <li><strong>Obrigatórios:</strong> <code>nome_aluno</code>, <code>curso</code> e pelo menos <code>cpf</code> ou <code>email</code>. O e-mail é necessário para o envio do código de confirmação.</li>
            <li><strong>Opcionais:</strong> <code>turma</code> (ex.: 2026-11-A), <code>nome_curso</code> (nome por extenso do curso), <code>data_emissao</code> (se vazia, usa a data de conclusão), <code>arquivo_pdf</code> (nome exato do arquivo PDF na pasta — garante a associação), <code>status</code> (ativo/inativo).</li>
            <li>Um participante é identificado por <strong>CPF + curso + turma</strong> (ou e-mail, sem CPF): reimportar atualiza o registro sem duplicar, e a mesma pessoa pode ter o mesmo curso em turmas diferentes.</li>
            <li>Planilhas grandes (dezenas de milhares de linhas) são aceitas; a importação é feita de uma vez só — se houver erro grave, nada é gravado.</li>
            <li>Colunas extras, como <code>telefone</code>, são ignoradas e não são armazenadas (minimização de dados — LGPD).</li>
        </ul>
    </section>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
