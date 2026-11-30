<?php
/**
 * Controla a sessão do usuário autenticado (RNF06: perfil controlado via sessão).
 * Todo módulo do sistema (estoque, pedidos, financeiro etc.) deve usar esta
 * classe (ou o AuthGuard) para saber quem está logado e qual o perfil — nunca
 * ler/gravar $_SESSION diretamente fora daqui, pra evitar inconsistência.
 */

require_once __DIR__ . '/TenantContext.php';

class SessionService
{
    private const SESSION_TIMEOUT_SEGUNDOS = 1800; // 30 min de inatividade
    private const RECUPERACAO_TIMEOUT_SEGUNDOS = 300; // 5 min

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        self::checarExpiracaoPorInatividade();
        self::auditarSuporte();
    }

    /**
     * "Entrar como suporte": toda requisição que ALTERA dados (POST) feita pelo administrador da
     * plataforma dentro do sistema de uma empresa vai para a auditoria da Central, com o NOME DELE
     * (e não como se fosse o Master da loja). Só registra o que foi feito (página, ação e ids),
     * nunca o conteúdo enviado — assim senhas e dados pessoais não vão para o log.
     */
    public static function auditarSuporte(): void
    {
        $idAdmin = (int) ($_SESSION['suporte_admin_id'] ?? 0);
        if ($idAdmin <= 0 || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        try {
            $corpo = $_POST;
            if ($corpo === []) {
                $json = json_decode((string) file_get_contents('php://input'), true);
                $corpo = is_array($json) ? $json : [];
            }
            $partes = [basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''))];
            foreach ($corpo as $chave => $valor) {
                $chave = (string) $chave;
                if (is_scalar($valor) && ($chave === 'acao' || $chave === 'status' || $chave === 'canal' || strpos($chave, 'id_') === 0)) {
                    $partes[] = $chave . '=' . mb_substr((string) $valor, 0, 30);
                }
            }
            require_once __DIR__ . '/../Repositories/CentralRepository.php';
            CentralRepository::registrarAuditoria($idAdmin, (int) ($_SESSION['id_empresa'] ?? 0) ?: null, 'suporte_acao',
                implode(' ', $partes), $_SERVER['REMOTE_ADDR'] ?? null);
        } catch (Throwable $e) {
            error_log('[FoodHub] auditoria do suporte: ' . $e->getMessage());   // não derruba a tela
        }
    }

    /**
     * Chamado só depois que o 2FA foi validado com sucesso.
     */
    public static function autenticarUsuario(array $usuario): void
    {
        // Regenera o ID de sessão para evitar session fixation.
        session_regenerate_id(true);

        $_SESSION['id_empresa']     = (int) $usuario['id_empresa']; // multiempresa: só vem do banco, nunca do navegador
        $_SESSION['usuario_id']     = $usuario['id_usuario'];
        $_SESSION['usuario_nome']   = $usuario['nome_completo'];
        $_SESSION['usuario_login']  = $usuario['login'];
        $_SESSION['usuario_perfil'] = $usuario['perfil']; // 'master' | 'comum'
        $_SESSION['ultimo_acesso']  = time();
    }

    /**
     * Fixa a empresa da sessão (login e recuperação de senha, ainda antes de o usuário
     * estar autenticado). O valor vem da linha do usuário no banco, nunca de formulário.
     */
    public static function definirEmpresa(int $idEmpresa): void
    {
        $_SESSION['id_empresa'] = $idEmpresa;
    }

    /**
     * Telas públicas (cadastro do cliente): descobre a empresa pelo identificador público (slug)
     * do link do restaurante. Nunca troca a empresa de quem já está logado.
     * @return array|null a empresa ativa, ou null se o link for inválido
     */
    public static function resolverEmpresaPublica(?string $slug): ?array
    {
        if (isset($_SESSION['usuario_id'])) {
            return null;
        }
        $slug = strtolower(trim((string) $slug));
        if ($slug === '' || !preg_match('/^[a-z0-9-]{2,40}$/', $slug)) {
            return null;
        }
        require_once __DIR__ . '/../Repositories/EmpresaRepository.php';
        $empresa = EmpresaRepository::buscarPorSlug($slug);
        if ($empresa === null || $empresa['status'] !== 'ativa') {
            return null;
        }
        self::definirEmpresa((int) $empresa['id_empresa']);
        return $empresa;
    }

    public static function empresaIdAtual(): ?int
    {
        return isset($_SESSION['id_empresa']) ? (int) $_SESSION['id_empresa'] : null;
    }

    public static function estaAutenticado(): bool
    {
        if (!isset($_SESSION['usuario_id'])) {
            return false;
        }
        // Empresa suspensa/cancelada derruba a sessão (conferido a cada 60 s para não pesar).
        if (!self::empresaOperacional()) {
            self::logout();
            return false;
        }
        return true;
    }

    private static function empresaOperacional(): bool
    {
        $agora = time();
        if (($_SESSION['empresa_checada_em'] ?? 0) > $agora - 60) {
            return true;
        }
        require_once __DIR__ . '/../Repositories/EmpresaRepository.php';
        $empresa = EmpresaRepository::buscar((int) ($_SESSION['id_empresa'] ?? 0));
        if ($empresa === null || $empresa['status'] !== 'ativa') {
            return false;
        }
        $_SESSION['empresa_checada_em'] = $agora;
        return true;
    }

    public static function perfilAtual(): ?string
    {
        return $_SESSION['usuario_perfil'] ?? null;
    }

    public static function usuarioIdAtual(): ?int
    {
        return $_SESSION['usuario_id'] ?? null;
    }

    public static function nomeUsuarioAtual(): ?string
    {
        return $_SESSION['usuario_nome'] ?? null;
    }

    public static function ehMaster(): bool
    {
        return self::perfilAtual() === 'master';
    }

    /**
     * Estado temporário do 2FA. Nunca armazena a resposta nem seu hash.
     */
    public static function iniciar2faPendente(int $idUsuario, int $id2fa, string $pergunta): void
    {
        $_SESSION['2fa_pendente'] = [
            'id_usuario' => $idUsuario,
            'id_2fa' => $id2fa,
            'pergunta' => $pergunta,
            'tentativas' => 0,
        ];
    }

    public static function dados2faPendente(): ?array
    {
        return $_SESSION['2fa_pendente'] ?? null;
    }

    public static function incrementarTentativas2fa(): int
    {
        if (!isset($_SESSION['2fa_pendente']['tentativas'])) {
            return 0;
        }

        $_SESSION['2fa_pendente']['tentativas']++;
        return (int) $_SESSION['2fa_pendente']['tentativas'];
    }

    public static function limpar2faPendente(): void
    {
        unset($_SESSION['2fa_pendente']);
    }

    /**
     * Estado temporário da recuperação de senha.
     *
     * A resposta da pergunta (nem seu hash) nunca é armazenada na sessão.
     * A sessão guarda apenas os dados necessários para continuar o fluxo.
     */
    public static function iniciarRecuperacaoPendente(
        int $idUsuario,
        int $id2fa,
        string $pergunta
    ): void {
        $_SESSION['recuperacao_pendente'] = [
            'id_usuario' => $idUsuario,
            'id_2fa' => $id2fa,
            'pergunta' => $pergunta,
            'tentativas' => 0,
        ];

        // Garante que uma autorização anterior não seja reutilizada.
        unset($_SESSION['recuperacao_autorizada']);
    }

    public static function dadosRecuperacaoPendente(): ?array
    {
        return $_SESSION['recuperacao_pendente'] ?? null;
    }

    public static function incrementarTentativasRecuperacao(): int
    {
        if (!isset($_SESSION['recuperacao_pendente']['tentativas'])) {
            return 0;
        }

        $_SESSION['recuperacao_pendente']['tentativas']++;

        return (int) $_SESSION['recuperacao_pendente']['tentativas'];
    }

    /**
     * Autoriza temporariamente a redefinição da senha por 5 minutos.
     */
    public static function autorizarRecuperacao(int $idUsuario): void
    {
        $_SESSION['recuperacao_autorizada'] = [
            'id_usuario' => $idUsuario,
            'expira_em' => time() + self::RECUPERACAO_TIMEOUT_SEGUNDOS,
        ];

        unset($_SESSION['recuperacao_pendente']);
    }

    public static function recuperacaoAutorizada(): ?array
    {
        $autorizacao = $_SESSION['recuperacao_autorizada'] ?? null;

        if ($autorizacao === null) {
            return null;
        }

        if (
            !isset($autorizacao['id_usuario'], $autorizacao['expira_em'])
            || $autorizacao['expira_em'] < time()
        ) {
            unset($_SESSION['recuperacao_autorizada']);

            return null;
        }

        return $autorizacao;
    }

    public static function limparRecuperacao(): void
    {
        unset(
            $_SESSION['recuperacao_pendente'],
            $_SESSION['recuperacao_autorizada']
        );
    }

    public static function logout(): void
    {
        TenantContext::limpar();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie('PHPSESSID', '', time() - 42000, $params['path'], $params['domain']);
        }
        session_destroy();
    }

    private static function checarExpiracaoPorInatividade(): void
    {
        if (isset($_SESSION['ultimo_acesso'])
            && (time() - $_SESSION['ultimo_acesso']) > self::SESSION_TIMEOUT_SEGUNDOS
        ) {
            self::logout();
            return;
        }
        $_SESSION['ultimo_acesso'] = time();
    }

    /**
     * Flash messages: sobrevivem só até o próximo request (ideal pra mostrar
     * erro de formulário depois de um redirect, sem usar alert() nativo).
     */
    public static function setFlash(string $chave, $valor): void
    {
        $_SESSION['flash'][$chave] = $valor;
    }

    public static function getFlash(string $chave)
    {
        $valor = $_SESSION['flash'][$chave] ?? null;
        unset($_SESSION['flash'][$chave]);
        return $valor;
    }
}
