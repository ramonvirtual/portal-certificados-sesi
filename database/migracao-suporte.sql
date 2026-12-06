-- =====================================================================
-- Adiciona a ÁREA DE SUPORTE a um banco já existente.
-- phpMyAdmin: selecione o banco portal_certificados_sesi › Importar › este arquivo.
-- Instalação nova: não é necessário (já está no schema.sql).
-- =====================================================================

-- ---------------------------------------------------------------------
-- Suporte: solicitações dos participantes e respostas da equipe
-- ---------------------------------------------------------------------
SET NAMES utf8mb4; -- textos com acento corretos em qualquer cliente (phpMyAdmin, linha de comando)

CREATE TABLE IF NOT EXISTS suporte_chamados (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  protocolo      VARCHAR(20)  NULL,
  token_hash     CHAR(64)     NOT NULL COMMENT 'HMAC do token do link de acompanhamento',
  assunto        VARCHAR(30)  NOT NULL,
  nome           VARCHAR(150) NOT NULL,
  email          VARCHAR(255) NOT NULL,
  cpf            VARCHAR(11)  NULL,
  telefone       VARCHAR(20)  NULL,
  curso          VARCHAR(255) NULL,
  data_curso     VARCHAR(60)  NULL,
  status         ENUM('aberto','em_andamento','respondido','resolvido') NOT NULL DEFAULT 'aberto',
  ip             VARCHAR(45)  NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suporte_protocolo (protocolo),
  KEY idx_suporte_status (status, updated_at),
  KEY idx_suporte_email (email),
  KEY idx_suporte_cpf (cpf)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suporte_mensagens (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  chamado_id   INT UNSIGNED NOT NULL,
  autor        ENUM('participante','equipe') NOT NULL,
  admin_id     INT UNSIGNED NULL,
  mensagem     TEXT         NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_suporte_msg_chamado (chamado_id, id),
  CONSTRAINT fk_suporte_msg_chamado FOREIGN KEY (chamado_id) REFERENCES suporte_chamados (id) ON DELETE CASCADE
) ENGINE=InnoDB;
