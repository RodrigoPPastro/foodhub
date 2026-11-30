-- ============================================================================
-- FOOD HUB — MIGRAÇÃO: AVISO DE "PEDIDO PRONTO" (som + mensagem p/ caixa e atendente)
-- Repetível:  mysql -u root foodhub < database/migracao_aviso_pronto.sql
-- ============================================================================
SET NAMES utf8mb4;
ALTER TABLE pedido ADD COLUMN IF NOT EXISTS id_usuario_atendente INT NULL AFTER id_garcom;
ALTER TABLE pedido ADD COLUMN IF NOT EXISTS data_hora_pronto DATETIME NULL AFTER data_hora_inicio_preparo;
ALTER TABLE pedido ADD FOREIGN KEY IF NOT EXISTS fk_pedido_atendente (id_usuario_atendente) REFERENCES usuario(id_usuario) ON DELETE SET NULL;
