<?php
/**
 * Regras de negócio: consulta pública com confirmação por código, autorização de
 * download, sincronização com a pasta local de certificados e importação de planilha CSV.
 */
declare(strict_types=1);

const MSG_ENCONTRADO = 'Certificado localizado com sucesso! Você já pode visualizar ou baixar seu documento.';
const MSG_NAO_ENCONTRADO = 'Não encontramos um certificado com os dados informados. Verifique seu CPF ou e-mail e tente novamente.';
const MSG_CODIGO_GENERICO = 'Se os dados informados estiverem cadastrados, enviamos um código de 6 dígitos para o e-mail do participante. Digite-o abaixo para liberar o certificado.';

final class SincronizacaoEmAndamentoException extends RuntimeException
{
}

/* ================================================================== */
/* Consulta pública                                                    */
/* ================================================================== */

/** Valida e normaliza a entrada. Retorna [valorNormalizado, mensagemErro|null]. */
function consulta_normalizar(string $tipo, string $valor): array
{
    if ($tipo === 'cpf') {
        $cpf = somente_digitos($valor);
        if (strlen($cpf) !== 11) {
            return [$cpf, 'O CPF deve conter 11 dígitos.'];
        }
        if (!cpf_valido($cpf)) {
            return [$cpf, 'CPF inválido. Confira os números digitados.'];
        }
        return [$cpf, null];
    }
    if ($tipo === 'email') {
        $email = email_normalizar($valor);
        if ($email === '' || !email_valido($email)) {
            return [$email, 'Informe um endereço de e-mail válido.'];
        }
        return [$email, null];
    }
    return ['', 'Escolha consultar por CPF ou por e-mail.'];
}

function certificados_por_identificador(string $tipo, string $valor): array
{
    $coluna = $tipo === 'cpf' ? 'cpf' : 'email';
    $st = db()->prepare("SELECT c.*, COALESCE(cu.nome, c.curso) AS curso_nome
                           FROM certificados c
                      LEFT JOIN cursos cu ON cu.codigo = c.curso
                          WHERE c.{$coluna} = ?
                       ORDER BY COALESCE(c.data_emissao, c.data_conclusao, c.created_at) DESC, c.id DESC");
    $st->execute([$valor]);
    return $st->fetchAll();
}

/**
 * Etapa 1: recebe CPF ou e-mail e, se houver certificado ativo com e-mail cadastrado,
 * gera um código temporário. Retorna [status HTTP, resposta, tarefaPosResposta|null].
 */
function consulta_iniciar(string $tipo, string $valorBruto): array
{
    $cfg = config('consulta');
    $tipoLog = $tipo === 'email' ? 'email' : 'cpf';

    if (limite_registrar('consulta_ip', ip_cliente(), $cfg['limite_ip'], $cfg['janela_ip_min'] * 60)) {
        log_consulta($tipoLog, 'bloqueado');
        return [429, ['ok' => false, 'mensagem' => 'Muitas consultas em pouco tempo. Aguarde alguns minutos e tente novamente.'], null];
    }

    [$valor, $erro] = consulta_normalizar($tipo, $valorBruto);
    if ($erro !== null) {
        log_consulta($tipoLog, 'invalido');
        return [422, ['ok' => false, 'campo' => 'valor', 'mensagem' => $erro], null];
    }

    $identificador = $tipo . ':' . $valor;
    if (limite_registrar('codigo_identificador', $identificador, $cfg['limite_codigos_id'], 3600)) {
        log_consulta($tipoLog, 'bloqueado');
        return [429, ['ok' => false, 'mensagem' => 'Limite de solicitações de código atingido para estes dados. Tente novamente em 1 hora.'], null];
    }

    $todos = certificados_por_identificador($tipo, $valor);
    $ativos = array_values(array_filter($todos, static fn ($c) => $c['status'] === 'ativo'));
    $emails = array_values(array_unique(array_filter(array_map(
        static fn ($c) => email_valido((string) $c['email']) ? (string) $c['email'] : '',
        $ativos
    ))));
    $emails = array_slice($emails, 0, 3);
    $nome = $ativos[0]['nome'] ?? '';

    if ($ativos && $emails) {
        $resultado = 'codigo_enviado';
    } elseif ($ativos) {
        $resultado = 'sem_email';
    } elseif ($todos) {
        $resultado = 'inativo';
    } else {
        $resultado = 'nao_encontrado';
    }
    log_consulta($tipoLog, $resultado, isset($todos[0]) ? (int) $todos[0]['id'] : null);

    $podeEnviar = $resultado === 'codigo_enviado';
    $codigo = $podeEnviar ? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT) : null;
    $tokenDesafio = token_aleatorio(32);
    criar_desafio($tokenDesafio, $identificador, $codigo);

    unset($_SESSION['consulta']);
    $_SESSION['desafio'] = [
        'token'        => $tokenDesafio,
        'tipo'         => $tipo,
        'valor'        => $valor,
        'criado'       => time(),
        'ultimo_envio' => time(),
    ];

    $tarefa = null;
    if ($podeEnviar) {
        $validade = (int) $cfg['codigo_validade_min'];
        $tarefa = static function () use ($emails, $nome, $codigo, $validade): void {
            foreach ($emails as $email) {
                try {
                    enviar_email_codigo($email, $nome, $codigo, $validade);
                } catch (Throwable $e) {
                    registrar_log('erro', 'Falha ao enviar código por e-mail: ' . $e->getMessage());
                }
            }
        };
    }

    // Modo estrito (padrão): resposta idêntica exista ou não o cadastro — impede enumeração.
    if ($cfg['modo_estrito']) {
        return [200, ['ok' => true, 'etapa' => 'codigo', 'mensagem' => MSG_CODIGO_GENERICO, 'validade' => $cfg['codigo_validade_min']], $tarefa];
    }

    // Modo informativo: revela se houve resultado (menos privativo; ver README).
    return match ($resultado) {
        'codigo_enviado' => [200, ['ok' => true, 'etapa' => 'codigo', 'validade' => $cfg['codigo_validade_min'],
            'mensagem' => 'Enviamos um código de 6 dígitos para ' . implode(', ', array_map('email_mascarar', $emails)) . '. Digite-o abaixo para liberar o certificado.'], $tarefa],
        'sem_email' => [200, ['ok' => false, 'etapa' => 'busca',
            'mensagem' => 'Encontramos um cadastro, mas não há e-mail para envio do código de confirmação. Procure o SESI para atualizar seus dados.'], null],
        'inativo' => [200, ['ok' => false, 'etapa' => 'busca',
            'mensagem' => 'O certificado vinculado a estes dados não está disponível no momento. Em caso de dúvida, entre em contato com o SESI.'], null],
        default => [200, ['ok' => false, 'etapa' => 'busca', 'mensagem' => MSG_NAO_ENCONTRADO], null],
    };
}

function criar_desafio(string $token, string $identificador, ?string $codigo): void
{
    $validade = (int) config('consulta.codigo_validade_min');
    db()->prepare('INSERT INTO codigos_verificacao (desafio_hash, identificador_hash, codigo_hash, expira_em)
                   VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([
            hmac('desafio|' . $token),
            hmac('id|' . $identificador),
            $codigo !== null ? hmac('codigo|' . $token . '|' . $codigo) : null,
            $validade,
        ]);
}

/** Reenvia um novo código para a mesma consulta (respeitando intervalo e limite). */
function consulta_reenviar(): array
{
    $d = $_SESSION['desafio'] ?? null;
    if (!$d) {
        return [410, ['ok' => false, 'etapa' => 'busca', 'mensagem' => 'Sua solicitação expirou. Faça uma nova consulta.'], null];
    }
    $espera = (int) config('consulta.codigo_reenvio_seg') - (time() - (int) $d['ultimo_envio']);
    if ($espera > 0) {
        return [429, ['ok' => false, 'mensagem' => "Aguarde {$espera} segundos para solicitar um novo código."], null];
    }
    return consulta_iniciar($d['tipo'], $d['valor']);
}

/** Etapa 2: confere o código digitado e libera os certificados na sessão. */
function consulta_verificar(string $codigoBruto): array
{
    $cfg = config('consulta');
    if (limite_registrar('verificar_ip', ip_cliente(), $cfg['limite_verificacoes_ip'], $cfg['janela_ip_min'] * 60)) {
        log_consulta('codigo', 'bloqueado');
        return [429, ['ok' => false, 'mensagem' => 'Muitas tentativas em pouco tempo. Aguarde alguns minutos e tente novamente.']];
    }

    $d = $_SESSION['desafio'] ?? null;
    if (!$d) {
        return [410, ['ok' => false, 'etapa' => 'busca', 'mensagem' => 'Sua solicitação expirou. Faça uma nova consulta.']];
    }

    $codigo = somente_digitos($codigoBruto);
    if (strlen($codigo) !== 6) {
        return [422, ['ok' => false, 'campo' => 'codigo', 'mensagem' => 'O código possui 6 dígitos.']];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM codigos_verificacao WHERE desafio_hash = ? FOR UPDATE');
        $st->execute([hmac('desafio|' . $d['token'])]);
        $linha = $st->fetch();

        $expirado = !$linha || $linha['usado_em'] !== null || strtotime((string) $linha['expira_em']) < time();
        if ($expirado) {
            $pdo->commit();
            unset($_SESSION['desafio']);
            log_consulta('codigo', 'expirado');
            return [410, ['ok' => false, 'etapa' => 'busca', 'mensagem' => 'O código expirou. Faça uma nova consulta para receber outro.']];
        }

        $esperado = $linha['codigo_hash'];
        $correto = $esperado !== null && hash_equals($esperado, hmac('codigo|' . $d['token'] . '|' . $codigo));

        if (!$correto) {
            $tentativas = (int) $linha['tentativas'] + 1;
            $pdo->prepare('UPDATE codigos_verificacao SET tentativas = ? WHERE id = ?')->execute([$tentativas, $linha['id']]);
            $restantes = (int) $cfg['codigo_max_tentativas'] - $tentativas;
            if ($restantes <= 0) {
                $pdo->prepare('UPDATE codigos_verificacao SET usado_em = NOW() WHERE id = ?')->execute([$linha['id']]);
            }
            $pdo->commit();
            log_consulta('codigo', 'codigo_invalido');
            if ($restantes <= 0) {
                unset($_SESSION['desafio']);
                return [403, ['ok' => false, 'etapa' => 'busca', 'mensagem' => 'Número máximo de tentativas atingido. Faça uma nova consulta.']];
            }
            return [422, ['ok' => false, 'campo' => 'codigo',
                'mensagem' => 'Código incorreto. ' . ($restantes === 1 ? 'Resta 1 tentativa.' : "Restam {$restantes} tentativas.")]];
        }

        $pdo->prepare('UPDATE codigos_verificacao SET usado_em = NOW() WHERE id = ?')->execute([$linha['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Identidade confirmada: nova sessão e mapa de tokens opacos -> certificados.
    session_regenerate_id(true);
    unset($_SESSION['desafio']);

    $mapa = [];
    foreach (certificados_por_identificador($d['tipo'], $d['valor']) as $c) {
        if ($c['status'] === 'ativo') {
            $mapa[token_aleatorio(24)] = (int) $c['id'];
        }
    }
    $_SESSION['consulta'] = [
        'expira'       => time() + (int) $cfg['sessao_min'] * 60,
        'certificados' => $mapa,
        'acessos'      => 0,
    ];
    log_consulta('codigo', 'verificado', $mapa ? reset($mapa) : null);

    return [200, consulta_resultado()];
}

/** Certificados liberados para a sessão atual (sem IDs internos). */
function consulta_resultado(): array
{
    $s = $_SESSION['consulta'] ?? null;
    if (!$s || $s['expira'] < time()) {
        unset($_SESSION['consulta']);
        return ['ok' => false, 'etapa' => 'busca', 'mensagem' => 'Sua sessão de consulta expirou. Faça uma nova consulta.'];
    }
    if (!$s['certificados']) {
        return ['ok' => false, 'etapa' => 'busca', 'mensagem' => MSG_NAO_ENCONTRADO];
    }

    $ids = array_values($s['certificados']);
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT c.id, c.nome, c.cpf, c.curso, c.turma, c.carga_horaria, c.data_emissao, c.data_conclusao,
                                c.arquivo_caminho, c.status, c.status_validacao, COALESCE(cu.nome, c.curso) AS curso_nome
                           FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                          WHERE c.id IN ({$marcadores}) AND c.status = 'ativo'");
    $st->execute($ids);
    $linhas = [];
    foreach ($st->fetchAll() as $l) {
        $linhas[(int) $l['id']] = $l;
    }

    $itens = [];
    foreach ($s['certificados'] as $token => $id) {
        if (!isset($linhas[$id])) {
            continue;
        }
        $c = $linhas[$id];
        $cancelado = ($c['status_validacao'] ?? 'valido') === 'cancelado';
        $disponivel = !empty($c['arquivo_caminho']) && !$cancelado;
        $curso = (string) $c['curso_nome'];
        if ($curso !== (string) $c['curso']) {
            $curso .= ' (' . $c['curso'] . ')';
        }
        $itens[] = [
            'token'         => (string) $token,
            'nome'          => (string) $c['nome'],
            'cpf'           => cpf_mascarar($c['cpf']),
            'curso'         => $curso,
            'turma'         => (string) ($c['turma'] ?? ''),
            'carga_horaria' => ctype_digit((string) $c['carga_horaria']) ? ((int) $c['carga_horaria'] === 1 ? '1 hora' : (int) $c['carga_horaria'] . ' horas') : (string) ($c['carga_horaria'] ?? ''),
            'data_emissao'  => data_br($c['data_emissao'] ?: $c['data_conclusao']),
            'situacao'      => $cancelado ? 'Cancelado — este certificado não tem mais validade' : ($disponivel ? 'Válido — disponível para download' : 'Em processamento — arquivo ainda não disponível'),
            'disponivel'    => $disponivel,
        ];
    }

    if (!$itens) {
        return ['ok' => false, 'etapa' => 'busca', 'mensagem' => MSG_NAO_ENCONTRADO];
    }

    $algumDisponivel = (bool) array_filter($itens, static fn ($i) => $i['disponivel']);
    return [
        'ok'          => true,
        'etapa'       => 'resultado',
        'mensagem'    => $algumDisponivel ? MSG_ENCONTRADO
            : 'Localizamos seu cadastro, mas o certificado ainda está em processamento. Tente novamente mais tarde.',
        'expira_em'   => $s['expira'] - time(),
        'certificados' => $itens,
    ];
}

function consulta_encerrar(): void
{
    unset($_SESSION['consulta'], $_SESSION['desafio']);
    session_regenerate_id(true);
}

/**
 * Valida se o token pertence à sessão confirmada e devolve o certificado.
 * Retorna null para qualquer acesso não autorizado.
 */
function consulta_autorizar(string $token): ?array
{
    $s = $_SESSION['consulta'] ?? null;
    if (!$s || $s['expira'] < time() || !preg_match('/^[a-f0-9]{48}$/', $token)) {
        return null;
    }
    $id = $s['certificados'][$token] ?? null;
    if ($id === null) {
        return null;
    }
    if ($s['acessos'] >= (int) config('consulta.limite_downloads_sessao')) {
        return null;
    }
    $st = db()->prepare("SELECT * FROM certificados WHERE id = ? AND status = 'ativo' AND status_validacao <> 'cancelado' AND arquivo_caminho IS NOT NULL");
    $st->execute([$id]);
    $c = $st->fetch();
    return $c ?: null;
}

/** Envia a resposta JSON e continua a execução (ex.: envio de e-mail) sem prender o usuário. */
function responder_e_continuar(int $status, array $dados, ?callable $tarefa): never
{
    if ($tarefa === null) {
        resposta_json($dados, $status);
    }
    ignore_user_abort(true);
    $corpo = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen((string) $corpo));
    header('Connection: close');
    session_write_close();
    echo $corpo;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }
    $tarefa();
    exit;
}

/* ================================================================== */
/* Painel: filtros                                                     */
/* ================================================================== */

/** Monta o WHERE da listagem/exportação do painel. */
function filtro_certificados(string $q, string $status, string $arquivo, string $curso = '', string $turma = ''): array
{
    $where = [];
    $params = [];
    if ($curso !== '') {
        $where[] = 'c.curso = ?';
        $params[] = $curso;
    }
    if ($turma === '__sem__') {
        $where[] = 'c.turma IS NULL';
    } elseif ($turma !== '') {
        $where[] = 'c.turma = ?';
        $params[] = $turma;
    }
    if ($q !== '') {
        $digitos = somente_digitos($q);
        $partes = ['c.nome LIKE ?', 'c.email LIKE ?', 'c.curso LIKE ?', 'c.turma LIKE ?', 'c.matricula = ?'];
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($params, $like, '%' . addcslashes(email_normalizar($q), '%_\\') . '%', $like, $like, $q);
        if (strlen($digitos) >= 3) {
            $partes[] = 'c.cpf LIKE ?';
            $params[] = '%' . $digitos . '%';
        }
        if (ctype_digit($q)) {
            $partes[] = 'c.id = ?';
            $params[] = (int) $q;
        }
        $where[] = '(' . implode(' OR ', $partes) . ')';
    }
    if (in_array($status, ['ativo', 'inativo'], true)) {
        $where[] = 'c.status = ?';
        $params[] = $status;
    }
    if ($arquivo === 'com') {
        $where[] = 'c.arquivo_caminho IS NOT NULL';
    } elseif ($arquivo === 'sem') {
        $where[] = 'c.arquivo_caminho IS NULL';
    } elseif ($arquivo === 'enviado') {
        $where[] = 'c.email_enviado_em IS NOT NULL';
    } elseif ($arquivo === 'nao_enviado') {
        $where[] = 'c.arquivo_caminho IS NOT NULL AND c.email_enviado_em IS NULL';
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

/* ================================================================== */
/* Sincronização com a pasta local de certificados                      */
/* ================================================================== */

const PARTICULAS_NOME = ['da' => 1, 'de' => 1, 'do' => 1, 'das' => 1, 'dos' => 1, 'e' => 1];

/**
 * Monta índices em memória dos participantes sem arquivo, para associar milhares de PDFs
 * sem comparar cada arquivo com todos os participantes.
 */
function indice_candidatos(array $candidatos): array
{
    $idx = ['__indice' => true, 'dados' => [], 'esperado' => [], 'cpf' => [], 'matricula' => [], 'nome' => [], 'primeiro' => [], 'partes' => [], 'usados' => []];
    foreach ($candidatos as $c) {
        $id = (int) $c['id'];
        $idx['dados'][$id] = $c;
        if (!empty($c['arquivo_esperado'])) {
            $chave = texto_normalizar(preg_replace('/\.pdf$/i', '', basename(str_replace('\\', '/', (string) $c['arquivo_esperado']))) ?? '');
            $idx['esperado'][$chave][] = $id;
        }
        if (!empty($c['cpf'])) {
            $idx['cpf'][(string) $c['cpf']][] = $id;
        }
        $mat = texto_normalizar((string) ($c['matricula'] ?? ''));
        if (strlen($mat) >= 4) {
            $idx['matricula'][$mat][] = $id;
        }
        $nome = (string) $c['nome_normalizado'];
        if (substr_count($nome, ' ') >= 1) {
            $idx['nome'][$nome][] = $id;
        }
        $partes = array_values(array_filter(explode(' ', $nome), static fn ($p) => $p !== '' && !isset(PARTICULAS_NOME[$p])));
        if (count($partes) >= 3) {
            $idx['partes'][$id] = $partes;
            $idx['primeiro'][$partes[0]][] = $id;
        }
    }
    return $idx;
}

function indice_remover(array &$idx, int $id): void
{
    $idx['usados'][$id] = true;
}

/**
 * Tenta associar um PDF a um participante sem arquivo.
 * Prioridade: nome do arquivo informado na planilha > CPF no nome > matrícula > nome completo > similaridade.
 * Em empate, desempata pelo código do curso e/ou turma presentes no nome do arquivo ou da subpasta.
 * Aceita a lista de candidatos ou o índice de indice_candidatos().
 * @return array{0:?int,1:string}
 */
function associar_arquivo(string $nomeArquivo, array $candidatosOuIndice): array
{
    $idx = isset($candidatosOuIndice['__indice']) ? $candidatosOuIndice : indice_candidatos($candidatosOuIndice);

    $semExtensao = preg_replace('/\.pdf$/i', '', $nomeArquivo) ?? $nomeArquivo;
    $base = texto_normalizar($semExtensao);
    $baseEsp = ' ' . $base . ' ';
    $baseNome = texto_normalizar(preg_replace('/\.pdf$/i', '', basename(str_replace('\\', '/', $nomeArquivo))) ?? '');
    $tokens = $base === '' ? [] : explode(' ', $base);
    $tokensSet = array_flip($tokens);

    $vivos = static fn (array $ids) => array_values(array_unique(array_filter($ids, static fn ($id) => !isset($idx['usados'][$id]))));

    $escolher = static function (array $ids, string $criterio) use ($idx, $baseEsp): ?array {
        if (count($ids) === 1) {
            return [(int) $ids[0], $criterio];
        }
        if (count($ids) > 1) {
            $contem = static fn (?string $v) => ($n = texto_normalizar((string) $v)) !== '' && str_contains($baseEsp, ' ' . $n . ' ');
            foreach ([['curso'], ['turma'], ['curso', 'turma']] as $campos) {
                $filtrados = array_values(array_filter($ids, static function ($id) use ($idx, $campos, $contem) {
                    foreach ($campos as $c) {
                        if (!$contem($idx['dados'][$id][$c] ?? null)) {
                            return false;
                        }
                    }
                    return true;
                }));
                if (count($filtrados) === 1) {
                    return [(int) $filtrados[0], $criterio . ' + ' . implode('/', $campos)];
                }
            }
            return [null, sprintf('Correspondência ambígua (%d participantes por %s)', count($ids), $criterio)];
        }
        return null;
    };

    // 1. Nome do arquivo informado na planilha.
    if ($r = $escolher($vivos($idx['esperado'][$baseNome] ?? []), 'arquivo informado')) {
        return $r;
    }

    // 2. CPF presente no nome do arquivo.
    preg_match_all('/(?<!\d)(\d{3}\.?\d{3}\.?\d{3}-?\d{2})(?!\d)/', $semExtensao, $m);
    $ids = [];
    foreach (array_filter(array_map('somente_digitos', $m[1] ?? []), 'cpf_valido') as $cpf) {
        array_push($ids, ...($idx['cpf'][$cpf] ?? []));
    }
    if ($r = $escolher($vivos($ids), 'CPF')) {
        return $r;
    }

    // 3. Matrícula como palavra isolada.
    $ids = [];
    foreach ($tokens as $t) {
        array_push($ids, ...($idx['matricula'][$t] ?? []));
    }
    if ($r = $escolher($vivos($ids), 'matrícula')) {
        return $r;
    }

    // 4. Nome completo do participante contido no nome do arquivo (prefere o nome mais longo).
    $porTamanho = [];
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $trecho = $tokens[$i];
        for ($j = $i + 1; $j < $n && $j - $i < 15; $j++) {
            $trecho .= ' ' . $tokens[$j];
            if (isset($idx['nome'][$trecho])) {
                $vivosNome = $vivos($idx['nome'][$trecho]);
                if ($vivosNome) {
                    $tam = $j - $i + 1;
                    $porTamanho[$tam] = array_merge($porTamanho[$tam] ?? [], $vivosNome);
                }
            }
        }
    }
    if ($porTamanho) {
        krsort($porTamanho);
        if ($r = $escolher(array_values(array_unique(reset($porTamanho))), 'nome completo')) {
            return $r;
        }
    }

    // 5. Similaridade: primeiro nome + pelo menos 3 nomes do participante presentes no arquivo.
    $ids = [];
    foreach (array_unique($tokens) as $t) {
        foreach ($idx['primeiro'][$t] ?? [] as $id) {
            if (isset($idx['usados'][$id])) {
                continue;
            }
            $presentes = 0;
            foreach ($idx['partes'][$id] as $p) {
                if (isset($tokensSet[$p])) {
                    $presentes++;
                }
            }
            if ($presentes >= 3) {
                $ids[] = $id;
            }
        }
    }
    if ($r = $escolher(array_values(array_unique($ids)), 'similaridade de nome')) {
        return $r;
    }

    return [null, 'Nenhum participante cadastrado corresponde ao nome do arquivo'];
}

/** @return array<string,int|string> estatísticas da sincronização */
function sincronizar_certificados(string $origem = 'painel', ?int $adminId = null, ?CertificadosRepositorio $repo = null): array
{
    $pdo = db();
    if ((int) $pdo->query("SELECT GET_LOCK('portal_sesi_sincronizacao', 0)")->fetchColumn() !== 1) {
        throw new SincronizacaoEmAndamentoException('Já existe uma sincronização em andamento. Aguarde a conclusão.');
    }

    $pdo->prepare('INSERT INTO sincronizacoes (origem, admin_id) VALUES (?, ?)')->execute([$origem, $adminId]);
    $syncId = (int) $pdo->lastInsertId();
    $est = ['arquivos_lidos' => 0, 'novos' => 0, 'atualizados' => 0, 'removidos' => 0, 'sem_correspondencia' => 0, 'por_similaridade' => 0];

    try {
        $arquivos = ($repo ?? certificados_repositorio())->listarPdfs();

        $vinculados = [];
        foreach ($pdo->query('SELECT id, arquivo_caminho, nome_arquivo, mime_type FROM certificados WHERE arquivo_caminho IS NOT NULL') as $l) {
            $vinculados[$l['arquivo_caminho']] = $l;
        }
        if (!$arquivos && $vinculados) {
            throw new RuntimeException('Nenhum PDF foi encontrado na pasta de certificados. Verifique CERTIFICADOS_PATH e se a pasta está acessível (unidade de rede montada, permissões). Nenhuma alteração foi feita.');
        }

        $naPasta = [];
        foreach ($arquivos as $a) {
            $naPasta[$a['id']] = true;
        }

        $pdo->beginTransaction();

        // 1) Arquivos que deixaram de existir (apagados, movidos ou renomeados): desvincula antes de associar,
        //    para que o participante possa ser reassociado ao arquivo novo nesta mesma sincronização.
        $desvincular = $pdo->prepare('UPDATE certificados SET arquivo_caminho = NULL, mime_type = NULL, hash_pdf = NULL, hash_em = NULL, validacao_no_pdf = 0 WHERE id = ?');
        foreach ($vinculados as $caminho => $v) {
            if (!isset($naPasta[$caminho])) {
                $desvincular->execute([$v['id']]);
                unset($vinculados[$caminho]);
                $est['removidos']++;
            }
        }

        $indice = indice_candidatos($pdo->query('SELECT id, nome_normalizado, cpf, matricula, curso, turma, arquivo_esperado
                                                   FROM certificados WHERE arquivo_caminho IS NULL')->fetchAll());

        // 2) Atualiza vínculos existentes e associa arquivos novos.
        $orfaos = [];
        $vincular = $pdo->prepare('UPDATE certificados SET arquivo_caminho = ?, nome_arquivo = ?, mime_type = ?, hash_pdf = NULL, hash_em = NULL, validacao_no_pdf = 0 WHERE id = ? AND arquivo_caminho IS NULL');
        $novosVinculos = [];
        $atualizar = $pdo->prepare('UPDATE certificados SET nome_arquivo = ?, mime_type = ? WHERE id = ?');

        foreach ($arquivos as $a) {
            $est['arquivos_lidos']++;

            if (isset($vinculados[$a['id']])) {
                $v = $vinculados[$a['id']];
                if ($v['nome_arquivo'] !== $a['nome'] || $v['mime_type'] !== $a['mime']) {
                    $atualizar->execute([mb_substr($a['nome'], 0, 255), $a['mime'], $v['id']]);
                    $est['atualizados']++;
                }
                continue;
            }

            [$certId, $criterio] = associar_arquivo($a['id'], $indice);
            if ($certId !== null) {
                $vincular->execute([$a['id'], mb_substr($a['nome'], 0, 255), $a['mime'], $certId]);
                $novosVinculos[] = $certId;
                indice_remover($indice, $certId);
                $est['novos']++;
                if (str_starts_with($criterio, 'similaridade')) {
                    $est['por_similaridade']++;
                }
            } else {
                $orfaos[$a['id']] = ['nome' => $a['nome'], 'motivo' => $criterio];
            }
        }

        // Atualiza a lista de arquivos sem correspondência (em lotes: suporta dezenas de milhares de arquivos).
        $antigos = $pdo->query('SELECT arquivo_caminho FROM arquivos_sem_correspondencia')->fetchAll(PDO::FETCH_COLUMN);
        $remover = array_values(array_filter($antigos, static fn ($c) => !isset($orfaos[$c])));
        foreach (array_chunk($remover, 1000) as $lote) {
            $marc = implode(',', array_fill(0, count($lote), '?'));
            $pdo->prepare("DELETE FROM arquivos_sem_correspondencia WHERE arquivo_caminho IN ({$marc})")->execute($lote);
        }
        $ins = $pdo->prepare('INSERT INTO arquivos_sem_correspondencia (arquivo_caminho, nome_arquivo, motivo) VALUES (?, ?, ?)
                              ON DUPLICATE KEY UPDATE nome_arquivo = VALUES(nome_arquivo), motivo = VALUES(motivo)');
        foreach ($orfaos as $fileId => $o) {
            $ins->execute([$fileId, mb_substr($o['nome'], 0, 255), mb_substr($o['motivo'], 0, 255)]);
        }
        $est['sem_correspondencia'] = count($orfaos);

        $pdo->commit();
        // Validação: registra o SHA-256 dos PDFs recém-associados (integridade; esses arquivos não trazem QR Code)
        foreach ($novosVinculos as $novoId) {
            validacao_hash_atualizar((int) $novoId);
        }

        $msg = sprintf('%d PDF(s) lido(s); %d novo(s) vínculo(s)%s; %d atualizado(s); %d removido(s) da pasta; %d sem correspondência.',
            $est['arquivos_lidos'], $est['novos'],
            $est['por_similaridade'] ? " ({$est['por_similaridade']} por similaridade de nome — confira)" : '',
            $est['atualizados'], $est['removidos'], $est['sem_correspondencia']);
        $pdo->prepare("UPDATE sincronizacoes SET finalizado_em = NOW(), status = 'sucesso', arquivos_lidos = ?, novos = ?, atualizados = ?,
                        removidos = ?, sem_correspondencia = ?, mensagem = ? WHERE id = ?")
            ->execute([$est['arquivos_lidos'], $est['novos'], $est['atualizados'], $est['removidos'], $est['sem_correspondencia'], mb_substr($msg, 0, 500), $syncId]);
        $est['mensagem'] = $msg;
        return $est;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $publica = $e instanceof ArmazenamentoIndisponivelException
            ? 'Não foi possível acessar a pasta de certificados. Verifique se CERTIFICADOS_PATH existe e se o servidor web tem permissão de leitura.'
            : ($e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Erro interno durante a sincronização.');
        registrar_log('erro', 'Sincronização falhou: ' . $e->getMessage());
        $pdo->prepare("UPDATE sincronizacoes SET finalizado_em = NOW(), status = 'erro', mensagem = ? WHERE id = ?")
            ->execute([mb_substr($publica, 0, 500), $syncId]);
        throw new RuntimeException($publica, 0, $e);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('portal_sesi_sincronizacao')");
    }
}

/** Vincula manualmente um arquivo sem correspondência a um certificado. */
function vincular_arquivo_manual(int $orfaoId, int $certificadoId): string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM arquivos_sem_correspondencia WHERE id = ? FOR UPDATE');
        $st->execute([$orfaoId]);
        $orfao = $st->fetch();
        if (!$orfao) {
            throw new RuntimeException('Arquivo não encontrado na lista de pendências.');
        }
        $st = $pdo->prepare('SELECT id, nome, arquivo_caminho FROM certificados WHERE id = ? FOR UPDATE');
        $st->execute([$certificadoId]);
        $cert = $st->fetch();
        if (!$cert) {
            throw new RuntimeException('Certificado não encontrado.');
        }
        if ($cert['arquivo_caminho'] !== null) {
            throw new RuntimeException('Este certificado já possui um arquivo vinculado.');
        }
        $pdo->prepare("UPDATE certificados SET arquivo_caminho = ?, nome_arquivo = ?, mime_type = 'application/pdf' WHERE id = ?")
            ->execute([$orfao['arquivo_caminho'], $orfao['nome_arquivo'], $certificadoId]);
        $pdo->prepare('DELETE FROM arquivos_sem_correspondencia WHERE id = ?')->execute([$orfaoId]);
        $pdo->commit();
        validacao_hash_atualizar($certificadoId);
        return 'Arquivo "' . $orfao['nome_arquivo'] . '" vinculado a ' . $cert['nome'] . '.';
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ================================================================== */
/* Importação de planilha CSV                                          */
/* ================================================================== */

const CSV_ALIASES = [
    'nome'           => ['nome_aluno', 'nome', 'aluno', 'participante', 'nome_participante', 'nome_completo'],
    'cpf'            => ['cpf'],
    'email'          => ['email', 'e_mail'],
    'curso'          => ['curso', 'codigo_curso', 'cod_curso', 'evento'],
    'turma'          => ['turma', 'codigo_turma', 'cod_turma', 'classe'],
    'nome_curso'     => ['nome_curso', 'treinamento', 'descricao_curso'],
    'matricula'      => ['matricula'],
    'carga_horaria'  => ['carga_horaria', 'ch'],
    'data_inicio'    => ['data_inicio'],
    'data_conclusao' => ['data_conclusao', 'data_fim', 'data_termino'],
    'data_emissao'   => ['data_emissao'],
    'empresa'        => ['empresa'],
    'polo'           => ['polo', 'polo_sesi', 'unidade', 'unidade_sesi'],
    'local'          => ['local', 'cidade', 'municipio', 'local_emissao', 'cidade_emissao'],
    'arquivo_pdf'    => ['arquivo_pdf', 'arquivo', 'nome_arquivo'],
    'status'         => ['status', 'situacao'],
];

/**
 * Normaliza e valida os dados de um participante (planilha ou formulário do painel).
 * @return array{dados:array<string,mixed>,problemas:array<string,string>}
 */
function certificado_normalizar(array $in, bool $statusObrigatorio = false): array
{
    $t = static fn (string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? '')) ?? ''), 0, $max);
    $d = [
        'nome'             => $t('nome', 255),
        'cpf'              => somente_digitos((string) ($in['cpf'] ?? '')),
        'email'            => email_normalizar((string) ($in['email'] ?? '')),
        'matricula'        => $t('matricula', 50),
        'curso'            => $t('curso', 255),
        'turma'            => $t('turma', 100),
        'carga_horaria'    => $t('carga_horaria', 20),
        'empresa'          => $t('empresa', 255),
        'polo'             => $t('polo', 120),
        'local'            => $t('local', 120),
        'arquivo_esperado' => $t('arquivo_pdf', 255),
    ];
    $p = [];
    if (mb_strlen($d['nome']) < 3) {
        $p['nome'] = 'nome vazio';
    }
    if ($d['curso'] === '') {
        $p['curso'] = 'curso vazio';
    }
    if ($d['cpf'] !== '' && !cpf_valido($d['cpf'])) {
        $p['cpf'] = 'CPF inválido';
    }
    if ($d['email'] !== '' && !email_valido($d['email'])) {
        $p['email'] = 'e-mail inválido';
    }
    if ($d['cpf'] === '' && $d['email'] === '') {
        $p['cpf'] = 'informe CPF ou e-mail';
    }
    foreach (['data_inicio', 'data_conclusao', 'data_emissao'] as $campo) {
        $bruto = trim((string) ($in[$campo] ?? ''));
        $d[$campo] = data_para_sql($bruto);
        if ($bruto !== '' && $d[$campo] === null) {
            $p[$campo] = "{$campo} inválida ({$bruto})";
        }
    }
    $d['status'] = match (texto_normalizar((string) ($in['status'] ?? ''))) {
        'ativo', 'a', '1', 'sim' => 'ativo',
        'inativo', 'i', '0', 'nao' => 'inativo',
        '' => $statusObrigatorio ? false : null,
        default => false,
    };
    if ($d['status'] === false) {
        $p['status'] = 'status deve ser ativo ou inativo';
    }
    foreach (['cpf', 'email', 'matricula', 'turma', 'carga_horaria', 'empresa', 'polo', 'local', 'arquivo_esperado'] as $k) {
        if ($d[$k] === '') {
            $d[$k] = null;
        }
    }
    $d['nome_normalizado'] = mb_substr(texto_normalizar($d['nome']), 0, 255);
    return ['dados' => $d, 'problemas' => $p];
}

/** Procura o mesmo participante no mesmo curso/turma (chave: CPF, ou e-mail quando não há CPF). */
function certificado_duplicado(?string $cpf, ?string $email, string $curso, ?string $turma, ?int $exceto = null): ?int
{
    $sql = $cpf !== null
        ? 'SELECT id FROM certificados WHERE cpf = ? AND curso = ? AND turma <=> ?'
        : 'SELECT id FROM certificados WHERE cpf IS NULL AND email = ? AND curso = ? AND turma <=> ?';
    $params = [$cpf ?? $email, $curso, $turma];
    if ($exceto !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $exceto;
    }
    $st = db()->prepare($sql . ' LIMIT 1');
    $st->execute($params);
    $id = $st->fetchColumn();
    return $id !== false ? (int) $id : null;
}

/**
 * Importa/atualiza participantes. Chave: CPF + curso + turma (ou e-mail + curso + turma quando não há CPF).
 * Colunas extras (ex.: telefone) são ignoradas — minimização de dados (LGPD).
 */
function importar_csv(string $caminho): array
{
    @set_time_limit(600);
    $conteudo = (string) file_get_contents($caminho);
    if (str_starts_with($conteudo, "\xEF\xBB\xBF")) {
        $conteudo = substr($conteudo, 3);
    }
    if (!mb_check_encoding($conteudo, 'UTF-8')) {
        $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
    }
    $linhas = preg_split('/\r\n|\r|\n/', $conteudo) ?: [];
    unset($conteudo);
    $cabecalhoBruto = (string) array_shift($linhas);
    $delim = substr_count($cabecalhoBruto, ';') >= substr_count($cabecalhoBruto, ',') ? ';' : ',';

    $mapa = [];
    $extrasCols = [];
    foreach (str_getcsv($cabecalhoBruto, $delim, '"', '') as $i => $coluna) {
        $chave = str_replace(' ', '_', texto_normalizar($coluna));
        $conhecida = false;
        foreach (CSV_ALIASES as $campo => $aliases) {
            if (in_array($chave, $aliases, true)) {
                $conhecida = true;
                if (!isset($mapa[$campo])) {
                    $mapa[$campo] = $i;
                }
            }
        }
        // Colunas extras (ex.: POLO, LOCAL, RESPONSÁVEL_TÉCNICO) ficam disponíveis para os modelos de certificado.
        if (!$conhecida && $chave !== '' && !in_array($chave, EXTRAS_PROIBIDOS, true) && count($extrasCols) < 30) {
            $extrasCols[$i] = mb_substr(trim($coluna), 0, 60);
        }
    }
    foreach (['nome', 'curso'] as $obrigatorio) {
        if (!isset($mapa[$obrigatorio])) {
            throw new RuntimeException("Coluna obrigatória ausente na planilha: {$obrigatorio}. Use o modelo (nome_aluno;cpf;email;matricula;curso;turma;...).");
        }
    }
    if (!isset($mapa['cpf']) && !isset($mapa['email'])) {
        throw new RuntimeException('A planilha precisa ter a coluna cpf ou email.');
    }

    $pdo = db();
    $rel = ['inseridos' => 0, 'atualizados' => 0, 'ignorados' => 0, 'erros' => []];
    // Chaves existentes carregadas uma única vez (evita uma consulta por linha em planilhas grandes).
    $chave = static fn (?string $cpf, ?string $email, string $curso, ?string $turma) =>
        ($cpf !== null ? 'c:' . $cpf : 'e:' . $email) . '|' . mb_strtolower($curso) . '|' . mb_strtolower((string) $turma);
    $existentes = [];
    foreach ($pdo->query('SELECT id, cpf, email, curso, turma FROM certificados', PDO::FETCH_ASSOC) as $l) {
        $existentes[$chave($l['cpf'], $l['email'], $l['curso'], $l['turma'])] ??= (int) $l['id'];
    }
    $inserir = $pdo->prepare('INSERT INTO certificados (nome, nome_normalizado, cpf, email, matricula, curso, turma, carga_horaria, empresa, polo, local,
                                data_inicio, data_conclusao, data_emissao, arquivo_esperado, status, extras)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $atualizar = $pdo->prepare('UPDATE certificados SET nome = ?, nome_normalizado = ?, email = COALESCE(?, email), matricula = COALESCE(?, matricula),
                                turma = COALESCE(?, turma), carga_horaria = COALESCE(?, carga_horaria), empresa = COALESCE(?, empresa),
                                polo = COALESCE(?, polo), local = COALESCE(?, local),
                                data_inicio = COALESCE(?, data_inicio), data_conclusao = COALESCE(?, data_conclusao), data_emissao = COALESCE(?, data_emissao),
                                arquivo_esperado = COALESCE(?, arquivo_esperado), status = COALESCE(?, status), extras = COALESCE(?, extras) WHERE id = ?');
    $curso = $pdo->prepare('INSERT INTO cursos (codigo, nome) VALUES (?, ?) ON DUPLICATE KEY UPDATE nome = VALUES(nome)');
    $nomesCurso = [];

    $pdo->beginTransaction();
    try {
        foreach ($linhas as $n => $linha) {
            $numero = $n + 2;
            if (trim(str_replace($delim, '', $linha)) === '') {
                continue;
            }
            $col = str_getcsv($linha, $delim, '"', '');
            $entrada = [];
            foreach (CSV_ALIASES as $campo => $_) {
                $entrada[$campo] = isset($mapa[$campo]) ? trim((string) ($col[$mapa[$campo]] ?? '')) : '';
            }
            ['dados' => $d, 'problemas' => $problemas] = certificado_normalizar($entrada);
            $extras = null;
            if ($extrasCols) {
                $extras = [];
                foreach ($extrasCols as $i => $rotulo) {
                    $valorExtra = trim((string) ($col[$i] ?? ''));
                    if ($valorExtra !== '') {
                        $extras[$rotulo] = mb_substr($valorExtra, 0, 255);
                    }
                }
                $extras = $extras ? json_encode($extras, JSON_UNESCAPED_UNICODE) : null;
            }

            if ($problemas) {
                $rel['ignorados']++;
                if (count($rel['erros']) < 200) {
                    $rel['erros'][] = "Linha {$numero}: " . implode('; ', $problemas);
                }
                continue;
            }

            if ($entrada['nome_curso'] !== '' && !isset($nomesCurso[$d['curso']])) {
                $curso->execute([mb_substr($d['curso'], 0, 50), mb_substr($entrada['nome_curso'], 0, 255)]);
                $nomesCurso[$d['curso']] = true;
            }

            $emissao = $d['data_emissao'] ?? $d['data_conclusao'];
            $k = $chave($d['cpf'], $d['email'], $d['curso'], $d['turma']);
            $existente = $existentes[$k] ?? null;
            if ($existente === null && $d['turma'] !== null) {
                // Registro antigo sem turma (importado antes): completa a turma em vez de duplicar.
                $kSemTurma = $chave($d['cpf'], $d['email'], $d['curso'], null);
                if (isset($existentes[$kSemTurma])) {
                    $existente = $existentes[$kSemTurma];
                    unset($existentes[$kSemTurma]);
                    $existentes[$k] = $existente;
                }
            }

            if ($existente !== null) {
                $atualizar->execute([$d['nome'], $d['nome_normalizado'], $d['email'], $d['matricula'], $d['turma'],
                    $d['carga_horaria'], $d['empresa'], $d['polo'], $d['local'], $d['data_inicio'], $d['data_conclusao'], $emissao,
                    $d['arquivo_esperado'], $d['status'], $extras, $existente]);
                $rel['atualizados']++;
            } else {
                $inserir->execute([$d['nome'], $d['nome_normalizado'], $d['cpf'], $d['email'], $d['matricula'], $d['curso'], $d['turma'],
                    $d['carga_horaria'], $d['empresa'], $d['polo'], $d['local'], $d['data_inicio'], $d['data_conclusao'], $emissao,
                    $d['arquivo_esperado'], $d['status'] ?? 'ativo', $extras]);
                $existentes[$k] = (int) $pdo->lastInsertId();
                $rel['inseridos']++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $rel;
}

/* ================================================================== */
/* Cadastro manual (painel): incluir, editar e excluir                 */
/* ================================================================== */

/** Salva um participante pelo formulário do painel. Retorna o ID. */
function certificado_salvar(array $entrada, ?int $id = null): int
{
    ['dados' => $d, 'problemas' => $p] = certificado_normalizar($entrada, true);

    $caminho = trim(str_replace('\\', '/', (string) ($entrada['arquivo_caminho'] ?? '')));
    if ($caminho !== '') {
        try {
            certificados_repositorio()->arquivoValidado($caminho);
        } catch (ArquivoNaoEncontradoException | ArquivoInvalidoException) {
            $p['arquivo_caminho'] = 'arquivo não encontrado na pasta de certificados (ou não é um PDF válido)';
        } catch (ArmazenamentoIndisponivelException) {
            $p['arquivo_caminho'] = 'pasta de certificados indisponível no momento';
        }
        if (!isset($p['arquivo_caminho'])) {
            $st = db()->prepare('SELECT id FROM certificados WHERE arquivo_caminho = ? AND id <> ?');
            $st->execute([$caminho, $id ?? 0]);
            if ($outro = $st->fetchColumn()) {
                $p['arquivo_caminho'] = "este PDF já está vinculado ao certificado #{$outro}";
            }
        }
    }
    $extras = null;
    if (array_key_exists('extras_texto', $entrada)) {
        $lista = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $entrada['extras_texto']) ?: [] as $n => $linha) {
            if (trim($linha) === '') {
                continue;
            }
            if (!str_contains($linha, '=') || trim(explode('=', $linha, 2)[0]) === '') {
                $p['extras_texto'] = 'use uma informação por linha no formato CAMPO=valor (linha ' . ($n + 1) . ')';
                break;
            }
            [$kx, $vx] = array_map('trim', explode('=', $linha, 2));
            if (!in_array(chave_campo($kx), EXTRAS_PROIBIDOS, true) && count($lista) < 30) {
                $lista[mb_substr($kx, 0, 60)] = mb_substr($vx, 0, 255);
            }
        }
        $extras = $lista ? json_encode($lista, JSON_UNESCAPED_UNICODE) : '';
    }
    if (!$p && certificado_duplicado($d['cpf'], $d['email'], $d['curso'], $d['turma'], $id) !== null) {
        $p['curso'] = 'já existe um cadastro deste participante neste curso e turma';
    }
    if ($p) {
        throw new ValidacaoException($p);
    }

    $valores = [$d['nome'], $d['nome_normalizado'], $d['cpf'], $d['email'], $d['matricula'], $d['curso'], $d['turma'],
        $d['carga_horaria'], $d['empresa'], $d['polo'], $d['local'], $d['data_inicio'], $d['data_conclusao'], $d['data_emissao'] ?? $d['data_conclusao'],
        $d['arquivo_esperado'], $caminho !== '' ? $caminho : null, $caminho !== '' ? basename($caminho) : null,
        $caminho !== '' ? 'application/pdf' : null, $d['status']];

    $pdo = db();
    $caminhoAnterior = null;
    if ($id !== null) {
        $st = $pdo->prepare('SELECT arquivo_caminho FROM certificados WHERE id = ?');
        $st->execute([$id]);
        $caminhoAnterior = $st->fetchColumn() ?: null;
    }
    if ($id === null) {
        $pdo->prepare('INSERT INTO certificados (nome, nome_normalizado, cpf, email, matricula, curso, turma, carga_horaria, empresa, polo, local,
                         data_inicio, data_conclusao, data_emissao, arquivo_esperado, arquivo_caminho, nome_arquivo, mime_type, status)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute($valores);
        $id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare('UPDATE certificados SET nome = ?, nome_normalizado = ?, cpf = ?, email = ?, matricula = ?, curso = ?, turma = ?,
                         carga_horaria = ?, empresa = ?, polo = ?, local = ?, data_inicio = ?, data_conclusao = ?, data_emissao = ?, arquivo_esperado = ?,
                         arquivo_caminho = ?, nome_arquivo = ?, mime_type = ?, status = ? WHERE id = ?')->execute([...$valores, $id]);
    }
    if ($extras !== null) {
        $pdo->prepare('UPDATE certificados SET extras = ? WHERE id = ?')->execute([$extras === '' ? null : $extras, $id]);
    }
    if ($caminho !== '') {
        $pdo->prepare('DELETE FROM arquivos_sem_correspondencia WHERE arquivo_caminho = ?')->execute([$caminho]);
    }
    if (($caminho !== '' ? $caminho : null) !== $caminhoAnterior) {
        validacao_hash_atualizar($id);   // arquivo trocado manualmente: novo hash de integridade
    }
    return $id;
}

function certificado_excluir(int $id): ?array
{
    $st = db()->prepare('SELECT id, nome, cpf, curso, turma FROM certificados WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) {
        return null;
    }
    db()->prepare('DELETE FROM certificados WHERE id = ?')->execute([$id]);
    return $c;
}

/** Listas para os filtros (cursos e turmas existentes). */
function certificados_opcoes_filtro(): array
{
    $pdo = db();
    $cursos = $pdo->query('SELECT c.curso AS codigo, COALESCE(cu.nome, c.curso) AS nome, COUNT(*) AS total
                             FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso
                         GROUP BY c.curso, cu.nome ORDER BY nome')->fetchAll();
    $turmas = $pdo->query('SELECT turma, COUNT(*) AS total FROM certificados WHERE turma IS NOT NULL
                         GROUP BY turma ORDER BY turma')->fetchAll();
    return ['cursos' => $cursos, 'turmas' => $turmas];
}
