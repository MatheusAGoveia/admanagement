<?php

// Entrada da fila: carrega o GLPI, consulta os dados autorizados e mostra a página.

use GlpiPlugin\Admanagement\AcessoGlpi;

use GlpiPlugin\Admanagement\EnderecoDaFerramenta;

use GlpiPlugin\Admanagement\ConsultaDeChamados;

use GlpiPlugin\Admanagement\EntradaDaFerramenta;

use GlpiPlugin\Admanagement\FormularioDaSolicitacao;

use GlpiPlugin\Admanagement\ImportadorDaSolicitacao;

use GlpiPlugin\Admanagement\InterfaceDaFerramenta;

use GlpiPlugin\Admanagement\LeitorDoFormmanager;

use GlpiPlugin\Admanagement\MenuDaFerramenta;

use GlpiPlugin\Admanagement\ResumoDaSolicitacao;

// A entrada depende do bootstrap oficial, no diretório plugins/ ou marketplace/.

// O kernel do GLPI já preparou a aplicação antes de incluir esta entrada.

// O controlador inclui esta entrada em escopo próprio; importa a conexão nativa.

global $DB;

// A autorização ocorre no servidor antes do cabeçalho ou de qualquer conteúdo.

// Prepara o contexto de consulta e o estado inicial da página.

$contexto = AcessoGlpi::obterContextoDoTecnico();

$pagina = 1;

$resultado = [

    'chamados' => [],

    'tem_proxima' => false

];

$impedimentos = [];

$resumos = [];

$chamado_selecionado = null;

$identificador_selecionado = null;

$erro_fila = null;

$url_plugin = EnderecoDaFerramenta::raiz();

// --- LEITURA DA FILA REAL, SEM ALTERAR CHAMADOS OU FORMULÁRIOS ---

try {

    $pagina_recebida = 1;

    // Usa a página enviada na URL somente depois de validar seu identificador.

    if (isset($_GET['pagina'])) {

        $pagina_recebida = $_GET['pagina'];

    }

    $pagina = EntradaDaFerramenta::lerIdentificador($pagina_recebida);

    // Selecionar a prévia é somente leitura e aceita apenas um identificador decimal válido.

    if (isset($_GET['chamado'])) {

        $identificador_selecionado = EntradaDaFerramenta::lerIdentificador($_GET['chamado']);

    }

    // Recusa uma página que a consulta limitaria silenciosamente a outro número.

    if ($pagina > ConsultaDeChamados::LIMITE_DE_PAGINAS) {

        throw new InvalidArgumentException('A página solicitada ultrapassa o limite de navegação da fila.');

    }

    // Consulta os chamados autorizados e vinculados antes de carregar os detalhes dos formulários.
    $leitor = new LeitorDoFormmanager($DB);
    $consulta = new ConsultaDeChamados($DB);
    $resultado = $consulta->listar($contexto, $pagina, $leitor);
    $formularios = $leitor->listarFormularios(array_column($resultado['chamados'], 'id'));

    // Confere a elegibilidade de cada chamado sem criar rascunhos durante a listagem.

    foreach ($resultado['chamados'] as $chamado) {

        $resumos[$chamado['id']] = ResumoDaSolicitacao::preparar($chamado, $formularios);

        // A prévia nunca consulta dados de um ID que não esteja na página autorizada da fila.

        if ($chamado['id'] === $identificador_selecionado) {

            $chamado_selecionado = $chamado;

            // Relê a descrição somente da origem única selecionada, conferindo novamente o escopo e Ticket::can.

            if ($resumos[$chamado['id']]['formulario'] !== null) {

                $chamado_selecionado = $consulta->consultar($chamado['id'], $contexto, true);

            }

        }

        try {

            // Aqui a importação só confere os dados; o resultado não é salvo.

            $operacao = ImportadorDaSolicitacao::importar($chamado, $formularios, $contexto);
            if (!isset($contexto['funcoes'][$operacao['tipo']])) {
                $impedimentos[$chamado['id']] = 'Seu acesso permite consultar o chamado. A operação solicitada precisa de uma autorização.';
            }

        } catch (DomainException $erro) {

            // Associa o impedimento da origem ao chamado correspondente para explicá-lo na fila.

            // O impedimento pertence a esse chamado e não impede mostrar os demais.

            $impedimentos[$chamado['id']] = $erro->getMessage();

        }

    }

} catch (\Glpi\Exception\Http\AccessDeniedHttpException $erro) {

    // Uma perda de leitura durante a releitura individual mantém a recusa nativa, sem expor a descrição.

    throw $erro;

} catch (DomainException | InvalidArgumentException $erro) {

    // Apresenta entradas inválidas ou impedimentos de negócio como erro da consulta.

    // Entradas inválidas e pendências conhecidas podem ser explicadas ao técnico.

    $erro_fila = $erro->getMessage();

    http_response_code(400);

} catch (Throwable $erro) {

    // Oculta detalhes internos do banco ao informar uma falha inesperada de leitura.

    // Não expor SQL, stack trace ou informações da infraestrutura na página do técnico.

    $erro_fila = 'Não foi possível consultar a fila. Verifique a conexão GLPI e a estrutura instalada do formmanager.';

    http_response_code(500);

}

// Uma falha da origem não pode apresentar botões de importação como se a elegibilidade estivesse conferida.

if ($erro_fila !== null) {

    // Preserva os chamados já lidos, mostrando o impedimento para cada um.

    foreach ($resultado['chamados'] as $chamado_visivel) {

        $impedimentos[$chamado_visivel['id']] = 'Importação não verificada: ' . $erro_fila;

    }

}

// --- APRESENTAÇÃO PHP ---

Html::header('ADManagement', $_SERVER['PHP_SELF'], 'plugins', MenuDaFerramenta::class);

InterfaceDaFerramenta::mostrarInicio(

    $url_plugin,

    'solicitacoes',

    AcessoGlpi::podeConfigurar()

);

?>
<?php

// Mostra o motivo que impediu carregar a fila.

if ($erro_fila !== null) {

    ?>
    <div class="alert alert-danger" role="alert"><?= htmlescape($erro_fila) ?></div>
<?php

}

?>
<p class="alert alert-info"><?= htmlescape(\GlpiPlugin\Admanagement\PoliticaDeVisibilidade::descrever($contexto)) ?></p>
<div class="contas-layout">
    <div class="contas-coluna-fila">
        <?php

        FormularioDaSolicitacao::mostrarFila(

            $resultado['chamados'],

            $impedimentos,

            $url_plugin . '/front/revisao.php',

            $chamado_selecionado['id'] ?? null,

            $resumos,

            $url_plugin . '/front/index.php?pagina=' . $pagina

        );

        ?>
        <?php

        // Apresenta a paginação apenas quando a consulta da fila pode ser utilizada.

        if ($erro_fila === null) {

            ?>
            <nav class="contas-paginacao" aria-label="Páginas da fila">
                <?php

                // Oferece retorno à página anterior sem criar uma página zero.

                if ($pagina > 1) {

                    ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= htmlescape($url_plugin

                        . '/front/index.php?pagina='

                        . ($pagina - 1)) ?>">Anterior</a>
                <?php

                }

                ?>
                <span>Página <?= $pagina ?></span>
                <?php

                // Oferece avanço somente quando há registros adicionais e o limite de páginas permite.

                if ($resultado['tem_proxima'] && $pagina < ConsultaDeChamados::LIMITE_DE_PAGINAS) {

                    ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= htmlescape($url_plugin

                        . '/front/index.php?pagina='

                        . ($pagina + 1)) ?>">Próxima</a>
                <?php

                }

                ?>
            </nav>
        <?php

        }

        ?>
    </div>
    <div class="contas-trabalho contas-detalhes">
        <?php

        // Apenas a seleção presente na fila autorizada recebe a prévia; o GET não cria rascunho.

        if ($chamado_selecionado !== null) {

            FormularioDaSolicitacao::mostrarPrevia(

                $chamado_selecionado,

                $resumos[$chamado_selecionado['id']],

                $url_plugin . '/front/revisao.php',

                $impedimentos[$chamado_selecionado['id']] ?? null

            );

        } else {

            // Um ID fora da página não revela se existe nem permite buscar sua origem isoladamente.

            if ($identificador_selecionado !== null) {

                echo '<p class="alert alert-warning">O chamado selecionado não está disponível nesta página da fila autorizada.</p>';

            }

            InterfaceDaFerramenta::mostrarFormularioVazio();

            InterfaceDaFerramenta::mostrarDestinoPendente();

        }

        ?>
    </div>
</div>
<?php

InterfaceDaFerramenta::mostrarFim();

// Encerra a estrutura visual iniciada pelo cabeçalho nativo.

Html::footer();

