<?php
/** Sai do modo suporte: encerra a sessão da empresa e volta para a Central. */
require_once __DIR__ . '/../../src/Services/SessionService.php';
require_once __DIR__ . '/../../src/Repositories/CentralRepository.php';

SessionService::start();
$adminId = (int) ($_SESSION['suporte_admin_id'] ?? 0);
$idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
if ($adminId > 0) {
    CentralRepository::registrarAuditoria($adminId, $idEmpresa ?: null, 'suporte_saida', null, $_SERVER['REMOTE_ADDR'] ?? null);
}
SessionService::logout();
header('Location: /foodhub/public/central/index.php');
exit;
