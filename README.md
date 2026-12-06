# Portal de Consulta de Certificados SESI

Aplicação web em **HTML5, CSS3, JavaScript puro, PHP 8.2+ puro e MySQL 8**, sem frameworks.
O participante informa **CPF ou e-mail**, confirma a identidade com um **código enviado ao e-mail cadastrado**
e visualiza/baixa o **PDF guardado em uma pasta local do servidor** (ex.: `C:\certificados_sesi`), transmitido pelo PHP
— a pasta fica fora da área pública do site, sem links diretos e sem expor caminhos ou IDs internos.

Não usa Google Drive nem Composer: basta PHP, MySQL e a pasta com os PDFs.

---

## 1. Estrutura

```
portal-certificados-sesi/
├── public/                 ← ÚNICA pasta exposta na web (DocumentRoot)
│   ├── index.php           Página inicial (consulta)
│   ├── consultar.php       API JSON: buscar, verificar código, reenviar, resultado, encerrar
│   ├── visualizar.php      Visualização do PDF no navegador
│   ├── download.php        Transmissão protegida do PDF (anexo ou inline)
│   ├── privacidade.php     Política de privacidade (LGPD)
│   ├── suporte.php         Solicitação de suporte pelo participante
│   ├── acompanhar.php      Acompanhamento da solicitação (protocolo)
│   ├── anexo.php           Download protegido dos anexos do suporte
│   ├── admin/              index, login, dashboard, certificados, editar, suporte, sincronizar, importar, exportar, logout
│   ├── assets/             css/style.css · js/app.js · js/admin.js · img/
│   └── .htaccess
├── config/                 config.php · database.php · armazenamento.php (pasta local)
├── includes/               bootstrap, functions, seguranca, auth, certificados, mailer, header, footer
├── certificados_sesi/      pasta padrão dos PDFs (pode ser trocada por C:\certificados_sesi etc.)
├── logs/                   logs técnicos (fora da web)
├── database/schema.sql     criação do banco e tabelas
├── database/migracao-pasta-local.sql  só para quem instalou a versão com Google Drive
├── database/migracao-suporte.sql      adiciona a área de suporte a um banco já existente
├── database/atualizacao-turma-anexos.sql  adiciona turma, índices e anexos (banco já existente)
├── anexos_suporte/         anexos PDF do suporte (privado)
├── bin/                    gerar-chave · criar-admin · sincronizar · limpeza (linha de comando)
├── tests/                  suíte de testes ponta a ponta
├── .env.example
└── .htaccess               (só para hospedagens em que a raiz do projeto é a raiz do site)
```

A estrutura pedida foi mantida com um ajuste de segurança: os arquivos acessíveis pelo navegador ficam em
`public/`. `config/`, `includes/`, `logs/`, `certificados_sesi/` e `.env` ficam **fora da raiz pública**.

---

## 2. Requisitos

> Emissão automática de certificados: o **modelo visual** funciona em qualquer hospedagem, sem instalar nada (nem LibreOffice, nem Ghostscript). Veja a seção 5.4.


- PHP **8.2+** com extensões `pdo_mysql`, `mbstring`, `openssl`, `curl`, `json`, `fileinfo` (recomendado: `intl`)
- MySQL **8** (MariaDB 10.6+ também funciona)
- Apache 2.4 com `mod_rewrite` e `mod_headers` (XAMPP/WAMP no Windows, ou Nginx + PHP-FPM / IIS)
- Certificado TLS (HTTPS é obrigatório em produção)
- Conta SMTP para envio do código de confirmação (Microsoft 365, Google Workspace ou o servidor de e-mail do SESI)

---

## 3. Instalação passo a passo

### 3.1 Copiar os arquivos
Envie a pasta `portal-certificados-sesi/` para o servidor, por exemplo `/var/www/portal-certificados-sesi`.

### 3.2 Criar o banco de dados
```bash
mysql -u root -p < database/schema.sql
```
Crie um usuário de aplicação com privilégios mínimos:
```sql
CREATE USER 'portal_sesi'@'localhost' IDENTIFIED BY 'uma-senha-forte';
GRANT SELECT, INSERT, UPDATE, DELETE ON portal_certificados_sesi.* TO 'portal_sesi'@'localhost';
FLUSH PRIVILEGES;
```

### 3.3 Configurar o `.env`
```bash
cp .env.example .env
php bin/gerar-chave.php          # copie a linha APP_KEY=... para o .env
chmod 640 .env
```
Preencha `APP_URL`, `DB_*`, `CERTIFICADOS_PATH`, `MAIL_*`, contatos e LGPD. **Nenhuma senha fica no código-fonte.**

### 3.4 Criar a pasta dos certificados
Escolha uma pasta **fora** de `public/` e informe no `.env`:

| Servidor | Exemplo |
|---|---|
| Windows (XAMPP/WAMP/IIS) | `CERTIFICADOS_PATH=C:\certificados_sesi` |
| Linux | `CERTIFICADOS_PATH=/var/certificados_sesi` |
| Sem configurar | pasta `certificados_sesi/` na raiz do projeto (já incluída) |

Copie os PDFs para lá. Podem ficar soltos ou organizados em subpastas (lidas automaticamente;
desligue com `CERTIFICADOS_RECURSIVO=false`):
```
C:\certificados_sesi\
├── Certificados Assédio- Sistema Fieb - 25.11. 2026 Nome Completo.pdf
└── SESIBA001\
    └── Certificados Assédio- Sistema Fieb - 01.12. 2026 Outro Nome.pdf
```
Permissões: o servidor web só precisa de **leitura**.
- Windows/XAMPP: o Apache roda com o seu usuário, nada a fazer. No IIS, dê permissão de Leitura ao usuário `IIS_IUSRS` na pasta.
- Linux:
  ```bash
  mkdir -p /var/certificados_sesi
  chown -R root:www-data /var/certificados_sesi
  chmod 750 /var/certificados_sesi && find /var/certificados_sesi -type f -exec chmod 640 {} \;
  ```
- Pasta em outro servidor (compartilhamento de rede): use o caminho UNC (`\\servidor\certificados_sesi`) e garanta que o serviço do Apache/IIS rode com um usuário que tenha acesso a ele. Unidades mapeadas (`Z:`) não funcionam para serviços do Windows.

O portal se recusa a usar uma pasta que esteja dentro de `public/`, ignora arquivos que não sejam `.pdf`, arquivos ocultos
e atalhos/links que apontem para fora da pasta.

### 3.5 Cadastrar o primeiro administrador
```bash
php bin/criar-admin.php "Nome do Responsável" responsavel@seudominio.org.br
```
A senha (mín. 10 caracteres) é digitada de forma oculta e gravada com `password_hash()`.
O mesmo comando redefine a senha de um administrador existente.

### 3.6 Importar participantes e sincronizar os certificados
1. Acesse `https://seu-portal/admin/` e entre.
2. **Importar CSV**: envie a planilha de participantes (formato na seção 5).
3. **Sincronização › Sincronizar agora**: o sistema lê os PDFs da pasta e associa cada um a um participante.
   Sempre que copiar, apagar ou renomear PDFs na pasta, sincronize de novo (ou deixe agendado).
4. Confira a lista **Arquivos sem correspondência** e vincule manualmente, se necessário (informe o ID do certificado).

Sincronização automática (recomendado, a cada hora) e limpeza diária (LGPD).

**Windows (Agendador de Tarefas):** crie uma tarefa que execute a cada hora:
```
Programa:   C:\xampp\php\php.exe
Argumentos: C:\xampp\htdocs\portal-certificados-sesi\bin\sincronizar.php
```
e outra diária com `bin\limpeza.php`.

**Linux (cron):**
```cron
0 * * * *  www-data /usr/bin/php /var/www/portal-certificados-sesi/bin/sincronizar.php >> /var/www/portal-certificados-sesi/logs/cron.log 2>&1
30 3 * * * www-data /usr/bin/php /var/www/portal-certificados-sesi/bin/limpeza.php    >> /var/www/portal-certificados-sesi/logs/cron.log 2>&1
```

---

## 4. Hospedagem

### Windows com XAMPP
1. Instale o XAMPP com PHP 8.2+ e copie o projeto para `C:\xampp\htdocs\portal-certificados-sesi`.
2. Em `C:\xampp\apache\conf\extra\httpd-vhosts.conf`, aponte o site para a pasta `public`:
   ```apache
   <VirtualHost *:443>
       ServerName certificados.seudominio.org.br
       DocumentRoot "C:/xampp/htdocs/portal-certificados-sesi/public"
       <Directory "C:/xampp/htdocs/portal-certificados-sesi/public">
           AllowOverride All
           Require all granted
       </Directory>
       SSLEngine on
       SSLCertificateFile    "conf/ssl.crt/certificados.crt"
       SSLCertificateKeyFile "conf/ssl.key/certificados.key"
   </VirtualHost>
   ```
3. Em `php.ini`, confirme `extension=pdo_mysql`, `extension=mbstring`, `extension=fileinfo`, `extension=openssl` e `extension=intl`.
4. Crie o banco pelo phpMyAdmin (aba **Importar** › `database/schema.sql`) ou pelo `mysql.exe`.
5. Os comandos de linha (`bin\criar-admin.php` etc.) rodam com `C:\xampp\php\php.exe bin\criar-admin.php "Nome" email@dominio`.

Para testes locais sem HTTPS, use `APP_ENV=development` (o `.env` incluído já vem pronto para
`C:\SESI\certificados_sesi` e MySQL `root` sem senha). Acesse `http://localhost/portal-certificados-sesi/public/`.

Sem servidor de e-mail, use `MAIL_TRANSPORT=log`: o código de confirmação é gravado em `logs\emails-teste.log`
em vez de ser enviado (bloqueado automaticamente quando `APP_ENV=production`).
Em produção, use sempre `APP_ENV=production` com HTTPS.

### Apache (Linux / servidor próprio)
```apache
<VirtualHost *:443>
    ServerName certificados.seudominio.org.br
    DocumentRoot /var/www/portal-certificados-sesi/public

    <Directory /var/www/portal-certificados-sesi/public>
        AllowOverride All
        Require all granted
    </Directory>

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/certificados.seudominio.org.br/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/certificados.seudominio.org.br/privkey.pem
</VirtualHost>

<VirtualHost *:80>
    ServerName certificados.seudominio.org.br
    Redirect permanent / https://certificados.seudominio.org.br/
</VirtualHost>
```
```bash
a2enmod rewrite headers ssl expires && systemctl reload apache2
chown -R root:www-data /var/www/portal-certificados-sesi
find /var/www/portal-certificados-sesi -type d -exec chmod 750 {} \;
find /var/www/portal-certificados-sesi -type f -exec chmod 640 {} \;
chmod 770 /var/www/portal-certificados-sesi/logs
```
Certificado gratuito: `certbot --apache -d certificados.seudominio.org.br`.

### Hospedagem compartilhada (cPanel/Plesk)
- **Melhor opção:** aponte o domínio/subdomínio para a pasta `public/` (em "Raiz do documento").
- Se não for possível, envie o projeto inteiro para a raiz do site: o `.htaccess` da raiz encaminha tudo para `public/` e bloqueia `.env`, `config/`, `logs/`, `certificados_sesi/` e demais pastas (cada uma também tem seu próprio `.htaccess` com `Require all denied`).
- Envie os PDFs por FTP/gerenciador de arquivos para a pasta configurada em `CERTIFICADOS_PATH`.
- Ative o SSL (AutoSSL/Let's Encrypt) e selecione PHP 8.2+ no seletor de versões.

### Nginx + PHP-FPM
```nginx
server {
    listen 443 ssl http2;
    server_name certificados.seudominio.org.br;
    root /var/www/portal-certificados-sesi/public;
    index index.php;
    location / { try_files $uri $uri/ =404; }
    location ~ /\. { deny all; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
}
```
Com PHP-FPM o e-mail do código é enviado **após** a resposta ao usuário (`fastcgi_finish_request`), deixando a consulta mais rápida.

Atrás de proxy reverso/CDN (Cloudflare etc.), defina `TRUST_PROXY_HEADERS=true` para que IP e HTTPS sejam lidos corretamente.

---

## 5. Planilha de participantes (CSV)

Formato do modelo do SESI (separador `;`, datas `dd/mm/aaaa`):
```
nome_aluno;cpf;email;matricula;curso;carga_horaria;data_inicio;data_conclusao;empresa;telefone
```
| Coluna | Obrigatória | Observação |
|---|---|---|
| `nome_aluno` (ou `nome`) | sim | nome exibido no resultado |
| `curso` | sim | código (ex.: `SESIBA001`) ou nome |
| `cpf` / `email` | ao menos um | o **e-mail é necessário** para enviar o código de confirmação |
| `matricula` | não | ajuda na associação com o PDF |
| `data_conclusao` / `data_emissao` | não | sem `data_emissao`, usa a conclusão |
| `nome_curso` | não | nome por extenso exibido ao participante |
| `arquivo_pdf` | não | **nome exato do arquivo PDF na pasta** — garante a associação (pode ser copiado da coluna "Arquivo PDF" da lista de envio) |
| `status` | não | `ativo` (padrão) ou `inativo` |

- Chave de atualização: **CPF + curso** (ou e-mail + curso). Reimportar não duplica.
- `telefone` e colunas extras são **ignoradas** (minimização de dados — LGPD).
- No Excel: **Arquivo › Salvar como › CSV UTF-8** (ou "CSV separado por ponto e vírgula").
- O curso `SESIBA001 — Prevenção e Combate ao Assédio: Decisões que Transformam o Ambiente de Trabalho` já vem cadastrado.

### Como cada PDF é associado ao participante
O conteúdo dos PDFs **não é lido**. A associação usa o **nome do arquivo** (e das subpastas), nesta ordem:
1. coluna `arquivo_pdf` da planilha (correspondência exata);
2. CPF no nome do arquivo (ex.: `Certificado 529.982.247-25.pdf`);
3. matrícula no nome do arquivo;
4. nome completo do participante no nome do arquivo (ex.: `Certificados Assédio - Sistema Fieb - 25.11.2026 Nome Completo.pdf`);
5. similaridade: primeiro nome + pelo menos 3 nomes do cadastro presentes no arquivo (cobre o caso em que o arquivo tem nome mais curto que o cadastro). Esses vínculos são sinalizados no resultado da sincronização para conferência.

Se dois participantes corresponderem ao mesmo arquivo (ex.: a mesma pessoa em dois cursos), o arquivo **não** é associado e vai para "Arquivos sem correspondência". Para evitar isso, coloque os PDFs em uma subpasta com o código do curso (ex.: `SESIBA001\`), inclua o CPF/matrícula no nome do arquivo, ou use a coluna `arquivo_pdf`.

Arquivo apagado, movido ou renomeado: na sincronização seguinte o vínculo antigo é desfeito e o arquivo é reassociado.
Se a pasta estiver vazia ou inacessível (ex.: unidade de rede fora do ar), a sincronização é abortada **sem apagar** os vínculos existentes.

---

## 5.0 Curso, turma e gestão dos alunos

- **Turma:** coluna opcional `turma` na planilha (ex.: `2026-11-A`). Cada aluno é identificado por **CPF + curso + turma**,
  então a mesma pessoa pode ter o mesmo curso em turmas diferentes. Se um aluno foi importado antes sem turma, a nova planilha
  completa a turma em vez de duplicar.
- **Filtros no painel › Certificados:** curso (a lista de turmas se ajusta ao curso escolhido), turma (inclusive "sem turma"),
  situação, com/sem PDF e busca por nome, CPF, e-mail, matrícula ou ID. A exportação CSV respeita os filtros e inclui a turma.
- **Editar / incluir / excluir:** botão **Editar** em cada linha (dados pessoais, curso, turma, datas, situação e PDF vinculado);
  **Novo participante** para cadastro manual; **Excluir** pela lista ou pela tela de edição (com confirmação).
  O PDF na pasta nunca é apagado pelo portal. Todas as ações ficam na auditoria.
- O participante vê a turma no resultado da consulta.

## 5.1 Área de suporte

Quando o participante não encontra o certificado (ou não recebe o código), ele usa o botão **"Não encontrou seu certificado?"**
da página inicial, ou o botão verde **Suporte** no topo.

**Participante**
- Escolhe o assunto e preenche nome, e-mail, CPF (recomendado), telefone (opcional), curso e mensagem.
- Recebe na tela e por e-mail um **protocolo** (ex.: `SUP-2026-000001`) com link de acompanhamento.
- Em **Acompanhar solicitação**, informa protocolo + e-mail (ou usa o link do e-mail), vê a situação
  (Recebida › Em análise › Respondida › Concluída), lê as respostas e pode enviar novas mensagens.

**Equipe** (painel › **Suporte**)
- Lista com abas (Pendentes, Aguardando, Em análise, Respondidas, Concluídas) e contador no menu.
- Ao abrir uma solicitação, ela passa para "Em análise". A tela mostra os dados do participante e os certificados
  cadastrados com o mesmo CPF/e-mail, para conferir rapidamente se falta importar, sincronizar ou corrigir o e-mail.
- A resposta é enviada por e-mail ao participante (opcional) e a situação é atualizada.
- `SUPORTE_EMAIL_NOTIFICACAO` no `.env` avisa a equipe a cada nova solicitação ou mensagem.

**Anexos:** o participante (na solicitação e nas mensagens) e a equipe (nas respostas) podem anexar **somente PDF,
até 10 MB cada, no máximo 3 por mensagem**. O sistema confere extensão, tipo real do arquivo e assinatura `%PDF-`.
Os arquivos ficam na pasta privada `SUPORTE_ANEXOS_PATH` (padrão `anexos_suporte/`, fora de `public/`) com nome aleatório,
e só podem ser baixados pela equipe logada ou pelo participante com acesso àquela solicitação. Os e-mails avisam que há anexo,
mas o arquivo não vai no e-mail — fica no portal.

**Proteções:** CSRF, limites (5 solicitações/IP/hora e 3 por e-mail/dia), campo-armadilha contra robôs,
acesso à conversa só com protocolo + e-mail ou link com token, textos sempre escapados, consentimento LGPD e IP anonimizado
após `LOG_RETENCAO_DIAS`.

**Banco já criado antes desta versão:** no phpMyAdmin, selecione `portal_certificados_sesi` › **Importar** › `database/migracao-suporte.sql` (se ainda não tiver o suporte) e depois `database/atualizacao-turma-anexos.sql`.

## 5.2 Preparado para grande volume

Medido com `tests/teste-volume.php` (50.000 alunos fictícios, 48.500 PDFs, MariaDB em servidor comum):

| Operação | Tempo |
|---|---|
| Importar planilha de 50.000 linhas (5,8 MB) | ~6 s |
| Reimportar a mesma planilha (sem duplicar) | ~6 s |
| Primeira sincronização (48.500 PDFs novos) | ~8 s |
| Sincronização seguinte (nada mudou) | < 1 s |
| Lista, busca por nome/CPF, filtros por curso/turma | ≤ 0,1 s |
| 1.000 consultas públicas por CPF | 0,25 s |
| Exportar todos os alunos em CSV (streaming) | < 1 s |

O que torna isso possível: índices em CPF, e-mail, nome, matrícula, curso e turma; associação dos PDFs por índices em memória
(sem comparar cada arquivo com todos os alunos); importação com chaves pré-carregadas; exportação sem carregar tudo na memória;
paginação em todas as listas; limpeza automática de registros antigos (`LOG_CONSULTAS_MANTER_DIAS`).

Recomendações para produção com muitos alunos:
- Agende a sincronização pela linha de comando (`bin/sincronizar.php`, sem limite de tempo) em vez de depender do botão.
- Organize os PDFs em subpastas por curso/turma (ex.: `SESIBA001\2026-11-A\Nome Completo.pdf`) — ajuda a desempatar homônimos.
- No `php.ini` do XAMPP: `upload_max_filesize = 24M`, `post_max_size = 40M`, `memory_limit = 512M`, `max_execution_time = 300`
  (o `public/.htaccess` já tenta aplicar esses valores).
- Para rodar o teste de volume no seu servidor: `php tests/teste-volume.php 50000` (usa um banco de teste separado).

## 5.3 Identidade visual

Logotipo do SESI em `public/assets/img/logo-sesi.png` (versão branca para o rodapé em `logo-sesi-branco.png`) e paleta institucional:
azul `#0F4194` e verde `#50B032`, com variações definidas no início de `public/assets/css/style.css`.

## 5.4 Emissão automática de certificados (modelo → PDF → e-mail)

Menu **Emissão**. O sistema preenche o modelo com os dados de cada aluno, gera o PDF, salva na pasta
`CERTIFICADOS_PATH\<curso>\<turma>\Certificado - Nome do Aluno.pdf`, vincula ao aluno e envia por e-mail com o PDF anexado.

### O modelo do certificado

O sistema usa só o **modelo visual**: a arte do certificado como fundo + caixas de texto com os campos, posicionadas no editor.
O PDF é gerado em PHP puro (`includes/pdf.php`, ~2 ms por certificado) e funciona em **qualquer hospedagem** (Hostinger,
cPanel, XAMPP). Requisitos: extensões `zlib`, `mbstring` e `gd` (padrão em todas as hospedagens).
O formato Word (.docx) foi retirado: ele dependia do LibreOffice, que não existe na Hostinger.

**A arte pode ser enviada em PDF, JPG ou PNG.** O PDF é convertido em imagem de alta resolução (A4 a 300 dpi) **no próprio
navegador**, com o PDF.js (Mozilla, Apache 2.0, em `public/assets/vendor/pdfjs`), antes do envio — o servidor recebe só imagens.
Cada página do PDF vira uma página do modelo (até 10).

**Modelo template base:** em Modelos (quadro *Novo modelo* e quadro *Imagem de fundo* do editor) há downloads prontos:
*Arte base em PDF* (2 páginas, sem textos), *Página 1 em JPG*, *Página 2 em JPG* e *Exemplo preenchido (PDF)*.
Os mesmos arquivos estão em `modelos_exemplo/templates-base/`. Edite a arte (Canva, Word, Illustrator…), salve em PDF ou
imagem e envie de volta.

**Comece pelo modelo SESI pronto:** Emissão → Modelos → **Instalar modelo SESI**. Ele traz a arte do
*Modelo_Cerficado_-_Mala_Direta_2026* (2 páginas) com todos os campos já posicionados. Depois só falta dizer de onde vêm
Polo, Local, Responsável técnico, Titulação e CREA (texto fixo ou coluna da planilha) e clicar em **Ver prévia em PDF**.

**Editor do modelo visual:** arraste as caixas sobre a arte; alça da direita = largura, alça de baixo = altura máxima
(o texto diminui sozinho se não couber). No texto: `{CAMPO}`, `{NOME|maiusculas}`, `**negrito**`, `*itálico*`.
Fontes incluídas: Carlito (mesmas medidas da Calibri) e Caladea (mesmas medidas da Cambria) — licença OFL.

**Assinatura (ou carimbo/selo):** no editor do modelo, quadro *Assinatura, carimbo ou selo* → envie a foto ou o
escaneamento (JPG/PNG). O sistema remove o fundo branco do papel, corta as sobras e posiciona a imagem sobre a linha
de assinatura do responsável; depois é só arrastar/redimensionar e salvar. No PDF a assinatura fica com fundo
transparente, por cima da arte. Para assinaturas diferentes por curso, crie um modelo por curso (campo *Usar para os cursos*).

**Arte nova:** baixe o *Modelo template base*, edite sem os textos que mudam (nome, curso, datas), salve em PDF (ou JPG/PNG)
e envie em Modelos → *Novo modelo*. Depois posicione as caixas de texto no editor.

### Instalação
1. Rode no phpMyAdmin, nesta ordem: `database/atualizacao-emissao.sql` (se ainda não rodou) e `database/atualizacao-modelo-visual.sql`.
   Instalações novas usam só o `schema.sql`.
2. Crie a pasta privada dos modelos (fora de `public/`) e informe no `.env`: `MODELOS_PATH=C:\SESI\modelos_certificados`
   (Hostinger: algo como `/home/u123456789/modelos_certificados`).

### Uso
1. Cadastre os alunos: **Importar CSV** (colunas extras como `POLO` ficam disponíveis para o modelo) ou **Novo participante**
   (campo *Dados extras*, formato `CAMPO=valor`).
2. **Emissão → Gerar certificados** (por curso/turma) ou o botão **Gerar** na linha do aluno.
3. **Emissão → Enviar por e-mail** (turma inteira, só quem ainda não recebeu) ou **Enviar** na linha do aluno.
   Assunto e mensagem aceitam `{nome}`, `{primeiro_nome}`, `{curso}`, `{turma}`, `{link_portal}`.

**Escolher alunos (um ou mais):** nos quadros *Gerar* e *Enviar por e-mail*, marque **Escolher alunos**, filtre por curso/turma
ou busque pelo nome e marque quem deve receber — com assunto e mensagem personalizados. Na lista **Certificados** também dá para
marcar alunos (caixas de seleção) e usar *Gerar PDF dos selecionados* ou *Enviar por e-mail…*. Alunos escolhidos recebem
mesmo que já tenham recebido antes (reenvio); quem não tem e-mail ou PDF aparece indisponível na lista.

Lotes grandes rodam em etapas, com barra de progresso; se a página for fechada, a tarefa continua de onde parou
ao reabrir (ou `php bin/processar-tarefas.php`, via cron). Gmail envia no máximo ~500 e-mails/dia — na Hostinger,
use o e-mail do próprio domínio (SMTP `smtp.hostinger.com`, porta 465, SSL).

## 5.4.0 Responsável técnico e assinatura padrão

O modelo SESI já vem com a assinatura de **Paulo Cézar Santos Silva Júnior** (Responsável Técnico · Técnico de Segurança do Trabalho · MTE 19901/BA) sobre a linha da página 1. Tudo continua editável:

- **Nome, titulação e registro**: Modelos › *De onde vem cada campo* (texto fixo).
- **Assinatura**: no editor, arraste ou redimensione; para trocar, envie outra imagem em *Assinatura, carimbo ou selo* (a nova substitui a padrão); para tirar, selecione a imagem e clique em *Remover*.
- **Modelo instalado antes desta versão**: abra o modelo e clique em **Incluir assinatura padrão**.

A tela **Gerar e enviar** tem duas abas: **1 · Gerar certificados** e **2 · Enviar por e-mail**, cada uma com os blocos curso/turma, alunos e opções, e o botão de ação na lateral. O endereço `emissao.php?aba=enviar` abre direto a aba de envio.

## 5.4.1 Página 2: conteúdo programático e instrutor (Cursos e conteúdos)

A página 2 do certificado é montada a partir do cadastro de cada curso, em **Painel → Emissão → Cursos e conteúdos**:

- **Conteúdo programático**: um tópico por linha (até 40). Cada linha vira um item com marcador. Marcadores digitados (•, -, *) e linhas vazias são descartados. Texto longo diminui sozinho para caber no quadro.
- **Instrutor(a)**: nome, função (Instrutor/Instrutora), titulação e registro profissional (MTE, CREA…).
- **Assinatura do(a) instrutor(a)**: PNG ou JPG; o fundo branco do papel é removido. A imagem só é vista pela equipe logada.
- **Ver prévia do certificado**: gera o PDF de exemplo do curso com o modelo que ele usa.

No modelo, os campos são `{CONTEUDO_PROGRAMATICO|lista}`, `{INSTRUTOR}`, `{INSTRUTOR_CARGO}`, `{INSTRUTOR_TITULACAO}` e `{INSTRUTOR_REGISTRO}`; a assinatura é a imagem dinâmica `{ASSINATURA_INSTRUTOR}`, que muda conforme o curso. A opção da página "Só gerar esta página se o curso tiver conteúdo programático" deixa o certificado com 1 página para cursos sem conteúdo cadastrado.

**Modelo instalado antes desta versão** (página 2 era imagem fixa): rode `database/atualizacao-emissao.sql` de novo, abra o modelo em **Modelos de certificado** e clique em **Usar página 2 editável**. A página 1 não muda.

## 5.5 Interface do painel

Menu lateral agrupado (Visão geral · Alunos · Emissão · Atendimento), painel com indicadores, atalhos, pendências e atividade recente.
Confirmações e avisos usam **SweetAlert2** (MIT) e os ícones são do **Font Awesome Free** (ícones CC BY 4.0, fontes OFL, código MIT).
As duas bibliotecas ficam **dentro do projeto**, em `public/assets/vendor/` — nada é carregado de CDN, o que mantém a política de
segurança (CSP) e a LGPD (sem requisições a terceiros).

## 5.6 Primeiro acesso, administradores e pastas

**Administrador padrão** (criado pelo `schema.sql` e pelo `atualizacao-emissao.sql`):

| E-mail | Senha inicial |
|---|---|
| `admin@sesi.local` | `SesiAdmin@2026` |

No primeiro login o sistema **obriga a troca da senha** antes de liberar o painel. Depois, em **Sistema › Administradores**,
cadastre um acesso para cada pessoa da equipe e **desative o administrador padrão**.

**Pastas pelo painel** (**Sistema › Configurações**): a pasta dos certificados, a dos modelos e a dos anexos podem ser trocadas
sem editar o `.env` — útil ao mudar do XAMPP para a Hostinger. O caminho é testado (existe, permite gravar, fica fora de `public/`),
pode criar a pasta e copiar os arquivos da pasta antiga, e a alteração exige a senha do administrador e fica na auditoria.
O valor salvo no painel vale mais que o `.env`; o botão *Usar o .env* volta ao padrão.

## 5.7 Validação de autenticidade (código + QR Code)

Cada certificado recebe um **código de validação único e permanente**, por exemplo `RSC-SESI-2026-A8F92C71B5D3` (prefixo + ano + 12 caracteres hexadecimais gerados com `random_bytes()`).
O código e um **QR Code** são impressos de forma discreta no rodapé da página 1, com o texto *"Valide a autenticidade deste certificado"* e o endereço do portal.
Quem recebe o certificado abre `https://SEU-DOMINIO/validar.php`, digita o código ou aponta a câmera para o QR Code, e vê se ele é **válido** ou **cancelado**.

**Instalação em um banco que já existe** (faça backup antes):

```
mysqldump -u USUARIO -p portal_certificados_sesi > backup-antes-validacao.sql
mysql -u USUARIO -p portal_certificados_sesi < database/atualizacao-validacao.sql
```

O script só **acrescenta** colunas e tabelas. Não apaga nem altera dados, e pode ser executado mais de uma vez.
Para desfazer: `database/reverter-validacao.sql`. Na Hostinger, importe o arquivo pelo phpMyAdmin.

**Configuração.** Use o painel › *Validação de certificados* › *Configurações*. Os valores iniciais podem ficar no `.env` (`VALIDACAO_*`):

- **Endereço público:** vai impresso no QR Code. Use o domínio definitivo, com https, antes de emitir.
  Em branco, o sistema usa `APP_URL/validar.php`. O endereço não é gravado em cada certificado, é montado a partir da configuração.
  Assim, uma mudança de domínio vale para os PDFs emitidos depois dela; para os anteriores, mantenha um redirecionamento do domínio antigo.
- **Prefixo:** exemplo `RSC-SESI`. Mudar o prefixo não altera códigos já emitidos.
- **QR Code ligado/desligado.**
- **Download público ligado/desligado:** quando ligado, o botão "Visualizar/Baixar" aparece no resultado válido.
- **Instituição e texto institucional** exibidos na validação.

**Emissão.** A geração individual, o lote e o envio por e-mail funcionam como antes; o PDF apenas passa a trazer o selo.
No editor do modelo, o *Selo de validação* aparece como uma caixa que pode ser movida e redimensionada, mas não removida.
Ao gerar, o sistema grava o **SHA-256** do PDF final. Reemitir mantém o mesmo código.

**Certificados anteriores.** O botão *Gerar códigos dos anteriores*, ou o comando `php bin/validacao-codigos.php`, cria os códigos e registra o SHA-256 dos PDFs existentes, **sem modificar nenhum PDF**.
Para ter o QR Code impresso, reemita o certificado pelo painel. Isso exige uma ação do administrador.

**Cancelamento.** O registro nunca é excluído. O administrador informa o motivo e confirma com a senha, e o sistema grava a data e o responsável.
A validação pública passa a mostrar *Certificado cancelado* (selo vermelho), sem dados do participante e sem download.
Um certificado cancelado também deixa de ser baixado no portal, regerado ou enviado por e-mail. A ação pode ser revertida com *Reativar*.

**Integridade.** Um código válido confirma que o certificado existe na base. Ele não prova que um arquivo apresentado é o original.
A página de validação compara o PDF guardado com o SHA-256 registrado: se o arquivo foi alterado, mostra o aviso e bloqueia o download.
Também oferece *Conferir uma cópia em PDF*, que calcula o SHA-256 **no navegador** de quem consulta (o arquivo não é enviado ao servidor).

**Segurança e LGPD.**
- Consultas com prepared statements, saída escapada e CSRF nas ações do painel.
- Limite de consultas por IP (anti-enumeração, `VALIDACAO_LIMITE_IP`). Código inexistente, inválido ou de cadastro inativo recebem a mesma resposta.
- A página não exibe CPF, e-mail, IDs internos nem caminhos de arquivos, e não é indexada por buscadores.
- O histórico de consultas guarda só o código, a data/hora, o resultado e a origem (QR Code ou digitado), **sem IP**.
  Ele é apagado após `VALIDACAO_RETENCAO_DIAS` pelo `bin/limpeza.php`.

**Arquivos do módulo:**
- `includes/qrcode.php`: gerador de QR Code em PHP puro, sem serviço externo.
- `includes/validacao.php`: regras de validação.
- `public/validar.php`: página pública.
- `public/admin/validacao.php`: painel.
- `public/assets/js/validacao.js`: script da validação.
- `bin/validacao-codigos.php`: geração dos códigos pela linha de comando.
- `database/atualizacao-validacao.sql` e `database/reverter-validacao.sql`: migração e reversão.

## 6. Segurança implementada

| Requisito | Implementação |
|---|---|
| SQL Injection | PDO com prepared statements reais (`ATTR_EMULATE_PREPARES=false`) em todas as consultas |
| XSS | saída sempre com `htmlspecialchars` (`e()`); JS usa apenas `textContent`; CSP `script-src 'self'` sem inline |
| CSRF | token por sessão em todos os POST (painel e consulta) + checagem de `Origin` |
| Senhas | `password_hash()`/`password_verify()` com rehash automático; tempo de resposta equalizado |
| Sessões | cookie `HttpOnly`, `Secure` (HTTPS), `SameSite=Lax`, `use_strict_mode`, ID regenerado no login e na confirmação; expiração por inatividade (30 min) e absoluta (8 h) no painel |
| HTTPS | redirecionamento obrigatório em produção (PHP + `.htaccess`) e HSTS |
| Segundo fator | código de 6 dígitos (validade 10 min, uso único, 5 tentativas) enviado ao **e-mail cadastrado**; CPF ou e-mail sozinhos **nunca** liberam o PDF; cadastro sem e-mail não é liberado online |
| Enumeração | `CONSULTA_MODO_ESTRITO=true` (padrão): mesma resposta exista ou não o cadastro; nenhum e-mail é enviado para dados inexistentes |
| Limites | 10 consultas/IP/15 min; 3 códigos por CPF/e-mail por hora; 20 verificações/IP; login bloqueado após 5 erros; 30 acessos a PDF por sessão |
| Download | token opaco aleatório por sessão → ID interno → caminho do arquivo (nunca expostos); revalida status `ativo`; bloqueia `../`, caminhos absolutos e atalhos para fora da pasta (`realpath`); confere extensão `.pdf`, MIME `application/pdf` **e** assinatura `%PDF-` |
| Diretórios sensíveis | pasta de PDFs, `.env`, `config/`, `includes/`, `logs/` fora de `public/` (+ `.htaccess` com `Require all denied`); o portal recusa pasta de PDFs dentro de `public/` |
| Erros | mensagens amigáveis ao usuário; detalhes só em `logs/` (com CPF/e-mail mascarados) |
| Auditoria | `logs_consultas` (sem o CPF/e-mail pesquisado) e `auditoria_admin` (login, importação, sincronização, ativação, exportação) |
| CSV | upload validado (extensão, tamanho, conteúdo de texto); exportação protegida contra injeção de fórmulas |
| LGPD | política de privacidade, minimização (telefone não armazenado), CPF mascarado na tela, IPs anonimizados após `LOG_RETENCAO_DIAS` (90), apenas cookie de sessão essencial, sem fontes/scripts de terceiros |

### Modo estrito × informativo
- **Estrito (padrão, recomendado):** após informar CPF/e-mail, a pessoa sempre vê "Se os dados estiverem cadastrados, enviamos um código...". Quem não tem cadastro simplesmente não recebe código. Impede que alguém descubra se um CPF/e-mail participou de um curso.
- **Informativo (`CONSULTA_MODO_ESTRITO=false`):** mostra imediatamente "Não encontramos um certificado com os dados informados..." e o e-mail de destino mascarado (`j*****@dominio`). Mais amigável, porém permite verificar se um CPF/e-mail está cadastrado. O download continua exigindo o código.

---

## 7. Testes

A suíte `tests/executar-testes.php` sobe o portal com o servidor embutido do PHP, cria o banco `portal_certificados_teste`
a partir de `database/schema.sql`, cria uma pasta de certificados temporária e executa **201 verificações** com dados fictícios, incluindo todos os cenários obrigatórios:

| Cenário obrigatório | Coberto |
|---|---|
| Consulta por CPF válido / inválido | ✔ (com e sem pontuação, dígitos, DV) |
| Consulta por e-mail válido / inexistente | ✔ (maiúsculas, espaços; modos estrito e informativo) |
| Certificado encontrado / não encontrado / inativo | ✔ (inclusive desativação com sessão já aberta) |
| Download e visualização de PDF | ✔ (nome `Certificado_Nome_SESI.pdf`, inline × anexo, integridade) |
| Pasta de certificados inacessível (substitui "erro de autenticação Google") | ✔ (503 amigável, sincronização registra erro sem apagar vínculos) |
| Arquivo removido da pasta | ✔ (404 amigável; sincronização desvincula; renomeado é reassociado; pasta vazia não apaga nada) |
| Acesso a arquivo fora da pasta | ✔ (`../`, caminho absoluto, atalho/link simbólico) |
| Área de suporte | ✔ (validação, robôs, protocolo, e-mails, acesso por protocolo + e-mail/link, resposta da equipe, reabertura) |
| Anexos PDF | ✔ (não-PDF, PDF falso, > 10 MB, > 3 arquivos, acima do limite do servidor, download só por quem tem acesso) |
| Turma, edição e exclusão | ✔ (importação com turma, filtros, edição validada, duplicidade, vínculo manual de PDF, exclusão auditada) |
| Falha de conexão com MySQL | ✔ (503 sem detalhes técnicos) |
| Tentativas excessivas | ✔ (consulta, códigos e login) |
| Acesso não autorizado ao painel | ✔ |
| Download sem autorização | ✔ (outra sessão, token aleatório/malformado) |

Executar:
```bash
TEST_DB_SOCKET=/run/mysqld/mysqld.sock TEST_DB_USER=root php tests/executar-testes.php
# ou: TEST_DB_HOST=127.0.0.1 TEST_DB_USER=root TEST_DB_PASS=senha php tests/executar-testes.php
```
O e-mail é capturado por um servidor SMTP de teste (`tests/smtp-sink.php`). O resultado da última execução está em `tests/ultimo-resultado.txt`.

**Teste de aceitação** (após a instalação): coloque um PDF na pasta, importe uma planilha com seu próprio CPF/e-mail,
sincronize, consulte, confirme o código e baixe o PDF.

---

## 8. Solução de problemas

| Sintoma | Verifique |
|---|---|
| "Portal não configurado" | `APP_KEY` ausente no `.env` (`php bin/gerar-chave.php`) |
| "Serviço temporariamente indisponível" | dados `DB_*`; veja `logs/app-AAAA-MM.log` |
| Sincronização: "Não foi possível acessar a pasta" | `CERTIFICADOS_PATH` no `.env` (no Windows, use `C:\certificados_sesi`), pasta existe, permissão de leitura do usuário do Apache/IIS; o aviso exato aparece na página Sincronização |
| Sincronização: "Nenhum PDF foi encontrado" | PDFs copiados para a pasta certa; unidade de rede acessível pelo serviço do servidor web |
| Código não chega | `MAIL_*`, caixa de spam, SPF/DKIM do domínio remetente; erros SMTP ficam no log |
| Participante "em processamento" | PDF ainda não associado: sincronize e confira "Arquivos sem correspondência" |
| Logo | coloque o arquivo oficial em `public/assets/img/` e defina `LOGO_URL=/assets/img/logo-sesi.svg` |
