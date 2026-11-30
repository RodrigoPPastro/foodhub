<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
require_once __DIR__ . '/../../src/Services/EmpresaService.php';
CentralSessao::exigirLogin();

/** Limite vazio = ilimitado. */
$lim = function ($v): ?int {
    $v = trim((string) $v);
    if ($v === '') { return null; }
    if (!ctype_digit($v) || (int) $v > 100000) { throw new RegraNegocioException('Limites devem ser números inteiros (ou vazio para ilimitado).'); }
    return (int) $v;
};
$preco = function ($v): string {
    $v = str_replace(',', '.', trim((string) $v));
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > 99999) { throw new RegraNegocioException('Preço inválido.'); }
    return number_format((float) $v, 2, '.', '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CentralSessao::exigirPostComCsrf();
    try {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        if ($nome === '' || mb_strlen($nome) > 60) { throw new RegraNegocioException('Informe o nome do plano (até 60 caracteres).'); }
        if (($_POST['acao'] ?? '') === 'novo') {
            $codigo = EmpresaService::gerarSlug($nome);
            if ($codigo === '' || CentralRepository::planoPorCodigo($codigo)) { throw new RegraNegocioException('Já existe um plano com esse nome.'); }
            $idp = CentralRepository::inserirPlano($codigo, $nome, $preco($_POST['preco_mensal'] ?? 0), $lim($_POST['limite_funcionarios'] ?? ''), $lim($_POST['limite_mesas'] ?? ''));
            CentralSessao::auditar(null, 'plano_criado', $nome);
            CentralSessao::flash('ok', 'Plano criado.');
        } else {
            $idp = (int) ($_POST['id_plano'] ?? 0);
            if (CentralRepository::plano($idp) === null) { throw new RegraNegocioException('Plano não encontrado.'); }
            CentralRepository::atualizarPlano($idp, $nome, $preco($_POST['preco_mensal'] ?? 0), $lim($_POST['limite_funcionarios'] ?? ''), $lim($_POST['limite_mesas'] ?? ''), !empty($_POST['ativo']));
            CentralSessao::auditar(null, 'plano_editado', $nome);
            CentralSessao::flash('ok', 'Plano atualizado.');
        }
    } catch (RegraNegocioException $e) {
        CentralSessao::flash('erro', $e->getMessage());
    }
    header('Location: planos.php');
    exit;
}

$tituloCentral = 'Planos'; $ativoCentral = 'planos';
$planos = CentralRepository::planos();
require __DIR__ . '/_layout.php';
?>
<h1 class="h3 mb-1">Planos</h1>
<p class="text-muted">Valores e limites de exemplo — ajuste ao que você for vender. Limite vazio = ilimitado. Mudar o preço de um plano não altera a mensalidade já combinada com cada empresa.</p>
<div class="c-card p-0 table-responsive mb-4">
<table class="table align-middle mb-0">
    <thead><tr><th>Plano</th><th>Preço/mês (R$)</th><th>Máx. funcionários</th><th>Máx. mesas</th><th>Ativo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($planos as $p): ?>
        <form method="post"><?= CentralSessao::campoCsrf() ?><input type="hidden" name="id_plano" value="<?= (int) $p['id_plano'] ?>">
        <tr>
            <td><input class="form-control form-control-sm" name="nome" value="<?= h($p['nome']) ?>" maxlength="60" aria-label="Nome"></td>
            <td><input class="form-control form-control-sm" name="preco_mensal" value="<?= h(number_format((float) $p['preco_mensal'], 2, ',', '')) ?>" aria-label="Preço"></td>
            <td><input class="form-control form-control-sm" name="limite_funcionarios" value="<?= h($p['limite_funcionarios']) ?>" placeholder="ilimitado" aria-label="Máx. funcionários"></td>
            <td><input class="form-control form-control-sm" name="limite_mesas" value="<?= h($p['limite_mesas']) ?>" placeholder="ilimitado" aria-label="Máx. mesas"></td>
            <td><input class="form-check-input" type="checkbox" name="ativo" value="1" <?= (int) $p['ativo'] ? 'checked' : '' ?> aria-label="Ativo"></td>
            <td><button class="btn btn-sm btn-outline-secondary">Salvar</button></td>
        </tr></form>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<form method="post" class="c-card">
    <?= CentralSessao::campoCsrf() ?><input type="hidden" name="acao" value="novo">
    <h2 class="h6 text-uppercase text-muted">Novo plano</h2>
    <div class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label" for="pn">Nome</label><input class="form-control" id="pn" name="nome" required maxlength="60"></div>
        <div class="col-md-2"><label class="form-label" for="pp">Preço/mês</label><input class="form-control" id="pp" name="preco_mensal" required></div>
        <div class="col-md-2"><label class="form-label" for="pf">Máx. funcionários</label><input class="form-control" id="pf" name="limite_funcionarios" placeholder="ilimitado"></div>
        <div class="col-md-2"><label class="form-label" for="pm">Máx. mesas</label><input class="form-control" id="pm" name="limite_mesas" placeholder="ilimitado"></div>
        <div class="col-auto"><button class="btn btn-c">Criar plano</button></div>
    </div>
</form>
<?php require __DIR__ . '/_layout_fim.php';
