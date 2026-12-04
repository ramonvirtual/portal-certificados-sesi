<?php
/**
 * Repositório local dos certificados em PDF.
 *
 * Os PDFs ficam em uma pasta do servidor configurada em CERTIFICADOS_PATH
 * (ex.: C:\certificados_sesi no Windows ou /var/certificados_sesi no Linux),
 * SEMPRE fora da pasta pública. O navegador nunca acessa a pasta diretamente:
 * o PHP valida a autorização e transmite o arquivo.
 *
 * Cada arquivo é identificado pelo caminho relativo à pasta (ex.: "turma-2026-11/Fulano.pdf").
 */
declare(strict_types=1);

/** Pasta não configurada, inexistente ou sem permissão de leitura. */
class ArmazenamentoIndisponivelException extends RuntimeException
{
}

/** O arquivo não existe mais ou está fora da pasta autorizada. */
class ArquivoNaoEncontradoException extends RuntimeException
{
}

/** O arquivo existe, mas não é um PDF válido. */
class ArquivoInvalidoException extends RuntimeException
{
}

final class CertificadosRepositorio
{
    private ?string $raiz = null;

    public function __construct(
        private readonly string $pasta,
        private readonly bool $recursivo,
    ) {
    }

    /** Caminho real e normalizado da pasta (com separador final). */
    private function raiz(): string
    {
        if ($this->raiz !== null) {
            return $this->raiz;
        }
        if ($this->pasta === '') {
            throw new ArmazenamentoIndisponivelException('CERTIFICADOS_PATH não configurado.');
        }
        $real = realpath($this->pasta);
        if ($real === false || !is_dir($real)) {
            throw new ArmazenamentoIndisponivelException('Pasta de certificados não encontrada: ' . $this->pasta);
        }
        if (!is_readable($real)) {
            throw new ArmazenamentoIndisponivelException('Sem permissão de leitura na pasta de certificados: ' . $real);
        }
        $publica = realpath(BASE_PATH . '/public');
        if ($publica !== false && self::dentroDe($real . DIRECTORY_SEPARATOR, $publica . DIRECTORY_SEPARATOR)) {
            throw new ArmazenamentoIndisponivelException('A pasta de certificados não pode ficar dentro da pasta pública (public/).');
        }
        return $this->raiz = rtrim($real, '\\/') . DIRECTORY_SEPARATOR;
    }

    public function caminhoConfigurado(): string
    {
        return $this->pasta;
    }

    public function disponivel(): bool
    {
        try {
            $this->raiz();
            return true;
        } catch (ArmazenamentoIndisponivelException) {
            return false;
        }
    }

    private static function dentroDe(string $caminho, string $raiz): bool
    {
        // Windows não diferencia maiúsculas/minúsculas em caminhos.
        if (DIRECTORY_SEPARATOR === '\\') {
            return str_starts_with(strtolower($caminho), strtolower($raiz));
        }
        return str_starts_with($caminho, $raiz);
    }

    /**
     * Lista todos os PDFs da pasta (e subpastas, se CERTIFICADOS_RECURSIVO=true).
     * @return list<array{id:string,nome:string,mime:string,tamanho:int,modificado:?string}>
     */
    public function listarPdfs(): array
    {
        $raiz = $this->raiz();
        $arquivos = [];

        try {
            $iterador = $this->recursivo
                ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS))
                : new FilesystemIterator($raiz, FilesystemIterator::SKIP_DOTS);
        } catch (UnexpectedValueException $e) {
            throw new ArmazenamentoIndisponivelException('Não foi possível ler a pasta de certificados: ' . $e->getMessage(), 0, $e);
        }

        foreach ($iterador as $info) {
            /** @var SplFileInfo $info */
            if (!$info->isFile() || strtolower($info->getExtension()) !== 'pdf' || str_starts_with($info->getFilename(), '.')) {
                continue;
            }
            $real = $info->getRealPath();
            if ($real === false || !self::dentroDe($real, $raiz)) {
                continue; // atalho/link simbólico apontando para fora da pasta
            }
            $relativo = str_replace('\\', '/', substr($real, strlen($raiz)));
            $arquivos[] = [
                'id'         => $relativo,
                'nome'       => $info->getFilename(),
                'mime'       => 'application/pdf',
                'tamanho'    => (int) $info->getSize(),
                'modificado' => date('Y-m-d H:i:s', (int) $info->getMTime()),
            ];
        }

        usort($arquivos, static fn ($a, $b) => strcmp($a['id'], $b['id']));
        return $arquivos;
    }

    /**
     * Resolve o caminho relativo com segurança (bloqueia "../", caminhos absolutos e links para fora da pasta)
     * e confirma que é um PDF real (extensão, MIME detectado e assinatura %PDF-).
     * @return array{caminho:string,nome:string,mime:string,tamanho:int}
     */
    public function arquivoValidado(string $relativo): array
    {
        $raiz = $this->raiz();
        $relativo = str_replace('\\', '/', $relativo);

        if ($relativo === '' || str_contains($relativo, "\0") || str_starts_with($relativo, '/')
            || preg_match('#(^|/)\.\.(/|$)#', $relativo) || preg_match('#^[A-Za-z]:#', $relativo)) {
            throw new ArquivoNaoEncontradoException('Caminho de arquivo inválido.');
        }

        $real = realpath($raiz . str_replace('/', DIRECTORY_SEPARATOR, $relativo));
        if ($real === false || !is_file($real)) {
            throw new ArquivoNaoEncontradoException('Arquivo não encontrado na pasta de certificados.');
        }
        if (!self::dentroDe($real, $raiz)) {
            throw new ArquivoNaoEncontradoException('Arquivo fora da pasta autorizada.');
        }
        if (strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new ArquivoInvalidoException('Extensão não permitida.');
        }
        if (!is_readable($real)) {
            throw new ArmazenamentoIndisponivelException('Sem permissão de leitura no arquivo.');
        }

        $mime = class_exists('finfo') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($real) : 'application/pdf';
        if ($mime !== 'application/pdf' && $mime !== 'application/x-pdf') {
            throw new ArquivoInvalidoException('MIME type não permitido: ' . $mime);
        }
        $inicio = (string) file_get_contents($real, false, null, 0, 1024);
        if (!str_starts_with(ltrim($inicio, "\x00\t\n\r "), '%PDF-')) {
            throw new ArquivoInvalidoException('Conteúdo sem assinatura PDF.');
        }

        return [
            'caminho' => $real,
            'nome'    => basename($real),
            'mime'    => 'application/pdf',
            'tamanho' => (int) filesize($real),
        ];
    }
}

function certificados_repositorio(): CertificadosRepositorio
{
    static $repo = null;
    return $repo ??= new CertificadosRepositorio(
        (string) config('certificados.pasta'),
        (bool) config('certificados.recursivo'),
    );
}
