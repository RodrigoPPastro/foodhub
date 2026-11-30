<?php
/** Configuração obrigatória do 2FA (app autenticador) do administrador da Central. */
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
CentralSessao::exigirLogin(true);
$tituloCentral = 'Segurança (2FA)'; $ativoCentral = '';

$id = CentralSessao::adminId();
$admin = CentralRepository::adminPorId($id);
$jaAtivo = (int) $admin['totp_ativo'] === 1;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$jaAtivo) {
    CentralSessao::exigirPostComCsrf(true);
    $passo = $admin['totp_segredo'] ? TotpService::verificar($admin['totp_segredo'], (string) ($_POST['codigo'] ?? '')) : null;
    if ($passo === null) {
        $erro = 'Código incorreto. Confira se o relógio do celular está automático e tente o código atual.';
    } else {
        CentralRepository::totpAtivar($id, $passo);
        CentralSessao::auditar(null, '2fa_ativado');
        CentralSessao::flash('ok', '2FA ativado. A partir do próximo login será pedido o código do app.');
        header('Location: index.php');
        exit;
    }
}
if (!$jaAtivo && empty($admin['totp_segredo'])) {
    CentralRepository::totpGuardarSegredo($id, TotpService::gerarSegredo());
    $admin = CentralRepository::adminPorId($id);
}
require __DIR__ . '/_layout.php';
?>
<h1 class="h3 mb-3">Segurança — verificação em duas etapas</h1>
<?php if ($jaAtivo): ?>
    <div class="c-card"><p class="mb-1"><span class="tag tag-ok">ativo</span> O 2FA da sua conta está ligado.</p>
    <p class="text-muted small mb-0">Perdeu o celular? No servidor, rode <code>php database/seed_central.php <?= h($admin['email']) ?> --reset-2fa</code> (e configure de novo no próximo login).</p></div>
<?php else: ?>
    <div class="c-card">
        <p><strong>Obrigatório.</strong> A Central controla todas as empresas, então o login exige a senha <em>e</em> um código do seu celular.</p>
        <ol>
            <li>Instale um app autenticador (Google Authenticator, Microsoft Authenticator ou Authy).</li>
            <li>No app: <em>adicionar conta → inserir chave de configuração</em>. Nome: FOOD HUB, tipo: <em>baseada em tempo</em>, chave:<br>
                <code class="fs-5 user-select-all"><?= h(implode(' ', str_split($admin['totp_segredo'], 4))) ?></code></li>
            <li>Digite abaixo o código de 6 dígitos que o app mostrar.</li>
        </ol>
        <?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= h($erro) ?></div><?php endif; ?>
        <form method="post" class="d-flex gap-2" autocomplete="off">
            <?= CentralSessao::campoCsrf() ?>
            <input class="form-control" style="max-width:180px" name="codigo" inputmode="numeric" maxlength="7" placeholder="000000" required aria-label="Código de 6 dígitos">
            <button class="btn btn-c">Ativar 2FA</button>
        </form>
        <p class="text-muted small mt-3 mb-0">Guarde a chave acima num gerenciador de senhas: com ela você reconfigura o app se trocar de celular.</p>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/_layout_fim.php';
