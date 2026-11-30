<?php

require_once __DIR__ . '/../../config/database.php';

/**
 * EMPRESA — cadastro dos clientes do SaaS. Esta é a ÚNICA tabela "de plataforma" lida
 * pelo sistema das empresas (login e guarda de sessão); as demais telas só leem a
 * própria empresa. A gestão de todas as empresas fica na Central (Fase 2).
 */
class EmpresaRepository
{
    public static function buscar(int $id): ?array
    {
        $st = Database::getConnection()->prepare('SELECT * FROM empresa WHERE id_empresa = :id');
        $st->execute(['id' => $id]);
        return $st->fetch() ?: null;
    }

    public static function buscarPorSlug(string $slug): ?array
    {
        $st = Database::getConnection()->prepare('SELECT * FROM empresa WHERE slug = :s');
        $st->execute(['s' => $slug]);
        return $st->fetch() ?: null;
    }

    public static function slugExiste(string $slug, int $ignorarId = 0): bool
    {
        $st = Database::getConnection()->prepare('SELECT COUNT(*) FROM empresa WHERE slug = :s AND id_empresa <> :id');
        $st->execute(['s' => $slug, 'id' => $ignorarId]);
        return (int) $st->fetchColumn() > 0;
    }

    /** @param array{nome:string,slug:string,cnpj?:?string,email_contato?:?string,telefone?:?string} $d */
    public static function inserir(array $d): int
    {
        $pdo = Database::getConnection();
        $pdo->prepare('INSERT INTO empresa (nome, slug, cnpj, email_contato, telefone) VALUES (:n, :s, :c, :e, :t)')
            ->execute(['n' => $d['nome'], 's' => $d['slug'], 'c' => $d['cnpj'] ?? null, 'e' => $d['email_contato'] ?? null, 't' => $d['telefone'] ?? null]);
        return (int) $pdo->lastInsertId();
    }

    public static function atualizarStatus(int $id, string $status): void
    {
        Database::getConnection()->prepare('UPDATE empresa SET status = :s WHERE id_empresa = :id')->execute(['s' => $status, 'id' => $id]);
    }
}
