<?php
/**
 * Funções utilitárias: saída segura, normalização, validação, logs e respostas.
 */
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/* Saída segura (XSS)                                                  */
/* ------------------------------------------------------------------ */

function e(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function url(string $caminho = ''): string
{
    $base = config('app.url');
    if ($base === '') {
        // Fallback: caminho relativo à pasta pública detectado pelo script atual.
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if (str_ends_with($base, '/admin')) {
            $base = substr($base, 0, -6);
        }
    }
    return $base . '/' . ltrim($caminho, '/');
}

function asset(string $caminho): string
{
    $arquivo = BASE_PATH . '/public/assets/' . ltrim($caminho, '/');
    $versao = is_file($arquivo) ? substr((string) filemtime($arquivo), -6) : '1';
    return url('assets/' . ltrim($caminho, '/')) . '?v=' . $versao;
}

/* ------------------------------------------------------------------ */
/* Normalização e validação                                            */
/* ------------------------------------------------------------------ */

function somente_digitos(string $valor): string
{
    return preg_replace('/\D+/', '', $valor) ?? '';
}

function cpf_valido(string $cpf): bool
{
    $cpf = somente_digitos($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int) $cpf[$i] * (($t + 1) - $i);
        }
        $digito = ((10 * $soma) % 11) % 10;
        if ((int) $cpf[$t] !== $digito) {
            return false;
        }
    }
    return true;
}

function cpf_formatar(?string $cpf): string
{
    $cpf = somente_digitos((string) $cpf);
    if (strlen($cpf) !== 11) {
        return $cpf;
    }
    return substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2);
}

/** Exibe apenas parte do CPF (padrão recomendado para LGPD): ***.982.247-** */
function cpf_mascarar(?string $cpf): string
{
    $cpf = somente_digitos((string) $cpf);
    if (strlen($cpf) !== 11) {
        return '';
    }
    return '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**';
}

function email_normalizar(string $email): string
{
    $email = preg_replace('/\s+/u', '', $email) ?? '';
    return mb_strtolower(trim($email), 'UTF-8');
}

function email_valido(string $email): bool
{
    return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function email_mascarar(string $email): string
{
    [$usuario, $dominio] = array_pad(explode('@', $email, 2), 2, '');
    $visivel = mb_substr($usuario, 0, 1);
    return $visivel . str_repeat('*', max(3, mb_strlen($usuario) - 1)) . '@' . $dominio;
}

/** Remove acentos, deixa minúsculo e troca tudo que não for [a-z0-9] por espaço único. */
function texto_normalizar(string $texto): string
{
    static $trans = null;
    if ($trans === null && class_exists('Transliterator')) {
        $trans = Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
    }
    if ($trans) {
        $texto = (string) $trans->transliterate($texto);
    } else {
        $texto = strtr(mb_strtolower($texto, 'UTF-8'), [
            'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n',
        ]);
    }
    $texto = preg_replace('/[^a-z0-9]+/', ' ', strtolower($texto)) ?? '';
    return trim($texto);
}

/** "João da Silva" -> "Joao_da_Silva" (seguro para nome de arquivo). */
function nome_para_arquivo(string $nome): string
{
    $limpo = texto_normalizar($nome);
    $partes = array_filter(explode(' ', $limpo));
    $partes = array_map(static fn ($p) => in_array($p, ['da', 'de', 'do', 'das', 'dos', 'e'], true) ? $p : ucfirst($p), $partes);
    $resultado = implode('_', $partes);
    return $resultado !== '' ? substr($resultado, 0, 120) : 'Participante';
}

function nome_arquivo_certificado(string $nome): string
{
    return 'Certificado_' . nome_para_arquivo($nome) . '_SESI.pdf';
}

/** Aceita dd/mm/aaaa, dd-mm-aaaa ou aaaa-mm-dd. Retorna Y-m-d ou null. */
function data_para_sql(?string $valor): ?string
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return null;
    }
    foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y'] as $formato) {
        $d = DateTimeImmutable::createFromFormat('!' . $formato, $valor);
        if ($d && $d->format($formato) === $valor) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

function data_br(?string $data): string
{
    if (!$data) {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($data, 0, 10));
    return $d ? $d->format('d/m/Y') : '';
}

function data_hora_br(?string $data): string
{
    if (!$data) {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $data);
    return $d ? $d->format('d/m/Y H:i') : '';
}

/* ------------------------------------------------------------------ */
/* Requisição                                                          */
/* ------------------------------------------------------------------ */

function ip_cliente(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (config('app.trust_proxy') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $primeiro = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($primeiro, FILTER_VALIDATE_IP)) {
            $ip = $primeiro;
        }
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function requisicao_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    return config('app.trust_proxy') && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function metodo_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirecionar(string $destino): never
{
    header('Location: ' . $destino, true, 303);
    exit;
}

function resposta_json(array $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}

/** HMAC com a APP_KEY — usado para chaves de limite, códigos e identificadores. */
function hmac(string $valor): string
{
    return hash_hmac('sha256', $valor, (string) config('app.key'));
}

function token_aleatorio(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/** Erro de validação com mensagens por campo. */
class ValidacaoException extends RuntimeException
{
    /** @param array<string,string> $erros */
    public function __construct(public readonly array $erros, string $mensagem = 'Verifique os campos destacados.')
    {
        parent::__construct($mensagem);
    }
}

/* ------------------------------------------------------------------ */
/* Mensagens flash (admin)                                             */
/* ------------------------------------------------------------------ */

function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

function flash_consumir(): array
{
    $m = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $m;
}

/* ------------------------------------------------------------------ */
/* Logs                                                                */
/* ------------------------------------------------------------------ */

/** Log técnico em arquivo (fora da pasta pública). Nunca exibido ao usuário. */
function registrar_log(string $nivel, string $mensagem): void
{
    $dir = config('paths.logs');
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    // Evita que CPFs/e-mails apareçam em claro nos logs técnicos.
    $mensagem = preg_replace('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/', '[cpf]', $mensagem) ?? $mensagem;
    $mensagem = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $mensagem) ?? $mensagem;
    $linha = sprintf("[%s] %s: %s%s", date('Y-m-d H:i:s'), strtoupper($nivel), str_replace(["\r", "\n"], ' ', $mensagem), PHP_EOL);
    @file_put_contents($dir . '/app-' . date('Y-m') . '.log', $linha, FILE_APPEND | LOCK_EX);
}

function log_consulta(string $tipo, string $resultado, ?int $certificadoId = null): void
{
    try {
        db()->prepare('INSERT INTO logs_consultas (tipo_consulta, resultado, ip, certificado_id) VALUES (?, ?, ?, ?)')
            ->execute([$tipo, $resultado, ip_cliente(), $certificadoId]);
    } catch (Throwable $e) {
        registrar_log('erro', 'Falha ao gravar log de consulta: ' . $e->getMessage());
    }
}

function auditar(string $acao, string $detalhes = ''): void
{
    try {
        db()->prepare('INSERT INTO auditoria_admin (admin_id, acao, detalhes, ip) VALUES (?, ?, ?, ?)')
            ->execute([$_SESSION['admin']['id'] ?? null, $acao, mb_substr($detalhes, 0, 1000), ip_cliente()]);
    } catch (Throwable $e) {
        registrar_log('erro', 'Falha ao gravar auditoria: ' . $e->getMessage());
    }
}

/** Remove dados pessoais antigos conforme a política de retenção (LGPD). */
function aplicar_retencao(): array
{
    $dias = max(1, (int) config('lgpd.retencao_dias'));
    $pdo = db();
    $r = [];
    $st = $pdo->prepare('UPDATE logs_consultas SET ip = NULL WHERE ip IS NOT NULL AND criado_em < (NOW() - INTERVAL ? DAY)');
    $st->execute([$dias]);
    $r['ips_anonimizados'] = $st->rowCount();
    $st = $pdo->prepare('UPDATE auditoria_admin SET ip = NULL WHERE ip IS NOT NULL AND criado_em < (NOW() - INTERVAL ? DAY)');
    $st->execute([$dias]);
    $r['auditoria_anonimizada'] = $st->rowCount();
    $st = $pdo->prepare('UPDATE suporte_chamados SET ip = NULL WHERE ip IS NOT NULL AND created_at < (NOW() - INTERVAL ? DAY)');
    $st->execute([$dias]);
    $r['suporte_anonimizado'] = $st->rowCount();
    $manter = max($dias, (int) config('lgpd.logs_manter_dias'));
    $st = $pdo->prepare('DELETE FROM logs_consultas WHERE criado_em < (NOW() - INTERVAL ? DAY)');
    $st->execute([$manter]);
    $r['logs_removidos'] = $st->rowCount();
    $r['codigos_removidos'] = $pdo->exec('DELETE FROM codigos_verificacao WHERE expira_em < (NOW() - INTERVAL 1 DAY)');
    $r['limites_removidos'] = $pdo->exec('DELETE FROM limites_tentativas WHERE expira_em < NOW()');
    try {
        $r['validacoes_removidas'] = validacao_aplicar_retencao();
    } catch (Throwable $e) {
        registrar_log('erro', 'Retenção das consultas de validação: ' . $e->getMessage());
    }
    return $r;
}
