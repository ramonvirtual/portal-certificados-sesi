<?php
/**
 * Exportação do relatório de certificados em CSV (compatível com Excel).
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
exigir_admin();

$q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
$status = (string) ($_GET['status'] ?? '');
$arquivo = (string) ($_GET['arquivo'] ?? '');
$curso = trim(mb_substr((string) ($_GET['curso'] ?? ''), 0, 255));
$turma = trim(mb_substr((string) ($_GET['turma'] ?? ''), 0, 100));
[$where, $params] = filtro_certificados($q, $status, $arquivo, $curso, $turma);

// Leitura em fluxo: exporta dezenas de milhares de linhas sem carregar tudo na memória.
@set_time_limit(300);
db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

$st = db()->prepare("SELECT c.id, c.nome, c.cpf, c.email, c.matricula, c.curso, COALESCE(cu.nome, c.curso) AS curso_nome, c.turma,
                            c.carga_horaria, c.empresa, c.polo, c.local, c.data_inicio, c.data_conclusao, c.data_emissao, c.status,
                            c.arquivo_caminho AS nome_arquivo, (c.arquivo_caminho IS NOT NULL) AS pdf_vinculado, c.created_at, c.updated_at
                       FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                       {$where} ORDER BY c.nome, c.id");
auditar('exportacao_csv', 'Filtros: ' . json_encode(['q' => $q, 'status' => $status, 'arquivo' => $arquivo, 'curso' => $curso, 'turma' => $turma], JSON_UNESCAPED_UNICODE));
$st->execute($params);



/** Evita injeção de fórmulas ao abrir o CSV no Excel/LibreOffice. */
$seguro = static function (mixed $v): string {
    $v = (string) ($v ?? '');
    return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
};

$nome = 'relatorio_certificados_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nome . '"');
header('Cache-Control: no-store');

$saida = fopen('php://output', 'wb');
fwrite($saida, "\xEF\xBB\xBF");
fputcsv($saida, ['ID', 'Nome', 'CPF', 'E-mail', 'Matrícula', 'Código do curso', 'Curso', 'Turma', 'Carga horária', 'Empresa', 'Polo', 'Local',
    'Data início', 'Data conclusão', 'Data emissão', 'Situação', 'PDF vinculado', 'Arquivo na pasta', 'Cadastrado em', 'Atualizado em'], ';', '"', '');
while ($l = $st->fetch()) {
    fputcsv($saida, array_map($seguro, [
        $l['id'], $l['nome'], cpf_formatar($l['cpf']), $l['email'], $l['matricula'], $l['curso'], $l['curso_nome'], $l['turma'],
        $l['carga_horaria'], $l['empresa'], $l['polo'], $l['local'], data_br($l['data_inicio']), data_br($l['data_conclusao']), data_br($l['data_emissao']),
        $l['status'], $l['pdf_vinculado'] ? 'sim' : 'não', $l['nome_arquivo'], data_hora_br($l['created_at']), data_hora_br($l['updated_at']),
    ]), ';', '"', '');
}
fclose($saida);
exit;
