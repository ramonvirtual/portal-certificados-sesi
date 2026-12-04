<?php
/**
 * Camada de segurança: cabeçalhos HTTP, HTTPS, sessão, CSRF, limitação de tentativas
 * e tratamento de erros sem vazamento de informações técnicas.
 */
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/* Cabeçalhos e HTTPS                                                  */
/* ------------------------------------------------------------------ */

function enviar_cabecalhos_seguranca(): void
{
    if (headers_sent()) {
        return;
    }
    $imgSrc = "'self' data:";
    $logo = (string) config('app.logo_url');
    if (preg_match('#^https://[^/]+#i', $logo, $m)) {
        $imgSrc .= ' ' . $m[0];
    }
    header("Content-Security-Policy: default-src 'self'; img-src {$imgSrc}; style-src 'self'; script-src 'self'; "
        . "font-src 'self'; connect-src 'self'; frame-src 'self'; object-src 'none'; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header_remove('X-Powered-By');
    if (em_producao() && requisicao_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function exigir_https(): void
{
    if (!em_producao() || requisicao_https()) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        $base = config('app.url');
        $destino = str_starts_with($base, 'https://')
            ? preg_replace('#^(https://[^/]+).*$#', '$1', $base) . ($_SERVER['REQUEST_URI'] ?? '/')
            : 'https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: ' . $destino, true, 301);
        exit;
    }
    http_response_code(403);
    exit('Conexão segura (HTTPS) obrigatória.');
}

/* ------------------------------------------------------------------ */
/* Sessão                                                              */
/* ------------------------------------------------------------------ */

function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    if (PHP_VERSION_ID < 80400) { // obsoletas no PHP 8.4+ (que já usa IDs fortes por padrão)
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
    }
    ini_set('session.gc_maxlifetime', '28800');

    session_name('SESIPORTAL');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => requisicao_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Amarra a sessão ao navegador (dificulta sequestro de sessão).
    $impressao = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (isset($_SESSION['_ua']) && !hash_equals($_SESSION['_ua'], $impressao)) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['_ua'] = $impressao;
}

/* ------------------------------------------------------------------ */
/* CSRF                                                                */
/* ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = token_aleatorio(32);
    }
    return $_SESSION['_csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valido(?string $token = null): bool
{
    $token ??= (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['_csrf']) && $token !== '' && hash_equals($_SESSION['_csrf'], $token);
}

/** Bloqueia requisições POST de outra origem (defesa adicional ao token). */
function origem_valida(): bool
{
    $origem = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origem === '') {
        return true; // navegadores antigos; o token CSRF continua obrigatório
    }
    $host = parse_url($origem, PHP_URL_HOST);
    $esperado = config('app.url') !== '' ? parse_url(config('app.url'), PHP_URL_HOST) : null;
    $atual = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
    return $host !== null && (strtolower((string) $host) === $atual || ($esperado && strtolower((string) $host) === strtolower($esperado)));
}

function exigir_csrf(): void
{
    // Envio maior que post_max_size: o PHP descarta todo o formulário (inclusive o token).
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        registrar_log('aviso', 'Envio acima do limite do servidor (' . (int) $_SERVER['CONTENT_LENGTH'] . ' bytes; post_max_size=' . ini_get('post_max_size') . ').');
        pagina_erro(413, 'Arquivos muito grandes', 'O envio ultrapassou o limite permitido. Anexe somente PDFs de até '
            . (int) config('suporte.anexo_max_mb') . ' MB cada e tente novamente.');
    }
    if (!csrf_valido() || !origem_valida()) {
        http_response_code(419);
        registrar_log('aviso', 'Token CSRF inválido ou origem não permitida. IP ' . ip_cliente());
        pagina_erro(419, 'Sua sessão expirou', 'Por segurança, recarregue a página e tente novamente.');
    }
}

/* ------------------------------------------------------------------ */
/* Limitação de tentativas (rate limit)                                */
/* ------------------------------------------------------------------ */

/** Incrementa o contador e informa se o limite foi ultrapassado. */
function limite_registrar(string $balde, string $identificador, int $maximo, int $janelaSegundos): bool
{
    $chave = hmac($balde . '|' . $identificador);
    $sql = 'INSERT INTO limites_tentativas (chave, contador, janela_inicio, expira_em)
            VALUES (?, 1, NOW(), NOW() + INTERVAL ? SECOND)
            ON DUPLICATE KEY UPDATE
              contador      = IF(expira_em < NOW(), 1, contador + 1),
              janela_inicio = IF(expira_em < NOW(), NOW(), janela_inicio),
              expira_em     = IF(expira_em < NOW(), NOW() + INTERVAL ? SECOND, expira_em)';
    db()->prepare($sql)->execute([$chave, $janelaSegundos, $janelaSegundos]);

    $st = db()->prepare('SELECT contador FROM limites_tentativas WHERE chave = ?');
    $st->execute([$chave]);
    return (int) $st->fetchColumn() > $maximo;
}

/** Consulta sem incrementar. */
function limite_atingido(string $balde, string $identificador, int $maximo): bool
{
    $st = db()->prepare('SELECT contador FROM limites_tentativas WHERE chave = ? AND expira_em >= NOW()');
    $st->execute([hmac($balde . '|' . $identificador)]);
    return (int) $st->fetchColumn() >= $maximo;
}

function limite_zerar(string $balde, string $identificador): void
{
    db()->prepare('DELETE FROM limites_tentativas WHERE chave = ?')->execute([hmac($balde . '|' . $identificador)]);
}

/* ------------------------------------------------------------------ */
/* Erros                                                               */
/* ------------------------------------------------------------------ */

function requisicao_espera_json(): bool
{
    return defined('RESPOSTA_JSON')
        || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

function pagina_erro(int $status, string $titulo, string $mensagem): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Cache-Control: no-store');
    }
    if (requisicao_espera_json()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        $texto = $status >= 500 ? $titulo . '. ' . $mensagem : $mensagem;
        echo json_encode(['ok' => false, 'mensagem' => $texto], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $tituloPagina = $titulo;
    $estiloUrl = function_exists('asset') ? asset('css/style.css') : '';
    $inicio = function_exists('url') ? url('') : '/';
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($tituloPagina) . '</title>'
        . ($estiloUrl ? '<link rel="stylesheet" href="' . e($estiloUrl) . '">' : '')
        . '</head><body class="pagina-erro"><main class="container estreito">'
        . '<section class="card centro" role="alert"><div class="icone-grande" aria-hidden="true">!</div>'
        . '<h1>' . e($titulo) . '</h1><p>' . e($mensagem) . '</p>'
        . '<p><a class="btn btn-primario" href="' . e($inicio) . '">Voltar ao início</a></p>'
        . '</section></main></body></html>';
    exit;
}

function registrar_tratamento_erros(): void
{
    error_reporting(E_ALL);
    ini_set('display_errors', config('app.debug') && !em_producao() ? '1' : '0');
    ini_set('log_errors', '1');

    set_error_handler(static function (int $nivel, string $msg, string $arquivo, int $linha): bool {
        if (!(error_reporting() & $nivel)) {
            return false;
        }
        // Avisos de obsolescência (novas versões do PHP) só vão para o log; não derrubam a página.
        if ($nivel === E_DEPRECATED || $nivel === E_USER_DEPRECATED) {
            registrar_log('aviso', "Obsoleto: {$msg} em {$arquivo}:{$linha}");
            return true;
        }
        throw new ErrorException($msg, 0, $nivel, $arquivo, $linha);
    });

    set_exception_handler(static function (Throwable $e): void {
        registrar_log('erro', get_class($e) . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
        if ($e instanceof BancoIndisponivelException) {
            pagina_erro(503, 'Serviço temporariamente indisponível', 'Não foi possível concluir sua solicitação agora. Tente novamente em alguns minutos.');
        }
        pagina_erro(500, 'Ocorreu um erro inesperado', 'Não foi possível concluir sua solicitação. Tente novamente mais tarde.');
    });
}
