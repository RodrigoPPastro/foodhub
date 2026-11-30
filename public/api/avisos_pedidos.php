<?php
/** Aviso de pedido pronto. GET → {avisos:[{id_pedido, pronto_em, mensagem}]} para o caixa (todos) ou o atendente (os dele). */
require_once __DIR__ . '/../../src/Services/ApiGuard.php';
require_once __DIR__ . '/../../src/Services/AvisoProntoService.php';
require_once __DIR__ . '/../../src/Controllers/RespostaController.php';

ApiGuard::exigirMetodo('GET');
ApiGuard::requireLogin();
ApiGuard::responder(RespostaController::executar(fn() => AvisoProntoService::pendentes()));
