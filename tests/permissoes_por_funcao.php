<?php
namespace Glpi\Exception\Http { class AccessDeniedHttpException extends \RuntimeException {} }
namespace Glpi\Exception { class RedirectException extends \RuntimeException {} }
namespace Glpi\Exception\Database { class StatementException extends \RuntimeException {} }
namespace Glpi\Security\ReAuth {
    class ReAuthManager {
        public static function getInstance() { return new self(); }
        public function checkReAuthenticationOrRedirect() {}
    }
}
namespace GlpiPlugin\Admanagement {
    class ConsultaDeChamados {
        public function __construct($db) {}
        public function consultar($id, $ctx) { return ['entities_id' => 0]; }
    }
    class LeitorDoFormmanager {
        public function __construct($db) {}
        public function listarFormularios($ids) { return []; }
    }
    class ExecucaoDoDiretorio {
        public static function doChamado($id, $ctx) { return []; }
    }
    class ImportadorDaSolicitacao {
        public static string $servico = 'criacao';
        public static function importar($chamado, $origens, $ctx) { return ['tipo' => self::$servico]; }
    }
}
namespace {
    use GlpiPlugin\Admanagement\AcessoGlpi;
    use GlpiPlugin\Admanagement\ApresentacaoDasPermissoes;
    use GlpiPlugin\Admanagement\ConfiguracaoDaProrrogacao as Permissao;
    use GlpiPlugin\Admanagement\MenuDaFerramenta;
    use GlpiPlugin\Admanagement\PerfilDaFerramenta;
    use GlpiPlugin\Admanagement\PermissoesDaFerramenta as Funcoes;

    const READ = 1;
    const UPDATE = 2;
    function htmlescape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    class CommonGLPI {}
    abstract class Alvo {
        public array $fields = [];
        public static array $ids = [];
        public function can($id, $right) {
            if (!isset(static::$ids[$id])) { return false; }
            $this->fields = static::$ids[$id];
            return true;
        }
        public function getName() { return $this->fields['name']; }
        public function getLinkURL() { return '/front/group.form.php?id=8'; }
        public static function dropdown($options) {
            echo '<select name="' . $options['name'] . '" id="dropdown_alvo_id' . $options['rand']
                . '" aria-label="' . htmlescape($options['aria_label']) . '"></select>';
        }
    }
    class User extends Alvo { public static array $ids = [3 => ['name' => 'Técnico <teste>'], 4 => ['name' => 'Outro usuário']]; }
    class Group extends Alvo { public static array $ids = [8 => ['name' => 'Equipe'], 9 => ['name' => 'Outro grupo']]; }
    class Profile extends Alvo {
        public static array $ids = [1 => ['name' => 'Administrador', 'interface' => 'central'],
            2 => ['name' => 'Suporte', 'interface' => 'central'], 3 => ['name' => 'Portal', 'interface' => 'helpdesk']];
        public static function getSuperAdminProfilesId() { return [1]; }
    }
    class ProfileRight {
        public static array $rights = [];
        public static function getProfileRights($id, $rights) { return array_intersect_key(self::$rights[$id] ?? [], array_flip($rights)); }
        public static function updateProfileRights($id, $rights) { self::$rights[$id] = array_replace(self::$rights[$id] ?? [], $rights); }
        public function find($criteria) {
            $rows = [];
            foreach (self::$rights as $id => $rights) {
                if (($rights[$criteria['name']] ?? 0) & $criteria['rights'][1]) { $rows[] = ['profiles_id' => $id]; }
            }
            return $rows;
        }
    }
    class Config { public static function getConfigurationValues(...$args) { return []; } }
    class Group_User {
        public static array $members = [];
        public static function getUserGroups($user) {
            return array_map(static fn($id) => ['id' => $id], self::$members[$user] ?? []);
        }
    }
    class Plugin {
        public static bool $active = true;
        public static function isPluginActive($name) { return self::$active; }
    }
    class Session {
        public static bool $config = false;
        public static bool $entity = true;
        public static string $interface = 'central';
        public static bool $login = true;
        public static int $direitoPlugin = 0;
        public static bool $lotes = false;
        public static array $messages = [];
        public static function getLoginUserID() { return self::$login ? 3 : false; }
        public static function checkLoginUser() { if (!self::$login) { throw new \Glpi\Exception\Http\AccessDeniedHttpException(); } }
        public static function getCurrentInterface() { return self::$interface; }
        public static function getActiveEntity() { return 0; }
        public static function haveAccessToEntity($id) { return self::$entity && $id === 0; }
        public static function haveRight($name, $right) {
            return match ($name) {
                'config' => self::$config,
                PerfilDaFerramenta::DIREITO => (self::$direitoPlugin & $right) !== 0,
                PerfilDaFerramenta::DIREITO_LOTES => self::$lotes,
                default => false,
            };
        }
        public static function getCurrentSessionInfo() {
            return new class {
                public function getActiveEntitiesIds() { return [0]; }
                public function getCurrentEntityId() { return 0; }
                public function getUserId() { return 3; }
                public function getProfileId() { return $_SESSION['glpiactiveprofile']['id']; }
            };
        }
        public static function addMessageAfterRedirect($message) { self::$messages[] = $message; }
    }
    class Html {
        public static function hidden($name, $opts) {
            return '<input name="' . $name . '" value="' . htmlescape($opts['value']) . '">';
        }
        public static function closeForm() { echo '</form>'; }
        public static function redirect($where) { throw new \Glpi\Exception\RedirectException($where); }
    }
    class Banco {
        public bool $installed = true;
        public array $grants = [];
        public function tableExists($table) { return in_array($table, [Permissao::TABELA, Funcoes::TABELA], true) && $this->installed; }
        public function request(array $query) {
            $rows = array_values($this->grants[$query['FROM']] ?? []);
            if (isset($query['WHERE']['funcao'])) {
                $rows = array_values(array_filter($rows, static fn($row) => $row['funcao'] === $query['WHERE']['funcao']));
            }
            if (isset($query['WHERE']['OR'])) {
                $rows = array_values(array_filter($rows, static function ($row) use ($query) {
                    foreach ($query['WHERE']['OR'] as $clause) {
                        if ($row['tipo'] === $clause['tipo'] && in_array($row['alvo_id'], (array) $clause['alvo_id'], true)) { return true; }
                    }
                    return false;
                }));
            }
            return new ArrayIterator(array_slice($rows, 0, $query['LIMIT'] ?? null));
        }
        public function insert($table, $row) {
            $key = ($row['funcao'] ?? '') . ':' . $row['tipo'] . ':' . $row['alvo_id'];
            if (isset($this->grants[$table][$key])) { throw new \Glpi\Exception\Database\StatementException('Duplicado', 1062); }
            $this->grants[$table][$key] = $row;
            return true;
        }
        public function delete($table, $row) {
            $key = ($row['funcao'] ?? '') . ':' . $row['tipo'] . ':' . $row['alvo_id'];
            unset($this->grants[$table][$key]);
            return true;
        }
    }

    spl_autoload_register(static function ($class) {
        $prefix = 'GlpiPlugin\\Admanagement\\';
        if (str_starts_with($class, $prefix)) {
            require dirname(__DIR__) . '/src/' . substr($class, strlen($prefix)) . '.php';
        }
    });
    function check($condition, $reason) { if (!$condition) { throw new RuntimeException($reason); } }
    function asProfile(int $profile, bool $config = false) {
        $_SESSION['glpiactiveprofile'] = ['id' => $profile];
        Session::$config = $config;
    }
    function form(string $action, string $type, int $id, string $function = 'prorrogacao', string $mode = '') {
        $action = match ($action) {
            'autorizar_prorrogacao' => 'autorizar',
            'revogar_prorrogacao' => 'revogar',
            default => $action,
        };
        $_POST = ['acao' => $action, 'funcao' => $function, 'tipo_alvo' => $type, 'alvo_id' => (string) $id, 'modo' => $mode];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            include dirname(__DIR__) . '/front/permissoes.php';
            throw new RuntimeException('A edição deveria retornar à seção de acesso.');
        } catch (\Glpi\Exception\RedirectException $ok) {
            check(str_ends_with($ok->getMessage(), '?funcao=' . $function), 'O redirecionamento não abriu a seção correta.');
        }
    }

    $DB = new Banco();
    $_SESSION = ['glpiactive_entity' => 0];
    asProfile(1);
    $DB->installed = false;
    check(!AcessoGlpi::podeConfigurar() && !AcessoGlpi::podeAcessar() && AcessoGlpi::podeProrrogarConta(), 'Super-Admin dependeu de concessão ou direito adicional.');
    check(str_ends_with(MenuDaFerramenta::getMenuContent()['page'], '/prorrogacao.php'), 'Menu do Super-Admin sem área geral.');
    Session::$entity = false;
    check(!AcessoGlpi::podeProrrogarConta(), 'Entidade alheia deu acesso.');
    Session::$entity = true;
    Session::$login = false;
    check(!AcessoGlpi::podeProrrogarConta(), 'Sessão anônima deu acesso.');
    Session::$login = true;
    $DB->installed = true;

    asProfile(2);
    check(!AcessoGlpi::podeProrrogarConta() && MenuDaFerramenta::getMenuContent() === [], 'Perfil sem concessão recebeu acesso.');
    try {
        Permissao::alterar(['tipo_alvo' => 'usuario', 'alvo_id' => '3'], true);
        throw new RuntimeException('Técnico conseguiu conceder acesso.');
    } catch (\Glpi\Exception\Http\AccessDeniedHttpException) {}

    asProfile(1, true);
    form('autorizar_prorrogacao', 'usuario', 3);
    form('autorizar_prorrogacao', 'usuario', 3);
    form('autorizar_prorrogacao', 'grupo', 8);
    form('autorizar_prorrogacao', 'perfil', 2);
    check(count(Permissao::listar()) === 3, 'Listagem não trouxe os três tipos ou repetiu uma concessão.');
    ob_start();
    ApresentacaoDasPermissoes::mostrar('/plugins/admanagement/front/permissoes.php', 'prorrogacao', Funcoes::listar('prorrogacao'));
    $panel = ob_get_clean();
    check(substr_count($panel, '<select') === 3 && substr_count($panel, '>Revogar</button>') === 3
        && str_contains($panel, 'Técnico &lt;teste&gt;'), 'Painel de edição não mostra os três tipos com suas ações.');
    try {
        Permissao::alterar(['tipo_alvo' => 'perfil', 'alvo_id' => '3'], true);
        throw new RuntimeException('Perfil de autoatendimento aceito.');
    } catch (InvalidArgumentException) {}

    asProfile(2);
    check(AcessoGlpi::podeProrrogarConta() && !AcessoGlpi::podeAcessar()
        && str_ends_with(MenuDaFerramenta::getMenuContent()['page'], '/prorrogacao.php'), 'Concessão específica não abriu o menu certo.');
    asProfile(1, true);
    form('revogar_prorrogacao', 'usuario', 3);
    asProfile(2);
    check(AcessoGlpi::podeProrrogarConta(), 'Concessão por perfil não foi suficiente.');
    asProfile(1, true);
    form('revogar_prorrogacao', 'perfil', 2);
    asProfile(2);
    check(!AcessoGlpi::podeProrrogarConta(), 'Revogação do perfil não surtiu efeito.');
    Group_User::$members[3] = [8];
    check(AcessoGlpi::podeProrrogarConta(), 'Vínculo direto de grupo não concedeu acesso.');
    Group_User::$members[3] = [9];
    $_SESSION['glpigroups'] = [8];
    check(!AcessoGlpi::podeProrrogarConta(), 'Grupo removido ainda concedeu acesso pela sessão.');
    Group_User::$members[3] = [8];
    asProfile(1, true);
    form('revogar_prorrogacao', 'grupo', 8);
    asProfile(2);
    check(!AcessoGlpi::podeProrrogarConta(), 'Revogação do grupo não surtiu efeito.');
    asProfile(1, true);
    form('autorizar_prorrogacao', 'usuario', 3);
    asProfile(2);
    check(AcessoGlpi::podeProrrogarConta(), 'Concessão direta não foi suficiente.');
    Session::$interface = 'helpdesk';
    check(!AcessoGlpi::podeProrrogarConta(), 'Interface de autoatendimento deu acesso à operação.');
    Session::$interface = 'central';
    asProfile(1, true);
    form('revogar_prorrogacao', 'usuario', 3);
    asProfile(2);
    check(!AcessoGlpi::podeProrrogarConta(), 'Revogação direta não surtiu efeito.');
    ProfileRight::$rights[2][PerfilDaFerramenta::DIREITO_PRORROGACAO] = UPDATE;
    check(AcessoGlpi::podeProrrogarConta() && Permissao::listar() === [['tipo' => 'perfil', 'alvo_id' => 2]], 'Permissão legada do perfil foi perdida.');
    ProfileRight::$rights = [];
    check(AcessoGlpi::funcoesAtivas() === [], 'O técnico sem perfil ou concessão recebeu uma função.');

    asProfile(1, true);
    form('autorizar', 'grupo', 8, 'historico');
    form('autorizar', 'usuario', 3, 'lotes');
    form('autorizar', 'perfil', 2, 'auditoria');
    check(count(Funcoes::listar('historico')['acessos']) === 1 && Funcoes::listar('pendencias')['acessos'] === [], 'Concessões misturadas entre funções.');
    asProfile(2);
    Group_User::$members[3] = [8];
    $permissoes = AcessoGlpi::funcoesAtivas();
    check(isset($permissoes['historico'], $permissoes['lotes'], $permissoes['auditoria'])
        && !isset($permissoes['solicitacoes'], $permissoes['pendencias'], $permissoes['prorrogacao']), 'Concessão atingiu outras funções.');
    $ctx = AcessoGlpi::obterContextoDoTecnico('historico');
    check($ctx['visibilidade']['papel'] === 'tecnico' && $ctx['visibilidade']['entidades_ids'] === [0], 'Concessão ampliou escopo de chamados.');
    Group_User::$members[3] = [];
    check(!AcessoGlpi::podeUsar('historico'), 'Grupo removido ainda tem acesso à função.');

    function deveRecusar(string $pagina, string $metodo = 'GET', array $entrada = []): void {
        $_SERVER['REQUEST_METHOD'] = $metodo;
        $_GET = $metodo === 'GET' ? $entrada : [];
        $_POST = $metodo === 'POST' ? $entrada : [];
        try {
            include dirname(__DIR__) . '/front/' . $pagina . '.php';
            throw new RuntimeException('Acesso indevido a ' . $pagina);
        } catch (\Glpi\Exception\Http\AccessDeniedHttpException) {}
    }
    foreach (['index', 'overview', 'historico', 'pending', 'revisao', 'config', 'permissoes'] as $pagina) {
        deveRecusar($pagina);
    }
    deveRecusar('permissoes', 'POST', ['acao' => 'autorizar', 'funcao' => 'solicitacoes', 'tipo_alvo' => 'usuario', 'alvo_id' => '3']);
    Session::$direitoPlugin = READ;
    check(AcessoGlpi::podeUsar('solicitacoes') && AcessoGlpi::podeUsar('historico'), 'Direitos atuais deixaram de funcionar.');

    asProfile(1, true);
    form('modo', '', 0, 'historico', 'restrito');
    form('modo', '', 0, 'criacao', 'restrito');
    form('modo', '', 0, 'renovacao', 'restrito');
    form('modo', '', 0, 'consultas_ad', 'restrito');
    form('modo', '', 0, 'pastas', 'restrito');
    check(AcessoGlpi::podeUsar('historico'), 'Modo restrito bloqueou o administrador.');
    asProfile(2);
    check(!AcessoGlpi::podeUsar('historico') && AcessoGlpi::podeUsar('overview'), 'Modo restrito não filtra somente a função escolhida.');
    deveRecusar('historico');
    deveRecusar('revisao', 'POST', ['acao' => 'importar', 'chamado_id' => '1']);
    \GlpiPlugin\Admanagement\ImportadorDaSolicitacao::$servico = 'renovacao';
    deveRecusar('revisao', 'POST', ['acao' => 'executar_ad', 'chamado_id' => '1', 'tipo' => 'bloqueio']);

    asProfile(1, true);
    form('autorizar', 'usuario', 3, 'criacao');
    form('autorizar', 'grupo', 8, 'testar_ldap');
    form('autorizar', 'usuario', 3, 'config_ldap');
    check(Funcoes::listar('criacao')['restrito'], 'Concessão desativou a restrição.');
    asProfile(2);
    Group_User::$members[3] = [8];
    check(AcessoGlpi::podeUsar('criacao') && AcessoGlpi::podeUsar('testar_ldap') && !AcessoGlpi::podeUsar('config_ldap'), 'Editou credenciais sem direito nativo.');
    deveRecusar('config', 'POST', ['acao_configuracao' => 'salvar_diretorio']);
    \GlpiPlugin\Admanagement\ImportadorDaSolicitacao::$servico = 'criacao';
    deveRecusar('revisao', 'POST', ['acao' => 'consultar_ous', 'chamado_id' => '1']);
    deveRecusar('revisao', 'POST', ['acao' => 'buscar_pastas', 'chamado_id' => '1']);
    Session::$config = true;
    check(AcessoGlpi::podeUsar('config_ldap') && !AcessoGlpi::podeConfigurar(), 'Delegação LDAP elevou acesso à gestão de permissões.');
    deveRecusar('permissoes');
    check(AcessoGlpi::podeUsar('historico'), 'Grupo autorizado não funciona no modo restrito.');
    asProfile(1, true);
    form('revogar', 'grupo', 8, 'historico');
    check(Funcoes::listar('historico') === ['restrito' => true, 'acessos' => []], 'Revogar a última concessão restaurou acesso padrão.');
    asProfile(2);
    deveRecusar('historico');
    asProfile(1, true);
    form('modo', '', 0, 'historico', 'padrao');
    asProfile(2);
    check(AcessoGlpi::podeUsar('historico'), 'Restaurar modo padrão não recuperou o direito nativo existente.');
    echo "OK: Super-Admin, concessões legadas, controles por função, modo restrito, escopo, URLs diretas e POSTs forjados.\n";
}
