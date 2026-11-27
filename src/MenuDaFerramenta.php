<?php

namespace GlpiPlugin\Admanagement;

/**
 * Define os links do plugin que o usuário atual pode visualizar no menu GLPI.
 */

final class MenuDaFerramenta {

    /**
     * Entrega ao menu nativo somente a entrada autorizada para o contexto atual.
     *
     * O nome e a assinatura deste ponto de entrada são contratos do GLPI e precisam ser
     * preservados.
     */

    public static function getMenuContent(): array {

        $funcoes = AcessoGlpi::funcoesAtivas();
        $administrador = AcessoGlpi::podeConfigurar();
        $configuracao = array_intersect(array_keys($funcoes), PermissoesDaFerramenta::CONFIGURACOES) !== [];
        $paginas = array_intersect_key(PermissoesDaFerramenta::PAGINAS, $funcoes);
        $pagina = $paginas['solicitacoes'] ?? reset($paginas);
        if ($pagina === false) {
            $pagina = $configuracao ? 'config.php' : ($administrador ? 'permissoes.php' : null);
        }
        if ($pagina === null) {
            return [];
        }

        // O GLPI atende plugins e marketplace pela rota canônica /plugins/.

        $menu = [

            'title' => 'ADManagement',

            'page' => EnderecoDaFerramenta::raiz() . '/front/' . $pagina,

            'icon' => 'ti ti-users',

        ];

        // O atalho administrativo aparece somente para quem pode alterar a configuração.

        if ($configuracao) {

            $menu['options']['configuracao'] = [

                'title' => 'Configuração',

                'page' => EnderecoDaFerramenta::raiz() . '/front/config.php',

                'icon' => 'ti ti-settings',

            ];

            $menu['links']['config'] = EnderecoDaFerramenta::raiz() . '/front/config.php';

        }
        if ($administrador) {
            $menu['options']['permissoes'] = [
                'title' => 'Permissões',
                'page' => EnderecoDaFerramenta::raiz() . '/front/permissoes.php',
                'icon' => 'ti ti-lock',
            ];
        }

        return $menu;

    }

}

