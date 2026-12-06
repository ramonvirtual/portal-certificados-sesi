-- =====================================================================
-- REVERTE o módulo de validação (somente se precisar voltar atrás).
-- ATENÇÃO: apaga os códigos de validação, hashes, cancelamentos e o histórico de consultas.
-- Os certificados, alunos e PDFs NÃO são afetados. Faça backup antes.
-- =====================================================================
SET NAMES utf8mb4;
DROP TABLE IF EXISTS validacao_consultas;
DROP TABLE IF EXISTS validacao_eventos;
ALTER TABLE certificados
  DROP INDEX uq_certificados_codigo_validacao,
  DROP INDEX idx_certificados_status_validacao,
  DROP COLUMN codigo_validacao, DROP COLUMN data_validacao, DROP COLUMN status_validacao, DROP COLUMN hash_pdf,
  DROP COLUMN hash_em, DROP COLUMN validacao_no_pdf, DROP COLUMN cancelado_em, DROP COLUMN cancelado_por, DROP COLUMN cancelamento_motivo;
DELETE FROM configuracoes WHERE chave LIKE 'validacao.%';
