<?php
namespace Glpi\Exception\Http { class AccessDeniedHttpException extends \Exception {} }
namespace Glpi\Exception { class RedirectException extends \Exception {} }
namespace GlpiPlugin\Admanagement {
    class AcessoGlpi {
        static bool $allowed = true;
        static bool $pluginAccess = true;
        static array $context = ['tecnico_id' => 3, 'perfil_id' => 4, 'entidade_id' => 0];
        public static function contextoDaProrrogacao(): ?array { return self::$allowed ? self::$context : null; }
        public static function funcoesAtivas(): array {
            return (self::$pluginAccess ? ['historico' => true, 'solicitacoes' => true] : [])
                + (self::$allowed ? ['prorrogacao' => true] : []);
        }
        public static function podeAcessar(): bool { return self::$pluginAccess; }
        public static function exigirAcesso(): void {
            if (!self::$pluginAccess) { throw new \Glpi\Exception\Http\AccessDeniedHttpException(); }
        }
        public static function obterContextoDoTecnico(): array { return self::$context; }
        public static function podeConfigurar(): bool { return false; }
        public static function podeOperarLotes(): bool { return false; }
    }
    class EnderecoDaFerramenta { public static function raiz(): string { return '/plugins/admanagement'; } }
    class LeitorLdap {
        public function __construct(array $dominio) {}
        public function buscarContas(string $termo, int $id, int $limite): array {
            return array_values(array_filter($GLOBALS['contas'], static fn($conta) =>
                $conta['dominio'] === $id && (stripos($conta['nome'], $termo) !== false || stripos($conta['login'], $termo) !== false)));
        }
        public function lerContaParaProrrogacao(string $guid, int $id): array {
            $conta = $GLOBALS['contas'][$guid] ?? null;
            if (!$conta || $conta['dominio'] !== $id) { throw new \DomainException('Conta indisponível.'); }
            return $conta;
        }
    }
    class EscritorLdap {
        public function __construct(array $dominio) {}
        public function renovar(array $conta, string $validade): void {
            $GLOBALS['escritas']++;
            $GLOBALS['contas'][$conta['guid']]['validade'] = $validade;
            if ($GLOBALS['falha_ldap']) { throw new \DomainException('Enviado, resposta indisponível.'); }
        }
    }
}
namespace {
    use GlpiPlugin\Admanagement\AcessoGlpi;
    use GlpiPlugin\Admanagement\OperadorDoDiretorio;
    use GlpiPlugin\Admanagement\PoliticaDeProrrogacao as Prazo;
    use GlpiPlugin\Admanagement\PoliticaDeRenovacao as Validade;
    use GlpiPlugin\Admanagement\ProrrogacaoTemporaria as Operacao;
    const INFO = 0;
    const WARNING = 1;
    function htmlescape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    class GLPIKey { public function get() { return 'test-key'; } }
    class Config {
        static array $domains = [1 => ['nome' => 'Domínio A', 'somente_leitura' => false], 2 => ['nome' => 'Domínio B', 'somente_leitura' => true]];
        public static function getConfigurationValues($name, $keys) { return ['diretorios' => json_encode(self::$domains)]; }
    }
    class Entity {
        public static function getUsedConfig($ref, $id, $field, $default) {
            if ($ref !== 'calendars_strategy') { throw new RuntimeException('Campo de herança incorreto'); }
            return 2;
        }
    }
    class Calendar {
        public function getFromDB($id) { return $id === 2; }
        public function getDaysDurations() { return [0, 3600, 3600, 3600, 3600, 3600, 0]; }
        public function isHoliday($date) { return $date === '2026-11-30'; }
    }
    class Session {
        public static array $messages = [];
        public static function addMessageAfterRedirect($message, $check, $type) { self::$messages[] = $message; }
    }
    class Html {
        public static function header(...$args) { }
        public static function footer() { }
        public static function closeForm() { echo '</form>'; }
        public static function hidden($key, $args) { return '<input type="hidden" name="' . htmlescape($key) . '" value="' . htmlescape($args['value']) . '">'; }
        public static function convDateTime($date) { return $date; }
        public static function redirect($url) { throw new \Glpi\Exception\RedirectException($url); }
    }
    class CommonDBTM {
        public array $fields = [];
        public function getFromDB($id) { $this->fields = $GLOBALS['DB']->records[$id] ?? []; return $this->fields !== []; }
        public function getFromDBByCrit(array $query) {
            foreach ($GLOBALS['DB']->request(['WHERE' => $query]) as $row) { $this->fields = $row; return true; }
            return false;
        }
        public function add(array $fields, array $options, bool $history) {
            $db = $GLOBALS['DB'];
            foreach ($db->records as $row) {
                if ($row['necessidade'] === $fields['necessidade'] || $row['alvo_reservado'] === $fields['alvo_reservado']) { return false; }
            }
            $id = count($db->records) + 1;
            $db->records[$id] = $fields + ['id' => $id, 'date_creation' => date('Y-m-d H:i:s')];
            return $id;
        }
    }
    class Db {
        public array $records = [];
        private int $affected = 0;
        public function tableExists($table) { return true; }
        public function request(array $query) {
            foreach (array_reverse($this->records) as $row) {
                if ($this->matches($row, $query['WHERE'])) { yield isset($query['SELECT']) ? array_intersect_key($row, array_flip($query['SELECT'])) : $row; }
            }
        }
        public function update($table, array $values, array $where) {
            $this->affected = 0;
            foreach ($this->records as &$row) {
                if ($this->matches($row, $where)) { $row = array_replace($row, $values); $this->affected++; }
            }
            return true;
        }
        public function getAffectedRows() { return $this->affected; }
        private function matches(array $row, array $where) {
            foreach ($where as $key => $value) {
                if (is_array($value) ? !in_array($row[$key], $value, true) : $row[$key] !== $value) { return false; }
            }
            return true;
        }
    }
    spl_autoload_register(static function ($class) {
        $prefix = 'GlpiPlugin\\Admanagement\\';
        $file = dirname(__DIR__) . '/src/' . substr($class, strlen($prefix)) . '.php';
        if (str_starts_with($class, $prefix) && is_file($file)) { require $file; }
    });
    function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
    function action($method, $payload = []) {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['PHP_SELF'] = '/plugins/admanagement/front/prorrogacao.php';
        $_POST = $payload;
        http_response_code(200);
        ob_start();
        try { include dirname(__DIR__) . '/front/prorrogacao.php'; }
        catch (\Glpi\Exception\RedirectException) { echo '[REDIRECT]'; }
        finally { $body = ob_get_clean(); }
        return $body;
    }
    $friday = new DateTimeImmutable('2026-11-27 10:00:00 America/Sao_Paulo');
    check(Prazo::calcularLimite($friday)->format('Y-m-d H:i') === '2026-12-02 00:00', 'Sexta sem feriado');
    check(Operacao::calcularLimite(0, $friday)->format('Y-m-d H:i') === '2026-12-03 00:00', 'Feriado na segunda');
    check(Prazo::calcularLimite(new DateTimeImmutable('2026-11-28 10:00:00 America/Sao_Paulo'))->format('Y-m-d') === '2026-12-02', 'Sábado');
    check(Prazo::calcularLimite(new DateTimeImmutable('2026-11-25T00:30:00Z'))->format('Y-m-d') === '2026-11-27', 'Fuso de Brasília');
    $esperado = 'Não foi possível concluir';
    $DB = new Db();
    $escritas = 0;
    $falha_ldap = false;
    $_SESSION = [];
    $guid = str_repeat('a', 32);
    $outro = str_repeat('b', 32);
    $modelo = ['guid' => $guid, 'dominio' => 1, 'dn' => 'CN=Ana,DC=example', 'nome' => 'Ana <Teste>', 'nome_exibicao' => '',
        'login' => 'ana.silva', 'controle' => '512', 'ativa' => true, 'validade' => Validade::paraFiletime($friday->modify('-1 year'))];
    $contas = [$guid => $modelo, $outro => array_replace($modelo, ['guid' => $outro, 'dominio' => 2])];
    $vencimento = Operacao::calcularLimite(0);
    check(Prazo::impedimento(array_replace($modelo, ['ativa' => false]), $vencimento) === 'A conta está desativada.', 'Conta desativada');
    check(Prazo::impedimento(array_replace($modelo, ['validade' => '0']), $vencimento) === 'A conta não tem data de expiração.', 'Conta sem expiração');
    check(Prazo::impedimento(array_replace($modelo, ['validade' => Validade::paraFiletime($vencimento)]), $vencimento) === 'A validade atual já cobre o prazo.', 'Prazo existente preservado');
    $ordem = '~<a [^>]*href="/plugins/admanagement/front/historico\.php">Histórico</a>'
        . '<a [^>]*href="/plugins/admanagement/front/prorrogacao\.php">Renova 2 dias</a>~';
    $page = action('GET');
    check(str_contains($page, 'Pesquisar usuários') && preg_match($ordem, $page) === 1, 'Aba imediatamente após Histórico');
    AcessoGlpi::$allowed = false;
    $page = action('GET');
    check(!str_contains($page, 'href="/plugins/admanagement/front/prorrogacao.php"') && str_contains($page, 'Permissões → Renova 2 dias')
        && !str_contains($page, 'Pesquisar usuários'), 'Aba visível com instrução de autorização');
    try {
        action('POST', ['acao' => 'buscar', 'busca' => 'ana.silva']);
        throw new RuntimeException('Ação sem permissão de prorrogação');
    } catch (\Glpi\Exception\Http\AccessDeniedHttpException) {}
    AcessoGlpi::$pluginAccess = false;
    try { action('GET'); throw new RuntimeException('Acesso indevido ao plugin'); } catch (\Glpi\Exception\Http\AccessDeniedHttpException) {}
    AcessoGlpi::$allowed = true;
    $page = action('GET');
    check(str_contains($page, 'Pesquisar usuários') && !str_contains($page, 'href="/plugins/admanagement/front/historico.php"'),
        'Concessão específica abre somente a renovação');
    AcessoGlpi::$pluginAccess = true;
    $page = action('POST', ['acao' => 'buscar', 'busca' => 'ana.silva']);
    check(substr_count($page, '<article') === 2 && str_contains($page, 'Ana &lt;Teste&gt;') && str_contains($page, 'apenas consulta'), 'Cards, login, escape e domínio somente leitura');
    check(str_contains($page, 'Renovar por 2 dias úteis') && $escritas === 0, 'Pesquisa não escreve');
    $preparar = ['acao' => 'preparar', 'dominio' => '1', 'conta' => $guid];
    $page = action('POST', $preparar);
    check(str_contains($page, 'Confirmar renovação') && $escritas === 0, 'Prévia não escreve');
    $desafio = $_SESSION['admanagement_prorrogacao_previa']['desafio'];
    check(action('POST', ['acao' => 'cancelar', 'desafio' => $desafio]) === '[REDIRECT]', 'Cancelar redireciona');
    check(str_contains(action('POST', ['acao' => 'confirmar', 'desafio' => $desafio]), 'Confirmação inválida') && $escritas === 0, 'Cancelamento consome confirmação');
    action('POST', $preparar);
    $confirmar = ['acao' => 'confirmar', 'desafio' => $_SESSION['admanagement_prorrogacao_previa']['desafio']];
    $contas[$guid]['login'] = 'ana.mudou';
    check(str_contains(action('POST', $confirmar), 'A conta ou a nova validade mudou') && $escritas === 0, 'Releitura invalida alvo alterado');
    $contas[$guid] = $modelo;
    action('POST', $preparar);
    $confirmar['desafio'] = $_SESSION['admanagement_prorrogacao_previa']['desafio'];
    check(action('POST', $confirmar) === '[REDIRECT]', 'Confirmação redireciona');
    check($escritas === 1 && $contas[$guid] === array_replace($modelo, ['validade' => Validade::paraFiletime($vencimento)]), 'Altera exclusivamente validade');
    check(str_contains(action('GET'), 'Confirmada no AD'), 'Sucesso foi registrado e exibido');
    check(str_contains(action('POST', $confirmar), 'Confirmação inválida') && $escritas === 1, 'Reenvio não escreve');
    check(str_contains(action('POST', $preparar), 'A validade atual já cobre o prazo') && $escritas === 1, 'Nova tentativa não acumula no mesmo prazo');
    $contas[$guid] = $modelo;
    $falha_ldap = true;
    action('POST', $preparar);
    $confirmar['desafio'] = $_SESSION['admanagement_prorrogacao_previa']['desafio'];
    check(action('POST', $confirmar) === '[REDIRECT]' && $escritas === 2 && $DB->records[2]['estado'] === 'INCERTO', 'Falha depois do envio fica preservada');
    $outro_contexto = array_replace(AcessoGlpi::$context, ['tecnico_id' => 10]);
    try { (new OperadorDoDiretorio())->reconciliar(2, Operacao::ORIGEM, $outro_contexto); throw new RuntimeException('Reconciliou de outro técnico'); } catch (DomainException) {}
    check(action('POST', ['acao' => 'reconciliar', 'execucao' => '2']) === '[REDIRECT]' && $DB->records[2]['estado'] === 'SUCESSO_COMPROVADO' && $escritas === 2,
         'Reconciliação confirma por leitura sem reenvio');
    echo "OK: prazo, feriado, autorização, cards, cancelamento, revalidação, escrita, repetição e reconciliação.\n";
}
