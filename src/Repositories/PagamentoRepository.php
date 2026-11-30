<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';

/**
 * RF22 — acesso a dados de PAGAMENTO / FORMA_PAGAMENTO.
 */
class PagamentoRepository
{
    /** Executa $acao numa transação; qualquer exceção faz rollback e é relançada. */
    public static function executarEmTransacao(callable $acao)
    {
        $pdo = Database::getConnection();

        // Já dentro de uma transação (ex.: pedido + pagamento): reaproveita.
        if ($pdo->inTransaction()) {
            return $acao();
        }

        $pdo->beginTransaction();

        try {
            $resultado = $acao();
            $pdo->commit();
            return $resultado;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Deve ser chamado DENTRO de transação. No MySQL trava a linha do pedido
     * (FOR UPDATE) para que dois pagamentos simultâneos não estourem o saldo.
     */
    public static function buscarPedidoParaPagamento(int $idPedido): ?array
    {
        $pdo = Database::getConnection();
        $sql = 'SELECT id_pedido, valor_total, status FROM pedido WHERE id_pedido = :id AND id_empresa = :emp';
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $idPedido, 'emp' => TenantContext::id()]);
        $pedido = $stmt->fetch();
        return $pedido ?: null;
    }

    /** Soma já paga do pedido (string DECIMAL; "0" se nada pago). */
    public static function totalPagoDoPedido(int $idPedido): string
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(pg.valor), 0) FROM pagamento pg INNER JOIN pedido pd ON pd.id_pedido = pg.id_pedido
             WHERE pg.id_pedido = :id AND pd.id_empresa = :emp'
        );
        $stmt->execute(['id' => $idPedido, 'emp' => TenantContext::id()]);
        return (string) $stmt->fetchColumn();
    }

    public static function buscarIdForma(string $descricao): ?int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id_forma_pagamento FROM forma_pagamento WHERE descricao = :d LIMIT 1'
        );
        $stmt->execute(['d' => $descricao]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public static function inserir(int $idPedido, int $idForma, string $valorDecimal, string $dataHora): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO pagamento (id_pedido, id_forma_pagamento, valor, data_hora)
             SELECT p.id_pedido, :forma, :valor, :data_hora FROM pedido p WHERE p.id_pedido = :pedido AND p.id_empresa = :emp'
        );
        $stmt->execute([
            'emp'       => TenantContext::id(),
            'pedido'    => $idPedido,
            'forma'     => $idForma,
            'valor'     => $valorDecimal,
            'data_hora' => $dataHora,
        ]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Pedido não pertence a esta empresa.');
        }
        return (int) $pdo->lastInsertId();
    }

    public static function listarPorPedido(int $idPedido): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT pg.id_pagamento, f.descricao AS forma, pg.valor, pg.data_hora
             FROM pagamento pg
             INNER JOIN forma_pagamento f ON f.id_forma_pagamento = pg.id_forma_pagamento
             INNER JOIN pedido pd ON pd.id_pedido = pg.id_pedido
             WHERE pg.id_pedido = :id AND pd.id_empresa = :emp
             ORDER BY pg.data_hora, pg.id_pagamento'
        );
        $stmt->execute(['id' => $idPedido, 'emp' => TenantContext::id()]);
        return $stmt->fetchAll();
    }

    public static function buscarPedido(int $idPedido): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id_pedido, valor_total, status FROM pedido WHERE id_pedido = :id AND id_empresa = :emp'
        );
        $stmt->execute(['id' => $idPedido, 'emp' => TenantContext::id()]);
        $pedido = $stmt->fetch();
        return $pedido ?: null;
    }
}
