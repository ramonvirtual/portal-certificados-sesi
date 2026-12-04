<?php
/**
 * Envio de e-mail sem bibliotecas externas: cliente SMTP próprio (STARTTLS/SSL + AUTH LOGIN)
 * ou a função mail() do PHP, conforme MAIL_TRANSPORT.
 */
declare(strict_types=1);

final class EmailException extends RuntimeException
{
}

final class Mailer
{
    /** @var resource|null */
    private $conexao = null;

    public function __construct(private readonly array $cfg)
    {
    }

    /** @param list<array{caminho:string,nome:string,tipo:string}> $anexos */
    public function enviar(string $para, string $assunto, string $texto, string $html, array $anexos = []): void
    {
        if (!email_valido($para)) {
            throw new EmailException('Destinatário inválido.');
        }
        $remetente = $this->cfg['remetente'];
        if (!email_valido($remetente)) {
            throw new EmailException('MAIL_FROM_ADDRESS não configurado.');
        }

        // Somente para testes locais: grava o e-mail (com o código) em logs/emails-teste.log em vez de enviar.
        if ($this->cfg['transporte'] === 'log') {
            if (em_producao()) {
                throw new EmailException('MAIL_TRANSPORT=log não é permitido em produção. Configure o SMTP.');
            }
            $dir = config('paths.logs');
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            $registro = str_repeat('=', 60) . PHP_EOL . date('Y-m-d H:i:s') . PHP_EOL
                . "Para: {$para}" . PHP_EOL . "Assunto: {$assunto}" . PHP_EOL
                . ($anexos ? 'Anexos: ' . implode(', ', array_column($anexos, 'nome')) . PHP_EOL : '') . PHP_EOL . $texto . PHP_EOL . PHP_EOL;
            if (@file_put_contents($dir . '/emails-teste.log', $registro, FILE_APPEND | LOCK_EX) === false) {
                throw new EmailException('Não foi possível gravar logs/emails-teste.log.');
            }
            return;
        }

        $mensagem = $this->montarMensagem($para, $assunto, $texto, $html, $anexos);

        if ($this->cfg['transporte'] === 'mail') {
            [$cabecalhos, $corpo] = explode("\r\n\r\n", $mensagem, 2);
            $cabecalhos = preg_replace('/^(To|Subject):.*\r\n/mi', '', $cabecalhos . "\r\n");
            $ok = mail($para, $this->codificarCabecalho($assunto), $corpo, rtrim((string) $cabecalhos), '-f' . $remetente);
            if (!$ok) {
                throw new EmailException('A função mail() recusou a mensagem.');
            }
            return;
        }

        $this->enviarSmtp($remetente, $para, $mensagem);
    }

    private function montarMensagem(string $para, string $assunto, string $texto, string $html, array $anexos = []): string
    {
        $limite = 'b_' . bin2hex(random_bytes(12));
        $misto = 'm_' . bin2hex(random_bytes(12));
        $dominio = substr(strrchr($this->cfg['remetente'], '@') ?: '@localhost', 1);
        $nome = $this->codificarCabecalho($this->cfg['remetente_nome']);

        $cab = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $nome . ' <' . $this->cfg['remetente'] . '>',
            'To: <' . $para . '>',
            'Subject: ' . $this->codificarCabecalho($assunto),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominio . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
            $anexos ? 'Content-Type: multipart/mixed; boundary="' . $misto . '"' : 'Content-Type: multipart/alternative; boundary="' . $limite . '"',
        ];

        $corpo = "--{$limite}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($texto))
            . "--{$limite}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html))
            . "--{$limite}--\r\n";

        if ($anexos) {
            $partes = "--{$misto}\r\nContent-Type: multipart/alternative; boundary=\"{$limite}\"\r\n\r\n" . $corpo;
            foreach ($anexos as $a) {
                $conteudo = @file_get_contents($a['caminho']);
                if ($conteudo === false) {
                    throw new EmailException('Anexo não encontrado.');
                }
                $nome = str_replace(['"', "\r", "\n"], '', (string) $a['nome']);
                $nomeCod = preg_match('/[^\x20-\x7E]/', $nome) ? '=?UTF-8?B?' . base64_encode($nome) . '?=' : $nome;
                $partes .= "--{$misto}\r\nContent-Type: " . ($a['tipo'] ?? 'application/octet-stream') . "; name=\"{$nomeCod}\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$nomeCod}\"\r\n\r\n"
                    . chunk_split(base64_encode($conteudo));
            }
            $corpo = $partes . "--{$misto}--\r\n";
        }

        return implode("\r\n", $cab) . "\r\n\r\n" . $corpo;
    }

    private function codificarCabecalho(string $valor): string
    {
        $valor = str_replace(["\r", "\n"], '', $valor);
        return preg_match('/[^\x20-\x7E]/', $valor) ? '=?UTF-8?B?' . base64_encode($valor) . '?=' : $valor;
    }

    private function enviarSmtp(string $de, string $para, string $mensagem): void
    {
        $host = $this->cfg['host'];
        if ($host === '') {
            throw new EmailException('MAIL_HOST não configurado.');
        }
        $seguranca = $this->cfg['seguranca'];
        $alvo = ($seguranca === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . (int) $this->cfg['porta'];
        $contexto = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);

        $this->conexao = @stream_socket_client($alvo, $errno, $errstr, (float) $this->cfg['timeout'], STREAM_CLIENT_CONNECT, $contexto);
        if (!$this->conexao) {
            throw new EmailException("Falha ao conectar ao SMTP: {$errstr} ({$errno})");
        }
        stream_set_timeout($this->conexao, (int) $this->cfg['timeout']);

        try {
            $this->esperar(220);
            $ehlo = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST)) ?: 'localhost';
            $this->comando('EHLO ' . $ehlo, 250);

            if ($seguranca === 'tls') {
                $this->comando('STARTTLS', 220);
                if (!stream_socket_enable_crypto($this->conexao, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new EmailException('Falha ao iniciar TLS com o servidor SMTP.');
                }
                $this->comando('EHLO ' . $ehlo, 250);
            }

            if ($this->cfg['usuario'] !== '') {
                $this->comando('AUTH LOGIN', 334);
                $this->comando(base64_encode($this->cfg['usuario']), 334);
                $this->comando(base64_encode($this->cfg['senha']), 235, true);
            }

            $this->comando('MAIL FROM:<' . $de . '>', 250);
            $this->comando('RCPT TO:<' . $para . '>', [250, 251]);
            $this->comando('DATA', 354);

            // Dot-stuffing (RFC 5321 §4.5.2)
            $dados = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $mensagem));
            $dados = str_replace("\n", "\r\n", (string) $dados);
            fwrite($this->conexao, $dados . "\r\n.\r\n");
            $this->esperar(250);
            $this->comando('QUIT', 221);
        } finally {
            if (is_resource($this->conexao)) {
                fclose($this->conexao);
            }
            $this->conexao = null;
        }
    }

    private function comando(string $linha, int|array $esperado, bool $sensivel = false): string
    {
        fwrite($this->conexao, $linha . "\r\n");
        return $this->esperar($esperado, $sensivel ? '[credencial]' : $linha);
    }

    private function esperar(int|array $esperado, string $contexto = ''): string
    {
        $resposta = '';
        while (($linha = fgets($this->conexao, 1024)) !== false) {
            $resposta .= $linha;
            if (strlen($linha) < 4 || $linha[3] === ' ') {
                break;
            }
        }
        $codigo = (int) substr($resposta, 0, 3);
        if (!in_array($codigo, (array) $esperado, true)) {
            $contexto = str_starts_with($contexto, 'AUTH') || $contexto === '[credencial]' ? 'autenticação' : strtok($contexto, ' ');
            throw new EmailException('SMTP respondeu "' . trim($resposta) . '" ao comando ' . $contexto);
        }
        return $resposta;
    }
}

function mailer(): Mailer
{
    static $m = null;
    return $m ??= new Mailer(config('mail'));
}

/** URL absoluta (para links em e-mails). Em produção, defina APP_URL no .env. */
function url_absoluta(string $caminho = ''): string
{
    $rel = url($caminho);
    if (preg_match('#^https?://#i', $rel)) {
        return $rel;
    }
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return (requisicao_https() ? 'https' : 'http') . '://' . $host . $rel;
}

/** Layout HTML padrão dos e-mails, com a identidade visual do SESI. */
function email_html(string $titulo, string $conteudo): string
{
    $instituicao = e(config('app.instituicao'));
    return '<!DOCTYPE html><html lang="pt-BR"><body style="margin:0;background:#eef2f8;font-family:Arial,Helvetica,sans-serif;color:#1b2633">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 12px">'
        . '<table role="presentation" width="100%" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden">'
        . '<tr><td style="background:#0f4194;padding:22px 28px;color:#ffffff">'
        . '<span style="font-size:22px;font-weight:bold;letter-spacing:1px">' . $instituicao . '</span>'
        . '<span style="font-size:14px;opacity:.85"> &nbsp;·&nbsp; Certificados</span></td></tr>'
        . '<tr><td style="height:4px;background:#50b032;line-height:4px;font-size:0">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px">'
        . '<h1 style="margin:0 0 16px;font-size:20px;color:#0a2e6b">' . e($titulo) . '</h1>'
        . $conteudo
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f5f7fb;font-size:12px;color:#6b7280">'
        . 'Mensagem automática do ' . e(config('app.nome')) . '. Não responda a este e-mail.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function email_botao(string $texto, string $link): string
{
    return '<p style="margin:24px 0;text-align:center"><a href="' . e($link) . '" style="display:inline-block;background:#0f4194;color:#ffffff;'
        . 'text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:10px">' . e($texto) . '</a></p>';
}

/** Envia o código temporário de confirmação de identidade. */
function enviar_email_codigo(string $para, string $nome, string $codigo, int $validadeMin): void
{
    $instituicao = config('app.instituicao');
    $primeiroNome = explode(' ', trim($nome))[0] ?: 'participante';
    $assunto = "{$codigo} é seu código de acesso ao certificado {$instituicao}";

    $texto = "Olá, {$primeiroNome}!\n\n"
        . "Seu código para acessar o certificado no " . config('app.nome') . " é:\n\n    {$codigo}\n\n"
        . "Ele é válido por {$validadeMin} minutos e só pode ser usado uma vez.\n\n"
        . "Se você não solicitou este código, ignore este e-mail. Ninguém do {$instituicao} pedirá este código por telefone.\n\n"
        . "{$instituicao} — mensagem automática, não responda.";

    $html = email_html('Seu código de acesso', '<p style="margin:0 0 12px">Olá, ' . e($primeiroNome) . '!</p>'
        . '<p style="margin:0 0 20px">Use o código abaixo para acessar seu certificado:</p>'
        . '<p style="margin:0 0 20px;text-align:center"><span style="display:inline-block;font-size:34px;letter-spacing:10px;font-weight:bold;'
        . 'color:#0f4194;background:#eaf0fa;border:2px solid #cfdcf2;border-radius:10px;padding:14px 22px">' . e($codigo) . '</span></p>'
        . '<p style="margin:0 0 12px;font-size:14px;color:#4b5563">Válido por ' . (int) $validadeMin . ' minutos e de uso único.</p>'
        . '<p style="margin:0;font-size:13px;color:#6b7280">Se você não solicitou este código, ignore este e-mail. Ninguém do '
        . e($instituicao) . ' pedirá este código por telefone.</p>');

    mailer()->enviar($para, $assunto, $texto, $html);
}
