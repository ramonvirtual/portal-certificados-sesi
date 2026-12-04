<?php
/**
 * Configuração central do portal.
 * Os valores vêm de variáveis de ambiente do servidor ou do arquivo .env
 * (na raiz do projeto, FORA da pasta pública). Nenhuma senha fica no código.
 */
declare(strict_types=1);

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

/** Lê o .env uma única vez e devolve o valor da chave (variável de ambiente real tem prioridade). */
function env(string $chave, ?string $padrao = null): ?string
{
    static $arquivo = null;

    $real = getenv($chave);
    if ($real !== false && $real !== '') {
        return $real;
    }

    if ($arquivo === null) {
        $arquivo = [];
        $caminho = BASE_PATH . '/.env';
        if (is_file($caminho) && is_readable($caminho)) {
            foreach (file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
                $linha = trim($linha);
                if ($linha === '' || $linha[0] === '#' || !str_contains($linha, '=')) {
                    continue;
                }
                [$k, $v] = array_map('trim', explode('=', $linha, 2));
                if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
                    $fim = strpos($v, $v[0], 1);
                    $v = $fim !== false ? substr($v, 1, $fim - 1) : substr($v, 1);
                } elseif (str_starts_with($v, '#')) {
                    $v = ''; // valor vazio seguido de comentário: CHAVE=   # comentário
                } else {
                    $v = trim((string) preg_replace('/\s+#.*$/', '', $v));
                }
                $arquivo[$k] = $v;
            }
        }
    }

    $valor = $arquivo[$chave] ?? null;
    return ($valor === null || $valor === '') ? $padrao : $valor;
}

function env_bool(string $chave, bool $padrao = false): bool
{
    $v = env($chave);
    if ($v === null) {
        return $padrao;
    }
    return in_array(strtolower($v), ['1', 'true', 'on', 'yes', 'sim'], true);
}

function env_int(string $chave, int $padrao): int
{
    $v = env($chave);
    return ($v !== null && is_numeric($v)) ? (int) $v : $padrao;
}

/** Resolve caminhos relativos à raiz do projeto. */
function caminho_projeto(string $caminho): string
{
    if ($caminho === '') {
        return $caminho;
    }
    // Absoluto: /var/..., \\servidor\pasta, \pasta (Windows) ou C:\pasta
    if ($caminho[0] === '/' || $caminho[0] === '\\' || preg_match('#^[A-Za-z]:[\\\\/]#', $caminho)) {
        return $caminho;
    }
    return BASE_PATH . '/' . ltrim($caminho, '/');
}

/** Pastas que podem ser alteradas pelo painel (Configurações), sem editar o .env. */
const CONFIG_EDITAVEIS = [
    'certificados.pasta'    => 'Pasta dos certificados (PDF)',
    'emissao.modelos_pasta' => 'Pasta dos modelos de certificado',
    'suporte.anexos_pasta'  => 'Pasta dos anexos do suporte',
];

/** Valores salvos no painel (tabela configuracoes). Se o banco ou a tabela não existirem, valem os do .env. */
function configuracoes_salvas(): array
{
    if (!function_exists('db')) {
        return [];
    }
    try {
        $marc = implode(',', array_fill(0, count(CONFIG_EDITAVEIS), '?'));
        $st = db()->prepare("SELECT chave, valor FROM configuracoes WHERE chave IN ({$marc})");
        $st->execute(array_keys(CONFIG_EDITAVEIS));
        return array_filter($st->fetchAll(PDO::FETCH_KEY_PAIR), static fn ($v) => trim((string) $v) !== '');
    } catch (Throwable) {
        return [];
    }
}

/** Acesso às configurações: config('db.host'). */
function config(string $chave, mixed $padrao = null): mixed
{
    static $c = null;
    static $doPainel = false;

    if ($c === null) {
        $c = [
            'app' => [
                'env'       => env('APP_ENV', 'production'),
                'debug'     => env_bool('APP_DEBUG', false),
                'url'       => rtrim(env('APP_URL', ''), '/'),
                'key'       => env('APP_KEY', ''),
                'timezone'  => env('APP_TIMEZONE', 'America/Bahia'),
                'nome'      => env('APP_NOME', 'Portal de Consulta de Certificados'),
                'instituicao' => env('APP_INSTITUICAO', 'SESI'),
                'logo_url'  => env('LOGO_URL', ''),
                'trust_proxy' => env_bool('TRUST_PROXY_HEADERS', false),
            ],
            'db' => [
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env_int('DB_PORT', 3306),
                'name' => env('DB_NAME', 'portal_certificados_sesi'),
                'user' => env('DB_USER', ''),
                'pass' => env('DB_PASS', ''),
                'socket' => env('DB_SOCKET', ''),
            ],
            'certificados' => [
                'pasta'     => caminho_projeto(env('CERTIFICADOS_PATH', 'certificados_sesi')),
                'recursivo' => env_bool('CERTIFICADOS_RECURSIVO', true),
            ],
            'mail' => [
                'transporte' => env('MAIL_TRANSPORT', 'smtp'),
                'host'       => env('MAIL_HOST', ''),
                'porta'      => env_int('MAIL_PORT', 587),
                'seguranca'  => strtolower(env('MAIL_ENCRYPTION', 'tls')),
                'usuario'    => env('MAIL_USERNAME', ''),
                'senha'      => env('MAIL_PASSWORD', ''),
                'remetente'  => env('MAIL_FROM_ADDRESS', ''),
                'remetente_nome' => env('MAIL_FROM_NAME', 'SESI Certificados'),
                'timeout'    => env_int('MAIL_TIMEOUT', 15),
            ],
            'consulta' => [
                'modo_estrito'        => env_bool('CONSULTA_MODO_ESTRITO', true),
                'codigo_validade_min' => env_int('CODIGO_VALIDADE_MINUTOS', 10),
                'codigo_max_tentativas' => env_int('CODIGO_MAX_TENTATIVAS', 5),
                'codigo_reenvio_seg'  => env_int('CODIGO_REENVIO_SEGUNDOS', 60),
                'sessao_min'          => env_int('SESSAO_CONSULTA_MINUTOS', 30),
                'limite_ip'           => env_int('LIMITE_CONSULTAS_IP', 10),
                'janela_ip_min'       => env_int('JANELA_CONSULTAS_MINUTOS', 15),
                'limite_codigos_id'   => env_int('LIMITE_CODIGOS_POR_IDENTIFICADOR', 3),
                'limite_verificacoes_ip' => env_int('LIMITE_VERIFICACOES_IP', 20),
                'limite_downloads_sessao' => env_int('LIMITE_DOWNLOADS_SESSAO', 30),
            ],
            'admin' => [
                'sessao_inativa_min' => env_int('ADMIN_SESSAO_INATIVA_MINUTOS', 30),
                'sessao_max_horas'   => env_int('ADMIN_SESSAO_MAX_HORAS', 8),
                'limite_login'       => env_int('ADMIN_LIMITE_LOGIN', 5),
                'janela_login_min'   => env_int('ADMIN_JANELA_LOGIN_MINUTOS', 15),
                'upload_max_mb'      => env_int('IMPORTACAO_MAX_MB', 20),
            ],
            'lgpd' => [
                'retencao_dias'     => env_int('LOG_RETENCAO_DIAS', 90),
                'logs_manter_dias'  => env_int('LOG_CONSULTAS_MANTER_DIAS', 730),
                'controlador'       => env('LGPD_CONTROLADOR', 'SESI'),
                'encarregado_nome'  => env('LGPD_ENCARREGADO_NOME', ''),
                'encarregado_email' => env('LGPD_ENCARREGADO_EMAIL', ''),
            ],
            'emissao' => [
                'libreoffice'   => env('LIBREOFFICE_PATH', ''),
                'modelos_pasta' => caminho_projeto(env('MODELOS_PATH', 'modelos_certificados')),
                'temp'          => env('EMISSAO_TEMP_PATH', ''),
                'lote'          => env_int('EMISSAO_LOTE', 10),
            ],
            'suporte' => [
                'notificar'          => env('SUPORTE_EMAIL_NOTIFICACAO', ''),
                'limite_ip_hora'     => env_int('SUPORTE_LIMITE_IP_HORA', 5),
                'limite_email_dia'   => env_int('SUPORTE_LIMITE_EMAIL_DIA', 3),
                'acesso_min'         => env_int('SUPORTE_ACESSO_MINUTOS', 60),
                'anexos_pasta'       => caminho_projeto(env('SUPORTE_ANEXOS_PATH', 'anexos_suporte')),
                'anexo_max_mb'       => env_int('SUPORTE_ANEXO_MAX_MB', 10),
                'anexos_por_msg'     => env_int('SUPORTE_ANEXOS_POR_MENSAGEM', 3),
            ],
            'contato' => [
                'email'    => env('CONTATO_SUPORTE_EMAIL', ''),
                'telefone' => env('CONTATO_SUPORTE_TELEFONE', ''),
            ],
            'paths' => [
                'logs' => caminho_projeto(env('LOG_PATH', 'logs')),
            ],
        ];
    }

    // Pastas alteradas pelo painel valem mais que o .env (carregadas só quando alguma é pedida).
    $secao = explode('.', $chave)[0];
    if (!$doPainel && in_array($secao, ['certificados', 'emissao', 'suporte'], true)) {
        $doPainel = true;
        foreach (configuracoes_salvas() as $k => $v) {
            [$s, $item] = explode('.', $k, 2);
            $c['_env'][$k] = $c[$s][$item];
            $c[$s][$item] = caminho_projeto(trim((string) $v));
            $c['_painel'][$k] = true;
        }
    }

    $valor = $c;
    foreach (explode('.', $chave) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) {
            return $padrao;
        }
        $valor = $valor[$parte];
    }
    return $valor;
}

function em_producao(): bool
{
    return config('app.env') === 'production';
}
