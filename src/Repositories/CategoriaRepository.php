<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';

/** RF13 — acesso a dados de CATEGORIA. */
class CategoriaRepository
{
    public static function listar(): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT c.id_categoria, c.nome, c.descricao, COUNT(p.id_produto) AS total_produtos
             FROM categoria c LEFT JOIN produto p ON p.id_categoria = c.id_categoria AND p.id_empresa = c.id_empresa
             WHERE c.id_empresa = :emp
             GROUP BY c.id_categoria, c.nome, c.descricao ORDER BY c.nome'
        );
        $stmt->execute(['emp' => TenantContext::id()]);
        return $stmt->fetchAll();
    }

    public static function buscar(int $id): ?array
    {
        $stmt = Database::getConnection()->prepare('SELECT * FROM categoria WHERE id_categoria = :id AND id_empresa = :emp');
        $stmt->execute(['id' => $id, 'emp' => TenantContext::id()]);
        return $stmt->fetch() ?: null;
    }

    public static function nomeExiste(string $nome, int $ignorarId = 0): bool
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(*) FROM categoria WHERE LOWER(nome) = LOWER(:nome) AND id_categoria <> :id AND id_empresa = :emp'
        );
        $stmt->execute(['nome' => $nome, 'id' => $ignorarId, 'emp' => TenantContext::id()]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function inserir(string $nome, ?string $descricao): int
    {
        $pdo = Database::getConnection();
        $pdo->prepare('INSERT INTO categoria (id_empresa, nome, descricao) VALUES (:emp, :nome, :descricao)')
            ->execute(['emp' => TenantContext::id(), 'nome' => $nome, 'descricao' => $descricao]);
        return (int) $pdo->lastInsertId();
    }

    public static function atualizar(int $id, string $nome, ?string $descricao): void
    {
        Database::getConnection()
            ->prepare('UPDATE categoria SET nome = :nome, descricao = :descricao WHERE id_categoria = :id AND id_empresa = :emp')
            ->execute(['nome' => $nome, 'descricao' => $descricao, 'id' => $id, 'emp' => TenantContext::id()]);
    }

    public static function contarProdutos(int $id): int
    {
        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) FROM produto WHERE id_categoria = :id AND id_empresa = :emp');
        $stmt->execute(['id' => $id, 'emp' => TenantContext::id()]);
        return (int) $stmt->fetchColumn();
    }

    public static function excluir(int $id): void
    {
        Database::getConnection()->prepare('DELETE FROM categoria WHERE id_categoria = :id AND id_empresa = :emp')->execute(['id' => $id, 'emp' => TenantContext::id()]);
    }
}
