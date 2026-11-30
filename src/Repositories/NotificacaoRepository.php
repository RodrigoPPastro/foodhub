<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';

/** NOTIFICACAO_CLIENTE — histórico das mensagens (simulação de WhatsApp). */
class NotificacaoRepository
{
    public static function inserir(int $idPedido, string $tipo, string $canal, string $mensagem, string $dataHora, string $status): int
    {
        $pdo = Database::getConnection();
        $pdo->prepare(
            'INSERT INTO notificacao_cliente (id_pedido, tipo, canal, mensagem, data_hora_envio, status_envio)
             SELECT p.id_pedido, :t, :c, :m, :d, :s FROM pedido p WHERE p.id_pedido = :p AND p.id_empresa = :emp'
        )->execute(['emp' => TenantContext::id(), 'p' => $idPedido, 't' => $tipo, 'c' => $canal, 'm' => $mensagem, 'd' => $dataHora, 's' => $status]);
        return (int) $pdo->lastInsertId();
    }

    public static function listarRecentes(int $limite = 30): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT n.id_notificacao, n.id_pedido, n.tipo, n.canal, n.mensagem, n.data_hora_envio, n.status_envio
             FROM notificacao_cliente n INNER JOIN pedido p ON p.id_pedido = n.id_pedido
             WHERE p.id_empresa = :emp ORDER BY n.data_hora_envio DESC, n.id_notificacao DESC LIMIT :limite'
        );
        $stmt->bindValue(':emp', TenantContext::id(), PDO::PARAM_INT);
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function existe(int $idPedido, string $tipo): bool
    {
        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) FROM notificacao_cliente n INNER JOIN pedido p ON p.id_pedido = n.id_pedido
             WHERE n.id_pedido = :p AND n.tipo = :t AND p.id_empresa = :emp');
        $stmt->execute(['p' => $idPedido, 't' => $tipo, 'emp' => TenantContext::id()]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
