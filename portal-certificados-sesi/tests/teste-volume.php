<?php
/**
 * Teste de volume (carga): importa N alunos por CSV, cria N PDFs, sincroniza e mede as operações principais.
 * Dados 100% fictícios. Usa o banco "portal_certificados_volume" (apagado e recriado).
 *
 * Uso: TEST_DB_SOCKET=/run/mysqld/mysqld.sock TEST_DB_USER=root php tests/teste-volume.php 50000
 *      (ou TEST_DB_HOST / TEST_DB_PORT / TEST_DB_USER / TEST_DB_PASS)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('memory_limit', '1024M');
$N = max(1000, (int) ($argv[1] ?? 50000));
$RAIZ = dirname(__DIR__);
$TMP = __DIR__ . '/tmp-volume';
$BANCO = 'portal_certificados_volume';

$dbEnv = [
    'DB_HOST' => getenv('TEST_DB_HOST') ?: '127.0.0.1', 'DB_PORT' => getenv('TEST_DB_PORT') ?: '3306',
    'DB_SOCKET' => getenv('TEST_DB_SOCKET') ?: '', 'DB_USER' => getenv('TEST_DB_USER') ?: 'root',
    'DB_PASS' => getenv('TEST_DB_PASS') ?: '', 'DB_NAME' => $BANCO,
];
$dsn = $dbEnv['DB_SOCKET'] !== '' ? "mysql:unix_socket={$dbEnv['DB_SOCKET']}" : "mysql:host={$dbEnv['DB_HOST']};port={$dbEnv['DB_PORT']}";
$root = new PDO($dsn . ';charset=utf8mb4', $dbEnv['DB_USER'], $dbEnv['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("DROP DATABASE IF EXISTS {$BANCO}");
$root->exec(str_replace('portal_certificados_sesi', $BANCO, (string) file_get_contents($RAIZ . '/database/schema.sql')));
$root = null;

exec('rm -rf ' . escapeshellarg($TMP));
mkdir($TMP . '/certificados', 0777, true);
foreach ($dbEnv + ['APP_ENV' => 'testing', 'APP_KEY' => bin2hex(random_bytes(32)), 'CERTIFICADOS_PATH' => $TMP . '/certificados',
    'LOG_PATH' => $TMP . '/logs', 'MAIL_TRANSPORT' => 'log', 'MAIL_FROM_ADDRESS' => 'teste@exemplo.com'] as $k => $v) {
    putenv("{$k}={$v}");
}
require $RAIZ . '/includes/bootstrap.php';

function cronometro(string $rotulo, callable $f): mixed
{
    $t = microtime(true);
    $r = $f();
    printf("  %-58s %8.2f s\n", $rotulo, microtime(true) - $t);
    return $r;
}
function cpf_gerado(int $n): string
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

$prim = ['Ana', 'Bruno', 'Carla', 'Daniel', 'Eduarda', 'Felipe', 'Gabriela', 'Henrique', 'Isabela', 'João', 'Karina', 'Lucas', 'Mariana', 'Nicolas',
    'Olivia', 'Pedro', 'Queila', 'Rafael', 'Sofia', 'Tiago', 'Ursula', 'Vitor', 'Wanda', 'Yasmin', 'Zeca', 'Maria', 'José', 'Paulo', 'Beatriz', 'Caio'];
$meio = ['Alves', 'Barbosa', 'Cardoso', 'Dias', 'Esteves', 'Farias', 'Gomes', 'Hora', 'Ilha', 'Jardim', 'Lopes', 'Moura', 'Nunes', 'Oliveira', 'Pires',
    'Queiroz', 'Ramos', 'Santos', 'Teixeira', 'Vieira', 'Xavier', 'Souza', 'Rocha', 'Lima', 'Prado', 'Costa', 'Freitas', 'Melo', 'Reis', 'Brito'];
$ult = ['Andrade', 'Batista', 'Campos', 'Duarte', 'Fonseca', 'Guimarães', 'Leal', 'Macedo', 'Neves', 'Pacheco', 'Rezende', 'Sampaio', 'Tavares',
    'Valente', 'Bastos', 'Coelho', 'Diniz', 'Fontes', 'Garcia', 'Honorato', 'Lacerda', 'Matos', 'Noronha', 'Peixoto', 'Quintela', 'Rangel', 'Siqueira'];

echo PHP_EOL . "Teste de volume com " . number_format($N, 0, ',', '.') . " alunos" . PHP_EOL . str_repeat('-', 72) . PHP_EOL;
mt_srand(42);
$alunos = [];
$fh = fopen($TMP . '/alunos.csv', 'wb');
fwrite($fh, "nome_aluno;cpf;email;matricula;curso;turma;carga_horaria;data_conclusao;empresa\n");
for ($i = 1; $i <= $N; $i++) {
    $nome = $prim[mt_rand(0, count($prim) - 1)] . ' ' . $meio[mt_rand(0, count($meio) - 1)] . ' ' . $meio[mt_rand(0, count($meio) - 1)] . ' ' . $ult[mt_rand(0, count($ult) - 1)];
    $cpf = cpf_gerado(100000000 + $i * 7);
    $curso = sprintf('CURSO%03d', mt_rand(1, 20));
    $turma = sprintf('2026-%02d-%s', mt_rand(1, 12), chr(65 + mt_rand(0, 9)));
    $alunos[$i] = [$nome, $cpf, $curso, $turma];
    fwrite($fh, sprintf("%s;%s;aluno%d@exemplo.com;M%07d;%s;%s;%d;25/11/2026;EMPRESA %d LTDA\n", $nome, $cpf, $i, $i, $curso, $turma, mt_rand(2, 40), mt_rand(1, 500)));
}
fclose($fh);
printf("  %-58s %8.1f MB\n", 'Planilha gerada', filesize($TMP . '/alunos.csv') / 1048576);

$rel = cronometro('Importação do CSV (importar_csv)', static fn () => importar_csv($TMP . '/alunos.csv'));
printf("    inseridos: %d · atualizados: %d · ignorados: %d\n", $rel['inseridos'], $rel['atualizados'], $rel['ignorados']);
cronometro('Reimportação do mesmo CSV (sem duplicar)', static fn () => importar_csv($TMP . '/alunos.csv'));
printf("    total na tabela: %d\n", (int) db()->query('SELECT COUNT(*) FROM certificados')->fetchColumn());

// PDFs: 50% só com o nome, 30% com CPF no nome, 20% em subpasta do curso; 3% sem PDF.
cronometro('Criação dos PDFs de teste na pasta', static function () use ($alunos, $TMP) {
    $pdf = "%PDF-1.4\n%%EOF\n";
    foreach ($alunos as $i => [$nome, $cpf, $curso, $turma]) {
        $tipo = $i % 100;
        if ($tipo < 3) {
            continue;
        }
        if ($tipo < 50) {
            $arq = "Certificado {$curso} - {$nome} - M" . sprintf('%07d', $i) . '.pdf';
        } elseif ($tipo < 80) {
            $arq = 'Certificado ' . cpf_formatar($cpf) . " {$nome}.pdf";
        } else {
            @mkdir("{$TMP}/certificados/{$curso}", 0777, true);
            $arq = "{$curso}/{$turma} {$nome} M" . sprintf('%07d', $i) . '.pdf';
        }
        file_put_contents("{$TMP}/certificados/{$arq}", $pdf);
    }
    return null;
});

$r = cronometro('Sincronização inicial (todos os PDFs novos)', static fn () => sincronizar_certificados('cli'));
echo '    ' . $r['mensagem'] . PHP_EOL;
$r = cronometro('Sincronização seguinte (nada mudou)', static fn () => sincronizar_certificados('cli'));
echo '    ' . $r['mensagem'] . PHP_EOL;

$pdo = db();
echo PHP_EOL . "Consultas do painel e do portal" . PHP_EOL . str_repeat('-', 72) . PHP_EOL;
$medir = static function (string $rotulo, string $q, string $status = '', string $arq = '', string $curso = '', string $turma = '', int $offset = 0) use ($pdo) {
    [$w, $p] = filtro_certificados($q, $status, $arq, $curso, $turma);
    cronometro($rotulo, static function () use ($pdo, $w, $p, $offset) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM certificados c {$w}");
        $st->execute($p);
        $st->fetchColumn();
        $st = $pdo->prepare("SELECT c.id, c.nome FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso {$w} ORDER BY c.nome, c.id LIMIT 25 OFFSET {$offset}");
        $st->execute($p);
        return $st->fetchAll();
    });
};
$medir('Lista paginada sem filtro (1ª página)', '');
$medir('Lista paginada sem filtro (página 1.000)', '', '', '', '', '', 25 * 999);
$medir('Pesquisa por nome ("Mariana")', 'Mariana');
$medir('Pesquisa por trecho de CPF', substr($alunos[777][1], 0, 6));
$medir('Filtro por curso', '', '', '', 'CURSO007');
$medir('Filtro por curso + turma', '', '', '', 'CURSO007', '2026-05-C');
$medir('Filtro "sem PDF"', '', '', 'sem');
cronometro('Consulta pública por CPF (1.000 consultas)', static function () use ($alunos) {
    for ($i = 1; $i <= 1000; $i++) {
        certificados_por_identificador('cpf', $alunos[$i * 7 % count($alunos) + 1][1]);
    }
    return null;
});
cronometro('Opções de filtro (cursos e turmas)', static fn () => certificados_opcoes_filtro());
cronometro('Exportação CSV de todos os alunos (streaming)', static function () use ($pdo) {
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $st = $pdo->query('SELECT c.*, COALESCE(cu.nome, c.curso) AS curso_nome FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso');
    $out = fopen('php://memory', 'wb');
    $n = 0;
    while ($l = $st->fetch()) {
        fputcsv($out, $l, ';', '"', '');
        $n++;
    }
    $st->closeCursor();
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    printf("    %d linhas · pico de memória %.0f MB\n", $n, memory_get_peak_usage(true) / 1048576);
    return null;
});

$vinc = (int) $pdo->query('SELECT COUNT(*) FROM certificados WHERE arquivo_caminho IS NOT NULL')->fetchColumn();
$orf = (int) $pdo->query('SELECT COUNT(*) FROM arquivos_sem_correspondencia')->fetchColumn();
echo PHP_EOL . sprintf('Resultado: %d de %d alunos com PDF vinculado (%.1f%%); %d PDFs para conferência manual.', $vinc, $N, 100 * $vinc / $N, $orf) . PHP_EOL;
printf("Pico de memória do processo: %.0f MB\n", memory_get_peak_usage(true) / 1048576);
exec('rm -rf ' . escapeshellarg($TMP));
