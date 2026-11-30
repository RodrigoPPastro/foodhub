<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';

/** Mesas do salão. */
class MesaRepository
{
    public static function listar(): array
    {
        $stmt = Database::getConnection()->prepare('SELECT id_mesa, numero, capacidade, status FROM mesa WHERE id_empresa = :emp ORDER BY numero');
        $stmt->execute(['emp' => TenantContext::id()]);
        return $stmt->fetchAll();
    }

    public static function buscar(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare('SELECT * FROM mesa WHERE id_mesa = :id AND id_empresa = :emp');
        $stmt->execute(['id' => $id, 'emp' => TenantContext::id()]);
        return $stmt->fetch() ?: null;
    }

    public static function numeroExiste(int $numero, int $ignorarId = 0): bool
    {
        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) FROM mesa WHERE numero = :n AND id_mesa <> :id AND id_empresa = :emp');
        $stmt->execute(['n' => $numero, 'id' => $ignorarId, 'emp' => TenantContext::id()]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function inserir(int $numero, int $capacidade): int
    {
        $pdo = Database::getConnection();
        $pdo->prepare('INSERT INTO mesa (id_empresa, numero, capacidade) VALUES (:emp, :n, :c)')->execute(['emp' => TenantContext::id(), 'n' => $numero, 'c' => $capacidade]);
        return (int) $pdo->lastInsertId();
    }

    public static function atualizar(int $id, int $numero, int $capacidade): void
    {
        Database::getConnection()->prepare('UPDATE mesa SET numero = :n, capacidade = :c WHERE id_mesa = :id AND id_empresa = :emp')->execute(['n' => $numero, 'c' => $capacidade, 'id' => $id, 'emp' => TenantContext::id()]);
    }

    public static function definirStatus(int $id, string $status): void
    {
        Database::getConnection()->prepare('UPDATE mesa SET status = :s WHERE id_mesa = :id AND id_empresa = :emp')->execute(['s' => $status, 'id' => $id, 'emp' => TenantContext::id()]);
    }

    public static function excluir(int $id): void
    {
        Database::getConnection()->prepare('DELETE FROM mesa WHERE id_mesa = :id AND id_empresa = :emp')->execute(['id' => $id, 'emp' => TenantContext::id()]);
    }
}
