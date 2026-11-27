<?php

namespace GlpiPlugin\Admanagement;

use DomainException;
use Glpi\Exception\Database\StatementException;
use Group_User;
use ProfileRight;

final class ConfiguracaoDaProrrogacao {
    public const TABELA = 'glpi_plugin_admanagement_acessos_prorrogacao';

    public static function permite(array $contexto): bool {
        global $DB;
        if (self::perfilAutorizado($contexto['perfil_id'])) {
            return true;
        }
        if (!$DB->tableExists(self::TABELA)) {
            return false;
        }
        $alvos = [['tipo' => 'usuario', 'alvo_id' => $contexto['tecnico_id']]];
        // Consulta o vínculo atual, inclusive quando a sessão antecede a remoção do grupo.
        $grupos = array_column(Group_User::getUserGroups($contexto['tecnico_id']), 'id');
        if ($grupos !== []) {
            $alvos[] = ['tipo' => 'grupo', 'alvo_id' => $grupos];
        }
        return $DB->request([
            'SELECT' => 'alvo_id', 'FROM' => self::TABELA, 'WHERE' => ['OR' => $alvos], 'LIMIT' => 1,
        ])->count() === 1;
    }

    public static function listar(): array {
        global $DB;
        $lista = $DB->tableExists(self::TABELA) ? iterator_to_array($DB->request([
            'FROM' => self::TABELA, 'WHERE' => ['tipo' => ['usuario', 'grupo']], 'ORDER' => ['tipo', 'alvo_id'],
        ]), false) : [];
        $perfis = (new ProfileRight())->find(['name' => PerfilDaFerramenta::DIREITO_PRORROGACAO, 'rights' => ['&', UPDATE]]);
        foreach ($perfis as $perfil) {
            $lista[] = ['tipo' => 'perfil', 'alvo_id' => $perfil['profiles_id']];
        }
        return $lista;
    }

    public static function alterar(array $entrada, bool $conceder): void {
        global $DB;
        AcessoGlpi::exigirConfiguracao();
        $tipo = $entrada['tipo_alvo'] ?? null;
        $id = EntradaDaFerramenta::lerIdentificador($entrada['alvo_id'] ?? null);
        PermissoesDaFerramenta::validarAlvo($tipo, $id, $conceder);
        if ($tipo === 'perfil') {
            ProfileRight::updateProfileRights($id, [PerfilDaFerramenta::DIREITO_PRORROGACAO => $conceder ? UPDATE : 0]);
            if (self::perfilAutorizado($id) !== $conceder) {
                throw new DomainException('O GLPI não confirmou a alteração de acesso do perfil.');
            }
            return;
        }
        if (!$DB->tableExists(self::TABELA)) {
            throw new DomainException('Atualize o ADManagement em Configurar → Plug-ins para habilitar as autorizações por usuário e grupo.');
        }

        $registro = ['tipo' => $tipo, 'alvo_id' => $id];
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
            // A chave única torna uma segunda concessão ao mesmo alvo idempotente.
        }
    }

    private static function perfilAutorizado(int $id): bool {
        $direito = PerfilDaFerramenta::DIREITO_PRORROGACAO;
        $permissoes = ProfileRight::getProfileRights($id, [$direito]);
        return ((int) ($permissoes[$direito] ?? 0) & UPDATE) !== 0;
    }
}
