<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';
require_once __DIR__ . '/Transacao.php';

/** RF21 — ENTREGADOR. */
class EntregadorRepository
{
    public static function listar(): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT e.id_entregador, e.nome, e.telefone, e.veiculo, e.status,
                    (SELECT COUNT(*) FROM pedido p WHERE p.id_entregador = e.id_entregador AND p.status = 'saiu') AS entregas_em_andamento,
                    (SELECT COUNT(*) FROM pedido p WHERE p.id_entregador = e.id_entregador) AS total_pedidos
             FROM entregador e WHERE e.id_empresa = :emp ORDER BY e.nome"
        );
        $stmt->execute(['emp' => TenantContext::id()]);
        return $stmt->fetchAll();
    }

    public static function buscar(int $id, bool $travar = false): ?array
    {
        $stmt = Database::getConnection()->prepare('SELECT * FROM entregador WHERE id_entregador = :id AND id_empresa = :emp' . ($travar ? Transacao::travar() : ''));
        $stmt->execute(['id' => $id, 'emp' => TenantContext::id()]);
        return $stmt->fetch() ?: null;
    }

    public static function inserir(array $d): int
    {
        $pdo = Database::getConnection();
        $pdo->prepare('INSERT INTO entregador (id_empresa, nome, telefone, veiculo, status) VALUES (:emp, :n, :t, :v, :s)')
            ->execute(['emp' => TenantContext::id(), 'n' => $d['nome'], 't' => $d['telefone'], 'v' => $d['veiculo'], 's' => $d['status']]);
        return (int) $pdo->lastInsertId();
    }

    public static function atualizar(int $id, array $d): void
    {
        Database::getConnection()->prepare('UPDATE entregador SET nome = :n, telefone = :t, veiculo = :v, status = :s WHERE id_entregador = :id AND id_empresa = :emp')
            ->execute(['n' => $d['nome'], 't' => $d['telefone'], 'v' => $d['veiculo'], 's' => $d['status'], 'id' => $id, 'emp' => TenantContext::id()]);
    }

    public static function definirStatus(int $id, string $status): void
    {
        Database::getConnection()->prepare('UPDATE entregador SET status = :s WHERE id_entregador = :id AND id_empresa = :emp')->execute(['s' => $status, 'id' => $id, 'emp' => TenantContext::id()]);
    }

    public static function temPedidos(int $id): bool
    {
        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) FROM pedido WHERE id_entregador = :id AND id_empresa = :emp');
        $stmt->execute(['id' => $id, 'emp' => TenantContext::id()]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function excluir(int $id): void
    {
        Database::getConnection()->prepare('DELETE FROM entregador WHERE id_entregador = :id AND id_empresa = :emp')->execute(['id' => $id, 'emp' => TenantContext::id()]);
    }
}
