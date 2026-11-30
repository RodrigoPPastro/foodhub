<?php

require_once __DIR__ . '/../Repositories/CentralRepository.php';
require_once __DIR__ . '/TenantContext.php';
require_once __DIR__ . '/RegraNegocioException.php';

/**
 * Limites do plano contratado pela empresa (funcionários e mesas).
 * Sem assinatura cadastrada = sem limite (compatível com bancos anteriores à Central).
 */
class LimiteService
{
    private const ROTULOS = ['funcionarios' => 'funcionários', 'mesas' => 'mesas'];

    /** Lança RegraNegocioException se criar mais um item estourar o limite do plano. */
    public static function exigirEspaco(string $recurso): void
    {
        $idEmpresa = TenantContext::id();
        $ass = CentralRepository::assinatura($idEmpresa);
        if ($ass === null) {
            return;
        }
        $plano = CentralRepository::plano((int) $ass['id_plano']);
        $limite = $plano['limite_' . $recurso] ?? null;
        if ($limite === null) {
            return;
        }
        $uso = CentralRepository::uso($idEmpresa)[$recurso] ?? 0;
        if ($uso >= (int) $limite) {
            throw new RegraNegocioException(sprintf(
                'O plano %s permite até %d %s e você já usa %d. Fale com o suporte para ampliar o plano.',
                $plano['nome'], $limite, self::ROTULOS[$recurso] ?? $recurso, $uso
            ));
        }
    }
}
