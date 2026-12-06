<?php
/**
 * Validação de autenticidade dos certificados.
 *
 * Cada certificado (linha da tabela certificados) recebe um código único e permanente, por exemplo
 * RSC-SESI-2026-A8F92C71B5D3, gerado com random_bytes (sem CPF, e-mail ou números sequenciais).
 * O código e um QR Code com o endereço público de validação são impressos no PDF; depois da gravação,
 * o SHA-256 do arquivo é guardado para conferir a integridade do documento.
 *
 * Configuração centralizada: tabela configuracoes (chaves validacao.*), editável em Painel › Validação ›
 * Configurações, com os valores do .env como padrão. O endereço público não é gravado em cada certificado:
 * vem sempre de validacao_url_base(), então mudar de domínio não exige atualizar registros.
 */
declare(strict_types=1);

require_once __DIR__ . '/qrcode.php';

/** Imagem especial do modelo: o selo de validação (código + QR Code), desenhado na geração do PDF. */
const IMAGEM_SELO_VALIDACAO = '{SELO_VALIDACAO}';

const VALIDACAO_RESULTADOS = [
    'valido'          => 'Válido',
    'cancelado'       => 'Cancelado',
    'nao_encontrado'  => 'Não encontrado',
    'invalido'        => 'Código mal formado',
];

/** Configurações (padrões do .env; o painel pode alterar). */
function validacao_config(string $chave): mixed
{
    static $salvas = null;
    $padroes = [
        'ativa'            => env_bool('VALIDACAO_ATIVA', true),
        'qrcode'           => env_bool('VALIDACAO_QRCODE', true),
        'url'              => (string) env('VALIDACAO_URL', ''),
        'prefixo'          => (string) env('VALIDACAO_PREFIXO', 'RSC-SESI'),
        'download_publico' => env_bool('VALIDACAO_DOWNLOAD_PUBLICO', true),
        'instituicao'      => (string) env('VALIDACAO_INSTITUICAO', 'SESI — Serviço Social da Indústria'),
        'texto'            => (string) env('VALIDACAO_TEXTO', 'Escola SESI de Gestão em Segurança e Saúde no Trabalho'),
        'limite_ip'        => env_int('VALIDACAO_LIMITE_IP', 30),
        'janela_min'       => env_int('VALIDACAO_JANELA_MINUTOS', 15),
        'retencao_dias'    => env_int('VALIDACAO_RETENCAO_DIAS', 365),
    ];
    if (!array_key_exists($chave, $padroes)) {
        throw new InvalidArgumentException('Configuração de validação desconhecida: ' . $chave);
    }
    if ($salvas === null) {
        $salvas = [];
        try {
            $st = db()->query("SELECT chave, valor FROM configuracoes WHERE chave LIKE 'validacao.%'");
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
                $salvas[substr((string) $k, 10)] = (string) $v;
            }
        } catch (Throwable) {
            $salvas = [];
        }
    }
    if (!array_key_exists($chave, $salvas)) {
        return $padroes[$chave];
    }
    $v = $salvas[$chave];
    return match (true) {
        is_bool($padroes[$chave]) => $v === '1',
        is_int($padroes[$chave])  => (int) $v,
        default                   => $v,
    };
}

/** Endereço público da página de validação, sem o código (ex.: https://certificados.sesi.org.br/validar.php). */
function validacao_url_base(): string
{
    $u = trim((string) validacao_config('url'));
    if ($u === '') {
        $u = url_absoluta('validar.php');   // APP_URL (recomendado) ou o endereço da requisição atual
    }
    return $u;
}

/** Endereço completo de validação de um código (o que vai no QR Code). */
function validacao_url(string $codigo): string
{
    $b = validacao_url_base();
    return $b . (str_contains($b, '?') ? '&' : '?') . 'codigo=' . rawurlencode($codigo);
}

/** Prefixo dos códigos: letras, números e hífen, em maiúsculas. */
function validacao_prefixo(): string
{
    $p = strtoupper(preg_replace('/[^A-Za-z0-9-]+/', '', (string) validacao_config('prefixo')) ?? '');
    return trim($p, '-') !== '' ? trim($p, '-') : 'SESI';
}

/**
 * Gera um código de validação criptograficamente seguro: PREFIXO-ANO-12 dígitos hexadecimais (48 bits aleatórios).
 * Não usa dados pessoais nem números sequenciais.
 */
function gerarCodigoValidacao(): string
{
    return validacao_prefixo() . '-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(6)));
}

/** Normaliza o código digitado (espaços, minúsculas). Retorna null se não tiver o formato de um código. */
function validacao_normalizar_codigo(string $bruto): ?string
{
    $c = strtoupper(preg_replace('/\s+/', '', trim($bruto)) ?? '');
    $c = strtr($c, ['–' => '-', '—' => '-', '_' => '-']);
    if (strlen($c) < 10 || strlen($c) > 40 || !preg_match('/^[A-Z0-9]+(?:-[A-Z0-9]+)*-\d{4}-[A-F0-9]{12}$/', $c)) {
        return null;
    }
    return $c;
}

/**
 * Garante que o certificado tenha um código. Permanente: se já existe, devolve o mesmo (não muda em novos
 * downloads nem em nova geração do PDF). Em caso de colisão (índice UNIQUE), gera outro automaticamente.
 */
function validacao_garantir_codigo(int $certificadoId): string
{
    $pdo = db();
    $st = $pdo->prepare('SELECT codigo_validacao FROM certificados WHERE id = ?');
    $st->execute([$certificadoId]);
    $atual = $st->fetchColumn();
    if ($atual === false) {
        throw new RuntimeException('Certificado não encontrado.');
    }
    if (is_string($atual) && $atual !== '') {
        return $atual;
    }
    for ($tentativa = 0; $tentativa < 8; $tentativa++) {
        $codigo = gerarCodigoValidacao();
        $existe = $pdo->prepare('SELECT 1 FROM certificados WHERE codigo_validacao = ?');
        $existe->execute([$codigo]);
        if ($existe->fetchColumn()) {
            continue;
        }
        try {
            $up = $pdo->prepare('UPDATE certificados SET codigo_validacao = ?, data_validacao = NOW() WHERE id = ? AND codigo_validacao IS NULL');
            $up->execute([$codigo, $certificadoId]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {   // duplicidade: tenta outro código
                continue;
            }
            throw $e;
        }
        if ($up->rowCount() === 1) {
            validacao_evento($certificadoId, 'codigo_gerado', null, $codigo);
            return $codigo;
        }
        // Outra requisição gravou o código ao mesmo tempo: usa o dela
        $st->execute([$certificadoId]);
        $atual = $st->fetchColumn();
        if (is_string($atual) && $atual !== '') {
            return $atual;
        }
    }
    throw new RuntimeException('Não foi possível gerar um código de validação único. Tente novamente.');
}

/** Registra o PDF recém-gravado: SHA-256 do arquivo final e se ele já traz o código/QR Code. */
function validacao_registrar_pdf(int $certificadoId, string $conteudoPdf, bool $comSelo): void
{
    db()->prepare('UPDATE certificados SET hash_pdf = ?, hash_em = NOW(), validacao_no_pdf = ? WHERE id = ?')
        ->execute([hash('sha256', $conteudoPdf), $comSelo ? 1 : 0, $certificadoId]);
    if ($comSelo) {
        validacao_evento($certificadoId, 'pdf_emitido', null, 'PDF com código e QR Code');
    }
}

/**
 * Recalcula o hash a partir do arquivo na pasta (PDF associado pela sincronização, enviado manualmente ou anterior
 * à validação). Esses PDFs não trazem o QR Code: validacao_no_pdf = 0 até serem reemitidos.
 */
function validacao_hash_atualizar(int $certificadoId): void
{
    try {
        $st = db()->prepare('SELECT arquivo_caminho FROM certificados WHERE id = ?');
        $st->execute([$certificadoId]);
        $rel = $st->fetchColumn();
        $hash = null;
        if (is_string($rel) && $rel !== '') {
            $arq = certificados_repositorio()->arquivoValidado($rel);
            $hash = @hash_file('sha256', $arq['caminho']) ?: null;
        }
        db()->prepare('UPDATE certificados SET hash_pdf = ?, hash_em = IF(? IS NULL, NULL, NOW()), validacao_no_pdf = 0 WHERE id = ?')
            ->execute([$hash, $hash, $certificadoId]);
    } catch (Throwable $e) {
        registrar_log('aviso', "Validação: hash do certificado #{$certificadoId} não calculado — " . $e->getMessage());
    }
}

/**
 * Certificados anteriores à validação: gera os códigos que faltam e registra o hash dos PDFs existentes,
 * sem alterar os arquivos. Processa em lotes (chame de novo até 'restantes' = 0).
 */
function validacao_migrar_antigos(int $limite = 500): array
{
    $pdo = db();
    $ids = $pdo->query('SELECT id FROM certificados WHERE codigo_validacao IS NULL ORDER BY id LIMIT ' . max(1, min(5000, $limite)))->fetchAll(PDO::FETCH_COLUMN);
    $codigos = 0;
    foreach ($ids as $id) {
        validacao_garantir_codigo((int) $id);
        $codigos++;
    }
    $semHash = $pdo->query('SELECT id FROM certificados WHERE hash_pdf IS NULL AND arquivo_caminho IS NOT NULL ORDER BY id LIMIT ' . max(1, min(5000, $limite)))->fetchAll(PDO::FETCH_COLUMN);
    $hashes = 0;
    foreach ($semHash as $id) {
        validacao_hash_atualizar((int) $id);
        $hashes++;
    }
    $rest = (int) $pdo->query('SELECT COUNT(*) FROM certificados WHERE codigo_validacao IS NULL')->fetchColumn();
    return ['codigos' => $codigos, 'hashes' => $hashes, 'restantes' => $rest];
}

/** Linha do histórico de cada certificado (código gerado, PDF emitido, cancelado, reativado). */
function validacao_evento(int $certificadoId, string $acao, ?int $adminId, ?string $detalhe = null): void
{
    try {
        db()->prepare('INSERT INTO validacao_eventos (certificado_id, acao, detalhe, admin_id) VALUES (?, ?, ?, ?)')
            ->execute([$certificadoId, $acao, $detalhe !== null ? mb_substr($detalhe, 0, 500) : null, $adminId ?? ($_SESSION['admin']['id'] ?? null)]);
    } catch (Throwable $e) {
        registrar_log('aviso', 'Validação: evento não registrado — ' . $e->getMessage());
    }
}

/** Dados do selo impresso no PDF. */
function validacao_selo(string $codigo): array
{
    $base = validacao_url_base();
    return [
        'codigo'   => $codigo,
        'url'      => validacao_url($codigo),
        'exibicao' => preg_replace('#^https?://#i', '', $base),
        'qrcode'   => (bool) validacao_config('qrcode'),
    ];
}

/** Busca o certificado pelo código (com o nome do curso e a instituição para exibir). */
function validacao_buscar(string $codigo): ?array
{
    $st = db()->prepare("SELECT c.*, COALESCE(cu.nome, c.curso) AS curso_nome
                           FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                          WHERE c.codigo_validacao = ?");
    $st->execute([$codigo]);
    return $st->fetch() ?: null;
}

/**
 * Integridade do PDF guardado na pasta: compara o SHA-256 atual com o registrado na emissão.
 * Isto prova que o arquivo ORIGINAL do portal não mudou; não prova nada sobre uma cópia apresentada por alguém
 * (para isso há a conferência do arquivo na página de validação, que compara o hash da cópia).
 */
function validacao_integridade(array $c): string
{
    if (empty($c['hash_pdf'])) {
        return 'sem_registro';
    }
    if (empty($c['arquivo_caminho'])) {
        return 'indisponivel';
    }
    try {
        $arq = certificados_repositorio()->arquivoValidado((string) $c['arquivo_caminho']);
        return hash_equals((string) $c['hash_pdf'], (string) hash_file('sha256', $arq['caminho'])) ? 'confirmada' : 'divergente';
    } catch (Throwable) {
        return 'indisponivel';
    }
}

/**
 * Consulta pública. Só é VÁLIDO o certificado que existe, tem o código informado, está ativo no portal
 * e não foi cancelado. Registra a consulta (código, data e resultado — sem IP) e limita tentativas por IP.
 * @return array{resultado:string,certificado:?array,codigo:string}
 */
function validacao_consultar(string $bruto, string $origem = 'digitado'): array
{
    $origem = $origem === 'qrcode' ? 'qrcode' : 'digitado';
    $janela = max(1, (int) validacao_config('janela_min')) * 60;
    if (limite_registrar('validacao_ip', ip_cliente(), max(3, (int) validacao_config('limite_ip')), $janela)) {
        return ['resultado' => 'limite', 'certificado' => null, 'codigo' => ''];
    }
    $codigo = validacao_normalizar_codigo($bruto);
    if ($codigo === null) {
        validacao_registrar_consulta(mb_substr(strtoupper(trim($bruto)), 0, 40), null, 'invalido', $origem);
        return ['resultado' => 'invalido', 'certificado' => null, 'codigo' => ''];
    }
    $c = validacao_buscar($codigo);
    if (!$c || $c['status'] !== 'ativo') {
        // Inativo no portal = não divulgado: mesma resposta de "não encontrado" (não revela o cadastro)
        validacao_registrar_consulta($codigo, $c ? (int) $c['id'] : null, 'nao_encontrado', $origem);
        return ['resultado' => 'nao_encontrado', 'certificado' => null, 'codigo' => $codigo];
    }
    $res = $c['status_validacao'] === 'cancelado' ? 'cancelado' : 'valido';
    validacao_registrar_consulta($codigo, (int) $c['id'], $res, $origem);
    return ['resultado' => $res, 'certificado' => $c, 'codigo' => $codigo];
}

function validacao_registrar_consulta(string $codigo, ?int $certificadoId, string $resultado, string $origem): void
{
    try {
        db()->prepare('INSERT INTO validacao_consultas (codigo, certificado_id, resultado, origem) VALUES (?, ?, ?, ?)')
            ->execute([$codigo !== '' ? $codigo : '(vazio)', $certificadoId, $resultado, $origem]);
    } catch (Throwable $e) {
        registrar_log('aviso', 'Validação: consulta não registrada — ' . $e->getMessage());
    }
}

/** Cancela (não exclui): o certificado deixa de ser válido na consulta pública e o download público é bloqueado. */
function validacao_cancelar(int $id, string $motivo, int $adminId): void
{
    $motivo = trim(preg_replace('/\s+/', ' ', $motivo) ?? '');
    if (mb_strlen($motivo) < 5) {
        throw new ValidacaoException(['motivo' => 'Informe o motivo do cancelamento (pelo menos 5 caracteres).']);
    }
    $motivo = mb_substr($motivo, 0, 500);
    validacao_garantir_codigo($id);
    $st = db()->prepare("UPDATE certificados SET status_validacao = 'cancelado', cancelado_em = NOW(), cancelado_por = ?, cancelamento_motivo = ?
                          WHERE id = ? AND status_validacao <> 'cancelado'");
    $st->execute([$adminId, $motivo, $id]);
    if ($st->rowCount() !== 1) {
        throw new ValidacaoException(['motivo' => 'Este certificado já está cancelado.']);
    }
    validacao_evento($id, 'cancelado', $adminId, $motivo);
    auditar('certificado_cancelado', "Certificado #{$id} cancelado. Motivo: {$motivo}");
}

/** Desfaz um cancelamento feito por engano (também registrado). */
function validacao_reativar(int $id, string $motivo, int $adminId): void
{
    $motivo = trim(preg_replace('/\s+/', ' ', $motivo) ?? '');
    if (mb_strlen($motivo) < 5) {
        throw new ValidacaoException(['motivo' => 'Informe o motivo da reativação (pelo menos 5 caracteres).']);
    }
    $motivo = mb_substr($motivo, 0, 500);
    $st = db()->prepare("UPDATE certificados SET status_validacao = 'valido', cancelado_em = NULL, cancelado_por = NULL, cancelamento_motivo = NULL
                          WHERE id = ? AND status_validacao = 'cancelado'");
    $st->execute([$id]);
    if ($st->rowCount() !== 1) {
        throw new ValidacaoException(['motivo' => 'Este certificado não está cancelado.']);
    }
    validacao_evento($id, 'reativado', $adminId, $motivo);
    auditar('certificado_reativado', "Certificado #{$id} reativado. Motivo: {$motivo}");
}

/** Lista para o painel, com filtros e paginação. */
function validacao_listar(array $f, int $pagina = 1, int $porPagina = 25): array
{
    $onde = ['1=1'];
    $p = [];
    if (($f['q'] ?? '') !== '') {
        $q = mb_substr(trim((string) $f['q']), 0, 100);
        $onde[] = '(c.nome LIKE ? OR c.codigo_validacao LIKE ? OR c.curso LIKE ? OR cu.nome LIKE ?)';
        $like = '%' . strtr($q, ['%' => '\%', '_' => '\_']) . '%';
        array_push($p, $like, '%' . strtoupper(strtr($q, ['%' => '\%', '_' => '\_'])) . '%', $like, $like);
    }
    if (($f['curso'] ?? '') !== '') {
        $onde[] = 'c.curso = ?';
        $p[] = (string) $f['curso'];
    }
    if (($f['turma'] ?? '') !== '') {
        $onde[] = 'c.turma = ?';
        $p[] = (string) $f['turma'];
    }
    if (($f['de'] ?? '') !== '' && ($d = data_para_sql((string) $f['de']))) {
        $onde[] = 'COALESCE(c.data_emissao, c.data_conclusao, DATE(c.gerado_em)) >= ?';
        $p[] = $d;
    }
    if (($f['ate'] ?? '') !== '' && ($d = data_para_sql((string) $f['ate']))) {
        $onde[] = 'COALESCE(c.data_emissao, c.data_conclusao, DATE(c.gerado_em)) <= ?';
        $p[] = $d;
    }
    $situacoes = [
        'valido'      => "c.status_validacao = 'valido' AND c.codigo_validacao IS NOT NULL AND c.status = 'ativo'",
        'cancelado'   => "c.status_validacao = 'cancelado'",
        'sem_codigo'  => 'c.codigo_validacao IS NULL',
        'pdf_antigo'  => "c.arquivo_caminho IS NOT NULL AND c.validacao_no_pdf = 0",
        'inativo'     => "c.status = 'inativo'",
    ];
    if (isset($situacoes[$f['situacao'] ?? ''])) {
        $onde[] = $situacoes[$f['situacao']];
    }
    $where = implode(' AND ', $onde);
    $sqlBase = "FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso WHERE {$where}";
    $st = db()->prepare("SELECT COUNT(*) {$sqlBase}");
    $st->execute($p);
    $total = (int) $st->fetchColumn();
    $pagina = max(1, $pagina);
    $st = db()->prepare("SELECT c.id, c.nome, c.curso, COALESCE(cu.nome, c.curso) AS curso_nome, c.turma, c.carga_horaria, c.status,
                                c.data_emissao, c.data_conclusao, c.gerado_em, c.arquivo_caminho, c.codigo_validacao, c.data_validacao,
                                c.status_validacao, c.validacao_no_pdf, c.hash_pdf, c.cancelado_em,
                                (SELECT COUNT(*) FROM validacao_consultas vc WHERE vc.certificado_id = c.id) AS consultas
                         {$sqlBase} ORDER BY COALESCE(c.gerado_em, c.updated_at) DESC, c.id DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (int) (($pagina - 1) * $porPagina));
    $st->execute($p);
    return ['itens' => $st->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => max(1, (int) ceil($total / $porPagina))];
}

/** Indicadores do painel de validação. */
function validacao_indicadores(): array
{
    $pdo = db();
    $l = $pdo->query("SELECT COUNT(*) total,
                             SUM(codigo_validacao IS NOT NULL) com_codigo,
                             SUM(codigo_validacao IS NULL) sem_codigo,
                             SUM(status_validacao = 'cancelado') cancelados,
                             SUM(arquivo_caminho IS NOT NULL AND validacao_no_pdf = 1) com_qr,
                             SUM(arquivo_caminho IS NOT NULL AND validacao_no_pdf = 0) pdf_antigo
                        FROM certificados")->fetch();
    $c = $pdo->query("SELECT COUNT(*) total, SUM(resultado = 'valido') validas, SUM(consultado_em >= NOW() - INTERVAL 30 DAY) mes
                        FROM validacao_consultas")->fetch();
    return array_map('intval', $l) + ['consultas' => (int) $c['total'], 'consultas_validas' => (int) $c['validas'], 'consultas_mes' => (int) $c['mes']];
}

/** Histórico de consultas públicas (relatório), com filtros. */
function validacao_consultas(array $f, int $limite = 200): array
{
    $onde = ['1=1'];
    $p = [];
    if (isset(VALIDACAO_RESULTADOS[$f['resultado'] ?? ''])) {
        $onde[] = 'vc.resultado = ?';
        $p[] = $f['resultado'];
    }
    if (($f['codigo'] ?? '') !== '') {
        $onde[] = 'vc.codigo LIKE ?';
        $p[] = '%' . strtoupper(strtr(mb_substr(trim((string) $f['codigo']), 0, 40), ['%' => '\%', '_' => '\_'])) . '%';
    }
    if (!empty($f['certificado_id'])) {
        $onde[] = 'vc.certificado_id = ?';
        $p[] = (int) $f['certificado_id'];
    }
    if (($f['de'] ?? '') !== '' && ($d = data_para_sql((string) $f['de']))) {
        $onde[] = 'vc.consultado_em >= ?';
        $p[] = $d . ' 00:00:00';
    }
    if (($f['ate'] ?? '') !== '' && ($d = data_para_sql((string) $f['ate']))) {
        $onde[] = 'vc.consultado_em <= ?';
        $p[] = $d . ' 23:59:59';
    }
    $where = implode(' AND ', $onde);
    $st = db()->prepare("SELECT vc.*, c.nome FROM validacao_consultas vc LEFT JOIN certificados c ON c.id = vc.certificado_id
                          WHERE {$where} ORDER BY vc.id DESC LIMIT " . max(1, min(2000, $limite)));
    $st->execute($p);
    $itens = $st->fetchAll();
    $st = db()->prepare("SELECT vc.resultado, COUNT(*) n FROM validacao_consultas vc WHERE {$where} GROUP BY vc.resultado");
    $st->execute($p);
    $resumo = array_fill_keys(array_keys(VALIDACAO_RESULTADOS), 0);
    foreach ($st->fetchAll() as $r) {
        $resumo[$r['resultado']] = (int) $r['n'];
    }
    return ['itens' => $itens, 'resumo' => $resumo];
}

/** Política de retenção: apaga consultas públicas antigas (não guardam IP nem dados pessoais). */
function validacao_aplicar_retencao(): int
{
    $dias = max(30, (int) validacao_config('retencao_dias'));
    $st = db()->prepare('DELETE FROM validacao_consultas WHERE consultado_em < (NOW() - INTERVAL ? DAY)');
    $st->execute([$dias]);
    return $st->rowCount();
}

/** Salva as configurações de validação vindas do painel. */
function validacao_config_salvar(array $in, int $adminId): array
{
    $erros = [];
    $url = trim((string) ($in['url'] ?? ''));
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url) || str_contains($url, '<'))) {
        $erros['url'] = 'Informe o endereço completo, começando por https:// (ex.: https://certificados.sesi.org.br/validar.php).';
    } elseif ($url !== '' && em_producao() && !str_starts_with(strtolower($url), 'https://')) {
        $erros['url'] = 'Em produção, o endereço precisa usar https://.';
    }
    $prefixo = strtoupper(trim((string) ($in['prefixo'] ?? '')));
    if (!preg_match('/^[A-Z0-9]{1,10}(?:-[A-Z0-9]{1,10}){0,2}$/', $prefixo)) {
        $erros['prefixo'] = 'Use de 1 a 3 partes com letras e números, separadas por hífen (ex.: RSC-SESI).';
    }
    $inst = trim((string) ($in['instituicao'] ?? ''));
    if ($inst === '' || mb_strlen($inst) > 150) {
        $erros['instituicao'] = 'Informe o nome da instituição emissora (até 150 caracteres).';
    }
    $texto = mb_substr(trim((string) ($in['texto'] ?? '')), 0, 200);
    if ($erros) {
        throw new ValidacaoException($erros);
    }
    $valores = [
        'validacao.url' => $url,
        'validacao.prefixo' => $prefixo,
        'validacao.instituicao' => $inst,
        'validacao.texto' => $texto,
        'validacao.ativa' => !empty($in['ativa']) ? '1' : '0',
        'validacao.qrcode' => !empty($in['qrcode']) ? '1' : '0',
        'validacao.download_publico' => !empty($in['download_publico']) ? '1' : '0',
    ];
    foreach ($valores as $k => $v) {
        db()->prepare('INSERT INTO configuracoes (chave, valor, atualizado_por) VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)')->execute([$k, $v, $adminId]);
    }
    auditar('validacao_configurada', 'URL: ' . ($url ?: '(padrão do portal)') . " · prefixo {$prefixo} · QR " . $valores['validacao.qrcode'] . ' · download ' . $valores['validacao.download_publico']);
    return $valores;
}

/** Desenha o selo (QR Code + textos) no PDF, dentro da caixa do modelo (medidas em mm). */
function validacao_desenhar_selo(PdfDocumento $pdf, array $e, array $selo): void
{
    $mm = MM_PT;
    $x = (float) $e['x'];
    $y = (float) $e['y'];
    $l = (float) $e['l'];
    $a = (float) $e['a'];
    $qr = $selo['qrcode'] ? min($a, $l * 0.45) : 0.0;
    $gap = $qr > 0 ? max(1.5, $qr * 0.1) : 0;
    $larguraTexto = $l - $qr - $gap;
    $fonte = fonte_familia('Carlito');
    $tam = max(5.0, min(9.0, $a * 0.3));
    $linhas = [
        [$fonte[1], 'Valide a autenticidade deste certificado'],
        [$fonte[0], 'Código: ' . $selo['codigo']],
        [$fonte[0], 'em ' . $selo['exibicao']],
    ];
    // Diminui até caber na largura disponível
    foreach ($linhas as [$f, $t]) {
        while ($tam > 4.2 && $f->largura(pdf_winansi($t), $tam) > $larguraTexto * $mm) {
            $tam -= 0.2;
        }
    }
    $altLinha = $tam * 1.25 / $mm;
    $topo = $y + max(0, ($a - $altLinha * 3) / 2);
    $cor = [0.20, 0.27, 0.38];
    foreach ($linhas as $i => [$f, $t]) {
        $w = $f->largura(pdf_winansi($t), $tam);
        $base = ($topo + $altLinha * ($i + 0.8)) * $mm;
        $pdf->texto($f, $tam, ($x + $larguraTexto) * $mm - $w, $base, $t, $i === 1 ? [0.06, 0.25, 0.58] : $cor);
    }
    if ($qr > 0) {
        $qx = ($x + $l - $qr) * $mm;
        $qy = ($y + ($a - $qr) / 2) * $mm;
        qr_desenhar_pdf($pdf, QrCodigo::gerar($selo['url'], 'M'), $qx, $qy, $qr * $mm);
        $pdf->link($qx, $qy, $qr * $mm, $qr * $mm, $selo['url']);
    }
    $pdf->link($x * $mm, $y * $mm, $larguraTexto * $mm, $a * $mm, $selo['url']);
}

/** Posição padrão do selo: rodapé direito da página 1 (mm), sem cobrir as faixas e assinaturas do modelo SESI. */
function validacao_selo_padrao(array $layout): array
{
    $L = (float) $layout['pagina']['largura'];
    $A = (float) $layout['pagina']['altura'];
    return ['tipo' => 'imagem', 'arquivo' => IMAGEM_SELO_VALIDACAO, 'x' => round($L - 80, 2), 'y' => round($A - 38, 2), 'l' => 72.0, 'a' => 20.0,
        'rotulo' => 'Selo de validação (código + QR Code)'];
}

/** O layout já tem o selo em alguma página? */
function validacao_layout_tem_selo(array $layout): bool
{
    foreach ($layout['paginas'] ?? [] as $p) {
        foreach ($p['elementos'] ?? [] as $e) {
            if (($e['tipo'] ?? '') === 'imagem' && ($e['arquivo'] ?? '') === IMAGEM_SELO_VALIDACAO) {
                return true;
            }
        }
    }
    return false;
}

/** Inclui o selo na posição padrão quando o modelo ainda não tem (modelos criados antes da validação). */
function validacao_layout_com_selo(array $layout): array
{
    if (validacao_config('ativa') && !validacao_layout_tem_selo($layout) && isset($layout['paginas'][0])) {
        $layout['paginas'][0]['elementos'][] = validacao_selo_padrao($layout);
    }
    return $layout;
}
