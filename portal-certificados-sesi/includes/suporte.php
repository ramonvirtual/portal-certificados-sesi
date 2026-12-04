<?php
/**
 * Área de suporte: o participante abre uma solicitação (ex.: "não encontrei meu certificado"),
 * recebe um protocolo, acompanha pelo portal e a equipe responde pelo painel administrativo.
 */
declare(strict_types=1);

const SUPORTE_ASSUNTOS = [
    'nao_encontrado' => 'Não encontrei meu certificado',
    'codigo'         => 'Não recebi o código de confirmação',
    'dados'          => 'Dados incorretos no certificado',
    'email'          => 'Meu e-mail mudou ou está incorreto',
    'outro'          => 'Outro assunto',
];

const SUPORTE_STATUS = [
    'aberto'       => 'Aguardando atendimento',
    'em_andamento' => 'Em análise',
    'respondido'   => 'Respondido',
    'resolvido'    => 'Concluído',
];

final class SuporteValidacaoException extends ValidacaoException
{
}

function suporte_status_classe(string $status): string
{
    return match ($status) {
        'aberto'       => 'selo-pendente',
        'em_andamento' => 'selo-info',
        'respondido'   => 'selo-ok',
        default        => 'selo-inativo',
    };
}

function suporte_protocolo(int $id): string
{
    return 'SUP-' . date('Y') . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}

function suporte_normalizar_protocolo(string $p): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', trim($p)) ?? '');
}

function suporte_texto(string $valor, int $max): string
{
    $valor = str_replace(["\r\n", "\r"], "\n", trim($valor));
    $valor = preg_replace('/[^\P{C}\n\t]/u', '', $valor) ?? ''; // remove caracteres de controle
    $valor = preg_replace("/\n{3,}/", "\n\n", $valor) ?? $valor;
    return mb_substr($valor, 0, $max);
}

/**
 * Valida e grava uma nova solicitação.
 * @return array{id:int,protocolo:string,token:string}
 */
function suporte_criar(array $entrada, ?array $arquivos = null): array
{
    $cfg = config('suporte');
    $erros = [];

    // Armadilha para robôs: campo invisível que pessoas não preenchem.
    if (trim((string) ($entrada['site'] ?? '')) !== '') {
        registrar_log('aviso', 'Solicitação de suporte descartada (honeypot). IP ' . ip_cliente());
        throw new SuporteValidacaoException([], 'Não foi possível enviar sua solicitação. Tente novamente.');
    }

    $nome = preg_replace('/\s+/u', ' ', suporte_texto((string) ($entrada['nome'] ?? ''), 150)) ?? '';
    $email = email_normalizar((string) ($entrada['email'] ?? ''));
    $cpf = somente_digitos((string) ($entrada['cpf'] ?? ''));
    $telefone = somente_digitos((string) ($entrada['telefone'] ?? ''));
    $assunto = (string) ($entrada['assunto'] ?? '');
    $curso = suporte_texto((string) ($entrada['curso'] ?? ''), 255);
    $dataCurso = suporte_texto((string) ($entrada['data_curso'] ?? ''), 60);
    $mensagem = suporte_texto((string) ($entrada['mensagem'] ?? ''), 3000);

    if (mb_strlen($nome) < 5 || !str_contains($nome, ' ')) {
        $erros['nome'] = 'Informe seu nome completo.';
    }
    if (!email_valido($email)) {
        $erros['email'] = 'Informe um e-mail válido para receber a resposta.';
    }
    if ($cpf !== '' && !cpf_valido($cpf)) {
        $erros['cpf'] = 'CPF inválido. Confira os números ou deixe em branco.';
    }
    if ($telefone !== '' && (strlen($telefone) < 10 || strlen($telefone) > 11)) {
        $erros['telefone'] = 'Informe o telefone com DDD (10 ou 11 dígitos) ou deixe em branco.';
    }
    if (!isset(SUPORTE_ASSUNTOS[$assunto])) {
        $erros['assunto'] = 'Escolha o assunto.';
    }
    if ($assunto === 'nao_encontrado' && $curso === '') {
        $erros['curso'] = 'Informe o curso ou evento do certificado.';
    }
    if (mb_strlen($mensagem) < 10) {
        $erros['mensagem'] = 'Descreva sua solicitação (mínimo de 10 caracteres).';
    }
    if (empty($entrada['consentimento'])) {
        $erros['consentimento'] = 'É necessário concordar com o uso dos dados para atendimento.';
    }
    $anexos = [];
    try {
        $anexos = suporte_anexos_validar($arquivos);
    } catch (ValidacaoException $e) {
        $erros += $e->erros;
    }
    if ($erros) {
        throw new SuporteValidacaoException($erros);
    }

    if (limite_registrar('suporte_ip', ip_cliente(), $cfg['limite_ip_hora'], 3600)
        || limite_registrar('suporte_email', $email, $cfg['limite_email_dia'], 86400)) {
        throw new SuporteValidacaoException([], 'Você já enviou várias solicitações recentemente. Acompanhe as existentes ou tente novamente mais tarde.');
    }

    $token = token_aleatorio(24);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO suporte_chamados (token_hash, assunto, nome, email, cpf, telefone, curso, data_curso, ip)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([hmac('suporte|' . $token), $assunto, $nome, $email, $cpf ?: null, $telefone ?: null,
                $curso ?: null, $dataCurso ?: null, ip_cliente()]);
        $id = (int) $pdo->lastInsertId();
        $protocolo = suporte_protocolo($id);
        $pdo->prepare('UPDATE suporte_chamados SET protocolo = ? WHERE id = ?')->execute([$protocolo, $id]);
        $pdo->prepare("INSERT INTO suporte_mensagens (chamado_id, autor, mensagem) VALUES (?, 'participante', ?)")->execute([$id, $mensagem]);
        suporte_anexos_salvar($id, (int) $pdo->lastInsertId(), $anexos);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $link = url_absoluta('acompanhar.php') . '?p=' . rawurlencode($protocolo) . '&t=' . $token;
    suporte_enviar_email(
        $email,
        "Recebemos sua solicitação — protocolo {$protocolo}",
        'Solicitação recebida',
        "Olá, " . explode(' ', $nome)[0] . "!\n\nRecebemos sua solicitação de suporte.\n\nProtocolo: {$protocolo}\nAssunto: " . SUPORTE_ASSUNTOS[$assunto]
            . "\n\nAcompanhe e veja a resposta da equipe em:\n{$link}\n\nGuarde este protocolo.",
        '<p style="margin:0 0 12px">Olá, ' . e(explode(' ', $nome)[0]) . '!</p>'
            . '<p style="margin:0 0 16px">Recebemos sua solicitação de suporte. Guarde o número do protocolo:</p>'
            . '<p style="margin:0 0 16px;text-align:center"><span style="display:inline-block;font-size:22px;font-weight:bold;color:#0f4194;'
            . 'background:#eaf0fa;border-radius:10px;padding:12px 20px;letter-spacing:1px">' . e($protocolo) . '</span></p>'
            . '<p style="margin:0;color:#4b5563"><strong>Assunto:</strong> ' . e(SUPORTE_ASSUNTOS[$assunto]) . '</p>'
            . email_botao('Acompanhar solicitação', $link)
            . '<p style="margin:0;font-size:13px;color:#6b7280">Você receberá um aviso por e-mail quando a equipe responder.</p>'
    );
    suporte_notificar_equipe($id, $protocolo, $nome, SUPORTE_ASSUNTOS[$assunto], 'Nova solicitação de suporte');

    log_consulta('codigo', 'suporte_aberto');
    return ['id' => $id, 'protocolo' => $protocolo, 'token' => $token];
}

function suporte_buscar(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM suporte_chamados WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function suporte_mensagens(int $chamadoId): array
{
    $st = db()->prepare('SELECT m.*, a.nome AS admin_nome FROM suporte_mensagens m
                         LEFT JOIN administradores a ON a.id = m.admin_id
                         WHERE m.chamado_id = ? ORDER BY m.id');
    $st->execute([$chamadoId]);
    return $st->fetchAll();
}

/* ------------------------------------------------------------------ */
/* Acesso do participante (protocolo + token do e-mail, ou protocolo + e-mail) */
/* ------------------------------------------------------------------ */

function suporte_liberar_sessao(array $chamado): void
{
    session_regenerate_id(true);
    $_SESSION['suporte'][$chamado['protocolo']] = [
        'id'     => (int) $chamado['id'],
        'expira' => time() + (int) config('suporte.acesso_min') * 60,
    ];
}

function suporte_entrar_por_token(string $protocolo, string $token): ?array
{
    $protocolo = suporte_normalizar_protocolo($protocolo);
    if ($protocolo === '' || !preg_match('/^[a-f0-9]{48}$/', $token)) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM suporte_chamados WHERE protocolo = ?');
    $st->execute([$protocolo]);
    $c = $st->fetch();
    if (!$c || !hash_equals($c['token_hash'], hmac('suporte|' . $token))) {
        return null;
    }
    suporte_liberar_sessao($c);
    return $c;
}

/** @return array|string chamado ou mensagem de erro (genérica) */
function suporte_entrar_por_email(string $protocolo, string $email): array|string
{
    if (limite_registrar('suporte_consulta_ip', ip_cliente(), 10, 900)) {
        return 'Muitas tentativas. Aguarde alguns minutos e tente novamente.';
    }
    $protocolo = suporte_normalizar_protocolo($protocolo);
    $email = email_normalizar($email);
    $st = db()->prepare('SELECT * FROM suporte_chamados WHERE protocolo = ? AND email = ?');
    $st->execute([$protocolo, $email]);
    $c = $st->fetch();
    if (!$c) {
        return 'Protocolo ou e-mail não conferem. Verifique os dados informados no e-mail de confirmação.';
    }
    suporte_liberar_sessao($c);
    return $c;
}

function suporte_chamado_da_sessao(string $protocolo): ?array
{
    $protocolo = suporte_normalizar_protocolo($protocolo);
    $acesso = $_SESSION['suporte'][$protocolo] ?? null;
    if (!$acesso || $acesso['expira'] < time()) {
        unset($_SESSION['suporte'][$protocolo]);
        return null;
    }
    return suporte_buscar((int) $acesso['id']);
}

/** Nova mensagem do participante: reabre a solicitação para a equipe. */
function suporte_responder_participante(array $chamado, string $mensagemBruta, ?array $arquivos = null): void
{
    $mensagem = suporte_texto($mensagemBruta, 3000);
    $anexos = suporte_anexos_validar($arquivos);
    if ($anexos && mb_strlen($mensagem) < 2) {
        $mensagem = '(arquivo anexado)';
    }
    if (mb_strlen($mensagem) < 2) {
        throw new SuporteValidacaoException(['mensagem' => 'Escreva sua mensagem.']);
    }
    if (limite_registrar('suporte_msg_ip', ip_cliente(), 10, 3600)) {
        throw new SuporteValidacaoException([], 'Muitas mensagens em pouco tempo. Aguarde e tente novamente.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO suporte_mensagens (chamado_id, autor, mensagem) VALUES (?, 'participante', ?)")->execute([$chamado['id'], $mensagem]);
        suporte_anexos_salvar((int) $chamado['id'], (int) $pdo->lastInsertId(), $anexos);
        $pdo->prepare("UPDATE suporte_chamados SET status = 'aberto', updated_at = NOW() WHERE id = ?")->execute([$chamado['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    suporte_notificar_equipe((int) $chamado['id'], $chamado['protocolo'], $chamado['nome'], SUPORTE_ASSUNTOS[$chamado['assunto']] ?? '', 'Nova mensagem do participante');
}

/* ------------------------------------------------------------------ */
/* Equipe                                                              */
/* ------------------------------------------------------------------ */

function suporte_responder_equipe(array $chamado, int $adminId, string $mensagemBruta, string $novoStatus, bool $notificar, ?array $arquivos = null): void
{
    $mensagem = suporte_texto($mensagemBruta, 5000);
    $anexos = suporte_anexos_validar($arquivos);
    if ($anexos && mb_strlen($mensagem) < 2) {
        $mensagem = 'Segue o arquivo em anexo.';
    }
    if (mb_strlen($mensagem) < 2) {
        throw new SuporteValidacaoException(['resposta' => 'Escreva a resposta.']);
    }
    if (!isset(SUPORTE_STATUS[$novoStatus])) {
        $novoStatus = 'respondido';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO suporte_mensagens (chamado_id, autor, admin_id, mensagem) VALUES (?, 'equipe', ?, ?)")
            ->execute([$chamado['id'], $adminId, $mensagem]);
        suporte_anexos_salvar((int) $chamado['id'], (int) $pdo->lastInsertId(), $anexos);
        $pdo->prepare('UPDATE suporte_chamados SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$novoStatus, $chamado['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $avisoAnexo = $anexos ? "\n\n" . count($anexos) . ' arquivo(s) em anexo — acesse pelo link abaixo.' : '';

    if ($notificar) {
        // Novo token: o link do e-mail dá acesso direto à conversa.
        $token = token_aleatorio(24);
        db()->prepare('UPDATE suporte_chamados SET token_hash = ? WHERE id = ?')->execute([hmac('suporte|' . $token), $chamado['id']]);
        $link = url_absoluta('acompanhar.php') . '?p=' . rawurlencode($chamado['protocolo']) . '&t=' . $token;
        $primeiro = explode(' ', $chamado['nome'])[0];
        suporte_enviar_email(
            $chamado['email'],
            "Resposta à sua solicitação {$chamado['protocolo']}",
            'Sua solicitação foi respondida',
            "Olá, {$primeiro}!\n\nA equipe respondeu à sua solicitação {$chamado['protocolo']}:\n\n{$mensagem}{$avisoAnexo}\n\n"
                . 'Situação: ' . SUPORTE_STATUS[$novoStatus] . "\n\nVer a conversa completa ou responder:\n{$link}",
            '<p style="margin:0 0 12px">Olá, ' . e($primeiro) . '!</p>'
                . '<p style="margin:0 0 12px">A equipe respondeu à sua solicitação <strong>' . e($chamado['protocolo']) . '</strong>:</p>'
                . '<div style="margin:0 0 16px;padding:16px;background:#f5f7fb;border-left:4px solid #50b032;border-radius:8px;white-space:pre-wrap">'
                . e($mensagem) . '</div>'
                . ($anexos ? '<p style="margin:0 0 12px;color:#4b5563">📎 ' . count($anexos) . ' arquivo(s) em anexo — disponível(is) no portal.</p>' : '')
                . '<p style="margin:0;color:#4b5563"><strong>Situação:</strong> ' . e(SUPORTE_STATUS[$novoStatus]) . '</p>'
                . email_botao('Ver conversa e responder', $link)
        );
    }
}

function suporte_alterar_status(int $id, string $status): bool
{
    if (!isset(SUPORTE_STATUS[$status])) {
        return false;
    }
    $st = db()->prepare('UPDATE suporte_chamados SET status = ?, updated_at = NOW() WHERE id = ?');
    $st->execute([$status, $id]);
    return $st->rowCount() > 0;
}

function suporte_pendentes(): int
{
    try {
        return (int) db()->query("SELECT COUNT(*) FROM suporte_chamados WHERE status IN ('aberto','em_andamento')")->fetchColumn();
    } catch (Throwable) {
        return 0;
    }
}

/* ------------------------------------------------------------------ */
/* E-mails                                                             */
/* ------------------------------------------------------------------ */

function suporte_enviar_email(string $para, string $assunto, string $titulo, string $texto, string $html): void
{
    try {
        mailer()->enviar($para, $assunto, $texto, email_html($titulo, $html));
    } catch (Throwable $e) {
        registrar_log('erro', 'Falha ao enviar e-mail do suporte: ' . $e->getMessage());
    }
}

function suporte_notificar_equipe(int $id, string $protocolo, string $nome, string $assunto, string $titulo): void
{
    $destinos = array_filter(array_map('trim', explode(',', (string) config('suporte.notificar'))), 'email_valido');
    if (!$destinos) {
        return;
    }
    $link = url_absoluta('admin/suporte.php') . '?id=' . $id;
    foreach ($destinos as $d) {
        suporte_enviar_email(
            $d,
            "[Suporte] {$titulo} — {$protocolo}",
            $titulo,
            "{$titulo}\n\nProtocolo: {$protocolo}\nParticipante: {$nome}\nAssunto: {$assunto}\n\nAtender no painel: {$link}",
            '<p style="margin:0 0 8px"><strong>Protocolo:</strong> ' . e($protocolo) . '</p>'
                . '<p style="margin:0 0 8px"><strong>Participante:</strong> ' . e($nome) . '</p>'
                . '<p style="margin:0 0 8px"><strong>Assunto:</strong> ' . e($assunto) . '</p>'
                . email_botao('Atender no painel', $link)
        );
    }
}

/* ------------------------------------------------------------------ */
/* Anexos (somente PDF)                                                */
/* ------------------------------------------------------------------ */

/**
 * Valida os arquivos de $_FILES['anexos'] (campo múltiplo). Nenhum arquivo é obrigatório.
 * @return list<array{tmp:string,nome:string,tamanho:int}>
 * @throws ValidacaoException
 */
function suporte_anexos_validar(?array $campo): array
{
    if (!$campo || !isset($campo['name'])) {
        return [];
    }
    $max = (int) config('suporte.anexo_max_mb') * 1024 * 1024;
    $limite = (int) config('suporte.anexos_por_msg');
    $nomes = (array) $campo['name'];
    $validos = [];

    foreach ($nomes as $i => $nome) {
        $erro = (int) ((array) $campo['error'])[$i];
        if ($erro === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $nome = (string) $nome;
        $rotulo = mb_substr(basename(str_replace('\\', '/', $nome)), 0, 120);
        if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
            throw new ValidacaoException(['anexos' => "O arquivo \"{$rotulo}\" é maior que o permitido (" . config('suporte.anexo_max_mb') . ' MB).']);
        }
        if ($erro !== UPLOAD_ERR_OK) {
            throw new ValidacaoException(['anexos' => "Não foi possível receber o arquivo \"{$rotulo}\". Tente novamente."]);
        }
        $tmp = (string) ((array) $campo['tmp_name'])[$i];
        $tamanho = (int) ((array) $campo['size'])[$i];
        if (!is_uploaded_file($tmp)) {
            throw new ValidacaoException(['anexos' => 'Envio de arquivo inválido.']);
        }
        if ($tamanho <= 0 || $tamanho > $max) {
            throw new ValidacaoException(['anexos' => "O arquivo \"{$rotulo}\" deve ter até " . config('suporte.anexo_max_mb') . ' MB.']);
        }
        if (strtolower(pathinfo($nome, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new ValidacaoException(['anexos' => "\"{$rotulo}\" não é um PDF. Somente arquivos .pdf são aceitos."]);
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $inicio = (string) file_get_contents($tmp, false, null, 0, 1024);
        if (!in_array($mime, ['application/pdf', 'application/x-pdf'], true) || !str_starts_with(ltrim($inicio, "\x00\t\n\r "), '%PDF-')) {
            throw new ValidacaoException(['anexos' => "\"{$rotulo}\" não é um PDF válido."]);
        }
        $validos[] = ['tmp' => $tmp, 'nome' => $rotulo, 'tamanho' => $tamanho];
    }
    if (count($validos) > $limite) {
        throw new ValidacaoException(['anexos' => "Envie no máximo {$limite} arquivos por mensagem."]);
    }
    return $validos;
}

function suporte_anexos_pasta(): string
{
    $pasta = rtrim((string) config('suporte.anexos_pasta'), '\\/');
    if (!is_dir($pasta) && !@mkdir($pasta, 0750, true) && !is_dir($pasta)) {
        throw new RuntimeException('Não foi possível criar a pasta de anexos do suporte: ' . $pasta);
    }
    return $pasta;
}

/** Move os PDFs validados para a pasta privada e registra no banco. */
function suporte_anexos_salvar(int $chamadoId, int $mensagemId, array $validos): int
{
    if (!$validos) {
        return 0;
    }
    $pasta = suporte_anexos_pasta();
    $sub = date('Y-m');
    if (!is_dir($pasta . '/' . $sub)) {
        @mkdir($pasta . '/' . $sub, 0750, true);
    }
    $ins = db()->prepare('INSERT INTO suporte_anexos (chamado_id, mensagem_id, nome_original, arquivo, tamanho, sha256) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($validos as $a) {
        $arquivo = $sub . '/' . bin2hex(random_bytes(16)) . '.pdf';
        if (!move_uploaded_file($a['tmp'], $pasta . '/' . $arquivo)) {
            throw new RuntimeException('Falha ao gravar o anexo na pasta do suporte.');
        }
        @chmod($pasta . '/' . $arquivo, 0640);
        $ins->execute([$chamadoId, $mensagemId, $a['nome'], $arquivo, $a['tamanho'], hash_file('sha256', $pasta . '/' . $arquivo)]);
    }
    return count($validos);
}

/** @return array<int,list<array>> anexos agrupados por mensagem */
function suporte_anexos_do_chamado(int $chamadoId): array
{
    $st = db()->prepare('SELECT id, mensagem_id, nome_original, tamanho FROM suporte_anexos WHERE chamado_id = ? ORDER BY id');
    $st->execute([$chamadoId]);
    $porMensagem = [];
    foreach ($st->fetchAll() as $a) {
        $porMensagem[(int) $a['mensagem_id']][] = $a;
    }
    return $porMensagem;
}

/** O usuário atual pode baixar este anexo? (equipe logada ou participante com acesso ao chamado) */
function suporte_anexo_autorizado(array $anexo): bool
{
    if (admin_logado() !== null) {
        return true;
    }
    foreach ((array) ($_SESSION['suporte'] ?? []) as $acesso) {
        if ((int) ($acesso['id'] ?? 0) === (int) $anexo['chamado_id'] && ($acesso['expira'] ?? 0) >= time()) {
            return true;
        }
    }
    return false;
}

function tamanho_legivel(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
}

/** HTML da lista de anexos de uma mensagem. */
function suporte_anexos_html(array $anexos): string
{
    if (!$anexos) {
        return '';
    }
    $html = '<ul class="anexos">';
    foreach ($anexos as $a) {
        $html .= '<li><a href="' . e(url('anexo.php') . '?id=' . (int) $a['id']) . '">'
            . '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg>'
            . '<span>' . e($a['nome_original']) . '</span><small>' . e(tamanho_legivel((int) $a['tamanho'])) . '</small></a></li>';
    }
    return $html . '</ul>';
}

/** Campo de upload (formulários do participante e da equipe). */
function suporte_campo_anexos(string $id = 'anexos', array $erros = []): string
{
    $max = (int) config('suporte.anexo_max_mb');
    $qtd = (int) config('suporte.anexos_por_msg');
    return '<div class="campo campo-anexos">'
        . '<label for="' . e($id) . '" class="area-upload">'
        . '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="m21.4 11.6-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/></svg>'
        . '<span><strong>Anexar PDF</strong> <small>(opcional · até ' . $qtd . ' arquivos de até ' . $max . ' MB)</small></span>'
        . '<input type="file" id="' . e($id) . '" name="anexos[]" accept="application/pdf,.pdf" multiple data-lista-anexos="' . e($id) . '-lista"'
        . (isset($erros['anexos']) ? ' aria-invalid="true"' : '') . '>'
        . '</label>'
        . '<ul class="anexos-escolhidos" id="' . e($id) . '-lista" aria-live="polite"></ul>'
        . (isset($erros['anexos']) ? '<p class="erro-campo">' . e($erros['anexos']) . '</p>' : '')
        . '</div>';
}
