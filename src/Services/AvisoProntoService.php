<?php

require_once __DIR__ . '/PeriodoService.php';
require_once __DIR__ . '/PermissaoService.php';
require_once __DIR__ . '/SessionService.php';
require_once __DIR__ . '/../Repositories/PedidoRepository.php';
require_once __DIR__ . '/../Models/CanalVenda.php';

/**
 * Aviso de "pedido pronto" (som + mensagem na tela).
 *   • Caixa (permissão "Fechamento de caixa") e Master: recebem o aviso de TODO pedido lançado pela equipe.
 *   • Garçom/atendente: recebe só o aviso dos pedidos que ELE lançou (tablet ou maquininha).
 * Só entram pedidos que continuam "prontos" e ficaram assim na última hora: quando o pedido é entregue
 * ou cancelado, o aviso some sozinho.
 */
class AvisoProntoService
{
    private const JANELA_MINUTOS = 60;

    /** Quem deve acompanhar os avisos: null = ninguém; true = todos os pedidos; false = só os próprios. */
    public static function escopo(): ?bool
    {
        if (SessionService::ehMaster() || PermissaoService::pode('caixa')) {
            return true;
        }
        return PermissaoService::pode('pedidos') ? false : null;
    }

    public static function pendentes(): array
    {
        $todos = self::escopo();
        if ($todos === null) {
            return ['avisos' => []];
        }
        $desde = PeriodoService::agora()->modify('-' . self::JANELA_MINUTOS . ' minutes')->format('Y-m-d H:i:s');
        $eu = (int) SessionService::usuarioIdAtual();
        $linhas = PedidoRepository::prontosParaAviso($todos ? null : $eu, $desde);

        $avisos = [];
        foreach ($linhas as $l) {
            $onde = $l['mesa_numero'] !== null ? 'da mesa ' . (int) $l['mesa_numero']
                  : ($l['nome_cliente'] ? 'de ' . $l['nome_cliente'] : '(' . CanalVenda::rotulo((string) $l['canal']) . ')');
            $meu = (int) $l['id_usuario_atendente'] === $eu;
            $avisos[] = [
                'id_pedido' => (int) $l['id_pedido'],
                'pronto_em' => $l['data_hora_pronto'],
                'mensagem' => sprintf('Pedido #%d %s está pronto!', (int) $l['id_pedido'], $onde)
                    . ($meu || !$l['atendente_nome'] ? '' : ' (' . $l['atendente_nome'] . ')'),
            ];
        }
        return ['avisos' => $avisos];
    }
}
