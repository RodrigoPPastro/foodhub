<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
require_once __DIR__ . '/../../src/Services/EmpresaService.php';
CentralSessao::exigirLogin();
$tituloCentral = 'Nova empresa'; $ativoCentral = 'nova';

$erro = null;
$criada = null;
$v = $_POST ?? [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CentralSessao::exigirPostComCsrf();
    try {
        $criada = EmpresaService::criar($_POST, CentralSessao::adminId(), CentralSessao::ip());
    } catch (RegraNegocioException $e) {
        $erro = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Central] criar empresa: ' . $e->getMessage());
        $erro = 'Não foi possível criar a empresa. Tente novamente.';
    }
}
$planos = CentralRepository::planos(true);
$campo = fn(string $n) => h($v[$n] ?? '');
require __DIR__ . '/_layout.php';
?>
<h1 class="h3 mb-3">Nova empresa</h1>

<?php if ($criada): ?>
    <div class="c-card border border-success">
        <h2 class="h5 text-success">Empresa criada!</h2>
        <p>Entregue estes dados ao responsável. <strong>A senha só aparece agora</strong> — ela não fica guardada em lugar nenhum (só o hash).</p>
        <table class="table table-sm w-auto">
            <tr><th>Endereço de login</th><td><code>http://localhost/foodhub/public/login.php</code></td></tr>
            <tr><th>Login</th><td><code><?= h($criada['login']) ?></code></td></tr>
            <tr><th>Senha provisória</th><td><code><?= h($criada['senha']) ?></code></td></tr>
            <tr><th>Link de cadastro dos clientes</th><td><code>http://localhost/foodhub/public/cadastro.php?e=<?= h($criada['slug']) ?></code></td></tr>
        </table>
        <p class="mb-1"><strong>Respostas do 2FA</strong> (o sistema pergunta uma delas a cada login):</p>
        <ul>
            <?php foreach ($criada['respostas_2fa'] as $p => $r): ?><li><?= h($p) ?> → <code><?= h($r) ?></code></li><?php endforeach; ?>
        </ul>
        <p class="text-muted small">Peça para o responsável trocar a senha no primeiro acesso (menu do usuário → Alterar senha).</p>
        <a class="btn btn-c" href="empresa.php?id=<?= (int) $criada['id_empresa'] ?>">Abrir a empresa</a>
        <a class="btn btn-outline-secondary" href="empresa_nova.php">Cadastrar outra</a>
    </div>
<?php else: ?>
    <?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= h($erro) ?></div><?php endif; ?>
    <form method="post" class="c-card" autocomplete="off">
        <?= CentralSessao::campoCsrf() ?>
        <h2 class="h6 text-uppercase text-muted">Empresa</h2>
        <div class="row g-3 mb-4">
            <div class="col-md-6"><label class="form-label" for="nome">Nome do restaurante</label><input class="form-control" id="nome" name="nome" required maxlength="100" value="<?= $campo('nome') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="slug">Endereço (slug)</label><input class="form-control" id="slug" name="slug" maxlength="40" placeholder="gerado do nome" value="<?= $campo('slug') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="cnpj">CNPJ (opcional)</label><input class="form-control" id="cnpj" name="cnpj" maxlength="18" value="<?= $campo('cnpj') ?>"></div>
            <div class="col-md-4"><label class="form-label" for="plano">Plano</label>
                <select class="form-select" id="plano" name="plano" required>
                    <?php foreach ($planos as $p): ?><option value="<?= h($p['codigo']) ?>" <?= ($v['plano'] ?? '') === $p['codigo'] ? 'selected' : '' ?>><?= h($p['nome']) ?> — <?= h(brl($p['preco_mensal'])) ?>/mês</option><?php endforeach; ?>
                </select></div>
            <div class="col-md-8 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="mod" name="copiar_modelo" value="1" <?= !isset($_POST['nome']) || !empty($v['copiar_modelo']) ? 'checked' : '' ?>><label class="form-check-label" for="mod">Começar com cardápio, estoque e mesas de exemplo (a empresa edita depois)</label></div></div>
        </div>
        <h2 class="h6 text-uppercase text-muted">Responsável (será o Master da empresa)</h2>
        <div class="row g-3 mb-4">
            <div class="col-md-6"><label class="form-label" for="dn">Nome completo</label><input class="form-control" id="dn" name="dono_nome" required maxlength="80" value="<?= $campo('dono_nome') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="dc">CPF</label><input class="form-control" id="dc" name="dono_cpf" required maxlength="14" value="<?= $campo('dono_cpf') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="dt">Celular</label><input class="form-control" id="dt" name="dono_telefone" required maxlength="20" placeholder="(21) 99999-9999" value="<?= $campo('dono_telefone') ?>"></div>
            <div class="col-md-6"><label class="form-label" for="de">E-mail</label><input class="form-control" id="de" name="dono_email" type="email" required maxlength="120" value="<?= $campo('dono_email') ?>"></div>
        </div>
        <h2 class="h6 text-uppercase text-muted">Perguntas de segurança (2FA do responsável)</h2>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><label class="form-label" for="dm">Nome da mãe</label><input class="form-control" id="dm" name="dono_nome_materno" required maxlength="80" value="<?= $campo('dono_nome_materno') ?>"></div>
            <div class="col-md-4"><label class="form-label" for="dnasc">Data de nascimento</label><input class="form-control" id="dnasc" name="dono_nascimento" type="date" required value="<?= $campo('dono_nascimento') ?>"></div>
            <div class="col-md-4"><label class="form-label" for="dcep">CEP</label><input class="form-control" id="dcep" name="dono_cep" required maxlength="9" value="<?= $campo('dono_cep') ?>"></div>
        </div>
        <p class="text-muted small">O login (6 letras) e a senha provisória (8 letras) são gerados pelo sistema e mostrados uma única vez. O teste grátis dura <?= (int) EmpresaService::DIAS_TESTE ?> dias.</p>
        <button class="btn btn-c" type="submit">Criar empresa</button>
        <a class="btn btn-link" href="index.php">Cancelar</a>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/_layout_fim.php';
