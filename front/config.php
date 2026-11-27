<?php

// Entrada administrativa de setores, concessões e conexões com o diretório.

use GlpiPlugin\Admanagement\AcessoGlpi;

use GlpiPlugin\Admanagement\EnderecoDaFerramenta;

use GlpiPlugin\Admanagement\MenuDaFerramenta;

use GlpiPlugin\Admanagement\ConfiguracaoDoDiretorio;

use GlpiPlugin\Admanagement\ApresentacaoDaConfiguracao;

use Glpi\Exception\Http\AccessDeniedHttpException;

use Glpi\Exception\RedirectException;

use GlpiPlugin\Admanagement\ConfiguracaoDeVisibilidade;

use GlpiPlugin\Admanagement\ApresentacaoDaVisibilidade;

use GlpiPlugin\Admanagement\InterfaceDaFerramenta;

// O kernel do GLPI já carregou a sessão, as classes e a conexão da aplicação.

// A permissão administrativa é conferida antes de mostrar ou salvar a tela.

// Reautenticação nativa pode repetir um POST; a senha LDAP não deve entrar nesse conteúdo da sessão.

if (isset($_POST['senha_bind']) && $_POST['senha_bind'] !== '' && !empty($_SESSION['glpiID'])) {

    global $kernel;

    // A identidade expirada exige redigitar a credencial após a reautenticação, sem guardá-la para repetição.

    if (!\Glpi\Security\ReAuth\ReAuthManager::getInstance()->isReAuthenticated()) {

        unset($_POST['senha_bind']);

        $kernel->getMainRequest()->request->remove('senha_bind');

        $kernel->getMainRequest()->request->set('senha_descartada_reauth', '1');

    }

}

Session::checkLoginUser();
$funcoes_configuracao = AcessoGlpi::funcoesAtivas();
$pode_setores = isset($funcoes_configuracao['config_setores']);
$pode_editar_ldap = isset($funcoes_configuracao['config_ldap']);
$pode_testar_ldap = isset($funcoes_configuracao['testar_ldap']);
if (!$pode_setores && !$pode_editar_ldap && !$pode_testar_ldap) {
    throw new AccessDeniedHttpException('Você não tem acesso às configurações do ADManagement.');
}
AcessoGlpi::exigirAdministracaoDaFuncao($pode_setores ? 'config_setores' : ($pode_editar_ldap ? 'config_ldap' : 'testar_ldap'));
$administrador = AcessoGlpi::podeConfigurar();

$erro_configuracao = null;

$mensagem_configuracao = 'Configuração salva e conferida.';

// No GLPI 12, o listener nativo verifica os cabeçalhos de origem antes desta entrada.

// Não duplicar a validação nem exigir um token que deixou de fazer parte dos formulários.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        // Um POST repetido após a reautenticação não pode conservar silenciosamente uma senha antiga.

        if (($_POST['senha_descartada_reauth'] ?? '') === '1') {

            throw new InvalidArgumentException('A sessão administrativa precisou de reautenticação. Digite novamente a senha LDAP e salve a conexão.');

        }

        // A própria classe de configuração valida os IDs e o escopo das entidades.

        $acao_configuracao = $_POST['acao_configuracao'] ?? '';

        // Encaminha cada ação para sua validação antes de alterar configurações próprias.

        if ($acao_configuracao === 'salvar_visibilidade') {

            ConfiguracaoDeVisibilidade::alterar($_POST);

        } elseif ($acao_configuracao === 'restaurar_visibilidade') {

            // A recuperação preserva o documento inválido e exige confirmação do Super-Admin.

            ConfiguracaoDeVisibilidade::restaurar($_POST);

        } elseif ($acao_configuracao === 'salvar_diretorio') {

            // Salva os parâmetros da conexão antes de qualquer teste de autenticação ou consulta.

            ConfiguracaoDoDiretorio::salvar($_POST);

        } elseif ($acao_configuracao === 'testar_diretorio') {

            // Consulta somente a conexão salva e usa o adaptador real, sem qualquer escrita AD.

            $mensagem_configuracao = ConfiguracaoDoDiretorio::testar(\GlpiPlugin\Admanagement\EntradaDaFerramenta::lerIdentificador($_POST['dominio_id'] ?? null));

        } else {

            // Recusa comandos administrativos que não fazem parte das ações conhecidas.

            throw new InvalidArgumentException('Ação administrativa inválida.');

        }

        Session::addMessageAfterRedirect($mensagem_configuracao);

        // Limpa o menu da sessão para que os links sejam montados com a nova configuração.

        unset($_SESSION['glpimenu']);

        // O redirecionamento evita reenviar o POST ao atualizar a página.

        $secao = match ($acao_configuracao) {
            'salvar_diretorio', 'testar_diretorio' => '#conexoes-ldap',
            default => '',
        };
        Html::redirect(EnderecoDaFerramenta::raiz() . '/front/config.php' . $secao);

    } catch (AccessDeniedHttpException | RedirectException $erro) {

        // Devolve o redirecionamento ao kernel GLPI, evitando tratá-lo como erro de gravação.

        throw $erro;

    } catch (InvalidArgumentException | RuntimeException | DomainException $erro) {

        // Exibe falhas de validação ou persistência sem anunciar sucesso da configuração.

        // A falha é mostrada na mesma tela, sem anunciar sucesso na gravação.

        $erro_configuracao = $erro->getMessage();

        http_response_code(400);

    } finally {

        // A senha nunca é reapresentada após validação, erro ou redirecionamento.

        unset($_POST['senha_bind']);

    }

}

// A apresentação só começa depois de autorizar e tratar uma eventual gravação.

Html::header(

    'Configuração - ADManagement',

    $_SERVER['PHP_SELF'],

    'plugins',

    MenuDaFerramenta::class,

    'configuracao'

);

InterfaceDaFerramenta::mostrarInicio(

    EnderecoDaFerramenta::raiz(),

    'configuracao',

    $administrador

);

?>
<div class="contas-cartao contas-configuracao">
    <div class="contas-cabecalho"><h2>Configuração do ADManagement</h2></div>
    <div class="contas-corpo">
            <?php if ($administrador): ?>
                <a class="btn btn-outline-primary" href="<?= htmlescape(EnderecoDaFerramenta::raiz() . '/front/permissoes.php') ?>">Gerenciar permissões</a>
            <?php endif; ?>
            <?php

            // Apresenta o erro de configuração somente quando a ação anterior falhou.

            if ($erro_configuracao !== null) {

                ?>
                <div class="alert alert-danger" role="alert"><?= htmlescape($erro_configuracao) ?></div>
            <?php

            }

            ?>

    </div>
</div>
<?php

$url_configuracao = EnderecoDaFerramenta::raiz() . '/front/config.php';
if ($administrador) {
    ApresentacaoDaConfiguracao::mostrarAcesso();
}
if ($pode_setores) {
    ApresentacaoDaVisibilidade::mostrar($url_configuracao);
}
if ($pode_editar_ldap || $pode_testar_ldap) {
    ApresentacaoDaConfiguracao::mostrarDiretorios($url_configuracao, $pode_editar_ldap, $pode_testar_ldap);
}

InterfaceDaFerramenta::mostrarFim();

// Finaliza a página usando a estrutura visual padrão do GLPI.

Html::footer();

