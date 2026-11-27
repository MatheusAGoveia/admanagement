<?php

namespace GlpiPlugin\Admanagement;

use DomainException;
use Glpi\Exception\Database\StatementException;
use Group;
use Group_User;
use InvalidArgumentException;
use Profile;
use User;

final class PermissoesDaFerramenta {
    public const TABELA = 'glpi_plugin_admanagement_permissoes';
    public const ALVOS = ['usuario' => User::class, 'grupo' => Group::class, 'perfil' => Profile::class];
    public const GRUPOS = [
        'Abas' => [
            'overview' => 'Visão geral', 'solicitacoes' => 'Solicitações', 'historico' => 'Histórico',
            'prorrogacao' => 'Renova 2 dias', 'pendencias' => 'Pendências', 'auditoria' => 'Auditoria',
            'lotes' => 'Operações em lote',
        ],
        'Operações por chamado' => [
            'criacao' => 'Preparar criação de conta', 'renovacao' => 'Renovação de conta',
            'bloqueio' => 'Bloqueio de conta', 'pastas' => 'Acesso a pastas',
            'consultas_ad' => 'Consultar login, duplicidades e OUs',
        ],
        'Configurações' => [
            'config_setores' => 'Configurar setores e vínculos',
            'config_ldap' => 'Configurar conexões e credenciais LDAP',
            'testar_ldap' => 'Testar conexões LDAP',
        ],
    ];
    public const PAGINAS = [
        'overview' => 'overview.php', 'solicitacoes' => 'index.php', 'historico' => 'historico.php',
        'prorrogacao' => 'prorrogacao.php', 'pendencias' => 'pending.php', 'auditoria' => 'audit.php',
        'lotes' => 'lotes.php',
    ];
    public const SERVICOS = ['criacao', 'renovacao', 'bloqueio', 'pastas'];
    public const CONFIGURACOES = ['config_setores', 'config_ldap', 'testar_ldap'];

    public static function rotulos(): array {
        return array_merge(...array_values(self::GRUPOS));
    }

    public static function lerFuncao(mixed $funcao): string {
        if (!is_string($funcao) || !isset(self::rotulos()[$funcao])) {
            throw new InvalidArgumentException('Selecione uma função do ADManagement.');
        }
        return $funcao;
    }

    public static function regrasDoUsuario(array $contexto): array {
        global $DB;
        $regras = ['restritas' => [], 'concedidas' => []];
        if (!$DB->tableExists(self::TABELA)) {
            return $regras;
        }
        $alvos = [
            ['tipo' => 'restrito', 'alvo_id' => 0],
            ['tipo' => 'usuario', 'alvo_id' => $contexto['tecnico_id']],
            ['tipo' => 'perfil', 'alvo_id' => $contexto['perfil_id']],
        ];
        $grupos = array_column(Group_User::getUserGroups($contexto['tecnico_id']), 'id');
        if ($grupos !== []) {
            $alvos[] = ['tipo' => 'grupo', 'alvo_id' => $grupos];
        }
        foreach ($DB->request(['FROM' => self::TABELA, 'WHERE' => ['OR' => $alvos]]) as $linha) {
            $regras[$linha['tipo'] === 'restrito' ? 'restritas' : 'concedidas'][$linha['funcao']] = true;
        }
        return $regras;
    }

    public static function listar(string $funcao): array {
        global $DB;
        if ($funcao === 'prorrogacao') {
            return ['restrito' => true, 'acessos' => ConfiguracaoDaProrrogacao::listar()];
        }
        self::exigirTabela();
        $configuracao = ['restrito' => false, 'acessos' => []];
        foreach ($DB->request(['FROM' => self::TABELA, 'WHERE' => ['funcao' => $funcao], 'ORDER' => ['tipo', 'alvo_id']]) as $linha) {
            if ($linha['tipo'] === 'restrito') {
                $configuracao['restrito'] = true;
            } elseif (isset(self::ALVOS[$linha['tipo']])) {
                $configuracao['acessos'][] = $linha;
            }
        }
        return $configuracao;
    }

    public static function alterar(string $funcao, array $entrada, string $acao): void {
        AcessoGlpi::exigirConfiguracao();
        self::lerFuncao($funcao);
        if (!in_array($acao, ['autorizar', 'revogar', 'modo'], true)) {
            throw new InvalidArgumentException('Ação de permissão inválida.');
        }
        if ($acao === 'modo') {
            $modo = $entrada['modo'] ?? null;
            if ($funcao === 'prorrogacao' || in_array($funcao, self::CONFIGURACOES, true) || !in_array($modo, ['restrito', 'padrao'], true)) {
                throw new InvalidArgumentException('Modo de acesso inválido para esta função.');
            }
            self::persistir(['funcao' => $funcao, 'tipo' => 'restrito', 'alvo_id' => 0], $modo === 'restrito');
            return;
        }
        $conceder = $acao === 'autorizar';
        if ($funcao === 'prorrogacao') {
            ConfiguracaoDaProrrogacao::alterar($entrada, $conceder);
            return;
        }
        $tipo = $entrada['tipo_alvo'] ?? null;
        $id = EntradaDaFerramenta::lerIdentificador($entrada['alvo_id'] ?? null);
        self::validarAlvo($tipo, $id, $conceder);
        self::persistir(['funcao' => $funcao, 'tipo' => $tipo, 'alvo_id' => $id], $conceder);
    }

    public static function validarAlvo(mixed $tipo, int $id, bool $conceder): void {
        if (!is_string($tipo) || !isset(self::ALVOS[$tipo])) {
            throw new InvalidArgumentException('Selecione um usuário, grupo ou perfil do GLPI.');
        }
        if (!$conceder) {
            return;
        }
        $classe = self::ALVOS[$tipo];
        $alvo = new $classe();
        if ($tipo === 'perfil') {
            if (!$alvo->can($id, UPDATE) || ($alvo->fields['interface'] ?? '') !== 'central') {
                throw new InvalidArgumentException('Selecione um perfil autorizado da interface central.');
            }
        } elseif (!$alvo->can($id, READ) || ($tipo === 'usuario' && ($alvo->fields['is_deleted'] ?? false))) {
            throw new InvalidArgumentException('O item selecionado não está disponível para autorização.');
        }
    }

    private static function exigirTabela(): void {
        global $DB;
        if (!$DB->tableExists(self::TABELA)) {
            throw new DomainException('Atualize o ADManagement em Configurar → Plug-ins para preparar a tabela de permissões.');
        }
    }

    private static function persistir(array $registro, bool $conceder): void {
        global $DB;
        self::exigirTabela();
        if (!$conceder) {
            $DB->delete(self::TABELA, $registro);
            return;
        }
        try {
            $DB->insert(self::TABELA, $registro);
        } catch (StatementException $erro) {
            if ($erro->getCode() !== 1062) {
                throw $erro;
            }
        }
    }
}
