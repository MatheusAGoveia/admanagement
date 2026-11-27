<?php

namespace GlpiPlugin\Admanagement;

use Glpi\Exception\Http\AccessDeniedHttpException;

use Glpi\Security\ReAuth\ReAuthManager;

use Plugin;

use Profile;

use Session;

/**

 * Autoriza cada função no contexto de sessão e entidade do GLPI.

 */

final class AcessoGlpi {

    /**

     * Exige capacidade nativa de administrar perfis e alterar configurações globais.

     */

    public static function podeConfigurar(): bool {

        // Login, plugin ativo e interface central são condições anteriores aos direitos.

        if (!self::sessaoCentralValida()) {

            return false;

        }

        $perfil_id = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);

        // A identificação nativa funciona também quando o perfil foi renomeado.

        return self::perfilSuperAdmin($perfil_id)

            && Session::haveRight('config', UPDATE);

    }

    private static function perfilSuperAdmin(int $perfil_id): bool {
        return in_array($perfil_id, array_map('intval', Profile::getSuperAdminProfilesId()), true);
    }

    /**

     * Protege a configuração mesmo durante recuperação de um documento inválido.

     */

    public static function exigirConfiguracao(): void {

        Session::checkLoginUser();

        // Direito operacional de supervisão não permite configurar o plugin.

        if (!self::podeConfigurar()) {

            throw new AccessDeniedHttpException('Você não tem permissão para configurar o ADManagement.');

        }

        // O GLPI 12 exige identidade recente para catálogos sensíveis, como grupos e perfis.
        // A reautenticação confirma o administrador; não concede direitos nem aprova solicitações.

        ReAuthManager::getInstance()->checkReAuthenticationOrRedirect();

    }

    public static function podeAcessar(): bool {
        return self::podeUsar('solicitacoes');
    }

    public static function podeOperarLotes(): bool {
        return self::podeUsar('lotes');
    }

    public static function podeProrrogarConta(): bool {
        return self::contextoDaProrrogacao() !== null;
    }

    public static function contextoDaProrrogacao(): ?array {
        $contexto = self::contextoNativoValido();
        if ($contexto !== null && (self::perfilSuperAdmin($contexto['perfil_id']) || ConfiguracaoDaProrrogacao::permite($contexto))) {
            return $contexto;
        }
        return null;
    }

    public static function funcoesAtivas(): array {
        return self::contextoComPermissoes()['funcoes'] ?? [];
    }

    public static function podeUsar(string $funcao): bool {
        return isset(self::funcoesAtivas()[$funcao]);
    }

    public static function exigirAdministracaoDaFuncao(string $funcao): void {
        Session::checkLoginUser();
        if (!in_array($funcao, PermissoesDaFerramenta::CONFIGURACOES, true) || !self::podeUsar($funcao)) {
            throw new AccessDeniedHttpException('Você não tem acesso a esta configuração do ADManagement.');
        }
        ReAuthManager::getInstance()->checkReAuthenticationOrRedirect();
    }

    private static function contextoNativoValido(): ?array {
        if (!self::sessaoCentralValida() || !isset($_SESSION['glpiactive_entity'])
            || !Session::haveAccessToEntity(Session::getActiveEntity())) {
            return null;
        }
        try {
            return self::montarContextoNativo();
        } catch (\DomainException | \InvalidArgumentException) {
            return null;
        }
    }

    private static function contextoComPermissoes(): ?array {
        $contexto = self::contextoNativoValido();
        if ($contexto === null) {
            return null;
        }
        $rotulos = PermissoesDaFerramenta::rotulos();
        $politica = null;
        if ($contexto['super_administrador']) {
            $contexto['visibilidade'] = PoliticaDeVisibilidade::resolver($contexto, []);
            $contexto['assinatura_visibilidade'] = ConfiguracaoDeVisibilidade::assinatura(null);
            $contexto['funcoes'] = array_fill_keys(array_keys($rotulos), true);
            // Operar lotes continua sujeito ao direito próprio ou à concessão específica.
            if (!Session::haveRight(PerfilDaFerramenta::DIREITO_LOTES, UPDATE)
                && !isset(PermissoesDaFerramenta::regrasDoUsuario($contexto)['concedidas']['lotes'])) {
                unset($contexto['funcoes']['lotes']);
            }
            return $contexto;
        }
        $mapa_valido = true;
        try {
            $politica = ConfiguracaoDeVisibilidade::consultar();
        } catch (\DomainException | \InvalidArgumentException) {
            $mapa_valido = false;
        }
        $mapa = $politica ?? ConfiguracaoDeVisibilidade::vazia();
        $visibilidade = PoliticaDeVisibilidade::resolver($contexto, $mapa);
        $legado = $mapa_valido && $visibilidade['papel'] !== 'negado';
        // Concessão individual sem direito antigo usa a mesma fila de atribuições pessoais.
        if ($mapa_valido && !$legado && !$contexto['direitos_perfil']['administrar_setores']) {
            $pessoal = $contexto;
            $pessoal['direitos_perfil']['operar'] = true;
            $visibilidade = PoliticaDeVisibilidade::resolver($pessoal, $mapa);
        }

        $regras = PermissoesDaFerramenta::regrasDoUsuario($contexto);
        $funcoes = [];
        foreach ($rotulos as $funcao => $rotulo) {
            if ($funcao === 'prorrogacao') {
                if (self::perfilSuperAdmin($contexto['perfil_id']) || ConfiguracaoDaProrrogacao::permite($contexto)) {
                    $funcoes[$funcao] = true;
                }
                continue;
            }
            $independente = $funcao === 'lotes' || in_array($funcao, PermissoesDaFerramenta::CONFIGURACOES, true);
            if (!$independente && (!$mapa_valido || $visibilidade['papel'] === 'negado')) {
                continue;
            }
            // Quem pode editar endpoints e credenciais também precisa do direito nativo de configuração.
            if ($funcao === 'config_ldap' && !Session::haveRight('config', UPDATE)) {
                continue;
            }
            $padrao = match ($funcao) {
                'config_setores', 'config_ldap', 'testar_ldap' => false,
                'lotes' => $legado && Session::haveRight(PerfilDaFerramenta::DIREITO_LOTES, UPDATE),
                default => $legado,
            };
            if (isset($regras['concedidas'][$funcao]) || ($padrao && !isset($regras['restritas'][$funcao]))) {
                $funcoes[$funcao] = true;
            }
        }
        $contexto['visibilidade'] = $visibilidade;
        $contexto['assinatura_visibilidade'] = ConfiguracaoDeVisibilidade::assinatura($politica);
        $contexto['funcoes'] = $funcoes;
        return $contexto;
    }

    public static function obterContextoDoTecnico(string $funcao = 'solicitacoes'): array {
        Session::checkLoginUser();
        $contexto = self::contextoComPermissoes();
        if (!isset($contexto['funcoes'][$funcao])) {
            if ($funcao === 'solicitacoes') {
                RepositorioDeRascunhos::invalidarTodosDaSessao();
            }
            throw new AccessDeniedHttpException('Você não tem acesso a esta função do ADManagement.');
        }
        RepositorioDeRascunhos::conferirContexto($contexto);
        return $contexto;
    }

    /**

     * Confere os requisitos comuns sem depender de dados enviados pelo navegador.

     */

    private static function sessaoCentralValida(): bool {

        return Plugin::isPluginActive('admanagement')

            && (bool) Session::getLoginUserID()

            && Session::getCurrentInterface() === 'central'

            && (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0) > 0;

    }

    /**

     * Usa o retrato oficial da sessão para evitar reconstruir a identidade por seletores HTTP.

     */

    private static function montarContextoNativo(): array {

        $sessao = Session::getCurrentSessionInfo();

        // Uma sessão incompleta não pode receber direitos por valores padrão.

        if ($sessao === null) {

            throw new \InvalidArgumentException('A sessão GLPI não está autenticada.');

        }

        $entidades = [];

        // A seleção nativa contém somente entidades escolhidas no contexto atual do GLPI.

        foreach ($sessao->getActiveEntitiesIds() as $id) {

            $entidade_id = self::normalizarEntidade($id);

            // A política própria nunca amplia os direitos nativos de entidade.

            if (Session::haveAccessToEntity($entidade_id)) {

                $entidades[] = $entidade_id;

            }

        }

        $contexto = [

            'tecnico_id' => $sessao->getUserId(),

            'perfil_id' => $sessao->getProfileId(),

            'grupos_ids' => [],

            'entidade_id' => $sessao->getCurrentEntityId(),

            'entidade_ativa_id' => $sessao->getCurrentEntityId(),

            'entidades_ativas_ids' => array_values(array_unique($entidades)),

            'super_administrador' => self::podeConfigurar(),

            'direitos_perfil' => [

                'operar' => (bool) Session::haveRight(PerfilDaFerramenta::DIREITO, READ),

                'administrar_setores' => (bool) Session::haveRight(PerfilDaFerramenta::DIREITO, UPDATE),

            ],

        ];

        // Valida também os tipos retornados pela sessão antes de construir consultas.

        if (!PoliticaDeVisibilidade::contextoValido($contexto)) {

            throw new \InvalidArgumentException('O contexto ativo do GLPI está inválido.');

        }

        return $contexto;

    }

    /**

     * Aceita somente identificadores decimais inteiros, incluindo a entidade raiz.

     */

    private static function normalizarEntidade(mixed $valor): int {

        // O iterador do GLPI pode fornecer os identificadores como texto decimal.

        if ((!is_int($valor) && (!is_string($valor) || !preg_match('/^(0|[1-9][0-9]*)$/D', $valor))) || filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {

            throw new \InvalidArgumentException('A seleção nativa de entidades está inválida.');

        }

        return (int) $valor;

    }

    /**

     * Protege URLs diretas e invalida resumos quando o perfil perde acesso.

     */

    public static function exigirAcesso(): void {

        Session::checkLoginUser();

        // Esconder menus não basta: a requisição também precisa ser interrompida.

        if (self::funcoesAtivas() === []) {

            RepositorioDeRascunhos::invalidarTodosDaSessao();

            throw new AccessDeniedHttpException('Acesso não autorizado ao ADManagement.');

        }

    }

}

