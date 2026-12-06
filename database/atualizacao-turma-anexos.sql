-- =====================================================================
-- ATUALIZAÇÃO: turma, índices para grande volume e anexos no suporte.
-- Use se o banco foi criado antes desta versão (já tem a área de suporte).
-- phpMyAdmin: selecione portal_certificados_sesi › Importar › este arquivo.
-- Se ainda não importou migracao-suporte.sql, importe-o ANTES deste.
-- Instalação nova: não é necessário (já está no schema.sql).
-- =====================================================================

SET NAMES utf8mb4; -- textos com acento corretos em qualquer cliente (phpMyAdmin, linha de comando)

ALTER TABLE certificados
  ADD COLUMN turma VARCHAR(100) NULL COMMENT 'Turma/classe (opcional)' AFTER curso,
  ADD KEY idx_certificados_nome (nome),
  ADD KEY idx_certificados_curso_turma (curso, turma),
  ADD KEY idx_certificados_turma (turma),
  ADD KEY idx_certificados_cpf_curso_turma (cpf, curso, turma),
  ADD KEY idx_certificados_matricula (matricula);

CREATE TABLE IF NOT EXISTS suporte_anexos (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  chamado_id     INT UNSIGNED NOT NULL,
  mensagem_id    BIGINT UNSIGNED NOT NULL,
  nome_original  VARCHAR(255) NOT NULL,
  arquivo        VARCHAR(80)  NOT NULL COMMENT 'Nome aleatório na pasta SUPORTE_ANEXOS_PATH',
  tamanho        INT UNSIGNED NOT NULL,
  sha256         CHAR(64)     NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suporte_anexo_arquivo (arquivo),
  KEY idx_suporte_anexo_msg (mensagem_id),
  KEY idx_suporte_anexo_chamado (chamado_id),
  CONSTRAINT fk_suporte_anexo_chamado FOREIGN KEY (chamado_id) REFERENCES suporte_chamados (id) ON DELETE CASCADE,
  CONSTRAINT fk_suporte_anexo_msg FOREIGN KEY (mensagem_id) REFERENCES suporte_mensagens (id) ON DELETE CASCADE
) ENGINE=InnoDB;
