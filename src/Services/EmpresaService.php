<?php

require_once __DIR__ . '/../Repositories/CentralRepository.php';
require_once __DIR__ . '/../Repositories/EmpresaRepository.php';
require_once __DIR__ . '/../Repositories/UsuarioRepository.php';
require_once __DIR__ . '/../Repositories/Autenticacao2FARepository.php';
require_once __DIR__ . '/../Repositories/Transacao.php';
require_once __DIR__ . '/PasswordService.php';
require_once __DIR__ . '/ValidationService.php';
require_once __DIR__ . '/RegraNegocioException.php';

/** Regras da Central para criar e gerir empresas (clientes do SaaS). */
class EmpresaService
{
    public const DIAS_TESTE = 14;
    public const STATUS_ASSINATURA = ['teste', 'ativa', 'inadimplente', 'cancelada'];
    public const STATUS_EMPRESA = ['ativa', 'suspensa', 'cancelada'];
    private const EMPRESA_MODELO = 1;     // cardápio de exemplo é copiado dela

    public static function gerarSlug(string $nome): string
    {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) ?: $nome;
        $t = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $t));
        return trim(substr(trim($t, '-'), 0, 40), '-');
    }

    /**
     * Cria a empresa, o Master dela (com login/senha provisórios e as 3 respostas do 2FA),
     * a assinatura e, se pedido, o cardápio/mesas de exemplo. Tudo numa transação.
     * @return array{id_empresa:int,login:string,senha:string,respostas_2fa:array}
     */
    public static function criar(array $e, int $idAdmin, ?string $ip = null): array
    {
        $nome = trim((string) ($e['nome'] ?? ''));
        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 100) {
            throw new RegraNegocioException('Informe o nome da empresa (3 a 100 caracteres).');
        }
        $slug = self::gerarSlug((string) (($e['slug'] ?? '') !== '' ? $e['slug'] : $nome));
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $slug)) {
            throw new RegraNegocioException('O endereço (slug) deve ter 2 a 40 letras minúsculas, números ou hífen.');
        }
        if (EmpresaRepository::slugExiste($slug)) {
            throw new RegraNegocioException('Já existe uma empresa com o endereço "' . $slug . '". Escolha outro.');
        }
        $plano = CentralRepository::planoPorCodigo((string) ($e['plano'] ?? ''));
        if ($plano === null || !(int) $plano['ativo']) {
            throw new RegraNegocioException('Escolha um plano válido.');
        }

        // Dono (Master da empresa)
        $dono = trim((string) ($e['dono_nome'] ?? ''));
        if (mb_strlen($dono) < 3 || mb_strlen($dono) > 80) {
            throw new RegraNegocioException('Informe o nome do responsável (3 a 80 caracteres).');
        }
        $cpf = preg_replace('/\D/', '', (string) ($e['dono_cpf'] ?? ''));
        if (!ValidationService::validarCPF($cpf)) {
            throw new RegraNegocioException('CPF do responsável inválido.');
        }
        $email = trim((string) ($e['dono_email'] ?? ''));
        if (!ValidationService::validarEmail($email)) {
            throw new RegraNegocioException('E-mail do responsável inválido.');
        }
        $tel = ValidationService::normalizarTelefone((string) ($e['dono_telefone'] ?? ''));
        if ($tel === null) {
            throw new RegraNegocioException('Telefone do responsável inválido (DDD + número).');
        }
        $mae = trim((string) ($e['dono_nome_materno'] ?? ''));
        $nasc = (string) ($e['dono_nascimento'] ?? '');
        $cep = preg_replace('/\D/', '', (string) ($e['dono_cep'] ?? ''));
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $nasc);
        if ($mae === '' || $dt === false || $dt->format('Y-m-d') !== $nasc || strlen($cep) !== 8) {
            throw new RegraNegocioException('Para o 2FA do responsável: informe o nome da mãe, a data de nascimento e o CEP (8 dígitos).');
        }
        $cnpj = preg_replace('/\D/', '', (string) ($e['cnpj'] ?? ''));
        if ($cnpj !== '' && strlen($cnpj) !== 14) {
            throw new RegraNegocioException('CNPJ deve ter 14 dígitos (ou deixe em branco).');
        }

        $login = self::gerarLogin();
        $senha = self::gerarSenha();
        $respostas = [
            'Qual o nome da sua mãe?'        => $mae,
            'Qual a data do seu nascimento?' => $dt->format('d/m/Y'),
            'Qual o CEP do seu endereço?'    => $cep,
        ];

        try {
            $idEmpresa = Transacao::executar(function () use ($nome, $slug, $cnpj, $email, $tel, $plano, $dono, $cpf, $nasc, $mae, $login, $senha, $respostas, $e, $idAdmin, $ip) {
            $idEmpresa = EmpresaRepository::inserir(['nome' => $nome, 'slug' => $slug, 'cnpj' => $cnpj ?: null, 'email_contato' => $email, 'telefone' => $tel]);

            TenantContext::definir($idEmpresa);   // o Master nasce já dentro da empresa
            $idUsuario = UsuarioRepository::criar([
                'nome_completo' => $dono, 'data_nascimento' => $nasc, 'sexo' => 'Não informado', 'nome_materno' => $mae,
                'cpf' => $cpf, 'email' => $email, 'telefone_celular' => $tel, 'telefone_fixo' => null,
                'endereco_completo' => $nome, 'login' => $login, 'senha_hash' => PasswordService::hash($senha),
            ]);
            Database::getConnection()->prepare("UPDATE usuario SET perfil = 'master' WHERE id_usuario = :i AND id_empresa = :e")
                ->execute(['i' => $idUsuario, 'e' => $idEmpresa]);
            $hashes = [];
            foreach ($respostas as $pergunta => $resp) {
                $hashes[$pergunta] = PasswordService::hash(PasswordService::normalizarResposta($resp));
            }
            Autenticacao2FARepository::salvarRespostas($idUsuario, $hashes);

            $valor = (string) $plano['preco_mensal'];
            CentralRepository::salvarAssinatura($idEmpresa, (int) $plano['id_plano'], 'teste', $valor,
                (new DateTimeImmutable('today'))->modify('+' . self::DIAS_TESTE . ' days')->format('Y-m-d'), 'Período de teste');

            if (!empty($e['copiar_modelo'])) {
                self::copiarModelo($idEmpresa);
            }
            CentralRepository::registrarAuditoria($idAdmin, $idEmpresa, 'empresa_criada', $nome . ' (' . $slug . ') — plano ' . $plano['nome'], $ip);
            return $idEmpresa;
            });
        } finally {
            TenantContext::limpar();   // nunca deixa a empresa recém-criada "ativa" no processo
        }

        return ['id_empresa' => $idEmpresa, 'login' => $login, 'senha' => $senha, 'respostas_2fa' => $respostas, 'slug' => $slug];
    }

    /** Copia mesas, categorias, insumos, produtos e ficha técnica da empresa-modelo (a demo) para a nova. */
    public static function copiarModelo(int $destino): void
    {
        $pdo = Database::getConnection();
        $o = self::EMPRESA_MODELO;
        // PDO sem emulação não aceita o mesmo :nome duas vezes nem parâmetro sobrando: cada consulta usa :d, :d2 e :o conforme precisa.
        $ex = function (string $sql) use ($pdo, $destino, $o) {
            $todos = ['d' => $destino, 'd2' => $destino, 'o' => $o, 'o2' => $o];
            $usados = array_filter($todos, fn($k) => preg_match('/:' . $k . '\b/', $sql) === 1, ARRAY_FILTER_USE_KEY);
            $pdo->prepare($sql)->execute($usados);
        };
        $ex('INSERT INTO mesa (id_empresa, numero, capacidade) SELECT :d, numero, capacidade FROM mesa WHERE id_empresa = :o');
        $ex('INSERT INTO categoria (id_empresa, nome, descricao) SELECT :d, nome, descricao FROM categoria WHERE id_empresa = :o');
        $ex('INSERT INTO insumo (id_empresa, nome, unidade_medida, estoque_atual, estoque_minimo, custo_unitario)
             SELECT :d, nome, unidade_medida, estoque_atual, estoque_minimo, custo_unitario FROM insumo WHERE id_empresa = :o');
        $ex('INSERT INTO produto (id_empresa, id_categoria, nome, descricao, preco_venda, ativo, setor_preparo)
             SELECT :d, cn.id_categoria, p.nome, p.descricao, p.preco_venda, p.ativo, p.setor_preparo
             FROM produto p
             INNER JOIN categoria co ON co.id_categoria = p.id_categoria
             INNER JOIN categoria cn ON cn.nome = co.nome AND cn.id_empresa = :d2
             WHERE p.id_empresa = :o');
        $ex('INSERT INTO produto_insumo (id_produto, id_insumo, quantidade_utilizada)
             SELECT pn.id_produto, inn.id_insumo, pi.quantidade_utilizada
             FROM produto_insumo pi
             INNER JOIN produto po ON po.id_produto = pi.id_produto AND po.id_empresa = :o
             INNER JOIN insumo io ON io.id_insumo = pi.id_insumo
             INNER JOIN produto pn ON pn.nome = po.nome AND pn.id_empresa = :d
             INNER JOIN insumo inn ON inn.nome = io.nome AND inn.id_empresa = :d2
             WHERE io.id_empresa = :o2');
    }

    public static function alterarStatus(int $idEmpresa, string $status, int $idAdmin, ?string $ip = null): void
    {
        if (!in_array($status, self::STATUS_EMPRESA, true)) {
            throw new RegraNegocioException('Situação inválida.');
        }
        $emp = EmpresaRepository::buscar($idEmpresa);
        if ($emp === null) {
            throw new RegraNegocioException('Empresa não encontrada.');
        }
        CentralRepository::atualizarStatusEmpresa($idEmpresa, $status);
        CentralRepository::registrarAuditoria($idAdmin, $idEmpresa, 'empresa_status', $emp['status'] . ' → ' . $status, $ip);
    }

    public static function atualizarAssinatura(int $idEmpresa, array $e, int $idAdmin, ?string $ip = null): void
    {
        $plano = CentralRepository::plano((int) ($e['id_plano'] ?? 0));
        if ($plano === null) {
            throw new RegraNegocioException('Plano inválido.');
        }
        $status = (string) ($e['status'] ?? '');
        if (!in_array($status, self::STATUS_ASSINATURA, true)) {
            throw new RegraNegocioException('Situação da assinatura inválida.');
        }
        $valor = str_replace(',', '.', trim((string) ($e['valor_mensal'] ?? '0')));
        if (!is_numeric($valor) || (float) $valor < 0 || (float) $valor > 99999) {
            throw new RegraNegocioException('Valor mensal inválido.');
        }
        $venc = trim((string) ($e['data_vencimento'] ?? ''));
        if ($venc !== '') {
            $d = DateTimeImmutable::createFromFormat('Y-m-d', $venc);
            if ($d === false || $d->format('Y-m-d') !== $venc) {
                throw new RegraNegocioException('Data de vencimento inválida.');
            }
        }
        if (EmpresaRepository::buscar($idEmpresa) === null) {
            throw new RegraNegocioException('Empresa não encontrada.');
        }
        $obs = trim((string) ($e['observacao'] ?? ''));
        $antes = CentralRepository::assinatura($idEmpresa);
        CentralRepository::salvarAssinatura($idEmpresa, (int) $plano['id_plano'], $status, number_format((float) $valor, 2, '.', ''), $venc !== '' ? $venc : null, $obs !== '' ? mb_substr($obs, 0, 255) : null);
        CentralRepository::registrarAuditoria($idAdmin, $idEmpresa, 'assinatura',
            sprintf('plano %s, %s, R$ %s%s', $plano['nome'], $status, number_format((float) $valor, 2, ',', '.'), $antes ? ' (antes: ' . $antes['status'] . ')' : ''), $ip);
    }

    public static function atualizarDados(int $idEmpresa, array $e, int $idAdmin, ?string $ip = null): void
    {
        $nome = trim((string) ($e['nome'] ?? ''));
        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 100) {
            throw new RegraNegocioException('Informe o nome da empresa (3 a 100 caracteres).');
        }
        $email = trim((string) ($e['email_contato'] ?? ''));
        if ($email !== '' && !ValidationService::validarEmail($email)) {
            throw new RegraNegocioException('E-mail de contato inválido.');
        }
        $cnpj = preg_replace('/\D/', '', (string) ($e['cnpj'] ?? ''));
        if ($cnpj !== '' && strlen($cnpj) !== 14) {
            throw new RegraNegocioException('CNPJ deve ter 14 dígitos (ou deixe em branco).');
        }
        $tel = trim((string) ($e['telefone'] ?? ''));
        $telN = $tel === '' ? null : ValidationService::normalizarTelefone($tel);
        if ($tel !== '' && $telN === null) {
            throw new RegraNegocioException('Telefone inválido (DDD + número).');
        }
        if (EmpresaRepository::buscar($idEmpresa) === null) {
            throw new RegraNegocioException('Empresa não encontrada.');
        }
        CentralRepository::atualizarDadosEmpresa($idEmpresa, ['nome' => $nome, 'cnpj' => $cnpj ?: null, 'email_contato' => $email ?: null, 'telefone' => $telN]);
        CentralRepository::registrarAuditoria($idAdmin, $idEmpresa, 'empresa_dados', 'Dados cadastrais atualizados', $ip);
    }

    private static function gerarLogin(): string
    {
        do {
            $l = '';
            for ($i = 0; $i < 6; $i++) {
                $l .= chr(random_int(97, 122));
            }
        } while (CentralRepository::loginExiste($l));
        return $l;
    }

    private static function gerarSenha(): string
    {
        $s = '';
        for ($i = 0; $i < 8; $i++) {
            $s .= chr(random_int(0, 1) ? random_int(97, 122) : random_int(65, 90));
        }
        return $s;
    }
}
