<?php
/**
 * Suíte de testes ponta a ponta do portal (dados 100% fictícios).
 *
 * Requisitos: PHP 8.2+ com pdo_mysql e curl, MySQL 8 (ou MariaDB 10.6+) acessível,
 * e um usuário com permissão para criar o banco "portal_certificados_teste".
 *
 * Uso:
 *   TEST_DB_SOCKET=/run/mysqld/mysqld.sock TEST_DB_USER=root php tests/executar-testes.php
 *   (ou TEST_DB_HOST / TEST_DB_PORT / TEST_DB_USER / TEST_DB_PASS)
 *
 * Os PDFs ficam em uma pasta temporária real (tests/tmp/certificados_sesi) e o e-mail é capturado
 * por um servidor SMTP de teste (tests/smtp-sink.php), que não é usado em produção.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$RAIZ = dirname(__DIR__);
$TMP = __DIR__ . '/tmp';
$PORTA = 8099;
$PORTA_INFORMATIVO = 8098;
$PORTA_SEM_BANCO = 8097;
$PORTA_SMTP = 2526;
$BANCO = 'portal_certificados_teste';
$PASTA = $TMP . '/certificados_sesi';

/* ------------------------------------------------------------------ */
/* Mini framework de asserções                                         */
/* ------------------------------------------------------------------ */
$resultados = ['ok' => 0, 'falha' => 0, 'falhas' => []];
$cenarioAtual = '';

function cenario(string $nome): void
{
    global $cenarioAtual;
    $cenarioAtual = $nome;
    echo PHP_EOL . "\033[1;34m▶ {$nome}\033[0m" . PHP_EOL;
}

function verificar(bool $condicao, string $descricao, string $detalhe = ''): void
{
    global $resultados, $cenarioAtual;
    if ($condicao) {
        $resultados['ok']++;
        echo "  \033[32m✓\033[0m {$descricao}" . PHP_EOL;
    } else {
        $resultados['falha']++;
        $resultados['falhas'][] = "[{$cenarioAtual}] {$descricao}" . ($detalhe ? " — {$detalhe}" : '');
        echo "  \033[31m✗ {$descricao}\033[0m" . ($detalhe ? "\n      " . substr($detalhe, 0, 400) : '') . PHP_EOL;
    }
}

/* ------------------------------------------------------------------ */
/* Cliente HTTP com cookies                                            */
/* ------------------------------------------------------------------ */
final class Cliente
{
    public string $jar;
    public string $csrf = '';

    public function __construct(private string $base, string $tmp)
    {
        $this->jar = tempnam($tmp, 'jar');
    }

    public function req(string $metodo, string $caminho, array $dados = [], array $cab = []): array
    {
        $ch = curl_init($this->base . $caminho);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'TestePortal/1.0',
            CURLOPT_HTTPHEADER => $cab,
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_PATH_AS_IS => true,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $temArquivo = (bool) array_filter($dados, static fn ($v) => $v instanceof CURLFile);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $temArquivo ? $dados : http_build_query($dados));
        }
        $resp = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $tamCab = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $cabecalhos = [];
        foreach (explode("\r\n", substr($resp, 0, $tamCab)) as $l) {
            if (str_contains($l, ':')) {
                [$k, $v] = explode(':', $l, 2);
                $cabecalhos[strtolower(trim($k))] = trim($v);
            }
        }
        return ['status' => $status, 'h' => $cabecalhos, 'body' => substr($resp, $tamCab)];
    }

    public function get(string $c, array $cab = []): array
    {
        return $this->req('GET', $c, [], $cab);
    }

    public function abrirPortal(): void
    {
        $r = $this->get('/');
        preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $r['body'], $m);
        $this->csrf = $m[1] ?? '';
    }

    public function api(array $dados): array
    {
        $r = $this->req('POST', '/consultar.php', $dados, ['X-CSRF-Token: ' . $this->csrf, 'Accept: application/json']);
        $r['json'] = json_decode($r['body'], true) ?? [];
        return $r;
    }

    public function csrfDaPagina(string $html): string
    {
        preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m);
        return $m[1] ?? '';
    }
}

/* ------------------------------------------------------------------ */
/* Ambiente                                                            */
/* ------------------------------------------------------------------ */
function rmrf(string $d): void
{
    if (!is_dir($d)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($d);
}

rmrf($TMP);
mkdir($TMP . '/certificados_sesi/CURSO001', 0777, true);
mkdir($TMP . '/fora_da_pasta', 0777, true);
mkdir($TMP . '/mail', 0777, true);
mkdir($TMP . '/logs', 0777, true);

$dbEnv = [
    'DB_HOST' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
    'DB_PORT' => getenv('TEST_DB_PORT') ?: '3306',
    'DB_SOCKET' => getenv('TEST_DB_SOCKET') ?: '',
    'DB_USER' => getenv('TEST_DB_USER') ?: 'root',
    'DB_PASS' => getenv('TEST_DB_PASS') ?: '',
    'DB_NAME' => $BANCO,
];

// Banco de testes criado a partir do schema oficial.
$dsn = $dbEnv['DB_SOCKET'] !== '' ? "mysql:unix_socket={$dbEnv['DB_SOCKET']}" : "mysql:host={$dbEnv['DB_HOST']};port={$dbEnv['DB_PORT']}";
$root = new PDO($dsn . ';charset=utf8mb4', $dbEnv['DB_USER'], $dbEnv['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("DROP DATABASE IF EXISTS {$BANCO}");
$root->exec(str_replace('portal_certificados_sesi', $BANCO, (string) file_get_contents($RAIZ . '/database/schema.sql')));
$root = null;

// Pasta local de certificados com arquivos de teste.
$pdfBase = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj "
    . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 842 595]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" . str_repeat('%', 150000);
const ARQ_MARCOS = 'Certificados Assédio- Empresa Exemplo - 25.11. 2026 Marcos Vinicius Prado Neto.pdf';
const ARQ_FERNANDA = 'CURSO001/Certificados Assédio- Empresa Exemplo - 01.12. 2026 Fernanda Alves Rocha.pdf';
const ARQ_CARLOS = 'Certificado CURSO001 2026001.pdf';
const ARQ_FALSO = 'Certificados Assédio - Bruno Arquivo Falso.pdf';
const ARQ_ORFAO = 'Certificados Assédio - Fulano Desconhecido.pdf';
foreach ([ARQ_MARCOS, ARQ_FERNANDA, ARQ_CARLOS, 'Certificados Assédio - Carla Inativa Souza.pdf',
          'Certificados Assédio - Pedro Sem Email Lima.pdf', ARQ_ORFAO] as $nome) {
    file_put_contents($PASTA . '/' . $nome, $pdfBase);
}
file_put_contents($PASTA . '/' . ARQ_FALSO, '<html>nao sou PDF</html>');      // extensão .pdf, conteúdo HTML
file_put_contents($PASTA . '/lista de envio.xlsx', 'PK');                      // não é PDF: ignorado
file_put_contents($PASTA . '/.oculto.pdf', $pdfBase);                          // oculto: ignorado
file_put_contents($TMP . '/fora_da_pasta/Carlos Eduardo Lima.pdf', $pdfBase);
@symlink($TMP . '/fora_da_pasta/Carlos Eduardo Lima.pdf', $PASTA . '/Atalho Carlos Eduardo Lima.pdf'); // link para fora: ignorado
file_put_contents($TMP . '/segredo.txt', 'APP_KEY=segredo');

$envBase = $dbEnv + [
    'SUPORTE_ANEXOS_PATH' => $TMP . '/anexos_suporte',
    'MODELOS_PATH' => $TMP . '/modelos',
    'EMISSAO_TEMP_PATH' => $TMP . '/emissao-temp',
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'APP_KEY' => bin2hex(random_bytes(32)),
    'APP_URL' => '',
    'CERTIFICADOS_PATH' => $PASTA,
    'MAIL_TRANSPORT' => 'smtp',
    'MAIL_HOST' => '127.0.0.1',
    'MAIL_PORT' => (string) $PORTA_SMTP,
    'MAIL_ENCRYPTION' => 'none',
    'MAIL_USERNAME' => 'usuario',
    'MAIL_PASSWORD' => 'senha',
    'MAIL_FROM_ADDRESS' => 'nao-responda@exemplo.com',
    'LOG_PATH' => $TMP . '/logs',
    'LIMITE_CONSULTAS_IP' => '12',
    'CODIGO_REENVIO_SEGUNDOS' => '1',
    'SUPORTE_EMAIL_NOTIFICACAO' => 'equipe.suporte@exemplo.com',
    'PATH' => (string) getenv('PATH'),
];

$processos = [];
function iniciar(array $cmd, array $env, string $log): void
{
    global $processos;
    $processos[] = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, $env);
}
register_shutdown_function(static function () use (&$processos) {
    foreach ($processos as $p) {
        proc_terminate($p);
    }
});

$php = PHP_BINARY;
$limites = ['-d', 'upload_max_filesize=24M', '-d', 'post_max_size=40M', '-d', 'max_file_uploads=20'];
iniciar([$php, __DIR__ . '/smtp-sink.php', (string) $PORTA_SMTP, $TMP . '/mail'], $envBase, $TMP . '/smtp.log');
iniciar([$php, ...$limites, '-S', "127.0.0.1:{$PORTA}", '-t', $RAIZ . '/public'], $envBase, $TMP . '/server.log');
iniciar([$php, ...$limites, '-S', "127.0.0.1:{$PORTA_INFORMATIVO}", '-t', $RAIZ . '/public'], ['CONSULTA_MODO_ESTRITO' => 'false'] + $envBase, $TMP . '/server2.log');
iniciar([$php, ...$limites, '-S', "127.0.0.1:{$PORTA_SEM_BANCO}", '-t', $RAIZ . '/public'],
    ['DB_SOCKET' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3999', 'DB_PASS' => 'errada'] + $envBase, $TMP . '/server3.log');
usleep(900000);

// Funções da aplicação no próprio processo de teste (mesma configuração).
foreach ($envBase as $k => $v) {
    putenv("{$k}={$v}");
}
require $RAIZ . '/includes/bootstrap.php';

$base = "http://127.0.0.1:{$PORTA}";
$prefixoEnv = implode(' ', array_map(static fn ($k, $v) => $k . '=' . escapeshellarg((string) $v), array_keys($envBase), $envBase));

function ler_codigo(string $email, string $dir, int $esperarSeg = 6): ?string
{
    $limite = microtime(true) + $esperarSeg;
    do {
        $arqs = glob($dir . '/*' . $email . '.eml') ?: [];
        if ($arqs) {
            sort($arqs);
            $ultimo = end($arqs);
            usleep(100000);
            $conteudo = (string) file_get_contents($ultimo);
            unlink($ultimo);
            if (preg_match('/Content-Type: text\/plain.*?\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+?)\r?\n--/s', $conteudo, $m)) {
                $texto = base64_decode(preg_replace('/\s+/', '', $m[1]));
                if (preg_match('/\b(\d{6})\b/', $texto, $c)) {
                    return $c[1];
                }
            }
            return null;
        }
        usleep(150000);
    } while (microtime(true) < $limite);
    return null;
}

function gerar_cpf(int $n): string
{
    $b = str_pad((string) $n, 9, '0', STR_PAD_LEFT);
    for ($t = 9; $t < 11; $t++) {
        $s = 0;
        for ($i = 0; $i < $t; $i++) {
            $s += (int) $b[$i] * (($t + 1) - $i);
        }
        $b .= ((10 * $s) % 11) % 10;
    }
    return $b;
}

/** Texto (parte text/plain) do e-mail mais recente para o destinatário. */
function ler_email(string $email, string $dir, int $esperarSeg = 6): ?string
{
    $limite = microtime(true) + $esperarSeg;
    do {
        $arqs = glob($dir . '/*' . $email . '.eml') ?: [];
        if ($arqs) {
            sort($arqs);
            $ultimo = end($arqs);
            usleep(100000);
            $conteudo = (string) file_get_contents($ultimo);
            unlink($ultimo);
            preg_match('/^Subject: (.*)$/m', $conteudo, $s);
            $assunto = isset($s[1]) ? (preg_match('/=\?UTF-8\?B\?(.*)\?=/', $s[1], $b) ? base64_decode($b[1]) : $s[1]) : '';
            if (preg_match('/Content-Type: text\/plain.*?\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+?)\r?\n--/s', $conteudo, $m)) {
                return $assunto . "\n" . base64_decode(preg_replace('/\s+/', '', $m[1]));
            }
            return $assunto;
        }
        usleep(150000);
    } while (microtime(true) < $limite);
    return null;
}

function limpar_limites(): void
{
    db()->exec('DELETE FROM limites_tentativas');
}

function emails_pendentes(string $dir): int
{
    return count(glob($dir . '/*.eml') ?: []);
}

const EMAIL_CARLOS = 'carlos.lima@exemplo.com';
const EMAIL_FERNANDA = 'fernanda.rocha@exemplo.com';
const EMAIL_MARCOS = 'marcos.prado@exemplo.com';
const EMAIL_BRUNO = 'bruno.falso@exemplo.com';
const EMAIL_ADMIN = 'admin@exemplo.com';

/* ================================================================== */
/* TESTES UNITÁRIOS                                                    */
/* ================================================================== */
cenario('Unitário — normalização e validação');
verificar(cpf_valido('529.982.247-25'), 'CPF válido com pontuação');
verificar(cpf_valido('52998224725'), 'CPF válido sem pontuação');
verificar(!cpf_valido('529.982.247-26'), 'CPF com dígito verificador errado é rejeitado');
verificar(!cpf_valido('111.111.111-11'), 'CPF com dígitos repetidos é rejeitado');
verificar(!cpf_valido('1234567890'), 'CPF com 10 dígitos é rejeitado');
verificar(email_normalizar('  Maria.Silva@EXEMPLO.com ') === 'maria.silva@exemplo.com', 'E-mail é normalizado (espaços e maiúsculas)');
verificar(nome_arquivo_certificado('João Marcos São Mateus') === 'Certificado_Joao_Marcos_Sao_Mateus_SESI.pdf', 'Nome do arquivo segue o padrão Certificado_Nome_SESI.pdf');
verificar(cpf_mascarar('52998224725') === '***.982.247-**', 'CPF é mascarado na exibição');
verificar(data_para_sql('25/11/2026') === '2026-11-25' && data_para_sql('31/02/2026') === null, 'Datas dd/mm/aaaa válidas e inválidas');
verificar(texto_normalizar('Certificados Assédio- Empresa Exemplo') === 'certificados assedio empresa exemplo', 'Texto normalizado sem acentos');

cenario('Unitário — associação de arquivos');
$cands = [
    1 => ['id' => 1, 'nome_normalizado' => 'marcos vinicius prado neto', 'cpf' => '11144477735', 'matricula' => '2026010', 'curso' => 'CURSO001', 'arquivo_esperado' => null],
    2 => ['id' => 2, 'nome_normalizado' => 'fernanda alves rocha teixeira', 'cpf' => '74321986591', 'matricula' => '2026002', 'curso' => 'CURSO001', 'arquivo_esperado' => null],
    3 => ['id' => 3, 'nome_normalizado' => 'maria souza', 'cpf' => '52998224725', 'matricula' => null, 'curso' => 'CURSO_A', 'arquivo_esperado' => 'Arquivo Especial.pdf'],
    4 => ['id' => 4, 'nome_normalizado' => 'maria souza', 'cpf' => '52998224725', 'matricula' => null, 'curso' => 'CURSO_B', 'arquivo_esperado' => null],
];
verificar(associar_arquivo('Certificados Assédio- Empresa Exemplo - 25.11. 2026 Marcos Vinicius Prado Neto.pdf', $cands)[0] === 1, 'Associa pelo nome completo no arquivo');
$r = associar_arquivo('Certificados Assédio- Empresa Exemplo - 01.12. 2026 Fernanda Alves Rocha.pdf', $cands);
verificar($r[0] === 2 && str_contains($r[1], 'similaridade'), 'Associa por similaridade (nome do cadastro mais longo que o do arquivo)', $r[1]);
verificar(associar_arquivo('arquivo especial.PDF', $cands)[0] === 3, 'Associa pelo nome de arquivo informado na planilha');
verificar(associar_arquivo('Cert 111.444.777-35.pdf', $cands)[0] === 1, 'Associa pelo CPF no nome do arquivo');
$r = associar_arquivo('Certificado Maria Souza.pdf', $cands);
verificar($r[0] === null && str_contains($r[1], 'ambígua'), 'Mesma pessoa em 2 cursos sem pista do curso → ambíguo (não associa)', $r[1]);
verificar(associar_arquivo('Certificado Maria Souza CURSO_B.pdf', $cands)[0] === 4, 'Ambiguidade resolvida pelo código do curso no nome do arquivo');
verificar(associar_arquivo('Certificado Fulano de Tal.pdf', $cands)[0] === null, 'Arquivo sem participante correspondente não é associado');
$cands2 = [
    10 => ['id' => 10, 'nome_normalizado' => 'ana lima', 'cpf' => null, 'matricula' => null, 'curso' => 'C1', 'turma' => null, 'arquivo_esperado' => null],
    11 => ['id' => 11, 'nome_normalizado' => 'ana lima souza', 'cpf' => null, 'matricula' => null, 'curso' => 'C1', 'turma' => null, 'arquivo_esperado' => null],
    12 => ['id' => 12, 'nome_normalizado' => 'joana prado', 'cpf' => null, 'matricula' => null, 'curso' => 'C1', 'turma' => 'T1', 'arquivo_esperado' => null],
    13 => ['id' => 13, 'nome_normalizado' => 'joana prado', 'cpf' => null, 'matricula' => null, 'curso' => 'C1', 'turma' => 'T2', 'arquivo_esperado' => null],
];
verificar(associar_arquivo('Certificado Ana Lima Souza.pdf', $cands2)[0] === 11, 'Prefere o nome mais longo (Ana Lima Souza, não Ana Lima)');
verificar(associar_arquivo('T2/Certificado Joana Prado.pdf', $cands2)[0] === 13, 'Mesma pessoa em 2 turmas: desempata pela turma (subpasta T2)');
$idx = indice_candidatos($cands2);
indice_remover($idx, 11);
verificar(associar_arquivo('Certificado Ana Lima Souza.pdf', $idx)[0] === 10, 'Índice ignora participante já associado');

/* ================================================================== */
/* PREPARAÇÃO: administrador, importação e sincronização via painel    */
/* ================================================================== */
cenario('Cadastro do primeiro administrador (CLI)');
$saida = shell_exec('cd ' . escapeshellarg($RAIZ) . ' && ' . $prefixoEnv . ' ADMIN_SENHA=' . escapeshellarg('SenhaForte#2026') . ' '
    . escapeshellarg($php) . ' bin/criar-admin.php "Admin Teste" ' . EMAIL_ADMIN . ' 2>&1');
verificar(str_contains((string) $saida, 'Administrador criado'), 'bin/criar-admin.php cria o administrador', (string) $saida);
$hash = db()->query("SELECT senha_hash FROM administradores WHERE email = '" . EMAIL_ADMIN . "'")->fetchColumn();
verificar(is_string($hash) && password_get_info($hash)['algo'] !== null && password_verify('SenhaForte#2026', $hash), 'Senha armazenada com password_hash()');

cenario('Acesso não autorizado ao painel administrativo');
$anon = new Cliente($base, $TMP);
$r = $anon->get('/admin/dashboard.php');
verificar($r['status'] === 303 && str_contains($r['h']['location'] ?? '', 'login.php'), 'Dashboard sem login redireciona para o login');
foreach (['certificados.php', 'sincronizar.php', 'importar.php', 'exportar.php'] as $pg) {
    $r = $anon->get('/admin/' . $pg);
    verificar($r['status'] === 303, "admin/{$pg} sem login é bloqueado");
}
$r = $anon->req('POST', '/admin/certificados.php', ['id' => 1, 'status' => 'inativo']);
verificar($r['status'] === 303 || $r['status'] === 419, 'POST administrativo sem sessão é recusado', (string) $r['status']);

$adm = new Cliente($base, $TMP);
$tok = $adm->csrfDaPagina($adm->get('/admin/login.php')['body']);
$r = $adm->req('POST', '/admin/login.php', ['_csrf' => 'invalido', 'email' => EMAIL_ADMIN, 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 419, 'Login com token CSRF inválido é recusado');
$r = $adm->req('POST', '/admin/login.php', ['_csrf' => $tok, 'email' => EMAIL_ADMIN, 'senha' => 'errada']);
verificar($r['status'] === 200 && str_contains($r['body'], 'E-mail ou senha inválidos'), 'Senha errada mostra mensagem genérica');
$r = $adm->req('POST', '/admin/login.php', ['_csrf' => $tok, 'email' => strtoupper(EMAIL_ADMIN), 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 303 && str_contains($r['h']['location'] ?? '', 'dashboard.php'), 'Login correto redireciona ao painel');
$r = $adm->get('/admin/dashboard.php');
verificar($r['status'] === 200 && str_contains($r['body'], 'Certificados cadastrados'), 'Dashboard exibe indicadores');
$tokAdm = $adm->csrfDaPagina($r['body']);

cenario('Importação da planilha CSV');
$csv = "nome_aluno;cpf;email;matricula;curso;carga_horaria;data_inicio;data_conclusao;empresa;telefone;nome_curso;status\n"
    . "Carlos Eduardo Lima;529.982.247-25;" . EMAIL_CARLOS . ";2026001;CURSO001;24;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;(71) 90000-0000;Curso de Teste em Segurança do Trabalho;\n"
    . "Fernanda Alves Rocha Teixeira;743.219.865-91; Fernanda.Rocha@EXEMPLO.com ;2026002;CURSO001;24;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;;;\n"
    . "Marcos Vinicius Prado Neto;111.444.777-35;" . EMAIL_MARCOS . ";2026003;CURSO001;2;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;;;\n"
    . "Carla Inativa Souza;390.533.447-05;carla.inativa@exemplo.com;2026004;CURSO001;2;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;;;inativo\n"
    . "Pedro Sem Email Lima;853.513.468-93;;2026005;CURSO001;2;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;;;\n"
    . "Bruno Arquivo Falso;222.333.444-05;" . EMAIL_BRUNO . ";2026006;CURSO001;2;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;;;\n"
    . "<script>alert(1)</script> Teste XSS;;xss.teste@exemplo.com;;=HYPERLINK(\"x\");2;;;;;;\n"
    . "Linha Com CPF Errado;123.456.789-00;errado@exemplo.com;;CURSO001;;;;;;;\n"
    . "Linha Sem Curso;;semcurso@exemplo.com;;;;;;;;;\n";
file_put_contents($TMP . '/import.csv', $csv);
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/import.csv', 'text/csv', 'participantes.csv')]);
$r = $adm->get('/admin/importar.php');
verificar(str_contains($r['body'], '7 novo(s)') && str_contains($r['body'], '2 linha(s) ignorada(s)'), 'Relatório: 7 inseridos, 2 ignorados');
verificar(str_contains($r['body'], 'Linha 9: CPF inválido') && str_contains($r['body'], 'Linha 10: curso vazio'), 'Linhas inválidas são detalhadas');
verificar((int) db()->query("SELECT COUNT(*) FROM certificados WHERE email = '" . EMAIL_FERNANDA . "' AND cpf = '74321986591'")->fetchColumn() === 1, 'E-mail e CPF gravados normalizados');
verificar(db()->query("SHOW COLUMNS FROM certificados LIKE 'telefone'")->fetch() === false, 'Telefone não é armazenado (minimização LGPD)');
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/import.csv', 'text/csv', 'participantes.csv')]);
verificar((int) db()->query('SELECT COUNT(*) FROM certificados')->fetchColumn() === 7, 'Reimportar a mesma planilha não duplica registros');
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($PASTA . '/' . ARQ_CARLOS, 'application/pdf', 'x.pdf')]);
verificar(str_contains($adm->get('/admin/importar.php')['body'], 'extensão .csv'), 'Arquivo que não é CSV é recusado');

cenario('Sincronização com a pasta local (painel)');
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
$r = $adm->get('/admin/sincronizar.php');
$sync = db()->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
verificar($sync['status'] === 'sucesso', 'Sincronização concluída com sucesso', (string) $sync['mensagem']);
verificar((int) $sync['arquivos_lidos'] === 7, 'Lê só os PDFs da pasta e subpastas (ignora .xlsx, ocultos e atalho para fora da pasta)', (string) $sync['arquivos_lidos']);
verificar((int) $sync['novos'] === 6 && (int) $sync['sem_correspondencia'] === 1, '6 associados e 1 sem correspondência', (string) $sync['mensagem']);
verificar(str_contains($r['body'], 'Fulano Desconhecido'), 'Arquivo sem correspondência listado no painel');
verificar(db()->query("SELECT arquivo_caminho FROM certificados WHERE cpf = '74321986591'")->fetchColumn() === ARQ_FERNANDA, 'Associação por similaridade de nome (arquivo em subpasta)');
verificar(db()->query("SELECT arquivo_caminho FROM certificados WHERE cpf = '52998224725'")->fetchColumn() === ARQ_CARLOS, 'Associação pela matrícula');
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
$sync = db()->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
verificar((int) $sync['novos'] === 0 && (int) db()->query('SELECT COUNT(*) FROM certificados WHERE arquivo_caminho IS NOT NULL')->fetchColumn() === 6, 'Segunda sincronização não duplica vínculos');
$out = shell_exec('cd ' . escapeshellarg($RAIZ) . ' && ' . $prefixoEnv . ' ' . escapeshellarg($php) . ' bin/sincronizar.php 2>&1');
verificar(str_contains((string) $out, 'OK:'), 'Sincronização agendada via CLI (bin/sincronizar.php)', (string) $out);

cenario('Proteção contra XSS, SQL Injection e injeção em CSV');
$r = $adm->get('/admin/certificados.php?q=' . urlencode('Teste XSS'));
verificar(!str_contains($r['body'], '<script>alert(1)</script>') && str_contains($r['body'], '&lt;script&gt;'), 'Nome com <script> é exibido escapado');
$r = $adm->get('/admin/exportar.php?q=' . urlencode('Teste XSS'));
verificar(str_contains($r['h']['content-type'] ?? '', 'text/csv') && str_contains($r['body'], "'=HYPERLINK"), 'Exportação CSV neutraliza fórmulas');
$r = $adm->get('/admin/certificados.php?q=' . urlencode("' OR 1=1 -- "));
verificar($r['status'] === 200 && str_contains($r['body'], 'Nenhum certificado encontrado'), 'SQL injection na pesquisa não retorna dados');

/* ================================================================== */
/* CONSULTA PÚBLICA                                                    */
/* ================================================================== */
cenario('Consulta por CPF válido + certificado encontrado');
limpar_limites();
$u = new Cliente($base, $TMP);
$u->abrirPortal();
verificar($u->csrf !== '', 'Página inicial carrega com token CSRF');
$r = $u->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '529.982.247-25']);
verificar($r['status'] === 200 && ($r['json']['etapa'] ?? '') === 'codigo', 'CPF com pontuação aceito; pede código de confirmação', $r['body']);
$codigo = ler_codigo(EMAIL_CARLOS, $TMP . '/mail');
verificar($codigo !== null, 'Código de 6 dígitos enviado ao e-mail cadastrado');
$r = $u->get('/download.php?c=' . str_repeat('a', 48));
verificar($r['status'] === 403, 'Antes de confirmar o código, não há acesso a nenhum PDF');
$r = $u->api(['acao' => 'verificar', 'codigo' => (string) $codigo]);
$j = $r['json'];
verificar(($j['ok'] ?? false) && ($j['mensagem'] ?? '') === MSG_ENCONTRADO, 'Mensagem de sucesso exibida', $r['body']);
$cert = $j['certificados'][0] ?? [];
verificar(($cert['nome'] ?? '') === 'Carlos Eduardo Lima', 'Nome completo do participante');
verificar(str_starts_with($cert['curso'] ?? '', 'Curso de Teste em Segurança do Trabalho'), 'Nome do curso por extenso', $cert['curso'] ?? '');
verificar(($cert['data_emissao'] ?? '') === '25/11/2026', 'Data de emissão');
verificar(str_starts_with($cert['situacao'] ?? '', 'Válido'), 'Situação do certificado');
verificar(($cert['cpf'] ?? '') === '***.982.247-**', 'CPF mascarado no resultado');
verificar(!str_contains($r['body'], '2026001.pdf') && !str_contains($r['body'], '"id"'), 'Resposta não expõe caminho do arquivo nem ID interno');
$tokenCarlos = $cert['token'] ?? '';
$r = $u->api(['acao' => 'verificar', 'codigo' => (string) $codigo]);
verificar(($r['json']['ok'] ?? true) === false, 'Código não pode ser reutilizado');

cenario('Download de PDF');
$r = $u->get('/download.php?c=' . $tokenCarlos);
verificar($r['status'] === 200, 'HTTP 200', (string) $r['status']);
verificar(($r['h']['content-type'] ?? '') === 'application/pdf', 'Content-Type application/pdf');
verificar(str_contains($r['h']['content-disposition'] ?? '', 'attachment; filename="Certificado_Carlos_Eduardo_Lima_SESI.pdf"'), 'Arquivo: Certificado_Carlos_Eduardo_Lima_SESI.pdf', $r['h']['content-disposition'] ?? '');
verificar(str_starts_with($r['body'], '%PDF-') && strlen($r['body']) === strlen($pdfBase), 'PDF íntegro transmitido pelo PHP (' . strlen($r['body']) . ' bytes)');
verificar(str_contains($r['h']['cache-control'] ?? '', 'no-store'), 'Sem cache do documento');

cenario('Visualização de PDF');
$r = $u->get('/visualizar.php?c=' . $tokenCarlos);
verificar($r['status'] === 200 && str_contains($r['body'], '<iframe') && str_contains($r['body'], 'Voltar à consulta') && str_contains($r['body'], 'Baixar PDF'), 'Página com visualizador, botão voltar e baixar');
$r = $u->get('/download.php?c=' . $tokenCarlos . '&modo=inline');
verificar($r['status'] === 200 && str_starts_with($r['h']['content-disposition'] ?? '', 'inline'), 'Rota protegida exibe o PDF inline');
verificar(str_contains($r['h']['content-security-policy'] ?? '', "frame-ancestors 'self'"), 'PDF só pode ser incorporado pelo próprio portal');
$r = $u->api(['acao' => 'resultado']);
verificar(($r['json']['ok'] ?? false) && count($r['json']['certificados']) === 1, 'Retorno à tela de consulta mantém o resultado da sessão');

cenario('Tentativa de download sem autorização');
$outro = new Cliente($base, $TMP);
$r = $outro->get('/download.php?c=' . $tokenCarlos);
verificar($r['status'] === 403 && !str_starts_with($r['body'], '%PDF'), 'Token válido usado em outra sessão → 403');
verificar($outro->get('/visualizar.php?c=' . $tokenCarlos)['status'] === 403, 'Visualização em outra sessão → 403');
verificar($u->get('/download.php?c=../../config/config.php')['status'] === 403, 'Token malformado → 403');
verificar($u->get('/download.php?c=' . bin2hex(random_bytes(24)))['status'] === 403, 'Token aleatório → 403');
verificar((int) db()->query("SELECT COUNT(*) FROM logs_consultas WHERE resultado = 'negado'")->fetchColumn() >= 4, 'Tentativas negadas registradas no log');

cenario('Consulta por CPF inválido');
$u2 = new Cliente($base, $TMP);
$u2->abrirPortal();
$r = $u2->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '123.456.789-00']);
verificar($r['status'] === 422 && str_contains($r['json']['mensagem'] ?? '', 'CPF inválido'), 'Dígito verificador inválido → mensagem clara');
$r = $u2->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '123.456']);
verificar($r['status'] === 422 && str_contains($r['json']['mensagem'] ?? '', '11 dígitos'), 'Quantidade de dígitos validada');
$r = $u2->api(['acao' => 'buscar', 'tipo' => 'email', 'valor' => 'nao-e-email']);
verificar($r['status'] === 422 && str_contains($r['json']['mensagem'] ?? '', 'e-mail válido'), 'Formato de e-mail validado');

cenario('Consulta por e-mail válido (maiúsculas e espaços)');
$u3 = new Cliente($base, $TMP);
$u3->abrirPortal();
$r = $u3->api(['acao' => 'buscar', 'tipo' => 'email', 'valor' => '  FERNANDA.Rocha@Exemplo.COM ']);
verificar(($r['json']['etapa'] ?? '') === 'codigo', 'E-mail normalizado e aceito');
$c = (string) ler_codigo(EMAIL_FERNANDA, $TMP . '/mail');
$r = $u3->api(['acao' => 'verificar', 'codigo' => $c === '000000' ? '111111' : '000000']);
verificar($r['status'] === 422 && str_contains($r['json']['mensagem'] ?? '', 'Restam 4'), 'Código errado informa tentativas restantes');
$r = $u3->api(['acao' => 'verificar', 'codigo' => $c]);
verificar(($r['json']['certificados'][0]['nome'] ?? '') === 'Fernanda Alves Rocha Teixeira', 'Certificado localizado pelo e-mail');

cenario('Consulta por e-mail inexistente / certificado não encontrado');
$u4 = new Cliente($base, $TMP);
$u4->abrirPortal();
$antes = emails_pendentes($TMP . '/mail');
$r = $u4->api(['acao' => 'buscar', 'tipo' => 'email', 'valor' => 'ninguem@exemplo.com']);
verificar($r['status'] === 200 && ($r['json']['mensagem'] ?? '') === MSG_CODIGO_GENERICO, 'Modo estrito: resposta idêntica à de cadastro existente (anti-enumeração)');
usleep(500000);
verificar(emails_pendentes($TMP . '/mail') === $antes, 'Nenhum e-mail é enviado para dados inexistentes');
$encerrou = false;
for ($i = 0; $i < 5; $i++) {
    $r = $u4->api(['acao' => 'verificar', 'codigo' => sprintf('%06d', random_int(0, 999999))]);
    if (($r['json']['etapa'] ?? '') === 'busca') {
        $encerrou = true;
        break;
    }
}
verificar($encerrou, 'Nenhum código é aceito e a tentativa é encerrada após 5 erros');
$inf = new Cliente("http://127.0.0.1:{$PORTA_INFORMATIVO}", $TMP);
$inf->abrirPortal();
$r = $inf->api(['acao' => 'buscar', 'tipo' => 'email', 'valor' => 'ninguem@exemplo.com']);
verificar(($r['json']['mensagem'] ?? '') === MSG_NAO_ENCONTRADO, 'Modo informativo: exibe "Não encontramos um certificado..."', $r['body']);
verificar(!str_contains($r['body'], 'Carlos') && !str_contains($r['body'], 'lima@'), 'Nenhum dado de terceiros na resposta');
$r = $inf->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '52998224725']);
verificar(str_contains($r['json']['mensagem'] ?? '', 'c**********@exemplo.com'), 'Modo informativo: e-mail de destino mascarado', $r['body']);
ler_codigo(EMAIL_CARLOS, $TMP . '/mail');

cenario('Certificado inativo');
limpar_limites();
$u5 = new Cliente($base, $TMP);
$u5->abrirPortal();
$antes = emails_pendentes($TMP . '/mail');
$r = $u5->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '390.533.447-05']);
usleep(500000);
verificar(($r['json']['mensagem'] ?? '') === MSG_CODIGO_GENERICO && emails_pendentes($TMP . '/mail') === $antes, 'Inativo: nenhum código enviado (resposta genérica)');
$r = $inf->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '390.533.447-05']);
verificar(str_contains($r['json']['mensagem'] ?? '', 'não está disponível'), 'Modo informativo: avisa que o certificado não está disponível');
$r = $inf->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '853.513.468-93']);
verificar(str_contains($r['json']['mensagem'] ?? '', 'não há e-mail'), 'Cadastro sem e-mail: CPF sozinho NUNCA libera o certificado');
$idCarlos = (int) db()->query("SELECT id FROM certificados WHERE cpf = '52998224725'")->fetchColumn();
$adm->req('POST', '/admin/certificados.php', ['_csrf' => $tokAdm, 'id' => $idCarlos, 'status' => 'inativo']);
verificar(db()->query("SELECT status FROM certificados WHERE id = {$idCarlos}")->fetchColumn() === 'inativo', 'Administrador desativa certificado');
verificar($u->get('/download.php?c=' . $tokenCarlos)['status'] === 403, 'Certificado desativado deixa de ser baixado, mesmo com sessão confirmada');
$adm->req('POST', '/admin/certificados.php', ['_csrf' => $tokAdm, 'id' => $idCarlos, 'status' => 'ativo']);
verificar(db()->query("SELECT status FROM certificados WHERE id = {$idCarlos}")->fetchColumn() === 'ativo', 'Administrador reativa certificado');

cenario('Validação de MIME type e conteúdo do arquivo');
limpar_limites();
$u6 = new Cliente($base, $TMP);
$u6->abrirPortal();
$u6->api(['acao' => 'buscar', 'tipo' => 'email', 'valor' => EMAIL_BRUNO]);
$r = $u6->api(['acao' => 'verificar', 'codigo' => (string) ler_codigo(EMAIL_BRUNO, $TMP . '/mail')]);
$tk = $r['json']['certificados'][0]['token'] ?? '';
$r = $u6->get('/download.php?c=' . $tk);
verificar($r['status'] === 422 && !str_contains($r['body'], 'nao sou PDF'), 'Arquivo sem assinatura %PDF não é entregue');

cenario('Proteção contra acesso a arquivos fora da pasta (path traversal)');
$idBruno = (int) db()->query("SELECT id FROM certificados WHERE email = '" . EMAIL_BRUNO . "'")->fetchColumn();
foreach (['../segredo.txt', '../../tests/tmp/segredo.txt', $TMP . '/segredo.txt', 'CURSO001/../../segredo.txt', 'Atalho Carlos Eduardo Lima.pdf'] as $malicioso) {
    db()->prepare('UPDATE certificados SET arquivo_caminho = ? WHERE id = ?')->execute([$malicioso, $idBruno]);
    $r = $u6->get('/download.php?c=' . $tk);
    verificar($r['status'] === 404 && !str_contains($r['body'], 'APP_KEY=segredo') && !str_starts_with($r['body'], '%PDF'), "Caminho recusado: {$malicioso}");
}
db()->prepare('UPDATE certificados SET arquivo_caminho = ? WHERE id = ?')->execute([ARQ_FALSO, $idBruno]);

cenario('Pasta de certificados inacessível');
rename($PASTA, $PASTA . '_offline');
$tkF = $u3->api(['acao' => 'resultado'])['json']['certificados'][0]['token'] ?? '';
$r = $u3->get('/download.php?c=' . $tkF);
verificar($r['status'] === 503 && str_contains($r['body'], 'temporariamente indisponível'), 'Usuário recebe mensagem amigável (503)');
verificar(!str_contains($r['body'], $TMP) && !str_contains($r['body'], 'certificados_sesi'), 'Caminho da pasta não é exposto');
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
$sync = db()->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
verificar($sync['status'] === 'erro' && str_contains((string) $sync['mensagem'], 'Não foi possível acessar a pasta'), 'Sincronização registra o erro', (string) $sync['mensagem']);
verificar((int) db()->query('SELECT COUNT(*) FROM certificados WHERE arquivo_caminho IS NOT NULL')->fetchColumn() === 6, 'Pasta inacessível não apaga vínculos existentes');
verificar(str_contains($adm->get('/admin/sincronizar.php')['body'], 'Pasta de certificados não encontrada'), 'Painel avisa que a pasta não foi encontrada');
$logApp = implode('', array_map('file_get_contents', glob($TMP . '/logs/app-*.log') ?: []));
verificar(str_contains($logApp, 'Pasta de certificados não encontrada'), 'Detalhe técnico vai apenas para o log do servidor');
rename($PASTA . '_offline', $PASTA);

cenario('Arquivo removido da pasta');
rename($PASTA . '/' . ARQ_FERNANDA, $TMP . '/fernanda-backup.pdf');
$r = $u3->get('/download.php?c=' . $tkF);
verificar($r['status'] === 404 && str_contains($r['body'], 'indisponível'), 'Download mostra "certificado indisponível" (404)');
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
$sync = db()->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
verificar($sync['status'] === 'sucesso' && (int) $sync['removidos'] === 1, 'Sincronização detecta e desvincula o arquivo removido', (string) $sync['mensagem']);
$r = $u3->api(['acao' => 'resultado']);
verificar(($r['json']['certificados'][0]['disponivel'] ?? true) === false && str_contains($r['json']['certificados'][0]['situacao'] ?? '', 'Em processamento'), 'Participante vê "em processamento" em vez de erro');

cenario('Arquivo renomeado/movido na pasta');
$novoCaminho = 'CURSO001/Certificado Carlos Eduardo Lima - reemitido.pdf';
rename($PASTA . '/' . ARQ_CARLOS, $PASTA . '/' . $novoCaminho);
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
$sync = db()->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
verificar(db()->query("SELECT arquivo_caminho FROM certificados WHERE cpf = '52998224725'")->fetchColumn() === $novoCaminho
    && (int) $sync['removidos'] === 1 && (int) $sync['novos'] === 1, 'Reassociado ao novo caminho na mesma sincronização', (string) $sync['mensagem']);
$r = $u->get('/download.php?c=' . $tokenCarlos);
verificar($r['status'] === 200 && str_starts_with($r['body'], '%PDF-'), 'Sessão já confirmada continua baixando o arquivo movido');

cenario('Pasta vazia não apaga vínculos');
rename($PASTA, $PASTA . '_cheia');
mkdir($PASTA);
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
$sync = db()->query('SELECT * FROM sincronizacoes ORDER BY id DESC LIMIT 1')->fetch();
verificar($sync['status'] === 'erro' && (int) db()->query('SELECT COUNT(*) FROM certificados WHERE arquivo_caminho IS NOT NULL')->fetchColumn() === 5, 'Pasta vazia (ex.: unidade de rede desmontada) aborta sem apagar vínculos');
rmdir($PASTA);
rename($PASTA . '_cheia', $PASTA);

cenario('Vínculo manual de arquivo sem correspondência');
$orfao = db()->query("SELECT id FROM arquivos_sem_correspondencia WHERE arquivo_caminho = '" . ARQ_ORFAO . "'")->fetchColumn();
$idXss = (int) db()->query("SELECT id FROM certificados WHERE email = 'xss.teste@exemplo.com'")->fetchColumn();
$adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'vincular', 'orfao_id' => $orfao, 'certificado_id' => $idXss]);
verificar(db()->query("SELECT arquivo_caminho FROM certificados WHERE id = {$idXss}")->fetchColumn() === ARQ_ORFAO, 'Administrador vincula PDF manualmente');

cenario('Tentativas excessivas de consulta');
limpar_limites();
$u7 = new Cliente($base, $TMP);
$u7->abrirPortal();
$bloqueado = 0;
for ($i = 1; $i <= 15; $i++) {
    $r = $u7->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => gerar_cpf(100000000 + $i)]);
    if ($r['status'] === 429) {
        $bloqueado = $i;
        break;
    }
}
verificar($bloqueado === 13, 'Bloqueio após o limite por IP (12 consultas / 15 min)', "bloqueou na tentativa {$bloqueado}");
verificar(str_contains($r['json']['mensagem'] ?? '', 'Aguarde'), 'Mensagem orienta aguardar');
limpar_limites();
$u8 = new Cliente($base, $TMP);
$u8->abrirPortal();
for ($i = 1; $i <= 4; $i++) {
    $r = $u8->api(['acao' => 'buscar', 'tipo' => 'email', 'valor' => EMAIL_MARCOS]);
}
verificar($r['status'] === 429 && str_contains($r['json']['mensagem'] ?? '', '1 hora'), 'Limite de 3 códigos por CPF/e-mail por hora');
sleep(1);
array_map('unlink', glob($TMP . '/mail/*.eml') ?: []);
limpar_limites();
$atk = new Cliente($base, $TMP);
$t = $atk->csrfDaPagina($atk->get('/admin/login.php')['body']);
for ($i = 1; $i <= 6; $i++) {
    $r = $atk->req('POST', '/admin/login.php', ['_csrf' => $t, 'email' => EMAIL_ADMIN, 'senha' => 'chute' . $i]);
}
verificar(str_contains($r['body'], 'Muitas tentativas'), 'Login administrativo bloqueado após 5 senhas erradas');
$r = $atk->req('POST', '/admin/login.php', ['_csrf' => $t, 'email' => EMAIL_ADMIN, 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 200 && str_contains($r['body'], 'Muitas tentativas'), 'Mesmo a senha correta é recusada durante o bloqueio');
limpar_limites();

cenario('Proteção CSRF na consulta pública');
$u9 = new Cliente($base, $TMP);
$u9->abrirPortal();
$r = $u9->req('POST', '/consultar.php', ['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '52998224725'], ['Accept: application/json']);
verificar($r['status'] === 419, 'Requisição sem token CSRF é recusada');
$r = $u9->req('POST', '/consultar.php', ['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '52998224725'], ['X-CSRF-Token: ' . $u9->csrf, 'Origin: https://site-malicioso.invalid', 'Accept: application/json']);
verificar($r['status'] === 419, 'Requisição de outra origem é recusada');

cenario('Falha de conexão com MySQL');
$sb = new Cliente("http://127.0.0.1:{$PORTA_SEM_BANCO}", $TMP);
$sb->abrirPortal();
$r = $sb->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '52998224725']);
verificar($r['status'] === 503 && str_contains($r['json']['mensagem'] ?? '', 'indisponível'), 'Consulta responde 503 com mensagem amigável', $r['body']);
verificar(!preg_match('/SQLSTATE|PDO|3999|errada|refused/i', $r['body']), 'Nenhuma informação técnica exposta');
$t = $sb->csrfDaPagina($sb->get('/admin/login.php')['body']);
$r = $sb->req('POST', '/admin/login.php', ['_csrf' => $t, 'email' => EMAIL_ADMIN, 'senha' => 'x']);
verificar($r['status'] === 503 && !preg_match('/SQLSTATE|PDO/i', $r['body']), 'Painel responde 503 sem detalhes técnicos');

cenario('Segurança HTTP e diretórios sensíveis');
$r = $u->get('/');
$csp = $r['h']['content-security-policy'] ?? '';
verificar(str_contains($csp, "script-src 'self'") && str_contains($csp, "object-src 'none'"), 'Content-Security-Policy restritiva');
verificar(($r['h']['x-content-type-options'] ?? '') === 'nosniff' && ($r['h']['x-frame-options'] ?? '') === 'SAMEORIGIN', 'Cabeçalhos nosniff e anti-clickjacking');
verificar(str_contains((string) file_get_contents($u->jar), '#HttpOnly_'), 'Cookie de sessão HttpOnly');
foreach (['/../.env.example', '/../config/config.php', '/../includes/functions.php', '/../database/schema.sql'] as $p) {
    $r = $u->get($p);
    verificar(!str_contains($r['body'], 'APP_KEY') && !str_contains($r['body'], '<?php') && !str_contains($r['body'], 'CREATE TABLE'), "Fora da raiz pública: {$p}");
}

cenario('Logs de auditoria e LGPD');
$logs = db()->query('SELECT tipo_consulta, resultado, ip FROM logs_consultas')->fetchAll();
verificar(count($logs) > 20, 'Consultas registradas em logs_consultas (' . count($logs) . ')');
$colunas = array_column(db()->query('SHOW COLUMNS FROM logs_consultas')->fetchAll(), 'Field');
verificar(!in_array('cpf', $colunas, true) && !in_array('email', $colunas, true), 'Log de consultas não armazena o CPF/e-mail pesquisado');
$aud = db()->query('SELECT acao FROM auditoria_admin')->fetchAll(PDO::FETCH_COLUMN);
verificar(in_array('login', $aud, true) && in_array('importacao_csv', $aud, true) && in_array('certificado_desativado', $aud, true) && in_array('exportacao_csv', $aud, true), 'Ações administrativas auditadas');
$logTec = implode('', array_map('file_get_contents', glob($TMP . '/logs/app-*.log') ?: []));
verificar(!str_contains($logTec, '529.982.247-25') && !str_contains($logTec, EMAIL_CARLOS), 'Logs técnicos não contêm CPF/e-mail em claro');
db()->exec('UPDATE logs_consultas SET criado_em = NOW() - INTERVAL 200 DAY WHERE id <= 3');
verificar(aplicar_retencao()['ips_anonimizados'] === 3, 'Retenção anonimiza IPs antigos (LOG_RETENCAO_DIAS)');
$r = $u->get('/privacidade.php');
verificar($r['status'] === 200 && str_contains($r['body'], 'LGPD'), 'Página de Política de Privacidade disponível');

cenario('Suporte — solicitação pelo participante');
limpar_limites();
array_map('unlink', glob($TMP . '/mail/*.eml') ?: []);
$sp = new Cliente($base, $TMP);
$r = $sp->get('/suporte.php?assunto=nao_encontrado');
verificar($r['status'] === 200 && str_contains($r['body'], 'Enviar solicitação') && str_contains($r['body'], 'value="nao_encontrado" checked'), 'Formulário de suporte abre com o assunto pré-selecionado');
verificar(str_contains($u->get('/')['body'], 'Não encontrou seu certificado?'), 'Página inicial tem o botão especial de suporte');
$tSp = $sp->csrfDaPagina($r['body']);
$r = $sp->req('POST', '/suporte.php', ['_csrf' => $tSp, 'assunto' => 'nao_encontrado', 'nome' => 'Ana', 'email' => 'invalido', 'cpf' => '123', 'mensagem' => 'oi']);
verificar($r['status'] === 200 && str_contains($r['body'], 'Informe seu nome completo') && str_contains($r['body'], 'e-mail válido')
    && str_contains($r['body'], 'CPF inválido') && str_contains($r['body'], 'curso ou evento') && str_contains($r['body'], 'concordar'), 'Validação dos campos com mensagens claras');
verificar(str_contains($r['body'], 'value="Ana"'), 'Dados digitados são mantidos após erro');
$r = $sp->req('POST', '/suporte.php', ['_csrf' => $tSp, 'site' => 'http://spam', 'assunto' => 'outro', 'nome' => 'Robo Spam', 'email' => 'robo@exemplo.com', 'mensagem' => 'mensagem de spam qualquer', 'consentimento' => '1']);
verificar($r['status'] === 200 && (int) db()->query('SELECT COUNT(*) FROM suporte_chamados')->fetchColumn() === 0, 'Robôs (campo armadilha) são descartados');
$r = $sp->req('POST', '/suporte.php', ['_csrf' => $tSp, 'assunto' => 'nao_encontrado', 'nome' => 'Ana Paula Teste', 'email' => ' Ana.Teste@Exemplo.com ',
    'cpf' => '390.533.447-05', 'telefone' => '(71) 98888-7777', 'curso' => 'Prevenção e Combate ao Assédio', 'data_curso' => '25/11/2026',
    'mensagem' => "Consultei meu CPF e não apareceu.\n<script>alert('x')</script>", 'consentimento' => '1']);
verificar($r['status'] === 303 && str_contains($r['h']['location'] ?? '', 'acompanhar.php?p=SUP-'), 'Solicitação válida redireciona ao acompanhamento', (string) ($r['h']['location'] ?? ''));
$chamado = db()->query('SELECT * FROM suporte_chamados ORDER BY id DESC LIMIT 1')->fetch();
$proto = (string) $chamado['protocolo'];
verificar((bool) preg_match('/^SUP-\d{4}-\d{6}$/', $proto) && $chamado['email'] === 'ana.teste@exemplo.com' && $chamado['cpf'] === '39053344705' && $chamado['status'] === 'aberto', "Gravada com protocolo {$proto}, dados normalizados e situação 'aberto'");
$r = $sp->get('/acompanhar.php?p=' . $proto);
verificar(str_contains($r['body'], 'Solicitação enviada!') && str_contains($r['body'], $proto), 'Tela de sucesso mostra o protocolo');
verificar(!str_contains($r['body'], "<script>alert('x')</script>") && str_contains($r['body'], '&lt;script&gt;'), 'Mensagem do participante é exibida escapada (XSS)');
$mail = (string) ler_email('ana.teste@exemplo.com', $TMP . '/mail');
verificar(str_contains($mail, $proto) && str_contains($mail, 'acompanhar.php?p='), 'Participante recebe e-mail com protocolo e link de acompanhamento');
preg_match('#(/acompanhar\.php\?p=[^\s&]+&t=[a-f0-9]{48})#', $mail, $mLink);
$notif = (string) ler_email('equipe.suporte@exemplo.com', $TMP . '/mail');
verificar(str_contains($notif, $proto) && str_contains($notif, 'admin/suporte.php?id='), 'Equipe recebe aviso de nova solicitação');

cenario('Suporte — acompanhamento pelo participante');
$estranho = new Cliente($base, $TMP);
$r = $estranho->get('/acompanhar.php?p=' . $proto);
verificar(!str_contains($r['body'], 'Ana Paula') && str_contains($r['body'], 'E-mail informado na solicitação'), 'Sem identificação, só o protocolo não mostra a conversa');
$tE = $estranho->csrfDaPagina($r['body']);
$r = $estranho->req('POST', '/acompanhar.php', ['_csrf' => $tE, 'acao' => 'entrar', 'protocolo' => $proto, 'email' => 'outra@exemplo.com']);
verificar(str_contains($r['body'], 'não conferem') && !str_contains($r['body'], 'Ana Paula'), 'Protocolo com e-mail errado é recusado');
$r = $estranho->get('/acompanhar.php?p=' . $proto . '&t=' . str_repeat('ab', 24));
verificar(str_contains($r['body'], 'expirou ou não é válido'), 'Link com token inválido é recusado');
$pt = new Cliente($base, $TMP);
$r = $pt->get(($mLink[1] ?? '/x'));
verificar($r['status'] === 303 && !str_contains($r['h']['location'] ?? '', '&t='), 'Link do e-mail dá acesso e remove o token da barra de endereço');
$r = $pt->get('/acompanhar.php?p=' . $proto);
verificar(str_contains($r['body'], 'Ana Paula Teste') && str_contains($r['body'], 'Aguardando atendimento'), 'Participante vê a conversa e a situação');
$pe = new Cliente($base, $TMP);
$tPe = $pe->csrfDaPagina($pe->get('/acompanhar.php')['body']);
$r = $pe->req('POST', '/acompanhar.php', ['_csrf' => $tPe, 'acao' => 'entrar', 'protocolo' => strtolower($proto), 'email' => 'ANA.TESTE@exemplo.com']);
verificar($r['status'] === 303, 'Acesso por protocolo + e-mail (sem diferenciar maiúsculas)');

cenario('Suporte — atendimento pela equipe');
verificar($anon->get('/admin/suporte.php')['status'] === 303, 'Área de suporte do painel exige login');
$r = $adm->get('/admin/dashboard.php');
$tokAdm = $adm->csrfDaPagina($r['body']);
verificar(str_contains($r['body'], 'Suporte pendente') && (bool) preg_match('/class="contador"[^>]*>1</', $r['body']), 'Painel mostra o contador de solicitações pendentes');
$r = $adm->get('/admin/suporte.php');
verificar(str_contains($r['body'], $proto) && str_contains($r['body'], 'Ana Paula Teste'), 'Solicitação aparece na lista de pendentes');
$idCh = (int) $chamado['id'];
$r = $adm->get('/admin/suporte.php?id=' . $idCh);
verificar(str_contains($r['body'], '390.533.447-05') && str_contains($r['body'], 'Carla Inativa Souza'), 'Detalhe mostra dados e certificados do mesmo CPF');
verificar(db()->query("SELECT status FROM suporte_chamados WHERE id = {$idCh}")->fetchColumn() === 'em_andamento', 'Ao abrir, a situação passa para "Em análise"');
$adm->req('POST', '/admin/suporte.php', ['_csrf' => $tokAdm, 'id' => $idCh, 'acao' => 'responder', 'resposta' => 'Seu certificado foi reativado. Consulte novamente pelo CPF.', 'status' => 'respondido', 'notificar' => '1']);
verificar(db()->query("SELECT status FROM suporte_chamados WHERE id = {$idCh}")->fetchColumn() === 'respondido', 'Resposta registrada e situação "Respondido"');
$mail = (string) ler_email('ana.teste@exemplo.com', $TMP . '/mail');
verificar(str_contains($mail, 'Seu certificado foi reativado') && str_contains($mail, $proto), 'Participante recebe a resposta por e-mail');
$r = $pt->get('/acompanhar.php?p=' . $proto);
verificar(str_contains($r['body'], 'Seu certificado foi reativado') && str_contains($r['body'], 'mensagem-equipe'), 'Resposta da equipe aparece no acompanhamento');
$tPt = $pt->csrfDaPagina($r['body']);
$pt->req('POST', '/acompanhar.php', ['_csrf' => $tPt, 'acao' => 'responder', 'protocolo' => $proto, 'mensagem' => 'Obrigada, consegui baixar!']);
verificar(db()->query("SELECT status FROM suporte_chamados WHERE id = {$idCh}")->fetchColumn() === 'aberto'
    && (int) db()->query("SELECT COUNT(*) FROM suporte_mensagens WHERE chamado_id = {$idCh}")->fetchColumn() === 3, 'Nova mensagem do participante reabre a solicitação');
$adm->req('POST', '/admin/suporte.php', ['_csrf' => $tokAdm, 'id' => $idCh, 'acao' => 'status', 'status' => 'resolvido']);
verificar(db()->query("SELECT status FROM suporte_chamados WHERE id = {$idCh}")->fetchColumn() === 'resolvido', 'Equipe conclui a solicitação');
verificar(in_array('suporte_resposta', db()->query('SELECT acao FROM auditoria_admin')->fetchAll(PDO::FETCH_COLUMN), true), 'Atendimento registrado na auditoria');
limpar_limites();

cenario('Turma: importação, filtros e resultado');
$csvT = "nome_aluno;cpf;email;curso;turma;data_conclusao\n"
    . "Marcos Vinicius Prado Neto;111.444.777-35;" . EMAIL_MARCOS . ";CURSO001;2026-11-A;25/11/2026\n"
    . "Marcos Vinicius Prado Neto;111.444.777-35;" . EMAIL_MARCOS . ";CURSO001;2026-12-B;10/12/2026\n"
    . "Turma Teste Um;" . gerar_cpf(300000001) . ";turma1@exemplo.com;CURSO002;T-01;01/12/2026\n"
    . "Turma Teste Dois;" . gerar_cpf(300000002) . ";turma2@exemplo.com;CURSO002;T-02;01/12/2026\n";
file_put_contents($TMP . '/turmas.csv', $csvT);
$total0 = (int) db()->query('SELECT COUNT(*) FROM certificados')->fetchColumn();
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/turmas.csv', 'text/csv', 'turmas.csv')]);
$marcos = db()->query("SELECT turma FROM certificados WHERE cpf = '11144477735' ORDER BY turma")->fetchAll(PDO::FETCH_COLUMN);
verificar($marcos === ['2026-11-A', '2026-12-B'], 'Registro antigo sem turma recebe a turma; a 2ª turma cria outro registro', json_encode($marcos));
verificar((int) db()->query('SELECT COUNT(*) FROM certificados')->fetchColumn() === $total0 + 3, '3 registros novos (1 atualizado)');
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/turmas.csv', 'text/csv', 'turmas.csv')]);
verificar((int) db()->query('SELECT COUNT(*) FROM certificados')->fetchColumn() === $total0 + 3, 'Reimportar com turma não duplica');
$r = $adm->get('/admin/certificados.php?curso=CURSO002');
verificar(str_contains($r['body'], '2 registro(s)') && str_contains($r['body'], 'Turma Teste Um') && !str_contains($r['body'], 'Carlos Eduardo'), 'Filtro por curso');
verificar(str_contains($r['body'], '<option value="T-01"') && !str_contains($r['body'], '<option value="2026-11-A"'), 'Lista de turmas acompanha o curso escolhido');
$r = $adm->get('/admin/certificados.php?curso=CURSO002&turma=T-02');
verificar(str_contains($r['body'], '1 registro(s)') && str_contains($r['body'], 'Turma Teste Dois'), 'Filtro por curso + turma');
$r = $adm->get('/admin/certificados.php?turma=__sem__&q=Carlos');
verificar(str_contains($r['body'], 'Carlos Eduardo Lima'), 'Filtro "sem turma informada"');
$r = $adm->get('/admin/exportar.php?curso=CURSO001&turma=2026-12-B');
verificar(str_contains($r['body'], 'Turma') && str_contains($r['body'], '2026-12-B') && substr_count(trim($r['body']), "\n") === 1, 'Exportação respeita curso e turma e inclui a coluna Turma');

cenario('Editar, incluir e excluir participante');
verificar($anon->get('/admin/editar.php?id=1')['status'] === 303, 'Edição exige login');
$idT1 = (int) db()->query("SELECT id FROM certificados WHERE email = 'turma1@exemplo.com'")->fetchColumn();
$r = $adm->get('/admin/editar.php?id=' . $idT1);
verificar($r['status'] === 200 && str_contains($r['body'], 'value="Turma Teste Um"') && str_contains($r['body'], 'value="T-01"'), 'Formulário carrega os dados atuais');
$base1 = ['_csrf' => $tokAdm, 'id' => $idT1, 'nome' => 'Turma Teste Um Editado', 'cpf' => gerar_cpf(300000001), 'email' => 'Novo.Email@Exemplo.com',
    'matricula' => 'M-1', 'curso' => 'CURSO002', 'turma' => 'T-01', 'carga_horaria' => '8', 'empresa' => '', 'data_inicio' => '',
    'data_conclusao' => '01/12/2026', 'data_emissao' => '', 'status' => 'ativo', 'arquivo_caminho' => '', 'arquivo_pdf' => '', 'nome_curso' => 'Curso Dois Por Extenso'];
$r = $adm->req('POST', '/admin/editar.php', $base1);
$row = db()->query("SELECT * FROM certificados WHERE id = {$idT1}")->fetch();
verificar($r['status'] === 303 && $row['nome'] === 'Turma Teste Um Editado' && $row['email'] === 'novo.email@exemplo.com' && $row['carga_horaria'] === '8', 'Edição salva e normaliza os dados');
verificar(db()->query("SELECT nome FROM cursos WHERE codigo = 'CURSO002'")->fetchColumn() === 'Curso Dois Por Extenso', 'Nome do curso por extenso atualizado');
$r = $adm->req('POST', '/admin/editar.php', ['cpf' => '123.456.789-00', 'email' => 'x', 'data_conclusao' => '31/02/2026'] + $base1);
verificar($r['status'] === 200 && str_contains($r['body'], 'CPF inválido') && str_contains($r['body'], 'E-mail inválido') && str_contains($r['body'], 'Data inválida'), 'Validação na edição');
$r = $adm->req('POST', '/admin/editar.php', ['turma' => 'T-02', 'cpf' => gerar_cpf(300000002)] + $base1);
verificar(stripos($r['body'], 'já existe um cadastro deste participante neste curso e turma') !== false, 'Impede duplicar participante no mesmo curso/turma');
$r = $adm->req('POST', '/admin/editar.php', ['arquivo_caminho' => '../segredo.txt'] + $base1);
verificar(stripos($r['body'], 'arquivo não encontrado na pasta') !== false, 'Recusa caminho de PDF fora da pasta');
file_put_contents($PASTA . '/CURSO001/Arquivo Manual.pdf', $pdfBase);
$adm->req('POST', '/admin/editar.php', ['arquivo_caminho' => 'CURSO001/Arquivo Manual.pdf'] + $base1);
verificar(db()->query("SELECT arquivo_caminho FROM certificados WHERE id = {$idT1}")->fetchColumn() === 'CURSO001/Arquivo Manual.pdf', 'Vincula PDF manualmente pela edição');
$r = $adm->req('POST', '/admin/editar.php', ['_csrf' => $tokAdm, 'nome' => 'Participante Manual Novo', 'cpf' => gerar_cpf(300000009), 'email' => 'manual@exemplo.com',
    'curso' => 'CURSO003', 'turma' => 'M1', 'status' => 'ativo', 'data_conclusao' => '02/12/2026']);
$idNovo = (int) db()->query("SELECT id FROM certificados WHERE email = 'manual@exemplo.com'")->fetchColumn();
verificar($r['status'] === 303 && $idNovo > 0, 'Inclusão manual de participante');
$r = $adm->req('POST', '/admin/certificados.php', ['_csrf' => $tokAdm, 'id' => $idNovo, 'acao' => 'excluir']);
verificar((int) db()->query("SELECT COUNT(*) FROM certificados WHERE id = {$idNovo}")->fetchColumn() === 0, 'Exclusão pela lista');
$adm->req('POST', '/admin/editar.php', ['_csrf' => $tokAdm, 'id' => $idT1, 'acao' => 'excluir']);
verificar((int) db()->query("SELECT COUNT(*) FROM certificados WHERE id = {$idT1}")->fetchColumn() === 0 && is_file($PASTA . '/CURSO001/Arquivo Manual.pdf'), 'Exclusão pela tela de edição (o PDF na pasta é mantido)');
$aud = db()->query('SELECT acao FROM auditoria_admin')->fetchAll(PDO::FETCH_COLUMN);
verificar(in_array('certificado_editado', $aud, true) && in_array('certificado_criado', $aud, true) && in_array('certificado_excluido', $aud, true), 'Edição, inclusão e exclusão auditadas');
$adm->req('POST', '/admin/editar.php', ['_csrf' => $tokAdm, 'nome' => 'Fernanda Alves Rocha Teixeira', 'cpf' => '743.219.865-91', 'email' => EMAIL_FERNANDA, 'curso' => 'CURSO001', 'turma' => 'TX', 'status' => 'ativo']);
$u10 = new Cliente($base, $TMP);
$u10->abrirPortal();
limpar_limites();
$u10->api(['acao' => 'buscar', 'tipo' => 'cpf', 'valor' => '743.219.865-91']);
$r = $u10->api(['acao' => 'verificar', 'codigo' => (string) ler_codigo(EMAIL_FERNANDA, $TMP . '/mail')]);
$turmasResp = array_column($r['json']['certificados'] ?? [], 'turma');
verificar(in_array('TX', $turmasResp, true), 'Resultado público mostra a turma', json_encode($turmasResp));

cenario('Anexos PDF no suporte');
limpar_limites();
array_map('unlink', glob($TMP . '/mail/*.eml') ?: []);
file_put_contents($TMP . '/comprovante.pdf', $pdfBase);
file_put_contents($TMP . '/falso.pdf', '<html>falso</html>');
file_put_contents($TMP . '/foto.jpg', "\xFF\xD8\xFF\xE0" . str_repeat('x', 100));
$fh = fopen($TMP . '/grande.pdf', 'wb'); fwrite($fh, "%PDF-1.4\n"); fseek($fh, 11 * 1024 * 1024); fwrite($fh, "%%EOF"); fclose($fh);
$sa = new Cliente($base, $TMP);
$tSa = $sa->csrfDaPagina($sa->get('/suporte.php')['body']);
$dadosSa = ['_csrf' => $tSa, 'assunto' => 'dados', 'nome' => 'Bianca Anexo Teste', 'email' => 'bianca.anexo@exemplo.com', 'mensagem' => 'Segue meu comprovante de inscrição.', 'consentimento' => '1'];
$r = $sa->req('POST', '/suporte.php', $dadosSa + ['anexos[0]' => new CURLFile($TMP . '/foto.jpg', 'image/jpeg', 'foto.jpg')]);
verificar($r['status'] === 200 && str_contains($r['body'], 'não é um PDF'), 'Arquivo que não é PDF é recusado');
$r = $sa->req('POST', '/suporte.php', $dadosSa + ['anexos[0]' => new CURLFile($TMP . '/falso.pdf', 'application/pdf', 'falso.pdf')]);
verificar($r['status'] === 200 && str_contains($r['body'], 'não é um PDF válido'), 'Arquivo .pdf falso (conteúdo HTML) é recusado');
$r = $sa->req('POST', '/suporte.php', $dadosSa + ['anexos[0]' => new CURLFile($TMP . '/grande.pdf', 'application/pdf', 'grande.pdf')]);
verificar($r['status'] === 200 && str_contains($r['body'], 'até 10 MB'), 'PDF acima de 10 MB é recusado');
$r = $sa->req('POST', '/suporte.php', $dadosSa + array_combine(['anexos[0]', 'anexos[1]', 'anexos[2]', 'anexos[3]'], array_fill(0, 4, new CURLFile($TMP . '/comprovante.pdf', 'application/pdf', 'c.pdf'))));
verificar(str_contains($r['body'], 'no máximo 3 arquivos'), 'Máximo de 3 PDFs por mensagem');
verificar((int) db()->query("SELECT COUNT(*) FROM suporte_chamados WHERE email = 'bianca.anexo@exemplo.com'")->fetchColumn() === 0, 'Nada é gravado quando o anexo é inválido');
$r = $sa->req('POST', '/suporte.php', $dadosSa + ['anexos[0]' => new CURLFile($TMP . '/comprovante.pdf', 'application/pdf', 'Comprovante de inscrição.pdf')]);
verificar($r['status'] === 303, 'Solicitação com PDF anexado é aceita');
$chA = db()->query("SELECT * FROM suporte_chamados WHERE email = 'bianca.anexo@exemplo.com'")->fetch();
$anexo = db()->query("SELECT * FROM suporte_anexos WHERE chamado_id = {$chA['id']}")->fetch();
verificar($anexo && $anexo['nome_original'] === 'Comprovante de inscrição.pdf' && is_file($TMP . '/anexos_suporte/' . $anexo['arquivo'])
    && hash_file('sha256', $TMP . '/anexos_suporte/' . $anexo['arquivo']) === hash('sha256', $pdfBase), 'PDF gravado na pasta privada com nome aleatório e integridade (SHA-256)');
$r = $sa->get('/acompanhar.php?p=' . $chA['protocolo']);
verificar(str_contains($r['body'], 'Comprovante de inscrição.pdf') && str_contains($r['body'], 'anexo.php?id=' . $anexo['id']), 'Anexo aparece na conversa do participante');
$r = $sa->get('/anexo.php?id=' . $anexo['id']);
verificar($r['status'] === 200 && ($r['h']['content-type'] ?? '') === 'application/pdf' && $r['body'] === $pdfBase, 'Participante baixa o próprio anexo');
$r = (new Cliente($base, $TMP))->get('/anexo.php?id=' . $anexo['id']);
verificar($r['status'] === 403 && !str_starts_with($r['body'], '%PDF'), 'Outra pessoa não consegue baixar o anexo');
verificar($adm->get('/anexo.php?id=' . $anexo['id'])['status'] === 200, 'Equipe logada baixa o anexo');
$r = $adm->get('/admin/suporte.php?id=' . $chA['id']);
verificar(str_contains($r['body'], 'Comprovante de inscrição.pdf') && str_contains($r['body'], 'name="anexos[]"'), 'Painel mostra o anexo e oferece envio de PDF na resposta');
file_put_contents($TMP . '/certificado-corrigido.pdf', $pdfBase);
$adm->req('POST', '/admin/suporte.php', ['_csrf' => $tokAdm, 'id' => $chA['id'], 'acao' => 'responder', 'resposta' => '', 'status' => 'respondido', 'notificar' => '1',
    'anexos[0]' => new CURLFile($TMP . '/certificado-corrigido.pdf', 'application/pdf', 'Certificado corrigido.pdf')]);
$respEquipe = db()->query("SELECT m.mensagem, a.nome_original FROM suporte_mensagens m JOIN suporte_anexos a ON a.mensagem_id = m.id WHERE m.chamado_id = {$chA['id']} AND m.autor = 'equipe'")->fetch();
verificar($respEquipe && $respEquipe['nome_original'] === 'Certificado corrigido.pdf' && $respEquipe['mensagem'] === 'Segue o arquivo em anexo.', 'Equipe responde só com o PDF anexado');
$mail = (string) ler_email('bianca.anexo@exemplo.com', $TMP . '/mail');
verificar(str_contains($mail, 'arquivo(s) em anexo'), 'E-mail avisa que há anexo (o arquivo fica no portal, não vai por e-mail)');
$tSa = $sa->csrfDaPagina($sa->get('/acompanhar.php?p=' . $chA['protocolo'])['body']);
$sa->req('POST', '/acompanhar.php', ['_csrf' => $tSa, 'acao' => 'responder', 'protocolo' => $chA['protocolo'], 'mensagem' => '',
    'anexos[0]' => new CURLFile($TMP . '/comprovante.pdf', 'application/pdf', 'Declaração.pdf')]);
verificar((int) db()->query("SELECT COUNT(*) FROM suporte_anexos WHERE chamado_id = {$chA['id']}")->fetchColumn() === 3, 'Participante envia PDF na resposta');
$big = $TMP . '/enorme.bin';
$fh = fopen($big, 'wb'); fseek($fh, 41 * 1024 * 1024); fwrite($fh, 'x'); fclose($fh);
$r = $sa->req('POST', '/acompanhar.php', ['_csrf' => $tSa, 'acao' => 'responder', 'protocolo' => $chA['protocolo'], 'mensagem' => 'x',
    'anexos[0]' => new CURLFile($big, 'application/pdf', 'enorme.pdf')]);
verificar($r['status'] === 413 && str_contains($r['body'], 'ultrapassou o limite'), 'Envio acima do limite do servidor mostra aviso claro (não "sessão expirada")');
unlink($big);
limpar_limites();

/* ================================================================== */
/* EMISSÃO AUTOMÁTICA: modelo visual -> PDF -> pasta curso/turma -> e-mail */
/* ================================================================== */
cenario('Unitário — campos do modelo e dados do aluno');
$camposSesi = layout_campos(json_decode((string) file_get_contents($RAIZ . '/modelos_exemplo/sesi-sst-2026/layout.json'), true));
verificar(in_array('CARGA_HORÁRIA', $camposSesi, true) && in_array('RESPONSÁVEL_TÉCNICO', $camposSesi, true) && in_array('CONTEUDO_PROGRAMATICO', $camposSesi, true),
    'Lê os campos {…} do modelo SESI (inclusive com acento)', implode(',', $camposSesi));
$sug = modelo_mapeamento_sugerido($camposSesi);
verificar($sug['nome']['valor'] === 'nome' && $sug['treinamento']['valor'] === 'curso' && $sug['carga_horaria']['valor'] === 'carga_horaria_texto'
    && $sug['polo'] === ['tipo' => 'dado', 'valor' => 'polo'] && $sug['local'] === ['tipo' => 'dado', 'valor' => 'local'] && $sug['crea']['tipo'] === 'extra',
    'Campos conhecidos (inclusive POLO e LOCAL) ligados automaticamente; os demais vêm da planilha');
$dd = emissao_dados(['nome' => 'Ana', 'cpf' => '52998224725', 'curso' => 'C', 'carga_horaria' => '24', 'data_inicio' => '2026-11-10', 'data_conclusao' => '2026-11-25', 'data_emissao' => '2026-11-25']);
verificar($dd['dia_periodo'] === 'período de' && $dd['periodo'] === '10/11/2026 a 25/11/2026' && $dd['carga_horaria_texto'] === '24 horas'
    && $dd['data_emissao_extenso'] === '25 de novembro de 2026', 'Período, carga horária e data por extenso');
$dd1 = emissao_dados(['nome' => 'Ana', 'curso' => 'C', 'carga_horaria' => '1', 'data_inicio' => '2026-11-25', 'data_conclusao' => '2026-11-25', 'data_emissao' => null]);
verificar($dd1['dia_periodo'] === 'dia' && $dd1['periodo'] === '25/11/2026' && $dd1['carga_horaria_texto'] === '1 hora', 'Curso de um dia: “no dia 25/11/2026”');
verificar(!function_exists('libreoffice_caminho') && !function_exists('docx_preencher') && !function_exists('converter_pdf'), 'Formato Word (.docx) e LibreOffice retirados do sistema');

cenario('Emissão — acesso restrito');
foreach (['emissao.php', 'modelos.php', 'tarefa.php?id=1'] as $pg) {
    verificar((new Cliente($base, $TMP))->get('/admin/' . $pg)['status'] === 303, "admin/{$pg} sem login é bloqueado");
}

cenario('Emissão — modelo do certificado e modelos base');
$r = $adm->get('/admin/modelos.php');
verificar(str_contains($r['body'], 'Instalar modelo SESI') && str_contains($r['body'], 'Modelo template base') && !str_contains($r['body'], 'Word (.docx)')
    && str_contains($r['body'], 'data-aceita-pdf') && str_contains($r['body'], 'pdf-fundo.module.js') && str_contains($r['body'], 'type="module"'),
    'Tela de modelos: modelo SESI pronto, modelos base para baixar, arte em PDF/JPG/PNG e sem a opção do Word');
foreach (['arte-pdf' => 'application/pdf', 'exemplo' => 'application/pdf', 'pagina-1' => 'image/jpeg', 'pagina-2' => 'image/jpeg'] as $k => $tipo) {
    $r = $adm->get('/admin/modelos.php?modelo_base=' . $k);
    verificar($r['status'] === 200 && ($r['h']['content-type'] ?? '') === $tipo && str_contains($r['h']['content-disposition'] ?? '', 'attachment')
        && strlen($r['body']) > 20000, "Modelo base para download: {$k}");
    if ($k === 'exemplo' || $k === 'arte-pdf') {
        file_put_contents($TMP . "/base-{$k}.pdf", $r['body']);
    }
}
$infoArte = (string) shell_exec('pdfinfo ' . escapeshellarg($TMP . '/base-arte-pdf.pdf') . ' 2>&1');
$txtArte = preg_replace('/[\s\f]+/', '', (string) shell_exec('pdftotext ' . escapeshellarg($TMP . '/base-arte-pdf.pdf') . ' - 2>&1'));
$txtEx = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext ' . escapeshellarg($TMP . '/base-exemplo.pdf') . ' - 2>&1'));
verificar(preg_match('/Pages:\s+2\b/', $infoArte) && str_contains($infoArte, '841.89 x 595.') && $txtArte === '', 'Arte base: PDF de 2 páginas A4 paisagem, sem textos', $infoArte . $txtArte);
verificar(str_contains($txtEx, 'Paulo Cézar Santos Silva Júnior') && str_contains($txtEx, 'CONTEÚDO PROGRAMÁTICO'), 'Exemplo preenchido mostra os campos nas duas páginas', mb_substr($txtEx, 0, 300));
verificar($adm->get('/admin/modelos.php?modelo_base=../../.env')['status'] === 404 && (new Cliente($base, $TMP))->get('/admin/modelos.php?modelo_base=arte-pdf')['status'] === 303,
    'Modelos base: nome desconhecido recusado e download só para a equipe');
$r = $adm->req('POST', '/admin/modelos.php', ['_csrf' => $tokAdm, 'acao' => 'enviar', 'nome' => 'X', 'modelo' => new CURLFile($TMP . '/foto.jpg', 'image/jpeg', 'x.docx')]);
verificar($r['status'] === 200 && !db()->query("SELECT COUNT(*) FROM modelos_certificado WHERE tipo = 'docx'")->fetchColumn(), 'Envio de modelo do Word não existe mais');
$r = $adm->req('POST', '/admin/modelos.php', ['_csrf' => $tokAdm, 'acao' => 'criar_visual', 'nome' => 'PDF sem converter',
    'fundos[0]' => new CURLFile($TMP . '/base-arte-pdf.pdf', 'application/pdf', 'arte.pdf')]);
verificar($r['status'] === 200 && str_contains($r['body'], 'converter o PDF no navegador'), 'PDF enviado sem a conversão do navegador: aviso claro');
$r = $adm->req('POST', '/admin/modelos.php', ['_csrf' => $tokAdm, 'acao' => 'instalar_sesi']);
$mod = db()->query("SELECT * FROM modelos_certificado ORDER BY id DESC LIMIT 1")->fetch();
verificar($r['status'] === 303 && $mod && $mod['tipo'] === 'visual' && (int) $mod['padrao'] === 1, 'Modelo SESI instalado e marcado como padrão (primeiro modelo)');
$r = $adm->get('/admin/modelos.php?id=' . $mod['id']);
verificar(str_contains($r['body'], '{RESPONSÁVEL_TÉCNICO}') && str_contains($r['body'], 'De onde vem cada campo'), 'Tela mostra os campos para mapear');
$mapaPost = ['_csrf' => $tokAdm, 'acao' => 'salvar', 'nome' => 'Certificado SESI SST 2026', 'cursos' => '', 'padrao' => '1', 'layout' => (string) $mod['layout']];
foreach ($camposSesi as $c) {
    $k = chave_campo($c);
    $mapaPost["tipo[{$k}]"] = $sug[$k]['tipo'];
    $mapaPost["valor[{$k}][{$sug[$k]['tipo']}]"] = $sug[$k]['valor'];
}
$mapaPost['tipo[local]'] = 'fixo';
$mapaPost['valor[local][fixo]'] = 'Salvador';
$mapaPost['tipo[responsavel_tecnico]'] = 'fixo';
$mapaPost['valor[responsavel_tecnico][fixo]'] = 'Juliana Santos da Silva';
$mapaPost['tipo[titulacao]'] = 'fixo';
$mapaPost['valor[titulacao][fixo]'] = 'Técnica de Segurança do Trabalho';
$mapaPost['tipo[crea]'] = 'vazio';
$adm->req('POST', '/admin/modelos.php?id=' . $mod['id'], $mapaPost);
$mapaSalvo = json_decode((string) db()->query('SELECT mapeamento FROM modelos_certificado WHERE id = ' . (int) $mod['id'])->fetchColumn(), true);
verificar($mapaSalvo['local'] === ['tipo' => 'fixo', 'valor' => 'Salvador'] && $mapaSalvo['crea'] === ['tipo' => 'fixo', 'valor' => '']
    && $mapaSalvo['polo'] === ['tipo' => 'dado', 'valor' => 'polo'], 'Mapeamento salvo (texto fixo, dado do aluno, em branco)');
$r = $adm->get('/admin/modelos.php?id=' . $mod['id'] . '&previa=1');
verificar($r['status'] === 200 && str_starts_with($r['body'], '%PDF-'), 'Prévia em PDF do modelo com dados de exemplo');

cenario('Emissão — planilha com turma e colunas extras do certificado');
$csvE = "nome;cpf;email;curso;turma;carga_horaria;data_inicio;data_conclusao;empresa;POLO;telefone\n"
    . 'Gabriela Nunes Costa;' . gerar_cpf(501) . ";gabriela.nunes@exemplo.com;CURSO002;T-A;24;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;Feira de Santana;(71) 99999-0000\n"
    . 'Henrique Dias Prado;' . gerar_cpf(502) . ";henrique.dias@exemplo.com;CURSO002;T-A;24;10/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;Feira de Santana;\n"
    . 'Iara Sem Email Souza;' . gerar_cpf(503) . ";;CURSO002;T-A;24;25/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;Salvador;\n"
    . 'Jonas Turma B Lima;' . gerar_cpf(504) . ";jonas.lima@exemplo.com;CURSO002;T-B;8;25/11/2026;25/11/2026;EMPRESA EXEMPLO LTDA;Salvador;\n";
file_put_contents($TMP . '/import-emissao.csv', $csvE);
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/import-emissao.csv', 'text/csv', 'turma.csv')]);
$gab = db()->query("SELECT * FROM certificados WHERE email = 'gabriela.nunes@exemplo.com'")->fetch();
verificar($gab && $gab['polo'] === 'Feira de Santana' && $gab['local'] === null && $gab['extras'] === null, 'Coluna POLO guardada como campo padrão; telefone descartado (LGPD)', json_encode($gab));
$r = $adm->get('/admin/editar.php?id=' . $gab['id']);
verificar(str_contains($r['body'], 'id="polo" name="polo" value="Feira de Santana"') && str_contains($r['body'], 'Gerar PDF') && str_contains($r['body'], 'Enviar por e-mail'),
    'Edição do aluno mostra os dados extras e os botões Gerar / Enviar');

{
    cenario('Emissão — geração em lote da turma (barra de progresso)');
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_lote', 'curso' => 'CURSO002', 'turma' => 'T-A', 'escopo' => 'sem_pdf', 'modelo_id' => '']);
    $tarefa = db()->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 1')->fetch();
    verificar($r['status'] === 303 && str_contains($r['h']['location'] ?? '', 'tarefa.php?id=' . $tarefa['id']) && (int) $tarefa['total'] === 3,
        'Cria a tarefa com os 3 alunos da turma T-A e abre a tela de progresso');
    $r = $adm->get('/admin/tarefa.php?id=' . $tarefa['id']);
    verificar(str_contains($r['body'], 'data-ativa="1"') && str_contains($r['body'], '<progress'), 'Tela de progresso com barra');
    $r = $adm->req('POST', '/admin/tarefa.php', ['_csrf' => 'x', 'id' => $tarefa['id'], 'acao' => 'processar']);
    verificar($r['status'] === 419, 'Processamento exige token CSRF');
    $t0 = microtime(true);
    for ($i = 0; $i < 10; $i++) {
        $j = json_decode($adm->req('POST', '/admin/tarefa.php', ['_csrf' => $tokAdm, 'id' => $tarefa['id'], 'acao' => 'processar'])['body'], true);
        if (($j['status'] ?? '') !== 'processando') {
            break;
        }
    }
    verificar(($j['status'] ?? '') === 'concluida' && $j['sucesso'] === 3 && $j['falhas'] === 0, sprintf('3 certificados gerados (%.1fs)', microtime(true) - $t0), json_encode($j));
    $relGab = 'CURSO002/T-A/Certificado - Gabriela Nunes Costa.pdf';
    $gab = db()->query("SELECT * FROM certificados WHERE email = 'gabriela.nunes@exemplo.com'")->fetch();
    verificar($gab['arquivo_caminho'] === $relGab && is_file($PASTA . '/' . $relGab) && $gab['gerado_em'] !== null && (int) $gab['modelo_id'] === (int) $mod['id'],
        'PDF salvo em <curso>/<turma>/ e já vinculado ao aluno', (string) $gab['arquivo_caminho']);
    verificar(!is_file($PASTA . '/CURSO002/T-B/Certificado - Jonas Turma B Lima.pdf'), 'Alunos de outra turma não entram no lote');
    $txt = (string) shell_exec('pdftotext -layout ' . escapeshellarg($PASTA . '/' . $relGab) . ' - 2>/dev/null');
    if ($txt !== '') {
        $txt1 = preg_replace('/\s+/', ' ', $txt);
        verificar(str_contains($txt1, 'GABRIELA NUNES COSTA') && str_contains($txt1, 'Feira de Santana') && str_contains($txt1, 'período de 10/11/2026 a 25/11/2026')
            && str_contains($txt1, '24 horas') && str_contains($txt1, 'Juliana Santos da Silva') && !str_contains($txt1, '«'),
            'Conteúdo do PDF: nome em maiúsculas, polo da planilha, período, carga horária e responsável', mb_substr($txt1, 0, 400));
    }
    $iara = db()->query("SELECT * FROM certificados WHERE nome = 'Iara Sem Email Souza'")->fetch();
    $txt = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext ' . escapeshellarg($PASTA . '/' . $iara['arquivo_caminho']) . ' - 2>/dev/null'));
    verificar($txt === '' || (str_contains($txt, 'no dia 25/11/2026') && str_contains($txt, 'Salvador')), 'Curso de um dia: “realizado no dia 25/11/2026”');

    cenario('Emissão — participante baixa o certificado gerado');
    $r = $adm->get('/admin/emissao.php?ver=' . $gab['id']);
    verificar($r['status'] === 200 && str_starts_with($r['body'], '%PDF-'), 'Equipe visualiza o PDF gerado');
    $sync0 = db()->query('SELECT COUNT(*) FROM certificados WHERE arquivo_caminho IS NOT NULL')->fetchColumn();
    $adm->req('POST', '/admin/sincronizar.php', ['_csrf' => $tokAdm, 'acao' => 'sincronizar']);
    verificar(db()->query('SELECT arquivo_caminho FROM certificados WHERE id = ' . (int) $gab['id'])->fetchColumn() === $relGab
        && db()->query('SELECT COUNT(*) FROM certificados WHERE arquivo_caminho IS NOT NULL')->fetchColumn() === $sync0, 'Sincronização posterior mantém os PDFs gerados');

    cenario('Emissão — envio por e-mail da turma (PDF em anexo)');
    array_map('unlink', glob($TMP . '/mail/*.eml') ?: []);
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_lote', 'curso' => 'CURSO002', 'turma' => 'T-A', 'escopo' => 'nao_enviados',
        'assunto' => 'Seu certificado — {curso}', 'mensagem' => "Olá, {primeiro_nome}!\nSegue o certificado da turma {turma}.\n{link_portal}"]);
    $tEnv = db()->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 1')->fetch();
    verificar($tEnv['tipo'] === 'enviar' && (int) $tEnv['total'] === 2, 'Só entram alunos com e-mail e PDF (2 de 3)', (string) $tEnv['total']);
    for ($i = 0; $i < 10; $i++) {
        $j = json_decode($adm->req('POST', '/admin/tarefa.php', ['_csrf' => $tokAdm, 'id' => $tEnv['id'], 'acao' => 'processar'])['body'], true);
        if (($j['status'] ?? '') !== 'processando') {
            break;
        }
    }
    verificar(($j['status'] ?? '') === 'concluida' && $j['sucesso'] === 2, '2 e-mails enviados', json_encode($j));
    usleep(300000);
    $bruto = '';
    foreach (glob($TMP . '/mail/*gabriela.nunes@exemplo.com.eml') ?: [] as $f) {
        $bruto = (string) file_get_contents($f);
    }
    verificar(str_contains($bruto, 'multipart/mixed') && str_contains($bruto, 'Content-Disposition: attachment; filename="Certificado_Gabriela_Nunes_Costa_SESI.pdf"'),
        'E-mail leva o PDF anexado com o nome padrão do portal');
    preg_match('/filename="Certificado_Gabriela_Nunes_Costa_SESI.pdf"\r\n\r\n([A-Za-z0-9+\/=\r\n]+)/', $bruto, $m);
    verificar(isset($m[1]) && base64_decode(preg_replace('/\s+/', '', $m[1])) === file_get_contents($PASTA . '/' . $relGab), 'Anexo idêntico ao PDF da pasta');
    $texto = (string) ler_email('gabriela.nunes@exemplo.com', $TMP . '/mail');
    verificar(str_contains($texto, 'Seu certificado — Curso Dois Por Extenso') && str_contains($texto, 'Olá, Gabriela!') && str_contains($texto, 'turma T-A'), 'Assunto e mensagem personalizados por aluno', $texto);
    verificar(db()->query("SELECT email_enviado_em IS NOT NULL AND email_envios = 1 FROM certificados WHERE id = {$gab['id']}")->fetchColumn() == 1, 'Envio registrado no cadastro do aluno');
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_lote', 'curso' => 'CURSO002', 'turma' => 'T-A', 'escopo' => 'nao_enviados']);
    verificar($r['status'] === 303 && str_contains($adm->get('/admin/emissao.php')['body'], 'Nenhum aluno encontrado'), 'Não reenvia para quem já recebeu');
    $r = $adm->get('/admin/certificados.php?curso=CURSO002&turma=T-A');
    verificar(str_contains($r['body'], 'E-mail enviado') && str_contains($r['body'], 'Enviar e-mails pendentes') && str_contains($r['body'], 'Gerado'),
        'Lista mostra situação do e-mail e ações para a turma');

    cenario('Emissão — individual (gerar e enviar um aluno)');
    $jonas = db()->query("SELECT * FROM certificados WHERE nome = 'Jonas Turma B Lima'")->fetch();
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $jonas['id'], 'voltar' => 'editar.php?id=' . $jonas['id']]);
    verificar($r['status'] === 303 && str_contains($r['h']['location'] ?? '', 'editar.php?id=' . $jonas['id'])
        && is_file($PASTA . '/CURSO002/T-B/Certificado - Jonas Turma B Lima.pdf'), 'Gera o PDF de um aluno (pasta da turma T-B)');
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_um', 'id' => $jonas['id'], 'voltar' => 'https://malicioso.exemplo/']);
    verificar(str_ends_with($r['h']['location'] ?? '', '/admin/emissao.php'), 'Retorno só para páginas do painel (sem redirecionamento aberto)');
    verificar(str_contains((string) ler_email('jonas.lima@exemplo.com', $TMP . '/mail'), 'Olá, Jonas!'), 'Envia o certificado de um aluno (com o último texto usado)');
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_um', 'id' => $iara['id']]);
    verificar(str_contains($adm->get('/admin/emissao.php')['body'], 'sem e-mail cadastrado'), 'Aluno sem e-mail: aviso claro');
    $r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $jonas['id']]);
    verificar(is_file($PASTA . '/CURSO002/T-B/Certificado - Jonas Turma B Lima.pdf') && !is_file($PASTA . '/CURSO002/T-B/Certificado - Jonas Turma B Lima - ' . $jonas['id'] . '.pdf'),
        'Gerar de novo substitui o arquivo do mesmo aluno (sem duplicar)');
    verificar((int) db()->query("SELECT COUNT(*) FROM auditoria_admin WHERE acao IN ('certificado_gerado','certificado_enviado','tarefa_criada','modelo_enviado')")->fetchColumn() >= 5,
        'Emissões e envios registrados na auditoria');
    $r = $adm->get('/admin/emissao.php');
    verificar(str_contains($r['body'], 'Histórico de emissões') && str_contains($r['body'], 'Gerar certificados — CURSO002 · turma T-A'), 'Histórico das tarefas na tela de emissão');
}

/* ================================================================== */
/* MODELO VISUAL: PDF em PHP puro (simula Hostinger: sem LibreOffice) */
/* ================================================================== */
cenario('Unitário — gerador de PDF em PHP puro');
$fonteR = fonte_familia('Carlito')[0];
verificar($fonteR->upm > 0 && $fonteR->larguras[ord('W')] > $fonteR->larguras[ord('i')] && $fonteR->ascent > 700 && $fonteR->ascent < 1000, 'Lê a fonte TrueType (métricas e larguras)');
verificar(pdf_winansi('Ação – Técnica “SST”') === iconv('UTF-8', 'Windows-1252', 'Ação – Técnica “SST”'), 'Acentos, travessão e aspas convertidos para WinAnsi');
$pal = layout_palavras('Olá **{NOME|maiusculas},** fim', static fn ($c) => $c === 'NOME' ? 'Ana <b>' : '');
verificar(count($pal) === 4 && $pal[1][0] === ['t' => 'ANA', 'e' => 1] && $pal[2] === [['t' => '<B>', 'e' => 1], ['t' => ',', 'e' => 1]], 'Campos, maiúsculas e negrito (valor do aluno não vira marcação)', json_encode($pal));
$linhas = layout_linhas(layout_palavras(str_repeat('palavra ', 40), static fn () => ''), fonte_familia('Carlito'), 18, 300);
verificar(count($linhas) > 3 && max(array_column($linhas, 'largura')) <= 300.01, 'Quebra de linhas respeita a largura da caixa');
$layoutT = layout_normalizar(['pagina' => ['largura' => 297, 'altura' => 210], 'paginas' => [['fundo' => '../../etc/passwd', 'elementos' => [
    ['texto' => '{NOME}', 'x' => 10, 'y' => 10, 'l' => 100, 'a' => 0, 'fonte' => 'Comic', 'tamanho' => 999, 'z' => 1, 'cor' => 'red', 'alinhamento' => 'x']]]]], []);
$elT = $layoutT['paginas'][0]['elementos'][0];
verificar($layoutT['paginas'][0]['fundo'] === null && $elT['tamanho'] === 120.0 && $elT['fonte'] === 'Carlito' && $elT['cor'] === '#000000',
    'Layout enviado pelo navegador é validado (fundo de outro lugar, valores fora do limite)');
$layoutT2 = $layoutT;
$layoutT2['paginas'][0]['elementos'][0]['tamanho'] = 12;
$pdfT = layout_gerar_pdf($layoutT2, $TMP, static fn () => 'José Ação (teste) \\ fim', 'T');
file_put_contents($TMP . '/unit.pdf', $pdfT);
$txtT = (string) shell_exec('pdftotext ' . escapeshellarg($TMP . '/unit.pdf') . ' - 2>&1');
verificar(str_starts_with($pdfT, '%PDF-1.4') && str_contains($txtT, 'José Ação (teste) \\ fim'), 'PDF válido, com texto pesquisável e caracteres especiais', $txtT);

cenario('Modelo visual — instalar o modelo SESI pronto');
$r = $adm->req('POST', '/admin/modelos.php', ['_csrf' => $tokAdm, 'acao' => 'instalar_sesi']);
$mv = db()->query("SELECT * FROM modelos_certificado WHERE tipo = 'visual' ORDER BY id DESC LIMIT 1")->fetch();
$camposV = json_decode((string) $mv['campos'], true);
verificar($r['status'] === 303 && $mv && count($camposV) === 18 && count(glob($TMP . '/modelos/' . substr($mv['arquivo'], 0, 32) . '-*.jpg')) === 2,
    'Modelo instalado: 2 páginas de arte e os 18 campos (13 da página 1 + conteúdo e instrutor da página 2)', implode(',', $camposV ?: []));
$mapaV = json_decode((string) db()->query("SELECT mapeamento FROM modelos_certificado WHERE id = " . (int) $mv['id'])->fetchColumn(), true);
$lay1 = json_decode((string) db()->query("SELECT layout FROM modelos_certificado WHERE id = " . (int) $mv['id'])->fetchColumn(), true)['paginas'][0]['elementos'];
$imgResp = array_values(array_filter($lay1, fn ($e) => ($e['tipo'] ?? '') === 'imagem'));
verificar(($mapaV[chave_campo('RESPONSÁVEL_TÉCNICO')] ?? null) === ['tipo' => 'fixo', 'valor' => 'Paulo Cézar Santos Silva Júnior']
    && ($mapaV[chave_campo('CREA')]['valor'] ?? '') === 'MTE 19901/BA'
    && count($imgResp) === 1 && is_file($TMP . '/modelos/' . $imgResp[0]['arquivo']) && str_starts_with($imgResp[0]['arquivo'], substr($mv['arquivo'], 0, 32) . '-'),
    'Modelo SESI já vem com a assinatura e os dados do responsável técnico (editáveis)', json_encode($mapaV[chave_campo('RESPONSÁVEL_TÉCNICO')] ?? null));

$mapaV = json_decode((string) $mv['mapeamento'], true);
verificar($mapaV['nome']['valor'] === 'nome' && $mapaV['carga_horaria']['valor'] === 'carga_horaria_texto' && $mapaV['polo']['valor'] === 'polo' && $mapaV['local']['valor'] === 'local', 'Campos ligados automaticamente (POLO e LOCAL vêm do cadastro do aluno)');
$r = $adm->get('/admin/modelos.php?id=' . $mv['id']);
verificar(str_contains($r['body'], 'id="dados-editor"') && str_contains($r['body'], 'editor-modelo.js') && str_contains($r['body'], '{RESPONSÁVEL_TÉCNICO}'), 'Abre o editor visual');
preg_match('/fundo=([a-f0-9\-]+\.jpg)/', $r['body'], $mf);
$r = $adm->get('/admin/modelos.php?id=' . $mv['id'] . '&fundo=' . $mf[1]);
verificar($r['status'] === 200 && ($r['h']['content-type'] ?? '') === 'image/jpeg', 'Arte do modelo é servida só para a equipe');
verificar((new Cliente($base, $TMP))->get('/admin/modelos.php?id=' . $mv['id'] . '&fundo=' . $mf[1])['status'] === 303, 'Arte não abre sem login');
verificar($adm->get('/admin/modelos.php?id=' . $mv['id'] . '&fundo=..%2F..%2F.env')['status'] === 404, 'Nome de arquivo fora do modelo é recusado');

cenario('Modelo visual — editar caixas e campos');
$layV = json_decode((string) $mv['layout'], true);
$layV['paginas'][0]['elementos'][] = ['texto' => 'Turma {TURMA} · CPF {CPF}', 'x' => 20, 'y' => 195, 'l' => 120, 'a' => 0, 'fonte' => 'Caladea', 'tamanho' => 9, 'entrelinha' => 1.2, 'cor' => '#0f4194', 'alinhamento' => 'esquerda'];
$postV = ['_csrf' => $tokAdm, 'acao' => 'salvar', 'nome' => 'Certificado SESI SST 2026', 'cursos' => '', 'padrao' => '1', 'layout' => json_encode($layV)];
foreach (['local' => 'Salvador', 'responsavel_tecnico' => 'Juliana Santos da Silva', 'titulacao' => 'Técnica de Segurança do Trabalho', 'crea' => 'MTE 0013645/BA'] as $k => $v) {
    $postV["tipo[{$k}]"] = 'fixo';
    $postV["valor[{$k}][fixo]"] = $v;
}
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], $postV);
$mv = modelo_buscar((int) $mv['id']);
$mapaV = json_decode((string) $mv['mapeamento'], true);
verificar($r['status'] === 303 && in_array('TURMA', json_decode((string) $mv['campos'], true), true) && $mapaV['turma'] === ['tipo' => 'dado', 'valor' => 'turma']
    && $mapaV['local'] === ['tipo' => 'fixo', 'valor' => 'Salvador'] && (int) $mv['padrao'] === 1, 'Nova caixa com {TURMA} e {CPF} salva; campos novos ligados sozinhos; textos fixos gravados');
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'salvar', 'nome' => 'X', 'layout' => 'não é json']);
verificar($r['status'] === 200 && str_contains($r['body'], 'Não foi possível ler o modelo editado'), 'Layout inválido é recusado sem estragar o modelo');
$r = $adm->get('/admin/modelos.php?id=' . $mv['id'] . '&previa=1');
verificar($r['status'] === 200 && str_starts_with($r['body'], '%PDF-'), 'Prévia em PDF (sem LibreOffice)');
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'fundo', 'pagina' => '1', 'fundo' => new CURLFile($TMP . '/falso.pdf', 'image/png', 'arte.png')]);
verificar(str_contains($r['body'], 'JPG ou PNG'), 'Imagem de fundo inválida é recusada');
$png = imagecreatetruecolor(400, 283);
imagefill($png, 0, 0, imagecolorallocate($png, 230, 240, 250));
imagepng($png, $TMP . '/arte2.png');
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'fundo', 'pagina' => '1', 'fundo' => new CURLFile($TMP . '/arte2.png', 'image/png', 'conteudo.png')]);
verificar($r['status'] === 303 && count(glob($TMP . '/modelos/' . substr($mv['arquivo'], 0, 32) . '-*.jpg')) === 2, 'Troca a arte da página 2 (PNG convertido em JPEG; a antiga é apagada)');

cenario('Cursos e conteúdos — página 2 do certificado');
$assC = imagecreatetruecolor(700, 260);
imagefill($assC, 0, 0, imagecolorallocate($assC, 248, 248, 244));
imagesetthickness($assC, 6);
for ($i = 0; $i < 5; $i++) {
    imagearc($assC, 160 + $i * 90, 130, 150, 100, 190, 350, imagecolorallocate($assC, 25, 35, 130));
}
imagejpeg($assC, $TMP . '/assinatura-instrutor.jpg', 92);
$r = $adm->get('/admin/cursos.php');
verificar($r['status'] === 200 && str_contains($r['body'], 'Cursos e conteúdos') && str_contains($r['body'], 'SESIBA001'), 'Tela lista os cursos');
$r = $adm->req('POST', '/admin/cursos.php?codigo=__novo__', ['_csrf' => $tokAdm, 'acao' => 'salvar', 'codigo' => 'CURSO003', 'nome' => 'NR-35 Trabalho em Altura',
    'conteudo' => "• Normas e regulamentos aplicáveis;\n\n- Análise de risco e condições impeditivas;\nEquipamentos de proteção individual;\nAcidentes típicos e resgate.",
    'instrutor_nome' => 'Carlos Menezes Prado', 'instrutor_cargo' => 'Instrutor', 'instrutor_titulacao' => 'Engenheiro de Segurança do Trabalho', 'instrutor_registro' => 'CREA 123456/BA',
    'remover_fundo' => '1', 'assinatura' => new CURLFile($TMP . '/assinatura-instrutor.jpg', 'image/jpeg', 'assinatura-carlos.jpg')]);
$c3 = db()->query("SELECT * FROM cursos WHERE codigo = 'CURSO003'")->fetch();
verificar($r['status'] === 303 && $c3['conteudo_programatico'] === "Normas e regulamentos aplicáveis;\nAnálise de risco e condições impeditivas;\nEquipamentos de proteção individual;\nAcidentes típicos e resgate."
    && $c3['instrutor_nome'] === 'Carlos Menezes Prado' && preg_match('/^curso-[a-f0-9]{16}\.png$/', (string) $c3['instrutor_assinatura']) && is_file($TMP . '/modelos/' . $c3['instrutor_assinatura']),
    'Curso salvo: tópicos limpos (marcadores e linhas vazias), instrutor e assinatura', json_encode($c3));
$r = $adm->req('POST', '/admin/cursos.php?codigo=__novo__', ['_csrf' => $tokAdm, 'acao' => 'salvar', 'codigo' => 'CURSO003', 'nome' => 'Duplicado']);
verificar(str_contains($r['body'], 'Já existe um curso'), 'Código de curso duplicado é recusado');
$r = $adm->get('/admin/cursos.php?codigo=CURSO003&assinatura=1');
verificar($r['status'] === 200 && ($r['h']['content-type'] ?? '') === 'image/png', 'Assinatura do instrutor visível para a equipe');
verificar((new Cliente($base, $TMP))->get('/admin/cursos.php?codigo=CURSO003&assinatura=1')['status'] === 303, 'Assinatura não abre sem login');

cenario('Modelo visual — emissão em hospedagem sem LibreOffice (como a Hostinger)');
$PORTA_HOST = 8096;
iniciar([$php, '-d', 'disable_functions=proc_open,proc_close,exec,shell_exec,system,passthru,popen', ...$limites, '-S', "127.0.0.1:{$PORTA_HOST}", '-t', $RAIZ . '/public'],
    ['LIBREOFFICE_PATH' => '/nao/existe'] + $envBase, $TMP . '/server-host.log');
usleep(700000);
$hst = new Cliente("http://127.0.0.1:{$PORTA_HOST}", $TMP);
$tokH = $hst->csrfDaPagina($hst->get('/admin/login.php')['body']);
$hst->req('POST', '/admin/login.php', ['_csrf' => $tokH, 'email' => EMAIL_ADMIN, 'senha' => 'SenhaForte#2026']);
$r = $hst->get('/admin/emissao.php');
$tokH = $hst->csrfDaPagina($r['body']);
verificar($r['status'] === 200 && str_contains($r['body'], 'Pronto'), 'Painel de emissão funciona com proc_open/exec desativados');
$csvV = "nome;cpf;email;curso;turma;carga_horaria;data_inicio;data_conclusao;empresa;POLO\n"
    . 'Larissa Teixeira Ramos;' . gerar_cpf(601) . ";larissa.ramos@exemplo.com;CURSO003;H-1;16;10/11/2026;25/11/2026;CONSTRUTORA EXEMPLO S.A.;Camaçari\n"
    . 'Mário Ângelo D\'Ávila Conceição de Albuquerque Filho;' . gerar_cpf(602) . ";mario.filho@exemplo.com;CURSO003;H-1;16;25/11/2026;25/11/2026;CONSTRUTORA EXEMPLO S.A.;Camaçari\n";
file_put_contents($TMP . '/import-visual.csv', $csvV);
$hst->req('POST', '/admin/importar.php', ['_csrf' => $tokH, 'planilha' => new CURLFile($TMP . '/import-visual.csv', 'text/csv', 'h1.csv')]);
$t0 = microtime(true);
$r = $hst->req('POST', '/admin/emissao.php', ['_csrf' => $tokH, 'acao' => 'gerar_lote', 'curso' => 'CURSO003', 'turma' => 'H-1', 'escopo' => 'sem_pdf', 'modelo_id' => '']);
$tH = db()->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 1')->fetch();
for ($i = 0; $i < 5; $i++) {
    $j = json_decode($hst->req('POST', '/admin/tarefa.php', ['_csrf' => $tokH, 'id' => $tH['id'], 'acao' => 'processar'])['body'], true);
    if (($j['status'] ?? '') !== 'processando') {
        break;
    }
}
verificar(($j['status'] ?? '') === 'concluida' && $j['sucesso'] === 2, sprintf('Turma gerada pelo modelo visual (%.2fs)', microtime(true) - $t0), json_encode($j) . ' ' . @file_get_contents($TMP . '/server-host.log'));
$lar = db()->query("SELECT * FROM certificados WHERE email = 'larissa.ramos@exemplo.com'")->fetch();
$arqLar = $PASTA . '/' . $lar['arquivo_caminho'];
verificar($lar['arquivo_caminho'] === 'CURSO003/H-1/Certificado - Larissa Teixeira Ramos.pdf' && is_file($arqLar) && (int) $lar['modelo_id'] === (int) $mv['id'],
    'PDF salvo em <curso>/<turma>/ e vinculado', (string) $lar['arquivo_caminho']);
verificar(filesize($arqLar) < 700 * 1024, 'Arquivo leve para anexar no e-mail (' . round(filesize($arqLar) / 1024) . ' KB)');
$txtV = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext ' . escapeshellarg($arqLar) . ' - 2>/dev/null'));
verificar(str_contains($txtV, 'LARISSA TEIXEIRA RAMOS,') && str_contains($txtV, 'Camaçari') && str_contains($txtV, 'período de 10/11/2026 a 25/11/2026')
    && str_contains($txtV, '16 horas') && str_contains($txtV, 'Salvador, 25 de novembro de 2026') && str_contains($txtV, 'Juliana Santos da Silva')
    && str_contains($txtV, 'Turma H-1') && !str_contains($txtV, '{'), 'Conteúdo: nome, polo da planilha, período, carga, local/data, responsável e a caixa nova', mb_substr($txtV, 0, 500));
$info = (string) shell_exec('pdfinfo ' . escapeshellarg($arqLar) . ' 2>/dev/null');
verificar(preg_match('/Pages:\s+2\b/', $info) && str_contains($info, '841.89 x 595.') , 'Duas páginas A4 paisagem', $info);
$txtP2 = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext -f 2 -l 2 ' . escapeshellarg($arqLar) . ' - 2>/dev/null'));
verificar(str_contains($txtP2, 'CONTEÚDO PROGRAMÁTICO') && str_contains($txtP2, '• Normas e regulamentos aplicáveis;') && str_contains($txtP2, '• Acidentes típicos e resgate.')
    && str_contains($txtP2, 'Carlos Menezes Prado') && str_contains($txtP2, 'Engenheiro de Segurança do Trabalho') && str_contains($txtP2, 'CREA 123456/BA')
    && str_contains($txtP2, 'LARISSA') === false && str_contains($txtP2, 'Larissa Teixeira Ramos') && str_contains($txtP2, 'Carga horária: 16 horas'),
    'Página 2: conteúdo programático em tópicos, instrutor do curso e nome do participante', $txtP2);
verificar(preg_match('/\bsmask\b/', (string) shell_exec('pdfimages -f 2 -l 2 -list ' . escapeshellarg($arqLar) . ' 2>/dev/null')) === 1, 'Página 2 leva a assinatura do instrutor do curso');
$txtP1 = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext -f 1 -l 1 ' . escapeshellarg($arqLar) . ' - 2>/dev/null'));
verificar(str_contains($txtP1, 'Responsável Técnico')
    && preg_match('/\bsmask\b/', (string) shell_exec('pdfimages -f 1 -l 1 -list ' . escapeshellarg($arqLar) . ' 2>/dev/null')) === 1,
    'Página 1: assinatura do responsável técnico sobre a linha', $txtP1);
// Modelo antigo, sem assinatura na página 1: botão inclui a assinatura padrão
$mOld = modelo_buscar((int) $mv['id']);
$lOld = modelo_layout($mOld);
$lOld['paginas'][0]['elementos'] = array_values(array_filter($lOld['paginas'][0]['elementos'], fn ($e) => ($e['tipo'] ?? '') !== 'imagem'));
modelo_salvar_layout($mOld, $lOld, []);
$r = $adm->get('/admin/modelos.php?id=' . $mv['id']);
verificar(str_contains($r['body'], 'Incluir assinatura padrão'), 'Modelo sem assinatura oferece a assinatura padrão do responsável');
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'responsavel']);
verificar($r['status'] === 303 && !modelo_sem_assinatura_responsavel(modelo_buscar((int) $mv['id']))
    && !str_contains($adm->get('/admin/modelos.php?id=' . $mv['id'])['body'], 'Incluir assinatura padrão'), 'Assinatura padrão incluída e o aviso some');
// Caso real: modelo antigo com outra imagem sobre a linha do responsável e o campo ainda sem valor fixo
$mOld = modelo_buscar((int) $mv['id']);
$lOld = modelo_layout($mOld);
$imgOld = array_values(array_filter($lOld['paginas'][0]['elementos'], fn ($e) => ($e['tipo'] ?? '') === 'imagem'))[0];
foreach ($lOld['paginas'][0]['elementos'] as $i => $e) {
    if (($e['tipo'] ?? '') === 'imagem') {
        $lOld['paginas'][0]['elementos'][$i]['rotulo'] = 'Banner';
    }
}
modelo_salvar_layout($mOld, $lOld, []);
$mapOld = json_decode((string) modelo_buscar((int) $mv['id'])['mapeamento'], true);
$mapOld[chave_campo('RESPONSÁVEL_TÉCNICO')] = ['tipo' => 'extra', 'valor' => 'RESPONSÁVEL_TÉCNICO'];
db()->prepare('UPDATE modelos_certificado SET mapeamento = ? WHERE id = ?')->execute([json_encode($mapOld, JSON_UNESCAPED_UNICODE), $mv['id']]);
$r = $adm->get('/admin/modelos.php?id=' . $mv['id']);
verificar(str_contains($r['body'], 'Incluir assinatura padrão') && str_contains($r['body'], 'será substituída'), 'Modelo com outra imagem na linha do responsável também oferece a assinatura padrão');
$adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'responsavel']);
$mNew = modelo_buscar((int) $mv['id']);
$imgsNew = array_values(array_filter(modelo_layout($mNew)['paginas'][0]['elementos'], fn ($e) => ($e['tipo'] ?? '') === 'imagem' && $e['arquivo'] !== IMAGEM_SELO_VALIDACAO));
$mapNew = json_decode((string) $mNew['mapeamento'], true);
verificar(count($imgsNew) === 1 && $imgsNew[0]['rotulo'] === 'Assinatura do responsável técnico' && !is_file($TMP . '/modelos/' . $imgOld['arquivo'])
    && ($mapNew[chave_campo('RESPONSÁVEL_TÉCNICO')]['valor'] ?? '') === 'Paulo Cézar Santos Silva Júnior',
    'Imagem antiga trocada pela assinatura padrão e nome do responsável preenchido', json_encode($imgsNew));



$mar = db()->query("SELECT * FROM certificados WHERE email = 'mario.filho@exemplo.com'")->fetch();
$txtM = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext ' . escapeshellarg($PASTA . '/' . $mar['arquivo_caminho']) . ' - 2>/dev/null'));
verificar(str_contains($txtM, "MÁRIO ÂNGELO D'ÁVILA CONCEIÇÃO DE ALBUQUERQUE FILHO") && str_contains($txtM, 'no dia 25/11/2026'), 'Nome longo com acentos e apóstrofo; curso de um dia');
$r = $hst->req('POST', '/admin/emissao.php', ['_csrf' => $tokH, 'acao' => 'enviar_um', 'id' => $lar['id']]);
$bruto = '';
usleep(300000);
foreach (glob($TMP . '/mail/*larissa.ramos@exemplo.com.eml') ?: [] as $f) {
    $bruto = (string) file_get_contents($f);
}
verificar(str_contains($bruto, 'filename="Certificado_Larissa_Teixeira_Ramos_SESI.pdf"'), 'Envio por e-mail com o PDF anexado (mesmo servidor sem LibreOffice)');
$r = $hst->get('/admin/modelos.php');
verificar($r['status'] === 200 && !str_contains($r['body'], 'LibreOffice') && !str_contains($r['body'], 'Word (.docx)'), 'Tela de modelos sem nenhuma menção a Word/LibreOffice');
$r = $hst->req('POST', '/admin/emissao.php', ['_csrf' => $tokH, 'acao' => 'gerar_um', 'id' => $lar['id']]);
verificar(is_file($arqLar), 'Gerar de novo funciona');

cenario('Modelo visual — assinatura com imagem');
$ass = imagecreatetruecolor(900, 400);
imagefill($ass, 0, 0, imagecolorallocate($ass, 250, 250, 246));           // papel quase branco
$tinta = imagecolorallocate($ass, 20, 40, 140);                           // caneta azul
imagesetthickness($ass, 7);
for ($i = 0; $i < 6; $i++) {
    imagearc($ass, 250 + $i * 80, 200, 160, 120 + $i * 10, 200, 340, $tinta);
}
imageline($ass, 200, 260, 760, 230, $tinta);
imagejpeg($ass, $TMP . '/assinatura.jpg', 92);
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'imagem', 'pagina' => '0', 'rotulo' => 'Assinatura Juliana', 'remover_fundo' => '1',
    'imagem' => new CURLFile($TMP . '/falso.pdf', 'image/png', 'ass.png')]);
verificar(str_contains($r['body'], 'PNG (de preferência com fundo transparente) ou JPG'), 'Arquivo que não é imagem é recusado');
$r = $adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'imagem', 'pagina' => '0', 'rotulo' => 'Assinatura Juliana', 'remover_fundo' => '1',
    'imagem' => new CURLFile($TMP . '/assinatura.jpg', 'image/jpeg', 'assinatura.jpg')]);
$mv = modelo_buscar((int) $mv['id']);
$layA = json_decode((string) $mv['layout'], true);
$elA = $layA['paginas'][0]['elementos'][0];
$pngA = $TMP . '/modelos/' . ($elA['arquivo'] ?? 'x');
verificar($r['status'] === 303 && ($elA['tipo'] ?? '') === 'imagem' && $elA['rotulo'] === 'Assinatura Juliana' && is_file($pngA), 'Assinatura incluída no modelo como imagem PNG', json_encode($elA));
$gA = imagecreatefrompng($pngA);
$cantoA = (imagecolorat($gA, 1, 1) >> 24) & 0x7F;
[$wA, $hA] = [imagesx($gA), imagesy($gA)];
verificar($cantoA === 127 && $wA < 900 && $hA < 400, "Fundo do papel removido (transparente) e margens cortadas ({$wA}×{$hA} px)");
$respA = null;
foreach ($layA['paginas'][0]['elementos'] as $e) {
    if (($e['tipo'] ?? '') === 'texto' && str_contains($e['texto'], 'RESPONSÁVEL')) {
        $respA = $e;
    }
}
verificar($respA && abs(($elA['x'] + $elA['l'] / 2) - ($respA['x'] + $respA['l'] / 2)) < 0.6 && $elA['y'] + $elA['a'] <= $respA['y'] && $elA['y'] + $elA['a'] > $respA['y'] - 4,
    'Posicionada sozinha sobre a linha da assinatura do responsável técnico');
$r = $adm->get('/admin/modelos.php?id=' . $mv['id'] . '&fundo=' . $elA['arquivo']);
verificar($r['status'] === 200 && ($r['h']['content-type'] ?? '') === 'image/png', 'Imagem disponível no editor (somente equipe)');
// editor salva movendo a assinatura; nome de arquivo estranho é descartado
$layA['paginas'][0]['elementos'][0]['x'] += 10;
$layA['paginas'][0]['elementos'][] = ['tipo' => 'imagem', 'arquivo' => '../../.env', 'x' => 1, 'y' => 1, 'l' => 10, 'a' => 10];
$adm->req('POST', '/admin/modelos.php?id=' . $mv['id'], ['_csrf' => $tokAdm, 'acao' => 'salvar', 'nome' => $mv['nome'], 'padrao' => '1', 'layout' => json_encode($layA)]);
$mv = modelo_buscar((int) $mv['id']);
$layB = json_decode((string) $mv['layout'], true);
$imgsB = array_values(array_filter($layB['paginas'][0]['elementos'], static fn ($e) => ($e['tipo'] ?? '') === 'imagem' && $e['arquivo'] !== IMAGEM_SELO_VALIDACAO));
verificar(count($imgsB) === 1 && abs($imgsB[0]['x'] - ($elA['x'] + 10)) < 0.01, 'Posição salva pelo editor; imagem de fora do modelo é ignorada');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $lar['id']]);
$arqA = $PASTA . '/' . db()->query('SELECT arquivo_caminho FROM certificados WHERE id = ' . (int) $lar['id'])->fetchColumn();
$lista = (string) shell_exec('pdfimages -list ' . escapeshellarg($arqA) . ' 2>/dev/null');
verificar(preg_match('/\bsmask\b/', $lista) === 1, 'PDF leva a assinatura com transparência (SMask)', $lista);
shell_exec('pdftoppm -png -r 100 -f 1 -l 1 ' . escapeshellarg($arqA) . ' ' . escapeshellarg($TMP . '/cert-ass'));
$rend = @imagecreatefrompng($TMP . '/cert-ass-1.png');
$px = static function ($mmx, $mmy) use ($rend) {
    $c = imagecolorat($rend, (int) round($mmx / 25.4 * 100), (int) round($mmy / 25.4 * 100));
    return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
};
$e = $imgsB[0];
$escuros = 0;
$claros = 0;
for ($i = 0; $i < 40; $i++) {
    for ($j = 0; $j < 15; $j++) {
        [$rr, $gg, $bb] = $px($e['x'] + $e['l'] * $i / 40, $e['y'] + $e['a'] * $j / 15);
        if ($bb > $rr + 40 && $rr < 120) {
            $escuros++;
        } elseif ($rr > 235 && $gg > 235) {
            $claros++;
        }
    }
}
verificar($rend && $escuros > 10 && $claros > 300, "Traço azul aparece e o fundo da arte continua visível ao redor ({$escuros} pontos de tinta)");

cenario('Emissão — escolher alunos (um ou mais)');
$iara = db()->query("SELECT * FROM certificados WHERE nome = 'Iara Sem Email Souza'")->fetch();
verificar((new Cliente($base, $TMP))->get('/admin/emissao.php?alunos=1')['status'] === 303, 'Lista de alunos só para a equipe logada');
$r = $adm->get('/admin/emissao.php?alunos=1&curso=CURSO003&turma=H-1');
$jl = json_decode($r['body'], true);
verificar(count($jl['alunos'] ?? []) === 2 && !str_contains($r['body'], 'cpf') && $jl['alunos'][0]['pdf'] === true, 'Lista da turma para escolher (sem CPF na resposta)', $r['body']);
$r = $adm->get('/admin/emissao.php?alunos=1&q=Larissa');
verificar(count(json_decode($r['body'], true)['alunos']) === 1, 'Busca por nome');
$r = $adm->get('/admin/emissao.php?sel=' . $lar['id'] . ',' . $mar['id']);
verificar(str_contains($r['body'], 'data-pre="' . $lar['id'] . ',' . $mar['id'] . '"') && str_contains($r['body'], 'Escolher alunos'), 'Tela de emissão abre com os alunos já escolhidos');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_lote', 'modo' => 'selecionados']);
verificar(str_contains($adm->get('/admin/emissao.php')['body'], 'Selecione pelo menos um aluno'), 'Sem nenhum aluno marcado: aviso');
array_map('unlink', glob($TMP . '/mail/*.eml') ?: []);
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_lote', 'modo' => 'selecionados', 'curso' => 'CURSO001', 'turma' => 'T-X',
    'ids[0]' => $mar['id'], 'ids[1]' => $iara['id'], 'assunto' => 'Certificado para você, {primeiro_nome}', 'mensagem' => 'Mensagem personalizada para {nome}.']);
$tS = db()->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 1')->fetch();
verificar((int) $tS['total'] === 1 && str_contains($tS['descricao'], '1 aluno(s) selecionado(s)'), 'Envio só para os escolhidos que podem receber (ignora curso/turma e aluno sem e-mail)', $tS['descricao']);
for ($i = 0; $i < 5; $i++) {
    $j = json_decode($adm->req('POST', '/admin/tarefa.php', ['_csrf' => $tokAdm, 'id' => $tS['id'], 'acao' => 'processar'])['body'], true);
    if (($j['status'] ?? '') !== 'processando') {
        break;
    }
}
$txtS = (string) ler_email('mario.filho@exemplo.com', $TMP . '/mail');
verificar(str_contains($txtS, 'Certificado para você, Mário') && str_contains($txtS, "Mensagem personalizada para Mário Ângelo D'Ávila"), 'Mensagem personalizada enviada ao aluno escolhido', $txtS);
verificar(emails_pendentes($TMP . '/mail') === 0, 'Nenhum outro aluno recebeu e-mail');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_lote', 'modo' => 'selecionados', 'ids[0]' => $lar['id'], 'escopo' => 'nao_enviados']);
$tS2 = db()->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 1')->fetch();
verificar((int) $tS2['total'] === 1 && json_decode($tS2['parametros'], true)['somente_nao_enviados'] === false, 'Aluno escolhido recebe mesmo se já recebeu antes (reenvio)');
$adm->req('POST', '/admin/tarefa.php', ['_csrf' => $tokAdm, 'id' => $tS2['id'], 'acao' => 'cancelar']);
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_lote', 'modo' => 'selecionados', 'ids[0]' => $iara['id'], 'ids[1]' => '999999']);
$tG = db()->query('SELECT * FROM tarefas ORDER BY id DESC LIMIT 1')->fetch();
verificar($tG['tipo'] === 'gerar' && (int) $tG['total'] === 1, 'Gerar PDF só dos escolhidos (IDs inexistentes ignorados)');
$r = $adm->get('/admin/certificados.php?curso=CURSO003');
verificar(str_contains($r['body'], 'id="form-selecao"') && substr_count($r['body'], 'data-selecao') === 2 && str_contains($r['body'], 'Enviar por e-mail…'),
    'Lista de certificados com caixas de seleção e ações para os selecionados');

cenario('Polo e local — campos padrão da planilha');
$csvP = "nome_aluno;cpf;email;curso;turma;carga_horaria;data_inicio;data_conclusao;empresa;Polo;Cidade\n"
    . 'Paula Ilhéus Santos;' . gerar_cpf(701) . ";paula.ilheus@exemplo.com;CURSO003;IL-1;8;25/11/2026;25/11/2026;EMPRESA SUL;Ilhéus;Ilhéus\n"
    . 'Pedro Só Polo;' . gerar_cpf(702) . ";pedro.polo@exemplo.com;CURSO003;IL-1;8;25/11/2026;25/11/2026;EMPRESA SUL;Itabuna;\n";
file_put_contents($TMP . '/import-polo.csv', $csvP);
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/import-polo.csv', 'text/csv', 'polo.csv')]);
$pau = db()->query("SELECT * FROM certificados WHERE email = 'paula.ilheus@exemplo.com'")->fetch();
$ped = db()->query("SELECT * FROM certificados WHERE email = 'pedro.polo@exemplo.com'")->fetch();
verificar($pau['polo'] === 'Ilhéus' && $pau['local'] === 'Ilhéus' && $ped['polo'] === 'Itabuna' && $ped['local'] === null, 'Colunas Polo e Cidade (sinônimo de local) importadas');
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/import-emissao.csv', 'text/csv', 'sem-polo.csv')]);
$csvSem = "nome_aluno;cpf;email;curso;turma\nPaula Ilhéus Santos;" . $pau['cpf'] . ";paula.ilheus@exemplo.com;CURSO003;IL-1\n";
file_put_contents($TMP . '/import-sem-polo.csv', $csvSem);
$adm->req('POST', '/admin/importar.php', ['_csrf' => $tokAdm, 'planilha' => new CURLFile($TMP . '/import-sem-polo.csv', 'text/csv', 'sem-polo.csv')]);
verificar(db()->query('SELECT polo FROM certificados WHERE id = ' . (int) $pau['id'])->fetchColumn() === 'Ilhéus', 'Reimportar sem a coluna não apaga o polo');
$dP = emissao_dados(certificados_para_emissao([(int) $ped['id']])[(int) $ped['id']]);
verificar($dP['polo'] === 'Itabuna' && $dP['local'] === 'Itabuna', 'Sem local, o certificado usa o polo como cidade da emissão');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $pau['id']]);
$arqP = $PASTA . '/' . db()->query('SELECT arquivo_caminho FROM certificados WHERE id = ' . (int) $pau['id'])->fetchColumn();
$txtP = preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext ' . escapeshellarg($arqP) . ' - 2>/dev/null'));
$dPau = emissao_dados(certificados_para_emissao([(int) $pau['id']])[(int) $pau['id']]);
verificar(str_contains($txtP, 'Gestão em SST – Ilhéus,') && str_contains($txtP, 'empresa EMPRESA SUL') && str_contains($txtP, '8 horas')
    && emissao_valor('LOCAL', modelo_mapeamento_sugerido(['LOCAL']), $dPau, []) === 'Ilhéus', 'Certificado mostra “SST – Ilhéus”; o campo LOCAL vem do cadastro', mb_substr($txtP, 0, 400));
$r = $adm->get('/admin/certificados.php?q=' . urlencode('Paula Ilhéus'));
verificar(str_contains($r['body'], 'selo-polo') && str_contains($r['body'], 'fa-location-dot'), 'Lista mostra o polo do aluno');
$r = $adm->get('/admin/exportar.php?q=' . urlencode('Paula Ilhéus'));
verificar(str_contains($r['body'], ';Polo;Local;') && str_contains($r['body'], ';Ilhéus;Ilhéus;'), 'Exportação traz Polo e Local');

cenario('Administrador padrão (primeiro acesso)');
$pad = new Cliente($base, $TMP);
$tp = $pad->csrfDaPagina($pad->get('/admin/login.php')['body']);
$r = $pad->req('POST', '/admin/login.php', ['_csrf' => $tp, 'email' => 'admin@sesi.local', 'senha' => 'SesiAdmin@2026']);
verificar($r['status'] === 303, 'Administrador padrão entra com a senha inicial');
$r = $pad->get('/admin/dashboard.php');
verificar($r['status'] === 303 && str_contains($r['h']['location'] ?? '', 'senha.php'), 'Senha provisória: o painel exige a troca antes de continuar');
$r = $pad->get('/admin/senha.php');
$tp = $pad->csrfDaPagina($r['body']);
verificar($r['status'] === 200 && str_contains($r['body'], 'senha provisória'), 'Tela de troca de senha');
$r = $pad->req('POST', '/admin/senha.php', ['_csrf' => $tp, 'senha_atual' => 'SesiAdmin@2026', 'senha_nova' => 'curta1', 'senha_confirmacao' => 'curta1']);
verificar(str_contains($r['body'], 'pelo menos 10 caracteres'), 'Senha fraca é recusada');
$r = $pad->req('POST', '/admin/senha.php', ['_csrf' => $tp, 'senha_atual' => 'errada', 'senha_nova' => 'NovaSenha2026x', 'senha_confirmacao' => 'NovaSenha2026x']);
verificar(str_contains($r['body'], 'senha atual não confere'), 'Exige a senha atual correta');
$r = $pad->req('POST', '/admin/senha.php', ['_csrf' => $tp, 'senha_atual' => 'SesiAdmin@2026', 'senha_nova' => 'NovaSenha2026x', 'senha_confirmacao' => 'NovaSenha2026x']);
verificar($r['status'] === 303 && $pad->get('/admin/dashboard.php')['status'] === 200
    && (int) db()->query("SELECT trocar_senha FROM administradores WHERE email = 'admin@sesi.local'")->fetchColumn() === 0, 'Depois da troca, o painel é liberado');

cenario('Administradores — cadastro e acesso');
$r = $adm->get('/admin/administradores.php');
verificar($r['status'] === 200 && str_contains($r['body'], 'admin@sesi.local') && str_contains($r['body'], 'administrador padrão'), 'Lista os acessos e alerta sobre o administrador padrão ativo');
$r = $adm->req('POST', '/admin/administradores.php', ['_csrf' => $tokAdm, 'acao' => 'criar', 'nome' => 'Beatriz Equipe', 'email' => 'beatriz.equipe@exemplo.com', 'senha' => 'fraca']);
verificar(str_contains($r['body'], 'pelo menos 10 caracteres'), 'Senha fraca recusada no cadastro');
$r = $adm->req('POST', '/admin/administradores.php', ['_csrf' => $tokAdm, 'acao' => 'criar', 'nome' => 'Beatriz Equipe', 'email' => 'beatriz.equipe@exemplo.com', 'senha' => 'Provisoria2026', 'trocar' => '1']);
$bea = db()->query("SELECT * FROM administradores WHERE email = 'beatriz.equipe@exemplo.com'")->fetch();
verificar($r['status'] === 303 && $bea && (int) $bea['trocar_senha'] === 1 && password_verify('Provisoria2026', $bea['senha_hash']), 'Novo administrador com senha provisória');
$r = $adm->req('POST', '/admin/administradores.php', ['_csrf' => $tokAdm, 'acao' => 'criar', 'nome' => 'Outra', 'email' => 'beatriz.equipe@exemplo.com', 'senha' => 'Provisoria2026']);
verificar(str_contains($r['body'], 'Já existe um administrador'), 'E-mail duplicado recusado');
$meuId = (int) db()->query("SELECT id FROM administradores WHERE email = '" . EMAIL_ADMIN . "'")->fetchColumn();
$adm->req('POST', '/admin/administradores.php', ['_csrf' => $tokAdm, 'acao' => 'alternar', 'id' => $meuId]);
verificar((int) db()->query("SELECT ativo FROM administradores WHERE id = {$meuId}")->fetchColumn() === 1, 'Não é possível desativar o próprio acesso');
$adm->req('POST', '/admin/administradores.php', ['_csrf' => $tokAdm, 'acao' => 'alternar', 'id' => $bea['id']]);
$b2 = new Cliente($base, $TMP);
$tb = $b2->csrfDaPagina($b2->get('/admin/login.php')['body']);
$r = $b2->req('POST', '/admin/login.php', ['_csrf' => $tb, 'email' => 'beatriz.equipe@exemplo.com', 'senha' => 'Provisoria2026']);
verificar($r['status'] === 200 && str_contains($r['body'], 'inválidos'), 'Acesso desativado não entra');
verificar((new Cliente($base, $TMP))->get('/admin/administradores.php')['status'] === 303 && (new Cliente($base, $TMP))->get('/admin/configuracoes.php')['status'] === 303, 'Páginas do sistema exigem login');

cenario('Configurações — mudar a pasta dos certificados (ex.: ida para a hospedagem)');
$r = $adm->get('/admin/configuracoes.php');
verificar($r['status'] === 200 && str_contains($r['body'], 'Padrão do .env') && str_contains($r['body'], 'Pasta dos certificados'), 'Tela mostra as pastas atuais e a origem');
$novaPasta = $TMP . '/hospedagem/certificados_sesi';
$r = $adm->req('POST', '/admin/configuracoes.php', ['_csrf' => $tokAdm, 'chave' => 'certificados.pasta', 'acao' => 'testar', 'caminho' => $novaPasta]);
verificar(str_contains($r['body'], 'A pasta não existe'), 'Testar: avisa que a pasta não existe');
$r = $adm->req('POST', '/admin/configuracoes.php', ['_csrf' => $tokAdm, 'chave' => 'certificados.pasta', 'acao' => 'salvar', 'caminho' => $novaPasta, 'criar' => '1', 'copiar' => '1', 'senha' => 'errada']);
verificar(str_contains($r['body'], 'Senha incorreta') && !is_dir($novaPasta), 'Salvar exige a senha do administrador');
$r = $adm->req('POST', '/admin/configuracoes.php', ['_csrf' => $tokAdm, 'chave' => 'certificados.pasta', 'acao' => 'salvar', 'caminho' => $RAIZ . '/public/assets/certs', 'criar' => '1', 'senha' => 'SenhaForte#2026']);
verificar(str_contains($r['body'], 'não pode ficar dentro de public'), 'Pasta dentro de public/ é recusada');
@rmdir($RAIZ . '/public/assets/certs');
$r = $adm->req('POST', '/admin/configuracoes.php', ['_csrf' => $tokAdm, 'chave' => 'certificados.pasta', 'acao' => 'salvar', 'caminho' => '../../etc', 'criar' => '1', 'senha' => 'SenhaForte#2026']);
verificar(str_contains($r['body'], 'Caminho inválido'), 'Caminho com ".." é recusado');
$qtdAntes = count(glob($PASTA . '/CURSO002/T-A/*.pdf'));
$r = $adm->req('POST', '/admin/configuracoes.php', ['_csrf' => $tokAdm, 'chave' => 'certificados.pasta', 'acao' => 'salvar', 'caminho' => $novaPasta, 'criar' => '1', 'copiar' => '1', 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 303 && is_dir($novaPasta) && count(glob($novaPasta . '/CURSO002/T-A/*.pdf')) === $qtdAntes && $qtdAntes > 0
    && db()->query("SELECT valor FROM configuracoes WHERE chave = 'certificados.pasta'")->fetchColumn() === realpath($novaPasta), 'Pasta nova criada, PDFs copiados com as subpastas e caminho salvo');
$idGab = (int) db()->query("SELECT id FROM certificados WHERE email = 'gabriela.nunes@exemplo.com'")->fetchColumn();
unlink($PASTA . '/CURSO002/T-A/Certificado - Gabriela Nunes Costa.pdf');
$r = $adm->get('/admin/emissao.php?ver=' . $idGab);
verificar($r['status'] === 200 && str_starts_with($r['body'], '%PDF-'), 'O sistema passa a ler os PDFs da pasta nova (sem editar o .env)');
$r = $adm->get('/admin/configuracoes.php');
verificar(str_contains($r['body'], 'Definida no painel') && str_contains($r['body'], 'Usar o .env'), 'Tela indica que a pasta foi definida no painel');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $idGab]);
verificar(is_file($novaPasta . '/CURSO002/T-A/Certificado - Gabriela Nunes Costa.pdf'), 'Certificados gerados vão para a pasta nova');
copy($novaPasta . '/CURSO002/T-A/Certificado - Gabriela Nunes Costa.pdf', $PASTA . '/CURSO002/T-A/Certificado - Gabriela Nunes Costa.pdf');
$r = $adm->req('POST', '/admin/configuracoes.php', ['_csrf' => $tokAdm, 'chave' => 'certificados.pasta', 'acao' => 'restaurar', 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 303 && !db()->query("SELECT COUNT(*) FROM configuracoes WHERE chave = 'certificados.pasta'")->fetchColumn(), 'Voltar ao padrão do .env');
verificar((int) db()->query("SELECT COUNT(*) FROM auditoria_admin WHERE acao = 'configuracao_alterada'")->fetchColumn() >= 2, 'Mudanças de pasta registradas na auditoria');

cenario('Volume — modelo visual');
$t0 = microtime(true);
$mvAtual = modelo_buscar((int) $mv['id']);
$mapaAtual = json_decode((string) $mvAtual['mapeamento'], true);
for ($i = 0; $i < 100; $i++) {
    $dd = emissao_dados(['nome' => 'Participante Número ' . $i, 'curso' => 'C', 'carga_horaria' => '8', 'data_inicio' => '2026-11-25', 'data_conclusao' => '2026-11-25', 'data_emissao' => '2026-11-25']);
    modelo_visual_pdf($mvAtual, static fn ($c) => emissao_valor($c, $mapaAtual, $dd, []), 'x');
}
$seg = microtime(true) - $t0;
verificar($seg < 20, sprintf('100 certificados em %.1fs (%.0f ms cada)', $seg, $seg * 10));

/* ================================================================== */
/* VALIDAÇÃO DE AUTENTICIDADE (código + QR Code + consulta pública)   */
/* ================================================================== */
function qr_ler_pdf(string $pdf): array
{
    $png = tempnam(sys_get_temp_dir(), 'qr');
    exec('pdftoppm -r 220 -f 1 -l 1 -png -singlefile ' . escapeshellarg($pdf) . ' ' . escapeshellarg($png) . ' 2>/dev/null');
    $py = 'import sys,zxingcpp; from PIL import Image; print("\n".join(r.text for r in zxingcpp.read_barcodes(Image.open(sys.argv[1]))))';
    $saida = (string) shell_exec('python3 -c ' . escapeshellarg($py) . ' ' . escapeshellarg($png . '.png') . ' 2>/dev/null');
    @unlink($png);
    @unlink($png . '.png');
    return array_values(array_filter(array_map('trim', explode("\n", $saida))));
}
function pdf_texto(string $pdf): string
{
    return (string) shell_exec('pdftotext -layout ' . escapeshellarg($pdf) . ' - 2>/dev/null');
}
$temZxing = trim((string) shell_exec('python3 -c "import zxingcpp,PIL;print(1)" 2>/dev/null')) === '1' && trim((string) shell_exec('command -v pdftoppm')) !== '';
$val = new Cliente($base, $TMP);

cenario('Validação — unitário: código único, formato e QR Code');
$codigos = [];
for ($i = 0; $i < 2000; $i++) {
    $codigos[] = gerarCodigoValidacao();
}
verificar(count(array_unique($codigos)) === 2000 && preg_match('/^RSC-SESI-' . date('Y') . '-[A-F0-9]{12}$/', $codigos[0]) === 1,
    'gerarCodigoValidacao(): 2.000 códigos distintos no formato RSC-SESI-ANO-XXXXXXXXXXXX (random_bytes)', $codigos[0]);
$cpfsBanco = db()->query('SELECT cpf FROM certificados WHERE cpf IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
$comDado = array_filter($codigos, static fn ($c) => str_contains($c, '@') || array_filter($cpfsBanco, static fn ($cpf) => str_contains($c, (string) $cpf)));
verificar(!$comDado && count($cpfsBanco) > 0, 'O código não contém CPF, e-mail nem dado pessoal (é aleatório)');
verificar(validacao_normalizar_codigo('  rsc-sesi-2026-a8f92c71b5d3 ') === 'RSC-SESI-2026-A8F92C71B5D3'
    && validacao_normalizar_codigo("RSC-SESI-2026-A8F92C71B5D3' OR 1=1") === null && validacao_normalizar_codigo('<script>') === null,
    'Normaliza o código digitado e rejeita formatos inválidos/maliciosos');
$m = QrCodigo::gerar('https://certificados.sesi.org.br/validar.php?codigo=RSC-SESI-2026-A8F92C71B5D3', 'M');
verificar(count($m) === 37 || count($m) === 33 || count($m) === 41, 'QR Code gerado localmente em PHP (sem serviço externo)', (string) count($m));

cenario('Validação — emissão individual com código e QR Code');
$jonas = db()->query("SELECT * FROM certificados WHERE nome = 'Jonas Turma B Lima'")->fetch();
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $jonas['id']]);
$jonas = db()->query("SELECT * FROM certificados WHERE id = " . (int) $jonas['id'])->fetch();
$arqJonas = $PASTA . '/' . $jonas['arquivo_caminho'];
$codJonas = (string) $jonas['codigo_validacao'];
verificar(preg_match('/^RSC-SESI-\d{4}-[A-F0-9]{12}$/', $codJonas) === 1 && (int) $jonas['validacao_no_pdf'] === 1, 'Teste 1: certificado individual recebe código de validação', $codJonas);
verificar($jonas['hash_pdf'] === hash_file('sha256', $arqJonas), 'SHA-256 do PDF final registrado no banco');
$txt = pdf_texto($arqJonas);
verificar(str_contains($txt, 'Valide a autenticidade deste certificado') && str_contains($txt, $codJonas) && str_contains($txt, '/validar.php'),
    'Código, texto "Valide a autenticidade…" e endereço impressos no rodapé do PDF');
verificar(str_contains((string) file_get_contents($arqJonas), '/URI (') && str_contains((string) file_get_contents($arqJonas), 'validar.php?codigo=' . $codJonas), 'Código e QR Code clicáveis no PDF (link)');
if ($temZxing) {
    $lidos = qr_ler_pdf($arqJonas);
    verificar(in_array($base . '/validar.php?codigo=' . $codJonas, $lidos, true), 'Teste 2: o QR Code impresso é lido por um leitor real e abre a URL de validação', implode(' | ', $lidos));
}
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $jonas['id']]);
$j2 = db()->query("SELECT codigo_validacao, hash_pdf FROM certificados WHERE id = " . (int) $jonas['id'])->fetch();
verificar($j2['codigo_validacao'] === $codJonas && $j2['hash_pdf'] === hash_file('sha256', $arqJonas), 'Reemitir mantém o mesmo código (permanente) e atualiza o SHA-256');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'enviar_um', 'id' => $jonas['id']]);
$emlOk = false;
for ($t = 0; $t < 40 && !$emlOk; $t++) {
    foreach (glob($TMP . '/mail/*jonas.lima@exemplo.com.eml') ?: [] as $eml) {
        $bruto = (string) file_get_contents($eml);
        if (preg_match('/Content-Type: application\/pdf.*?\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+?)\r?\n--/s', $bruto, $mm)
            && hash('sha256', base64_decode(preg_replace('/\s+/', '', $mm[1]))) === hash_file('sha256', $arqJonas)) {
            $emlOk = true;
        }
    }
    $emlOk || usleep(150000);
}
ler_email('jonas.lima@exemplo.com', $TMP . '/mail', 1);
verificar($emlOk, 'Teste 15: envio por e-mail continua funcionando (anexa o PDF novo, com QR Code)');

cenario('Validação — emissão em lote (25 certificados)');
$insLote = db()->prepare("INSERT INTO certificados (nome, nome_normalizado, cpf, email, curso, turma, carga_horaria, data_inicio, data_conclusao, data_emissao, empresa, status)
                          VALUES (?, ?, ?, NULL, 'CURSO002', 'T-VAL', '8', '2026-11-25', '2026-11-25', '2026-11-25', 'EMPRESA EXEMPLO LTDA', 'ativo')");
$idsLote = [];
for ($i = 1; $i <= 25; $i++) {
    $nomeL = 'Participante Lote ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . ' Silva';
    $insLote->execute([$nomeL, texto_normalizar($nomeL), gerar_cpf(800 + $i)]);
    $idsLote[] = (int) db()->lastInsertId();
}
[$hostAnt, $scriptAnt] = [$_SERVER['HTTP_HOST'] ?? null, $_SERVER['SCRIPT_NAME'] ?? null];
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $PORTA;
$_SERVER['SCRIPT_NAME'] = '/admin/emissao.php';   // como no servidor web
$resLote = gerar_certificados($idsLote);
[$_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']] = [$hostAnt, $scriptAnt];
$okLote = count(array_filter($resLote, static fn ($x) => $x['status'] === 'ok'));
$lote = db()->query('SELECT id, codigo_validacao, hash_pdf, arquivo_caminho FROM certificados WHERE id IN (' . implode(',', $idsLote) . ')')->fetchAll();
$codsLote = array_column($lote, 'codigo_validacao');
verificar($okLote === 25 && count(array_unique(array_filter($codsLote))) === 25, 'Teste 3: lote de 25 — 25 PDFs com 25 códigos diferentes', "ok={$okLote}");
$hashOk = 0;
foreach ($lote as $l) {
    $hashOk += (int) ($l['hash_pdf'] === hash_file('sha256', $PASTA . '/' . $l['arquivo_caminho']));
}
verificar($hashOk === 25, 'Teste 3: cada PDF do lote com o próprio SHA-256 registrado');
verificar(count(array_unique($codsLote)) === (int) db()->query("SELECT COUNT(DISTINCT codigo_validacao) FROM certificados WHERE id IN (" . implode(',', $idsLote) . ")")->fetchColumn(),
    'Índice UNIQUE impede código repetido no banco');
try {
    db()->prepare('UPDATE certificados SET codigo_validacao = ? WHERE id = ?')->execute([$codsLote[0], $idsLote[1]]);
    verificar(false, 'Banco recusa código duplicado');
} catch (PDOException $e) {
    verificar($e->getCode() === '23000', 'Banco recusa código duplicado (UNIQUE)');
}
if ($temZxing) {
    $l5 = $lote[4];
    verificar(in_array($base . '/validar.php?codigo=' . $l5['codigo_validacao'], qr_ler_pdf($PASTA . '/' . $l5['arquivo_caminho']), true), 'QR Code de um certificado do lote aponta para o próprio código', implode(' | ', qr_ler_pdf($PASTA . '/' . $l5['arquivo_caminho'])) . ' / ' . $l5['codigo_validacao']);
}

cenario('Validação — página pública');
limpar_limites();
$r = $val->get('/validar.php');
verificar($r['status'] === 200 && str_contains($r['body'], 'VALIDAÇÃO DE CERTIFICADOS') && str_contains($r['body'], 'VERIFICAR CERTIFICADO')
    && str_contains($r['body'], 'Digite o código de validação') && str_contains($r['body'], 'noindex'), 'Página validar.php com título, campo e botão (não indexada)');
$r = $val->get('/validar.php?codigo=' . $codJonas);
verificar($r['status'] === 200 && str_contains($r['body'], 'CERTIFICADO VÁLIDO') && str_contains($r['body'], 'Jonas Turma B Lima')
    && str_contains($r['body'], 'A autenticidade deste certificado foi confirmada em nossa base de dados.') && str_contains($r['body'], $codJonas)
    && str_contains($r['body'], '8 horas') && str_contains($r['body'], 'Data da consulta'), 'Teste 4: código válido mostra selo verde, nome, curso, carga horária, emissão e código');
verificar(!str_contains($r['body'], cpf_formatar($jonas['cpf'])) && !str_contains($r['body'], $jonas['cpf']) && !str_contains($r['body'], 'jonas.lima@')
    && !preg_match('/name="id"|certificado_id|arquivo_caminho|CURSO002\/T-B/', $r['body']), 'Validação não exibe CPF, e-mail, IDs internos nem caminho do arquivo');
verificar(str_contains($r['body'], 'Arquivo original íntegro'), 'Integridade: PDF armazenado confere com o SHA-256');
$r2 = $val->get('/validar.php?codigo=' . strtolower($codJonas) . '&f=1');
verificar(str_contains($r2['body'], 'CERTIFICADO VÁLIDO'), 'Código digitado em minúsculas também é aceito');
$orig = db()->query("SELECT origem FROM validacao_consultas WHERE codigo = " . db()->quote($codJonas) . " ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
verificar($orig === ['qrcode', 'digitado'], 'Teste 13: consultas registradas com data, resultado e origem (QR Code / digitado)', implode(',', $orig));
$colsC = db()->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'validacao_consultas'")->fetchAll(PDO::FETCH_COLUMN);
verificar(!array_intersect(['ip', 'user_agent', 'cpf', 'email'], $colsC), 'Histórico de consultas sem IP nem dados pessoais (LGPD)');
$r = $val->get('/validar.php?codigo=RSC-SESI-2026-000000000000&f=1');
verificar(str_contains($r['body'], 'Não encontramos um certificado correspondente ao código informado. Verifique o código e tente novamente.'), 'Teste 5: código inexistente mostra a mensagem de não encontrado');
$r = $val->get('/validar.php?codigo=' . rawurlencode('"><script>alert(1)</script>') . '&f=1');
verificar(!str_contains($r['body'], '<script>alert(1)') && str_contains($r['body'], 'Não encontramos'), 'Entrada maliciosa é escapada (XSS) e tratada como não encontrada');
$r = $val->get('/validar.php?codigo=' . rawurlencode("RSC-SESI-2026-A' OR '1'='1") . '&f=1');
verificar($r['status'] === 200 && str_contains($r['body'], 'Não encontramos'), 'Tentativa de SQL injection não tem efeito (prepared statements)');
$r = $val->get('/validar.php?codigo=' . $codJonas . '&arquivo=baixar');
verificar($r['status'] === 200 && str_starts_with($r['body'], '%PDF-') && hash('sha256', $r['body']) === $jonas['hash_pdf'] || hash('sha256', $r['body']) === $j2['hash_pdf'],
    'Teste 7: download do PDF original pela validação (mesmo SHA-256)');
verificar(str_contains($r['h']['content-disposition'] ?? '', 'attachment') && ($r['h']['cache-control'] ?? '') !== '', 'Download com cabeçalhos seguros (attachment, sem cache)');
$r = $val->get('/validar.php?codigo=RSC-SESI-2026-000000000000&arquivo=baixar');
verificar($r['status'] === 404, 'Download com código inexistente é recusado');
$r = $val->get('/validar.php?codigo=' . $codJonas . '&arquivo=../../.env');
verificar(!str_starts_with($r['body'], 'APP_') && !str_contains($r['body'], 'DB_PASS'), 'Parâmetro de arquivo não permite ler outros arquivos');

cenario('Validação — PDF alterado (integridade)');
$bkp = (string) file_get_contents($arqJonas);
file_put_contents($arqJonas, $bkp . "\n% alterado");
$r = $val->get('/validar.php?codigo=' . $codJonas . '&f=1');
verificar(str_contains($r['body'], 'CERTIFICADO VÁLIDO') && str_contains($r['body'], 'Não foi possível confirmar a integridade') && !str_contains($r['body'], 'arquivo=baixar'),
    'Teste 12: PDF armazenado alterado é detectado (SHA-256 diverge) e o download é ocultado');
$r = $val->get('/validar.php?codigo=' . $codJonas . '&arquivo=baixar');
verificar($r['status'] === 409, 'Download do PDF alterado é bloqueado');
file_put_contents($arqJonas, $bkp);
$r = $val->get('/validar.php?codigo=' . $codJonas . '&f=1');
verificar(str_contains($r['body'], 'Arquivo original íntegro') && str_contains($r['body'], 'data-hash="' . hash('sha256', $bkp) . '"'),
    'Arquivo restaurado volta a conferir; página oferece conferência local de uma cópia (SHA-256 no navegador)');

cenario('Validação — painel administrativo');
$r = $anon->get('/admin/validacao.php');
verificar($r['status'] === 303, 'Teste 9: painel de validação exige login de administrador');
$r = $anon->req('POST', '/admin/validacao.php', ['acao' => 'cancelar', 'id' => $jonas['id'], 'motivo' => 'xxxxxx', 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 303 || $r['status'] === 419, 'Cancelar sem sessão é recusado');
$r = $adm->get('/admin/validacao.php?q=Jonas');
verificar($r['status'] === 200 && str_contains($r['body'], 'Validação de certificados') && str_contains($r['body'], $codJonas), 'Lista de certificados com códigos');
$r = $adm->get('/admin/validacao.php?q=' . substr($codJonas, -12));
verificar(str_contains($r['body'], 'Jonas Turma B Lima') && !str_contains($r['body'], 'Participante Lote 01'), 'Busca por código');
$r = $adm->get('/admin/validacao.php?q=Lote+07');
verificar(str_contains($r['body'], 'Participante Lote 07 Silva') && !str_contains($r['body'], 'Jonas Turma B Lima'), 'Busca por nome');
$r = $adm->get('/admin/validacao.php?curso=CURSO002&turma=T-VAL');
verificar(substr_count($r['body'], 'Participante Lote') === 25 || str_contains($r['body'], '25 certificado(s)'), 'Filtro por curso e turma');
$r = $adm->get('/admin/validacao.php?de=2026-11-25&ate=2026-11-25&situacao=valido');
verificar($r['status'] === 200 && str_contains($r['body'], 'Participante Lote'), 'Filtro por período de emissão e situação');
$r = $adm->get('/admin/validacao.php?id=' . $jonas['id']);
verificar(str_contains($r['body'], '<svg') && str_contains($r['body'], 'Copiar endereço') && str_contains($r['body'], '/validar.php?codigo=' . $codJonas)
    && str_contains($r['body'], 'Histórico do documento') && str_contains($r['body'], 'Consultas públicas deste certificado'), 'Detalhes: QR Code, copiar URL, histórico e consultas');
$r = $adm->get('/admin/validacao.php?id=' . $jonas['id'] . '&qr=svg');
verificar($r['status'] === 200 && str_contains($r['h']['content-type'] ?? '', 'image/svg+xml') && str_contains($r['body'], '<path'), 'Baixar QR Code (SVG)');
$tokVal = $adm->csrfDaPagina($adm->get('/admin/validacao.php?id=' . $jonas['id'])['body']);

cenario('Validação — cancelamento');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => 'invalido', 'acao' => 'cancelar', 'id' => $jonas['id'], 'motivo' => 'Dados incorretos', 'senha' => 'SenhaForte#2026']);
verificar($r['status'] === 419, 'Teste 10: cancelar com token CSRF inválido é recusado');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'cancelar', 'id' => $jonas['id'], 'motivo' => 'Dados incorretos', 'senha' => 'errada']);
verificar(str_contains($r['body'], 'Senha incorreta') && db()->query('SELECT status_validacao FROM certificados WHERE id = ' . (int) $jonas['id'])->fetchColumn() === 'valido', 'Cancelar exige a senha do administrador');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'cancelar', 'id' => $jonas['id'], 'motivo' => 'x', 'senha' => 'SenhaForte#2026']);
verificar(db()->query('SELECT status_validacao FROM certificados WHERE id = ' . (int) $jonas['id'])->fetchColumn() === 'valido', 'Cancelar exige motivo');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'cancelar', 'id' => $jonas['id'], 'motivo' => 'Emitido com dados incorretos', 'senha' => 'SenhaForte#2026']);
$jc = db()->query('SELECT * FROM certificados WHERE id = ' . (int) $jonas['id'])->fetch();
verificar($r['status'] === 303 && $jc && $jc['status_validacao'] === 'cancelado' && $jc['cancelado_em'] && (int) $jc['cancelado_por'] > 0
    && $jc['cancelamento_motivo'] === 'Emitido com dados incorretos' && $jc['codigo_validacao'] === $codJonas && is_file($arqJonas),
    'Teste 6/9: cancelado com administrador, data e motivo — registro e PDF preservados (nada excluído)');
verificar((int) db()->query("SELECT COUNT(*) FROM validacao_eventos WHERE certificado_id = {$jonas['id']} AND acao = 'cancelado'")->fetchColumn() === 1
    && (int) db()->query("SELECT COUNT(*) FROM auditoria_admin WHERE acao = 'certificado_cancelado'")->fetchColumn() >= 1, 'Teste 14: cancelamento registrado no histórico e na auditoria');
$r = $val->get('/validar.php?codigo=' . $codJonas . '&f=1');
verificar(str_contains($r['body'], 'CERTIFICADO CANCELADO') && str_contains($r['body'], 'não possui validade') && !str_contains($r['body'], 'arquivo=baixar')
    && !str_contains($r['body'], 'Jonas Turma B Lima'), 'Teste 6: consulta pública mostra selo vermelho, sem download e sem dados do participante');
$r = $val->get('/validar.php?codigo=' . $codJonas . '&arquivo=baixar');
verificar($r['status'] === 404, 'Download de certificado cancelado é bloqueado');
$r = $adm->req('POST', '/admin/emissao.php', ['_csrf' => $tokAdm, 'acao' => 'gerar_um', 'id' => $jonas['id']]);
verificar(hash_file('sha256', $arqJonas) === $jc['hash_pdf'], 'Certificado cancelado não é reemitido');
try {
    enviar_certificado_email(db()->query("SELECT c.*, COALESCE(cu.nome, c.curso) AS curso_nome FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso WHERE c.id = " . (int) $jonas["id"])->fetch());
    $bloq = false;
} catch (Throwable $e) {
    $bloq = str_contains($e->getMessage(), 'cancelado');
}
verificar($bloq, 'Certificado cancelado não é enviado por e-mail');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'reativar', 'id' => $jonas['id'], 'motivo' => 'Cancelado por engano', 'senha' => 'SenhaForte#2026']);
verificar(db()->query('SELECT status_validacao FROM certificados WHERE id = ' . (int) $jonas['id'])->fetchColumn() === 'valido'
    && str_contains($val->get('/validar.php?codigo=' . $codJonas . '&f=1')['body'], 'CERTIFICADO VÁLIDO'), 'Reativar (com motivo e senha) devolve a validade');
db()->exec("UPDATE certificados SET status = 'inativo' WHERE id = {$idsLote[0]}");
$r = $val->get('/validar.php?codigo=' . $codsLote[array_search($idsLote[0], array_column($lote, 'id'), true)] . '&f=1');
verificar(str_contains($r['body'], 'Não encontramos'), 'Certificado inativo no portal aparece como não encontrado');
db()->exec("UPDATE certificados SET status = 'ativo' WHERE id = {$idsLote[0]}");

cenario('Validação — certificados anteriores (sem modificar PDFs)');
$antes = [];
foreach (db()->query('SELECT id, arquivo_caminho FROM certificados WHERE codigo_validacao IS NULL AND arquivo_caminho IS NOT NULL')->fetchAll() as $l) {
    $antes[$l['id']] = hash_file('sha256', $PASTA . '/' . $l['arquivo_caminho']);
}
$semCod = (int) db()->query('SELECT COUNT(*) FROM certificados WHERE codigo_validacao IS NULL')->fetchColumn();
$r = $adm->get('/admin/validacao.php');
verificar($semCod > 0 && str_contains($r['body'], 'ainda sem código de validação'), 'Painel avisa quantos certificados anteriores estão sem código', (string) $semCod);
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'migrar']);
$depois = db()->query('SELECT id, arquivo_caminho, hash_pdf, validacao_no_pdf FROM certificados WHERE id IN (' . implode(',', array_keys($antes) ?: [0]) . ')')->fetchAll();
$intactos = 0;
foreach ($depois as $l) {
    $ehPdf = str_starts_with((string) file_get_contents($PASTA . '/' . $l['arquivo_caminho'], false, null, 0, 5), '%PDF-');
    // PDF válido: hash registrado; arquivo que não é PDF (ex.: HTML renomeado): nada é registrado
    $intactos += (int) (hash_file('sha256', $PASTA . '/' . $l['arquivo_caminho']) === $antes[$l['id']] && (int) $l['validacao_no_pdf'] === 0
        && ($ehPdf ? $l['hash_pdf'] === $antes[$l['id']] : $l['hash_pdf'] === null));
}
verificar((int) db()->query('SELECT COUNT(*) FROM certificados WHERE codigo_validacao IS NULL')->fetchColumn() === 0, 'Teste 16: códigos gerados para todos os certificados anteriores');
verificar(count($antes) > 0 && $intactos === count($antes), 'Teste 16: PDFs antigos preservados byte a byte (só o SHA-256 é registrado)', "{$intactos}/" . count($antes));
$cg = db()->query('SELECT c.id, c.codigo_validacao FROM certificados c WHERE c.validacao_no_pdf = 0 AND c.arquivo_caminho IS NOT NULL AND c.status = \'ativo\' AND c.curso = \'CURSO002\' LIMIT 1')->fetch();
if ($cg) {
    $r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'reemitir', 'id' => $cg['id']]);
    $cg2 = db()->query('SELECT codigo_validacao, validacao_no_pdf FROM certificados WHERE id = ' . (int) $cg['id'])->fetch();
    verificar($cg2['codigo_validacao'] === $cg['codigo_validacao'] && (int) $cg2['validacao_no_pdf'] === 1, 'Reemitir antigo com QR Code (autorizado pelo admin) mantém o código');
}
$r = $val->get('/validar.php?codigo=' . db()->query('SELECT codigo_validacao FROM certificados WHERE validacao_no_pdf = 0 AND arquivo_caminho IS NOT NULL AND status = \'ativo\' LIMIT 1')->fetchColumn() . '&f=1');
verificar(str_contains($r['body'], 'CERTIFICADO VÁLIDO'), 'Certificado antigo (sem QR no PDF) é validado pelo código');

cenario('Validação — relatório, configuração e limite de consultas');
$r = $adm->get('/admin/validacao.php?ver=consultas');
verificar(str_contains($r['body'], 'Consultas e relatório') && str_contains($r['body'], $codJonas) && str_contains($r['body'], 'Não encontrado'), 'Relatório de consultas (data, código, resultado, origem)');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'config', 'url' => 'javascript:alert(1)', 'prefixo' => 'RSC-SESI', 'instituicao' => 'SESI', 'ativa' => '1', 'qrcode' => '1']);
verificar(str_contains($r['body'], 'Informe o endereço completo'), 'Configuração recusa URL inválida');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'config', 'url' => 'https://certificados.exemplo.org.br/validar.php', 'prefixo' => 'RSC-SESI',
    'instituicao' => 'SESI — Serviço Social da Indústria', 'texto' => '', 'ativa' => '1', 'qrcode' => '1']);
verificar($r['status'] === 303 && db()->query("SELECT valor FROM configuracoes WHERE chave = 'validacao.download_publico'")->fetchColumn() === '0', 'Configuração centralizada salva (URL, prefixo, download público)');
$r = $val->get('/validar.php?codigo=' . $codJonas . '&f=1');
verificar(str_contains($r['body'], 'CERTIFICADO VÁLIDO') && !str_contains($r['body'], 'arquivo=baixar'), 'Download público desligado: botão some');
verificar($val->get('/validar.php?codigo=' . $codJonas . '&arquivo=baixar')['status'] === 404, 'Download público desligado: rota bloqueada');
$r = $adm->get('/admin/validacao.php?id=' . $jonas['id']);
verificar(str_contains($r['body'], 'https://certificados.exemplo.org.br/validar.php?codigo=' . $codJonas), 'URL pública configurada é usada no QR Code/endereço');
$r = $adm->req('POST', '/admin/validacao.php', ['_csrf' => $tokVal, 'acao' => 'config', 'url' => '', 'prefixo' => 'RSC-SESI', 'instituicao' => 'SESI — Serviço Social da Indústria',
    'ativa' => '1', 'qrcode' => '1', 'download_publico' => '1']);
limpar_limites();
$bloqueado = false;
for ($i = 0; $i < 35; $i++) {
    $r = $val->get('/validar.php?codigo=RSC-SESI-2026-' . strtoupper(bin2hex(random_bytes(6))) . '&f=1');
    if (str_contains($r['body'], 'Muitas consultas')) {
        $bloqueado = $i;
        break;
    }
}
verificar($bloqueado !== false && $bloqueado >= 25, 'Teste 11: consultas em massa são limitadas por IP (anti-enumeração)', (string) $bloqueado);
limpar_limites();

cenario('Validação — portal do participante continua igual');
$r = $anon->get('/');
verificar($r['status'] === 200 && str_contains($r['body'], 'Portal de Consulta de Certificados') && str_contains($r['body'], 'Validar certificado'), 'Consulta por CPF/e-mail intacta; menu ganha "Validar certificado"');

cenario('Validação — migração incremental e reversível');
$rev = 'portal_teste_reversao';
$pdoR = new PDO($dsn . ';charset=utf8mb4', $dbEnv['DB_USER'], $dbEnv['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdoR->exec("DROP DATABASE IF EXISTS {$rev}");
$pdoR->exec(str_replace('portal_certificados_sesi', $rev, (string) file_get_contents($RAIZ . '/database/schema.sql')));
$cli = 'mysql ' . ($dbEnv['DB_SOCKET'] !== '' ? '--socket=' . escapeshellarg($dbEnv['DB_SOCKET']) : '-h ' . escapeshellarg($dbEnv['DB_HOST']) . ' -P ' . escapeshellarg($dbEnv['DB_PORT']))
    . ' -u ' . escapeshellarg($dbEnv['DB_USER']) . ($dbEnv['DB_PASS'] !== '' ? ' -p' . escapeshellarg($dbEnv['DB_PASS']) : '') . ' ' . $rev . ' < ';
$pdoR->exec("INSERT INTO {$rev}.certificados (nome, nome_normalizado, curso) VALUES ('Dado Existente', 'dado existente', 'C1')");
exec($cli . escapeshellarg($RAIZ . '/database/reverter-validacao.sql') . ' 2>&1', $o1, $s1);
$colsR = $pdoR->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$rev}' AND TABLE_NAME = 'certificados' AND COLUMN_NAME LIKE '%validacao%'")->fetchColumn();
verificar($s1 === 0 && (int) $colsR === 0 && (int) $pdoR->query("SELECT COUNT(*) FROM {$rev}.certificados")->fetchColumn() === 1, 'Script de reversão remove só o módulo (dados preservados)', implode(' ', $o1));
exec($cli . escapeshellarg($RAIZ . '/database/atualizacao-validacao.sql') . ' 2>&1', $o2, $s2);
exec($cli . escapeshellarg($RAIZ . '/database/atualizacao-validacao.sql') . ' 2>&1', $o3, $s3);
$colsR = $pdoR->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$rev}' AND TABLE_NAME = 'certificados' AND COLUMN_NAME IN ('codigo_validacao','hash_pdf','status_validacao','data_validacao')")->fetchColumn();
verificar($s2 === 0 && $s3 === 0 && (int) $colsR === 4 && (int) $pdoR->query("SELECT COUNT(*) FROM {$rev}.certificados")->fetchColumn() === 1,
    'Migração incremental: aplica sobre banco existente, pode rodar 2x, sem apagar dados', implode(' ', array_merge($o2, $o3)));
$pdoR->exec("DROP DATABASE IF EXISTS {$rev}");
$pdoR = null;

cenario('Logout administrativo');
$r = $adm->req('POST', '/admin/logout.php', ['_csrf' => $tokAdm]);
verificar($r['status'] === 303 && $adm->get('/admin/dashboard.php')['status'] === 303, 'Após logout, o painel volta a exigir login');

/* ------------------------------------------------------------------ */
echo PHP_EOL . str_repeat('=', 60) . PHP_EOL;
printf("Resultado: \033[32m%d aprovados\033[0m, %s%d reprovados\033[0m%s", $resultados['ok'], $resultados['falha'] ? "\033[31m" : "\033[32m", $resultados['falha'], PHP_EOL);
foreach ($resultados['falhas'] as $f) {
    echo "  - {$f}" . PHP_EOL;
}
exit($resultados['falha'] ? 1 : 0);
