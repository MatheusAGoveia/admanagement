<?php

namespace GlpiPlugin\Admanagement;

use Html;

final class ApresentacaoDasPermissoes {
    private const ROTULOS = ['usuario' => 'Usuário', 'grupo' => 'Grupo', 'perfil' => 'Perfil'];

    public static function mostrar(string $url, string $funcao, ?array $configuracao): void {
        echo '<div class="row g-3"><aside class="col-md-4 col-xl-3">';
        echo '<nav aria-label="Funções do ADManagement">';
        foreach (PermissoesDaFerramenta::GRUPOS as $grupo => $funcoes) {
            echo '<h2 class="h4 mb-2">' . htmlescape($grupo) . '</h2><div class="list-group mb-3">';
            foreach ($funcoes as $chave => $rotulo) {
                echo '<a class="list-group-item list-group-item-action' . ($chave === $funcao ? ' active' : '')
                    . '"' . ($chave === $funcao ? ' aria-current="page"' : '') . ' href="'
                    . htmlescape($url . '?funcao=' . $chave) . '">' . htmlescape($rotulo) . '</a>';
            }
            echo '</div>';
        }
        echo '</nav></aside><div class="col-md-8 col-xl-9">';
        echo '<section class="contas-cartao"><div class="contas-cabecalho"><h2>'
            . htmlescape(PermissoesDaFerramenta::rotulos()[$funcao]) . '</h2></div><div class="contas-corpo">';
        if ($configuracao !== null) {
            $destino = $url . '?funcao=' . $funcao;
            self::mostrarModo($destino, $funcao, $configuracao['restrito']);
            self::mostrarSeletores($destino, $funcao);
            self::mostrarConcessoes($destino, $funcao, $configuracao['acessos']);
        }
        echo '</div></section></div></div>';
    }

    private static function mostrarModo(string $url, string $funcao, bool $restrito): void {
        if ($funcao === 'config_ldap') {
            echo '<p>Para editar servidores e credenciais, a pessoa autorizada também precisa do direito nativo de editar a configuração do GLPI.</p>';
        } elseif (isset(PermissoesDaFerramenta::GRUPOS['Operações por chamado'][$funcao])) {
            echo '<p>Esta operação é usada na aba Solicitações. Autorize também o acesso a essa aba para a pessoa operar chamados.</p>';
        } elseif ($funcao === 'prorrogacao') {
            echo '<p>O Super-Admin tem acesso automático. Os demais precisam de uma das concessões abaixo.</p>';
        }
        if ($funcao === 'prorrogacao' || in_array($funcao, PermissoesDaFerramenta::CONFIGURACOES, true)) {
            return;
        }
        echo '<form class="mb-4" method="post" action="' . htmlescape($url) . '">';
        echo Html::hidden('acao', ['value' => 'modo']) . Html::hidden('funcao', ['value' => $funcao]);
        echo '<label class="form-label" for="permissao-modo">Modo de acesso</label><div class="d-flex flex-wrap gap-2">';
        echo '<select class="form-select flex-fill w-auto" name="modo" id="permissao-modo">';
        echo '<option value="padrao"' . (!$restrito ? ' selected' : '') . '>Permissões atuais e concessões abaixo</option>';
        echo '<option value="restrito"' . ($restrito ? ' selected' : '') . '>Somente pessoas, grupos e perfis autorizados abaixo</option>';
        echo '</select><button class="btn btn-outline-primary" type="submit">Salvar modo</button></div>';
        echo '<p class="form-hint">O Super-Admin preserva seus acessos administrativos. As permissões de entidade e chamado do GLPI também se aplicam.</p>';
        Html::closeForm();
    }

    private static function mostrarSeletores(string $url, string $funcao): void {
        echo '<h3 class="h4">Conceder acesso</h3><div class="row g-3 mb-4">';
        foreach (PermissoesDaFerramenta::ALVOS as $tipo => $classe) {
            $rotulo = self::ROTULOS[$tipo];
            $sorteio = mt_rand();
            echo '<div class="col-lg-4"><form method="post" action="' . htmlescape($url) . '">';
            echo Html::hidden('acao', ['value' => 'autorizar']) . Html::hidden('funcao', ['value' => $funcao]);
            echo Html::hidden('tipo_alvo', ['value' => $tipo]);
            echo '<label class="form-label" for="dropdown_alvo_id' . $sorteio . '">' . htmlescape($rotulo) . '</label>';
            $opcoes = ['name' => 'alvo_id', 'rand' => $sorteio, 'aria_label' => $rotulo, 'width' => '100%',
                'comments' => false, 'addicon' => false, 'required' => true];
            if ($tipo === 'perfil') {
                $opcoes['condition'] = ['interface' => 'central'];
            } elseif ($tipo === 'usuario') {
                $opcoes['right'] = 'all';
            }
            $classe::dropdown($opcoes);
            echo '<button class="btn btn-outline-primary mt-2" type="submit">Autorizar ' . htmlescape(mb_strtolower($rotulo)) . '</button>';
            Html::closeForm();
            echo '</div>';
        }
        echo '</div>';
    }

    private static function mostrarConcessoes(string $url, string $funcao, array $acessos): void {
        echo '<h3 class="h4">Autorizações cadastradas</h3>';
        if ($acessos === []) {
            echo '<p class="text-secondary mb-0">Nenhuma concessão cadastrada para esta função.</p>';
            return;
        }
        echo '<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Tipo</th>'
            . '<th scope="col">Autorizado</th><th scope="col">Ação</th></tr></thead><tbody>';
        foreach ($acessos as ['tipo' => $tipo, 'alvo_id' => $id]) {
            $classe = PermissoesDaFerramenta::ALVOS[$tipo];
            $alvo = new $classe();
            $pode_ver = $alvo->can($id, READ);
            $nome = $pode_ver ? $alvo->getName() : '#' . $id;
            $nome_html = htmlescape($nome);
            if ($pode_ver && $tipo === 'grupo') {
                $nome_html = '<a href="' . htmlescape($alvo->getLinkURL()) . '">' . $nome_html . '</a>';
            }
            echo '<tr><td>' . htmlescape(self::ROTULOS[$tipo]) . '</td><td>' . $nome_html . '</td><td>';
            echo '<form method="post" action="' . htmlescape($url) . '">';
            echo Html::hidden('acao', ['value' => 'revogar']) . Html::hidden('funcao', ['value' => $funcao]);
            echo Html::hidden('tipo_alvo', ['value' => $tipo]) . Html::hidden('alvo_id', ['value' => $id]);
            echo '<button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Revogar acesso de '
                . htmlescape($nome) . '">Revogar</button>';
            Html::closeForm();
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
