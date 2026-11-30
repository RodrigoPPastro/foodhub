<?php
/** Troca da PRÓPRIA senha (obrigatória no primeiro acesso ou depois de um reset). */
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
require_once __DIR__ . '/../../src/Services/AdminCentralService.php';
CentralSessao::exigirLogin(true, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CentralSessao::exigirPostComCsrf(true);
    try {
        AdminCentralService::trocarPropriaSenha(CentralSessao::adminId(), (string) ($_POST['atual'] ?? ''), (string) ($_POST['nova'] ?? ''), (string) ($_POST['confirmar'] ?? ''));
        CentralSessao::flash('ok', 'Senha alterada.');
        header('Location: index.php');
        exit;
    } catch (RegraNegocioException $e) {
        CentralSessao::flash('erro', $e->getMessage());
        header('Location: minha_senha.php');
        exit;
    }
}
$tituloCentral = 'Minha senha'; $ativoCentral = '';
$obrigatoria = (int) (CentralRepository::adminPorId(CentralSessao::adminId())['trocar_senha'] ?? 0) === 1;
require __DIR__ . '/_layout.php';
?>
<h1 class="h3 mb-2">Trocar minha senha</h1>
<?php if ($obrigatoria): ?><p class="text-muted">Você entrou com uma senha temporária. Escolha a sua própria senha para continuar.</p><?php endif; ?>
<div class="c-card" style="max-width:480px">
    <form method="post" class="row g-2" autocomplete="off">
        <?= CentralSessao::campoCsrf() ?>
        <div class="col-12"><label class="form-label mb-0" for="atual">Senha atual</label><input class="form-control" id="atual" name="atual" type="password" required></div>
        <div class="col-12"><label class="form-label mb-0" for="nova">Nova senha (mínimo 12 caracteres)</label><input class="form-control" id="nova" name="nova" type="password" minlength="12" required></div>
        <div class="col-12"><label class="form-label mb-0" for="confirmar">Repita a nova senha</label><input class="form-control" id="confirmar" name="confirmar" type="password" minlength="12" required></div>
        <div class="col-12"><button class="btn btn-c">Salvar nova senha</button></div>
    </form>
</div>
<?php require __DIR__ . '/_layout_fim.php';
