<?php
/**
 * Configurações alteradas pelo painel: pastas do sistema (certificados, modelos, anexos).
 * Útil ao mudar de servidor (ex.: do XAMPP para a Hostinger), sem editar o .env.
 */
declare(strict_types=1);

/** Situação de uma pasta: existe, permite gravar, está fora do site, quantos arquivos tem. */
function pasta_verificar(string $caminho, string $extensao = ''): array
{
    $r = ['caminho' => $caminho, 'existe' => false, 'leitura' => false, 'gravacao' => false, 'publica' => false, 'arquivos' => 0, 'limite' => false];
    if ($caminho === '' || !is_dir($caminho)) {
        return $r;
    }
    $real = realpath($caminho) ?: $caminho;
    $r['caminho'] = $real;
    $r['existe'] = true;
    $r['leitura'] = is_readable($real);
    $r['gravacao'] = is_writable($real);
    $publico = realpath(BASE_PATH . '/public');
    $norm = static fn (string $p) => rtrim(str_replace('\\', '/', mb_strtolower($p)), '/') . '/';
    $r['publica'] = $publico !== false && str_starts_with($norm($real), $norm($publico));
    if ($r['leitura']) {
        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && ($extensao === '' || strtolower($f->getExtension()) === $extensao)) {
                    if (++$r['arquivos'] >= 200000) {
                        $r['limite'] = true;
                        break;
                    }
                }
            }
        } catch (Throwable) {
        }
    }
    return $r;
}

/**
 * Valida o caminho digitado no painel. Cria a pasta se pedido.
 * @return array{0:string,1:array} [caminho absoluto, problemas]
 */
function pasta_validar(string $bruto, bool $criar): array
{
    $bruto = trim($bruto);
    $p = [];
    if ($bruto === '') {
        return ['', ['Informe o caminho da pasta.']];
    }
    if (mb_strlen($bruto) > 500 || str_contains($bruto, "\0") || preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $bruto)) {
        return ['', ['Caminho inválido. Informe o endereço completo da pasta, sem "..".']];
    }
    $caminho = rtrim(caminho_projeto($bruto), '\\/');
    if (!is_dir($caminho)) {
        if (!$criar) {
            return [$caminho, ['A pasta não existe. Marque “Criar a pasta se não existir” ou crie-a no servidor.']];
        }
        if (!@mkdir($caminho, 0750, true) && !is_dir($caminho)) {
            return [$caminho, ['Não foi possível criar a pasta. Verifique o caminho e as permissões do servidor.']];
        }
    }
    $info = pasta_verificar($caminho);
    if ($info['publica']) {
        $p[] = 'Por segurança, a pasta não pode ficar dentro de public/ (ficaria acessível pela internet).';
    }
    if (!$info['leitura'] || !$info['gravacao']) {
        $p[] = 'O sistema não tem permissão para ler e gravar nessa pasta.';
    }
    return [$info['caminho'], $p];
}

/** Copia os arquivos (mantendo as subpastas) da pasta antiga para a nova; não sobrescreve os que já existem. */
function pasta_copiar(string $origem, string $destino, string $extensao = ''): array
{
    $r = ['copiados' => 0, 'existentes' => 0, 'falhas' => 0];
    if (!is_dir($origem) || realpath($origem) === realpath($destino)) {
        return $r;
    }
    @set_time_limit(600);
    $base = rtrim(realpath($origem) ?: $origem, '\\/');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        if ($f->isLink()) {
            continue;
        }
        $rel = substr($f->getPathname(), strlen($base) + 1);
        $alvo = rtrim($destino, '\\/') . DIRECTORY_SEPARATOR . $rel;
        if ($f->isDir()) {
            @mkdir($alvo, 0750, true);
            continue;
        }
        if ($extensao !== '' && strtolower($f->getExtension()) !== $extensao && !in_array($f->getFilename(), ['.htaccess'], true)) {
            continue;
        }
        if (is_file($alvo)) {
            $r['existentes']++;
            continue;
        }
        @mkdir(dirname($alvo), 0750, true);
        @copy($f->getPathname(), $alvo) ? $r['copiados']++ : $r['falhas']++;
    }
    return $r;
}

/** Valor salvo no painel (null = usando o .env). */
function configuracao_painel(string $chave): ?string
{
    try {
        $st = db()->prepare('SELECT valor FROM configuracoes WHERE chave = ?');
        $st->execute([$chave]);
        $v = $st->fetchColumn();
        return $v === false || trim((string) $v) === '' ? null : (string) $v;
    } catch (Throwable) {
        return null;
    }
}

function configuracao_salvar(string $chave, ?string $valor, int $adminId): void
{
    if ($valor === null) {
        db()->prepare('DELETE FROM configuracoes WHERE chave = ?')->execute([$chave]);
        return;
    }
    db()->prepare('INSERT INTO configuracoes (chave, valor, atualizado_por) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)')->execute([$chave, $valor, $adminId]);
}

/** Valor do .env para a pasta (o padrão quando nada foi salvo no painel). */
function configuracao_env(string $chave): string
{
    $mapa = ['certificados.pasta' => ['CERTIFICADOS_PATH', 'certificados_sesi'], 'emissao.modelos_pasta' => ['MODELOS_PATH', 'modelos_certificados'],
        'suporte.anexos_pasta' => ['SUPORTE_ANEXOS_PATH', 'anexos_suporte']];
    [$var, $padrao] = $mapa[$chave];
    return caminho_projeto((string) env($var, $padrao));
}
