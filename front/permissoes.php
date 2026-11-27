<?php

use Glpi\Exception\RedirectException;
use GlpiPlugin\Admanagement\AcessoGlpi;
use GlpiPlugin\Admanagement\ApresentacaoDasPermissoes;
use GlpiPlugin\Admanagement\EnderecoDaFerramenta;
use GlpiPlugin\Admanagement\InterfaceDaFerramenta;
use GlpiPlugin\Admanagement\MenuDaFerramenta;
use GlpiPlugin\Admanagement\PermissoesDaFerramenta;

AcessoGlpi::exigirConfiguracao();
$url_plugin = EnderecoDaFerramenta::raiz();
$url = $url_plugin . '/front/permissoes.php';
$funcao = 'solicitacoes';
$erro = null;
$configuracao = null;

try {
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($metodo === 'POST') {
        $funcao = PermissoesDaFerramenta::lerFuncao($_POST['funcao'] ?? null);
        $acao = $_POST['acao'] ?? null;
        if (!is_string($acao)) {
            throw new InvalidArgumentException('Ação de permissão inválida.');
        }
        PermissoesDaFerramenta::alterar($funcao, $_POST, $acao);
        Session::addMessageAfterRedirect(match ($acao) {
            'autorizar' => 'Acesso concedido.',
            'revogar' => 'Concessão revogada.',
            'modo' => 'Modo de acesso atualizado.',
        });
        unset($_SESSION['glpimenu']);
        Html::redirect($url . '?funcao=' . $funcao);
    }
    if ($metodo !== 'GET') {
        throw new InvalidArgumentException('Use o formulário de permissões.');
    }
    $funcao = PermissoesDaFerramenta::lerFuncao($_GET['funcao'] ?? $funcao);
} catch (RedirectException $redirecionamento) {
    throw $redirecionamento;
} catch (DomainException | InvalidArgumentException $excecao) {
    $erro = $excecao->getMessage();
    http_response_code(400);
} catch (RuntimeException) {
    $erro = 'Não foi possível salvar a alteração. Consulte as concessões registradas.';
    http_response_code(500);
}

try {
    $configuracao = PermissoesDaFerramenta::listar($funcao);
} catch (DomainException $excecao) {
    $erro ??= $excecao->getMessage();
    http_response_code(409);
} catch (RuntimeException) {
    $erro ??= 'Não foi possível carregar as permissões.';
    http_response_code(500);
}

Html::header('Permissões do ADManagement', $_SERVER['PHP_SELF'], 'plugins', MenuDaFerramenta::class, 'permissoes');
InterfaceDaFerramenta::mostrarInicio($url_plugin, 'permissoes', true);
if ($erro !== null) {
    echo '<p class="alert alert-danger" role="alert">' . htmlescape($erro) . '</p>';
}
ApresentacaoDasPermissoes::mostrar($url, $funcao, $configuracao);
InterfaceDaFerramenta::mostrarFim();
Html::footer();
