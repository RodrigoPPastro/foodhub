<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
require_once __DIR__ . '/../../src/Services/AdminCentralService.php';
CentralSessao::exigirLogin();

$senhaNova = null;   // senha temporária: só aparece nesta resposta, nunca é guardada em claro
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CentralSessao::exigirPostComCsrf();
    $eu = CentralSessao::adminId();
    $id = (int) ($_POST['id'] ?? 0);
    try {
        switch ($_POST['acao'] ?? '') {
            case 'criar':
                $r = AdminCentralService::criar((string) ($_POST['nome'] ?? ''), (string) ($_POST['email'] ?? ''), (string) ($_POST['papel'] ?? ''), $eu);
                $senhaNova = ['quem' => trim((string) $_POST['nome']) . ' <' . mb_strtolower(trim((string) $_POST['email'])) . '>', 'senha' => $r['senha']];
                break;
            case 'papel':
                AdminCentralService::alterarPapel($id, (string) ($_POST['papel'] ?? ''), $eu);
                CentralSessao::flash('ok', 'Papel atualizado.');
                break;
            case 'ativo':
                AdminCentralService::alterarAtivo($id, !empty($_POST['ativo']), $eu);
                CentralSessao::flash('ok', !empty($_POST['ativo']) ? 'Administrador reativado.' : 'Administrador desativado: perde o acesso na hora.');
                break;
            case 'senha':
                $a = CentralRepository::adminPorId($id);
                $senhaNova = ['quem' => ($a['nome'] ?? '') . ' <' . ($a['email'] ?? '') . '>', 'senha' => AdminCentralService::resetarSenha($id, $eu)];
                break;
            case '2fa':
                AdminCentralService::resetar2fa($id, $eu);
                CentralSessao::flash('ok', '2FA desligado: a pessoa configura o app de novo no próximo login.');
                break;
            default:
                throw new RegraNegocioException('Ação inválida.');
        }
    } catch (RegraNegocioException $e) {
        CentralSessao::flash('erro', $e->getMessage());
    }
    if ($senhaNova === null) {
        header('Location: administradores.php');
        exit;
    }
}

$tituloCentral = 'Administradores'; $ativoCentral = 'admins';
$admins = CentralRepository::listarAdmins();
$eu = CentralSessao::adminId();
$podeAlterar = !CentralSessao::somenteConsulta();
require __DIR__ . '/_layout.php';
?>
<h1 class="h3 mb-1">Administradores da Central</h1>
<p class="text-muted">Cada pessoa entra com o <strong>próprio</strong> e-mail, senha e código 2FA — por isso a <a href="auditoria.php">Auditoria</a> mostra quem fez cada coisa. Os clientes (restaurantes) nunca enxergam esta área.</p>

<?php if ($senhaNova): ?>
<div class="alert alert-warning" role="alert">
    <strong>Senha temporária de <?= h($senhaNova['quem']) ?>:</strong>
    <code class="fs-5 user-select-all"><?= h($senhaNova['senha']) ?></code><br>
    <small>Anote e entregue em mão/mensagem segura. <strong>Não será mostrada de novo.</strong> No primeiro acesso a pessoa será obrigada a trocá-la e a configurar o 2FA.</small>
</div>
<?php endif; ?>

<div class="c-card p-0 table-responsive mb-4">
<table class="table table-sm table-hover mb-0">
    <thead><tr><th>Nome</th><th>E-mail</th><th>Papel</th><th>2FA</th><th>Último acesso</th><th>Situação</th><?php if ($podeAlterar): ?><th>Ações</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($admins as $a): $self = (int) $a['id_admin'] === $eu; ?>
        <tr>
            <td><?= h($a['nome']) ?><?= $self ? ' <span class="text-muted">(você)</span>' : '' ?></td>
            <td><?= h($a['email']) ?></td>
            <td>
                <?php if ($podeAlterar && !$self): ?>
                <form method="post" class="d-flex gap-1">
                    <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="papel"><input type="hidden" name="id" value="<?= (int) $a['id_admin'] ?>">
                    <select name="papel" class="form-select form-select-sm" aria-label="Papel de <?= h($a['nome']) ?>">
                        <?php foreach (AdminCentralService::PAPEIS as $k => $rot): ?><option value="<?= h($k) ?>" <?= $a['papel'] === $k ? 'selected' : '' ?>><?= h($rot) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary">Salvar</button>
                </form>
                <?php else: ?><?= h(AdminCentralService::PAPEIS[$a['papel']] ?? $a['papel']) ?><?php endif; ?>
            </td>
            <td><?= (int) $a['totp_ativo'] ? '<span class="tag tag-ok">ativo</span>' : '<span class="tag tag-suspensa">pendente</span>' ?></td>
            <td class="text-nowrap"><?= h(dataBr($a['ultimo_acesso'])) ?></td>
            <td><?= (int) $a['ativo'] ? '<span class="tag tag-ok">ativo</span>' : '<span class="tag tag-cancelada">desativado</span>' ?><?= (int) $a['trocar_senha'] ? ' <span class="tag tag-teste">senha temporária</span>' : '' ?></td>
            <?php if ($podeAlterar): ?>
            <td class="text-nowrap">
                <?php foreach ([['senha', 'Nova senha', 'Gerar uma nova senha temporária para ' . $a['nome'] . '?'], ['2fa', 'Resetar 2FA', 'Desligar o 2FA de ' . $a['nome'] . '? Ela precisará configurar o app de novo.']] as [$ac, $rot, $conf]): ?>
                <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode($conf)) ?>)">
                    <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="<?= $ac ?>"><input type="hidden" name="id" value="<?= (int) $a['id_admin'] ?>">
                    <button class="btn btn-sm btn-outline-secondary"><?= $rot ?></button>
                </form>
                <?php endforeach; ?>
                <?php if (!$self): ?>
                <form method="post" class="d-inline">
                    <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="ativo"><input type="hidden" name="id" value="<?= (int) $a['id_admin'] ?>">
                    <input type="hidden" name="ativo" value="<?= (int) $a['ativo'] ? '0' : '1' ?>">
                    <button class="btn btn-sm <?= (int) $a['ativo'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"><?= (int) $a['ativo'] ? 'Desativar' : 'Reativar' ?></button>
                </form>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php if ($podeAlterar): ?>
<div class="c-card" style="max-width:640px">
    <h2 class="h5">Novo administrador</h2>
    <form method="post" class="row g-2">
        <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="criar">
        <div class="col-12"><label class="form-label mb-0" for="nome">Nome</label><input class="form-control" id="nome" name="nome" maxlength="80" required></div>
        <div class="col-12"><label class="form-label mb-0" for="email">E-mail (é o login)</label><input class="form-control" id="email" name="email" type="email" maxlength="120" required></div>
        <div class="col-12"><label class="form-label mb-0" for="papel">Papel</label>
            <select class="form-select" id="papel" name="papel">
                <?php foreach (AdminCentralService::PAPEIS as $k => $rot): ?><option value="<?= h($k) ?>"><?= h($rot) ?></option><?php endforeach; ?>
            </select></div>
        <div class="col-12"><button class="btn btn-c">Criar e gerar senha temporária</button></div>
    </form>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_layout_fim.php';
