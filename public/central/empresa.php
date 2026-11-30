<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
require_once __DIR__ . '/../../src/Services/EmpresaService.php';
CentralSessao::exigirLogin();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$empresa = $id > 0 ? CentralRepository::empresa($id) : null;
if ($empresa === null) {
    CentralSessao::flash('erro', 'Empresa não encontrada.');
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CentralSessao::exigirPostComCsrf();
    try {
        switch ($_POST['acao'] ?? '') {
            case 'dados':
                EmpresaService::atualizarDados($id, $_POST, CentralSessao::adminId(), CentralSessao::ip());
                CentralSessao::flash('ok', 'Dados da empresa atualizados.');
                break;
            case 'assinatura':
                EmpresaService::atualizarAssinatura($id, $_POST, CentralSessao::adminId(), CentralSessao::ip());
                CentralSessao::flash('ok', 'Assinatura atualizada.');
                break;
            case 'status':
                EmpresaService::alterarStatus($id, (string) ($_POST['status'] ?? ''), CentralSessao::adminId(), CentralSessao::ip());
                CentralSessao::flash('ok', 'Situação da empresa alterada.');
                break;
            default:
                throw new RegraNegocioException('Ação desconhecida.');
        }
    } catch (RegraNegocioException $e) {
        CentralSessao::flash('erro', $e->getMessage());
    }
    header('Location: empresa.php?id=' . $id);
    exit;
}

$tituloCentral = $empresa['nome']; $ativoCentral = 'empresas';
$planos = CentralRepository::planos();
$plano = $empresa['id_plano'] ? CentralRepository::plano((int) $empresa['id_plano']) : null;
$uso = CentralRepository::uso($id);
$aud = CentralRepository::auditoria(15, $id);
$limite = fn($v) => $v === null ? '∞' : (int) $v;
require __DIR__ . '/_layout.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <a href="index.php" class="small text-decoration-none">← Empresas</a>
        <h1 class="h3 m-0"><?= h($empresa['nome']) ?> <span class="tag tag-<?= h($empresa['status']) ?>"><?= h($empresa['status']) ?></span></h1>
        <div class="text-muted small">Endereço: <code><?= h($empresa['slug']) ?></code> · criada em <?= h(dataBr($empresa['data_criacao'])) ?></div>
    </div>
    <div class="d-flex gap-2">
        <form method="post" action="suporte.php" onsubmit="return confirm('Você vai entrar no sistema desta empresa como o Master dela. A entrada fica registrada na auditoria. Continuar?');">
            <?= CentralSessao::campoCsrf() ?><input type="hidden" name="id" value="<?= $id ?>">
            <button class="btn btn-outline-dark" <?= $empresa['status'] !== 'ativa' ? 'disabled title="Reative a empresa para entrar"' : '' ?>>Entrar como suporte</button>
        </form>
        <form method="post" onsubmit="return confirm('Confirmar a mudança de situação?');" class="d-flex gap-2">
            <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= $id ?>">
            <?php if ($empresa['status'] === 'ativa'): ?>
                <button name="status" value="suspensa" class="btn btn-warning">Suspender</button>
            <?php else: ?>
                <button name="status" value="ativa" class="btn btn-success">Reativar</button>
            <?php endif; ?>
            <?php if ($empresa['status'] !== 'cancelada'): ?><button name="status" value="cancelada" class="btn btn-outline-danger">Cancelar contrato</button><?php endif; ?>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Equipe (master + func.)</div><div class="n"><?= (int) $empresa['equipe'] ?></div><small class="text-muted">Funcionários: <?= $uso['funcionarios'] ?> de <?= $limite($plano['limite_funcionarios'] ?? null) ?></small></div></div>
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Mesas</div><div class="n"><?= $uso['mesas'] ?></div><small class="text-muted">Limite do plano: <?= $limite($plano['limite_mesas'] ?? null) ?></small></div></div>
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Clientes cadastrados</div><div class="n"><?= (int) $empresa['clientes'] ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Pedidos (30 dias)</div><div class="n"><?= (int) $empresa['pedidos_30d'] ?></div><small class="text-muted">Último: <?= h(dataBr($empresa['ultimo_pedido'])) ?></small></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <form method="post" class="c-card h-100">
            <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="assinatura"><input type="hidden" name="id" value="<?= $id ?>">
            <h2 class="h6 text-uppercase text-muted">Plano e assinatura</h2>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="idp">Plano</label>
                    <select class="form-select" id="idp" name="id_plano">
                        <?php foreach ($planos as $p): ?><option value="<?= (int) $p['id_plano'] ?>" <?= (int) $p['id_plano'] === (int) $empresa['id_plano'] ? 'selected' : '' ?>><?= h($p['nome']) ?> (<?= h(brl($p['preco_mensal'])) ?>)</option><?php endforeach; ?>
                    </select></div>
                <div class="col-md-6"><label class="form-label" for="st">Situação</label>
                    <select class="form-select" id="st" name="status">
                        <?php foreach (['teste' => 'Teste grátis', 'ativa' => 'Ativa (pagando)', 'inadimplente' => 'Inadimplente', 'cancelada' => 'Cancelada'] as $k => $r): ?>
                            <option value="<?= $k ?>" <?= ($empresa['assin_status'] ?? '') === $k ? 'selected' : '' ?>><?= $r ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="col-md-6"><label class="form-label" for="vl">Mensalidade combinada (R$)</label><input class="form-control" id="vl" name="valor_mensal" value="<?= h(number_format((float) ($empresa['valor_mensal'] ?? 0), 2, ',', '')) ?>"></div>
                <div class="col-md-6"><label class="form-label" for="vc">Vencimento / fim do teste</label><input class="form-control" id="vc" name="data_vencimento" type="date" value="<?= h($empresa['data_vencimento'] ?? '') ?>"></div>
                <div class="col-12"><label class="form-label" for="ob">Observação</label><input class="form-control" id="ob" name="observacao" maxlength="255" value="<?= h(CentralRepository::assinatura($id)['observacao'] ?? '') ?>"></div>
            </div>
            <button class="btn btn-c mt-3">Salvar assinatura</button>
        </form>
    </div>
    <div class="col-lg-6">
        <form method="post" class="c-card h-100">
            <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="dados"><input type="hidden" name="id" value="<?= $id ?>">
            <h2 class="h6 text-uppercase text-muted">Dados cadastrais</h2>
            <div class="row g-3">
                <div class="col-12"><label class="form-label" for="n">Nome</label><input class="form-control" id="n" name="nome" required maxlength="100" value="<?= h($empresa['nome']) ?>"></div>
                <div class="col-md-6"><label class="form-label" for="cj">CNPJ</label><input class="form-control" id="cj" name="cnpj" maxlength="18" value="<?= h($empresa['cnpj']) ?>"></div>
                <div class="col-md-6"><label class="form-label" for="tl">Telefone</label><input class="form-control" id="tl" name="telefone" maxlength="20" value="<?= h($empresa['telefone']) ?>"></div>
                <div class="col-12"><label class="form-label" for="em">E-mail de contato</label><input class="form-control" id="em" name="email_contato" type="email" maxlength="120" value="<?= h($empresa['email_contato']) ?>"></div>
            </div>
            <button class="btn btn-outline-secondary mt-3">Salvar dados</button>
        </form>
    </div>
</div>

<div class="c-card mt-3">
    <h2 class="h6 text-uppercase text-muted">Últimos registros da auditoria desta empresa</h2>
    <table class="table table-sm mb-0">
        <tbody>
        <?php foreach ($aud as $a): ?>
            <tr><td class="text-nowrap"><?= h(dataBr($a['data_hora'])) ?></td><td><?= h($a['admin_nome'] ?? '—') ?></td><td><code><?= h($a['acao']) ?></code></td><td><?= h($a['detalhe']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$aud): ?><tr><td class="text-muted">Nada registrado ainda.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/_layout_fim.php';
