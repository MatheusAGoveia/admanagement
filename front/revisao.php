<?php

// Entrada das ações de importação, revisão, descarte e execução explicitamente confirmada.

use Glpi\Exception\Http\AccessDeniedHttpException;

use Glpi\Exception\RedirectException;

use GlpiPlugin\Admanagement\RevisaoDaOperacao;

use GlpiPlugin\Admanagement\AcessoGlpi;

use GlpiPlugin\Admanagement\EnderecoDaFerramenta;

use GlpiPlugin\Admanagement\ConsultaDeChamados;

use GlpiPlugin\Admanagement\EntradaDaFerramenta;

use GlpiPlugin\Admanagement\FormularioDaSolicitacao;

use GlpiPlugin\Admanagement\ImportadorDaSolicitacao;

use GlpiPlugin\Admanagement\InterfaceDaFerramenta;

use GlpiPlugin\Admanagement\LeitorDoFormmanager;

use GlpiPlugin\Admanagement\MenuDaFerramenta;

use GlpiPlugin\Admanagement\CoordenadorDaRevisao;

use GlpiPlugin\Admanagement\RepositorioDeOperacoes;

use GlpiPlugin\Admanagement\RepositorioDeRascunhos;

use GlpiPlugin\Admanagement\RevisorDaOperacao;

use GlpiPlugin\Admanagement\ExecucaoDoDiretorio;

use GlpiPlugin\Admanagement\ApresentacaoDaOperacao;

// O kernel já carregou as classes, a sessão e a conexão pertencentes ao GLPI.

// O controlador inclui a entrada em seu próprio escopo; importa a conexão nativa.

global $DB;

// --- AUTORIZAÇÃO ANTES DE QUALQUER LEITURA OU SAÍDA ---

$contexto = AcessoGlpi::obterContextoDoTecnico();

// Os endereços usam a URL base do plugin informada pelo GLPI.

$url_plugin = EnderecoDaFerramenta::raiz();

$url_revisao = $url_plugin . '/front/revisao.php';

// Estado inicial usado tanto na abertura da revisão quanto na apresentação de erros.

$chamado_id = null;

$rascunho = null;

$base = null;

$erro_revisao = null;

$origem_mudou = false;

$tentativas = [];

try {

    // Aceita somente abertura por GET ou ação de formulário por POST.

    $metodo = 'GET';

    // Lê o método HTTP informado pelo servidor, mantendo GET como padrão quando ausente.

    if (isset($_SERVER['REQUEST_METHOD'])) {

        $metodo = $_SERVER['REQUEST_METHOD'];

    }

    // Recusa métodos diferentes dos usados para consulta e envio dos formulários.

    if (!in_array($metodo, [

        'GET',

        'POST'

    ], true)) {

        throw new InvalidArgumentException('Utilize uma consulta ou uma ação do formulário.');

    }

    // GET abre a revisão; POST envia uma ação do formulário.

    if ($metodo === 'POST') {

        $entrada = $_POST;

    } else {

        // Obtém os dados da URL na abertura da revisão, sem tratá-los como ação de gravação.

        $entrada = $_GET;

    }

    // O formulário envia chamado_id; a URL de consulta também pode usar id.

    $identificador_recebido = null;

    // Prioriza o identificador explícito do chamado enviado pelo formulário.

    if (isset($entrada['chamado_id'])) {

        $identificador_recebido = $entrada['chamado_id'];

    } elseif (isset($entrada['id'])) {

        // Aceita o parâmetro id usado nos links de abertura da revisão.

        $identificador_recebido = $entrada['id'];

    }

    // Revalida entidade, atribuição e leitura nativa do chamado antes de recuperar o trabalho da sessão.

    $chamado_id = EntradaDaFerramenta::lerIdentificador($identificador_recebido);

    $consulta = new ConsultaDeChamados($DB);

    $chamado = $consulta->consultar($chamado_id, $contexto);

    // O trabalho e a auditoria pertencem à entidade do chamado, mesmo numa seleção recursiva.

    $contexto['entidade_id'] = $chamado['entities_id'];

    $rascunho = RepositorioDeRascunhos::consultar($chamado_id, $contexto);

    $tentativas = ExecucaoDoDiretorio::doChamado($chamado_id, $contexto);
    $tentativas = array_filter($tentativas, static fn(array $tentativa): bool => isset($contexto['funcoes'][$tentativa['tipo']]));

    // Descartar trabalho local não exige que o formulário continue aprovado.

    $acao = null;

    // Procura comandos de trabalho somente em requisições POST.

    if ($metodo === 'POST') {

        // Lê a ação quando o formulário efetivamente enviou esse campo.

        if (isset($_POST['acao'])) {

            $acao = $_POST['acao'];

        }

    }

    // Trata o descarte local antes da aprovação da origem, pois descartar não executa efeitos externos.

    if ($metodo === 'POST' && $acao === 'descartar') {
        if ($rascunho !== null && !isset($contexto['funcoes'][$rascunho['tipo']])) {
            throw new AccessDeniedHttpException('Você não tem acesso a esta operação por chamado.');
        }

        $confirmar_descarte = null;

        // Obtém a confirmação explícita do descarte, sem presumir aceitação do técnico.

        if (isset($_POST['confirmar_descarte'])) {

            $confirmar_descarte = $_POST['confirmar_descarte'];

        }

        // Recusa o descarte que não foi confirmado pelo campo esperado.

        if ($confirmar_descarte !== '1') {

            throw new InvalidArgumentException('Confirme o descarte do rascunho.');

        }

        $revisao_recebida = null;

        // Lê o número de revisão enviado para impedir que uma aba antiga descarte trabalho recente.

        if (isset($_POST['revisao'])) {

            $revisao_recebida = $_POST['revisao'];

        }

        $revisao_esperada = EntradaDaFerramenta::lerIdentificador($revisao_recebida);

        // Impede descartar um rascunho ausente ou modificado depois da abertura da aba.

        if ($rascunho === null || $rascunho['revisao'] !== $revisao_esperada) {

            throw new DomainException('O rascunho mudou. Recarregue antes de descartar.');

        }

        RepositorioDeOperacoes::doGlpi()->registrar('DESCARTADO', $rascunho, $contexto);

        RepositorioDeRascunhos::descartar($chamado_id, $contexto, $revisao_esperada);

        Session::addMessageAfterRedirect('Rascunho local descartado. O chamado e o formulário foram preservados.');

        Html::redirect($url_plugin . '/front/index.php');

    }

    // Reconciliar lê o resultado anterior, mesmo se a aprovação foi revogada; nunca autoriza outro efeito.

    if ($metodo === 'POST' && $acao === 'reconciliar_ad') {

        $execucao_id = EntradaDaFerramenta::lerIdentificador($entrada['execucao_id'] ?? null);

        $tentativa_selecionada = null;

        // O POST não escolhe o formulário: a origem vem exclusivamente do registro autorizado no banco.
        foreach ($tentativas as $tentativa) {
            // Uma tentativa de outro chamado, técnico ou entidade nunca integra esta lista.
            if ((int) $tentativa['id'] === $execucao_id) {
                $tentativa_selecionada = $tentativa;
                break;
            }
        }

        // A perda do rascunho não elimina a tentativa, mas também não amplia o acesso ao histórico.
        if ($tentativa_selecionada === null) {
            throw new DomainException('Não há tentativa própria deste chamado para conferir.');
        }

        $origem_execucao = ['chamado_id' => $chamado_id, 'formulario_id' => (int) $tentativa_selecionada['formularios_id']];

        $resultado = (new \GlpiPlugin\Admanagement\OperadorDoDiretorio())->reconciliar($execucao_id, $origem_execucao, $contexto);

        // Uma tentativa antiga não pode substituir o resultado de outro trabalho importado depois.
        if ($rascunho !== null && ($rascunho['resultado_ad']['execucao_id'] ?? null) === $execucao_id) {
            $revisao_anterior = $rascunho['revisao'];
            $rascunho['resultado_ad'] = $resultado;
            $rascunho['revisao']++;
            RepositorioDeRascunhos::salvarResultadoExterno(
                $rascunho,
                $revisao_anterior,
                /** Registra a conferência sem colocar o resultado externo sob rollback local. */
                static function (array $salvo) use ($contexto): void {
                    RepositorioDeOperacoes::doGlpi()->registrar('RECONCILIACAO_AD', $salvo, $contexto);
                }
            );
        }

        Session::addMessageAfterRedirect($resultado['estado'] . ' · ' . $resultado['detalhe']);

        Html::redirect($url_revisao . '?id=' . $chamado_id);

    }

    // A origem é relida também no GET; rascunho salvo não mantém uma aprovação antiga válida.

    $leitor = new LeitorDoFormmanager($DB);

    $formularios = $leitor->listarFormularios([$chamado_id]);

    $base = ImportadorDaSolicitacao::importar($chamado, $formularios, $contexto);
    if (!isset($contexto['funcoes'][$base['tipo']])) {
        throw new AccessDeniedHttpException('Você não tem acesso a esta operação por chamado.');
    }

    // A assinatura detecta se os dados relevantes mudaram depois da importação anterior.

    $origem_mudou = $rascunho !== null && $rascunho['assinatura_origem'] !== $base['assinatura_origem'];

    // Inutiliza o resumo quando origem, contexto, configuração ou evidências observadas perderam validade.

    if (

        $rascunho !== null

        && !RevisaoDaOperacao::continuaValida($rascunho, $base, $contexto)

    ) {

        RepositorioDeRascunhos::invalidarConfirmacao($chamado_id, $contexto);

        $rascunho = RepositorioDeRascunhos::consultar($chamado_id, $contexto);

    }

    // --- AÇÕES POST; O LISTENER NATIVO DO GLPI 12 JÁ CONFERIU A ORIGEM ---

    if ($metodo === 'POST') {

        // Somente as ações explícitas listadas podem prosseguir após a releitura da origem.

        if (

            !is_string($acao)

            || !in_array(

                $acao,

                [

                    'importar',

                    'reimportar',

                    'salvar',

                    'consultar_ous',

                    'consultar_diretorio',

                    'preparar_resumo',

                    'confirmar_revisao',

                    'buscar_pastas', 'buscar_pastas_solicitadas', 'selecionar_pastas', 'preparar_ad', 'executar_ad'

                ],

                true

            )

        ) {

            throw new InvalidArgumentException('A ação solicitada não está disponível.');

        }
        // Reimportar usa o serviço atual. Os demais comandos de trabalho operam sobre a revisão guardada.
        if (!in_array($acao, ['importar', 'reimportar'], true) && $rascunho !== null && !isset($contexto['funcoes'][$rascunho['tipo']])) {
            throw new AccessDeniedHttpException('Você não tem acesso à operação da revisão guardada.');
        }
        if (in_array($acao, ['consultar_ous', 'consultar_diretorio'], true) && !isset($contexto['funcoes']['consultas_ad'])) {
            throw new AccessDeniedHttpException('Você não tem acesso à consulta de login, duplicidades e OUs.');
        }
        if (in_array($acao, ['buscar_pastas', 'buscar_pastas_solicitadas', 'selecionar_pastas'], true)
            && !isset($contexto['funcoes']['pastas'])) {
            throw new AccessDeniedHttpException('Você não tem acesso à busca ou seleção de grupos de pastas.');
        }

        // O resultado do AD não participa do rollback de alterações locais: o efeito externo já pode existir.
        if ($acao === 'executar_ad') {
            // A revisão e a origem ainda precisam corresponder antes de encaminhar a confirmação explícita.
            if ($rascunho === null || $origem_mudou) {
                throw new DomainException('Importe e revise a origem atual antes de executar.');
            }
            $revisado = CoordenadorDaRevisao::processar($acao, $rascunho, $base, $contexto, $_POST, $DB);
            $auditoria_confirmada = RepositorioDeRascunhos::salvarResultadoExterno(
                $revisado,
                EntradaDaFerramenta::lerIdentificador($_POST['revisao'] ?? null),
                /** A falha deste evento não pode apagar o ID da tentativa já reservada no banco. */
                static function (array $salvo) use ($contexto, $rascunho): void {
                    RepositorioDeOperacoes::doGlpi()->registrar('EXECUCAO_AD', $salvo, $contexto, $rascunho);
                }
            );
            Session::addMessageAfterRedirect($auditoria_confirmada
                ? 'Resultado disponível no painel da operação. O chamado não foi finalizado automaticamente.'
                : 'Resultado preservado. Houve falha na auditoria complementar; confira o aviso no painel.');
            Html::redirect($url_revisao . '?id=' . $chamado_id);
        }

        RepositorioDeRascunhos::comAuditoria(

            /**
             * Agrupa a alteração local e seu evento de auditoria; falha durável reverte apenas o
             * rascunho.
             */

            function () use ($acao, $base, $origem_mudou, $rascunho, $chamado_id, $contexto, $DB): void {

                // Substitui as correções locais pela origem atual somente na ação explícita de reimportação.

                if ($acao === 'reimportar') {

                    // Reimportar substitui as correções, por isso exige uma confirmação separada.

                    $confirmar_reimportacao = null;

                    // Obtém a confirmação exigida para substituir o trabalho corrigido.

                    if (isset($_POST['confirmar_reimportacao'])) {

                        $confirmar_reimportacao = $_POST['confirmar_reimportacao'];

                    }

                    // Bloqueia a reimportação sem consentimento explícito para perder as correções locais.

                    if ($confirmar_reimportacao !== '1') {

                        throw new InvalidArgumentException('Confirme a substituição das correções pelos dados atuais da origem.');

                    }

                    $revisao_recebida = null;

                    // Recupera a revisão esperada pela aba antes de substituir o rascunho.

                    if (isset($_POST['revisao'])) {

                        $revisao_recebida = $_POST['revisao'];

                    }

                    $revisao_esperada = EntradaDaFerramenta::lerIdentificador($revisao_recebida);

                    RepositorioDeRascunhos::guardarInicial($base, true, $revisao_esperada);

                } elseif ($origem_mudou) {

                    // Interrompe ações sobre uma origem diferente da importada até ocorrer nova importação confirmada.

                    throw new DomainException('Os dados relevantes da origem mudaram. Faça nova importação antes de continuar.');

                } elseif ($acao === 'importar') {

                    // Sem substituição, uma importação mantém o rascunho que já existe.

                    RepositorioDeRascunhos::guardarInicial($base);

                } else {

                    // Salvar exige um rascunho anterior e a revisão esperada pela aba atual.

                    if ($rascunho === null) {

                        throw new DomainException('Importe a solicitação antes de salvar uma revisão.');

                    }

                    $revisao_recebida = null;

                    // Lê a revisão enviada pela aba antes de aplicar suas alterações.

                    if (isset($_POST['revisao'])) {

                        $revisao_recebida = $_POST['revisao'];

                    }

                    $revisao_esperada = EntradaDaFerramenta::lerIdentificador($revisao_recebida);

                    $revisado = $acao === 'salvar'

                        ? RevisorDaOperacao::aplicar(

                            $rascunho,

                            $_POST

                        )

                        : CoordenadorDaRevisao::processar(

                            $acao,

                            $rascunho,

                            $base,

                            $contexto,

                            $_POST,

                            $DB

                        );

                    RepositorioDeRascunhos::salvar($revisado, $revisao_esperada);

                }

                $salvo = RepositorioDeRascunhos::consultar($chamado_id, $contexto);

                $eventos = [

                    'importar' => 'IMPORTADO',

                    'reimportar' => 'REIMPORTADO',

                    'salvar' => 'CORRIGIDO',

                    'consultar_ous' => 'CONSULTA_OUS',

                    'consultar_diretorio' => 'CONSULTA_DIRETORIO',

                    'preparar_resumo' => 'RESUMO_PREPARADO',

                    'confirmar_revisao' => 'REVISAO_CONFIRMADA',

                    'buscar_pastas' => 'CONSULTA_PASTAS', 'buscar_pastas_solicitadas' => 'CONSULTA_PASTAS', 'selecionar_pastas' => 'SELECAO_PASTAS',

                    'preparar_ad' => 'PREVIA_AD'

                ];

                RepositorioDeOperacoes::doGlpi()->registrar($eventos[$acao], $salvo, $contexto, $rascunho);

            }

        );

        Session::addMessageAfterRedirect('Dados de trabalho salvos na sessão. Nenhuma operação no AD ou no chamado foi executada.');

        Html::redirect($url_revisao . '?id=' . $chamado_id);

    }

} catch (AccessDeniedHttpException | RedirectException $erro) {

    // Devolve ao kernel as recusas de acesso e os redirecionamentos nativos do GLPI 12.

    throw $erro;

} catch (DomainException | InvalidArgumentException $erro) {

    // Apresenta impedimentos de negócio ou entradas inválidas sem expor falhas internas.

    // Conflito de estado usa HTTP 409; entrada inválida usa HTTP 400.

    if (

        $rascunho !== null

        && $chamado_id !== null

        && ($base === null

        || $origem_mudou)

    ) {

        RepositorioDeRascunhos::invalidarConfirmacao($chamado_id, $contexto);

        $rascunho = RepositorioDeRascunhos::consultar($chamado_id, $contexto);

    }

    $erro_revisao = $erro->getMessage();

    // Usa HTTP 409 quando a revisão conflita com o estado atual do trabalho ou da origem.

    if ($erro instanceof DomainException) {

        http_response_code(409);

    } else {

        // Usa HTTP 400 quando o conteúdo enviado não possui o formato esperado.

        http_response_code(400);

    }

} catch (Throwable $erro) {

    // Falhas internas recebem uma mensagem geral, sem detalhes do banco ou da infraestrutura.

    $erro_revisao = 'Não foi possível carregar a revisão. Confira a conexão GLPI e a estrutura instalada da origem.';

    http_response_code(500);

}

// A fila lateral reutiliza o mesmo escopo e as mesmas regras da página inicial.

// Sua falha é auxiliar e não pode substituir o resultado da revisão selecionada.

$resultado_fila = [

    'chamados' => [],

    'tem_proxima' => false

];

$impedimentos_fila = [];

$erro_fila_lateral = null;

try {

    $leitor_fila = new LeitorDoFormmanager($DB);
    $resultado_fila = (new ConsultaDeChamados($DB))->listar($contexto, leitor: $leitor_fila);
    $formularios_da_fila = $leitor_fila->listarFormularios(array_column($resultado_fila['chamados'], 'id'));
    // Verifica os impedimentos de cada item lateral sem importar trabalho adicional.

    foreach ($resultado_fila['chamados'] as $chamado_da_fila) {

        try {

            // A leitura para exibir a fila não cria nem substitui rascunhos.

            $operacao = ImportadorDaSolicitacao::importar($chamado_da_fila, $formularios_da_fila, $contexto);
            if (!isset($contexto['funcoes'][$operacao['tipo']])) {
                $impedimentos_fila[$chamado_da_fila['id']] = 'Seu acesso precisa de autorização para a operação solicitada.';
            }

        } catch (DomainException $erro) {

            // Guarda o impedimento específico do item lateral, preservando a revisão principal.

            $impedimentos_fila[$chamado_da_fila['id']] = $erro->getMessage();

        }

    }

} catch (Throwable $erro) {

    // Isola falhas da fila lateral para que não substituam o resultado do chamado selecionado.

    $resultado_fila = [

        'chamados' => [],

        'tem_proxima' => false

    ];

    $erro_fila_lateral = 'Não foi possível atualizar a fila lateral. Volte à fila para tentar novamente.';

}

// --- VISUALIZAÇÃO GET OU EXPLICAÇÃO DE UMA PENDÊNCIA ---

Html::header(

    'Revisão da solicitação',

    $_SERVER['PHP_SELF'],

    'plugins',

    MenuDaFerramenta::class

);

InterfaceDaFerramenta::mostrarInicio(

    $url_plugin,

    'solicitacoes',

    AcessoGlpi::podeConfigurar()

);

?>
<p class="alert alert-info"><?= htmlescape(\GlpiPlugin\Admanagement\PoliticaDeVisibilidade::descrever($contexto)) ?></p>
<div class="contas-layout">
    <div class="contas-coluna-fila">
        <?php

        FormularioDaSolicitacao::mostrarFila($resultado_fila['chamados'], $impedimentos_fila, $url_revisao, $chamado_id);

        ?>
        <?php

        // Informa falha da fila lateral somente quando sua atualização não foi concluída.

        if ($erro_fila_lateral !== null) {

            ?>
            <p class="contas-nota" role="status"><?= htmlescape($erro_fila_lateral) ?></p>
        <?php

        }

        ?>
        <nav class="contas-paginacao" aria-label="Navegação da fila">
            <a href="<?= htmlescape($url_plugin . '/front/index.php') ?>">Voltar à fila</a>
            <?php

            // Indica que a fila completa possui mais chamados além dos itens laterais exibidos.

            if ($resultado_fila['tem_proxima']) {

                ?>
                <span class="contas-nota">Mais chamados na fila completa.</span>
            <?php

            }

            ?>
        </nav>
    </div>
    <div class="contas-trabalho">
        <?php ApresentacaoDaOperacao::mostrarTentativas($tentativas, (int) $chamado_id, $url_revisao); ?>
        <?php

        // Mostra o erro da revisão quando uma consulta ou ação foi recusada.

        if ($erro_revisao !== null) {

            ?>
            <div class="alert alert-danger" role="alert"><?= htmlescape($erro_revisao) ?></div>
        <?php

        }

        ?>
        <?php

        // Solicita reimportação confirmada quando a origem já não corresponde ao trabalho salvo.

        if ($base !== null && $origem_mudou) {

            ?>
            <div class="alert alert-warning">A revisão anterior não corresponde mais à origem. Reimportar substitui somente suas correções locais.</div>
            <?php

            FormularioDaSolicitacao::mostrarImportacao($chamado_id, $url_revisao, $rascunho);

            ?>
        <?php

        } elseif ($base !== null && $rascunho === null) {

            // Oferece a primeira importação quando há origem válida e nenhum rascunho local.

            ?>
            <?php

            FormularioDaSolicitacao::mostrarImportacao($chamado_id, $url_revisao);

            ?>
        <?php

        } elseif ($base !== null && $rascunho !== null) {

            // Exibe os campos editáveis quando origem e rascunho estão disponíveis.

            ?>
            <?php

            FormularioDaSolicitacao::mostrarRevisao($rascunho, $url_revisao, $contexto['funcoes']);

            // Consulta a origem completa já autorizada nesta requisição, sem copiá-la para o rascunho.

            FormularioDaSolicitacao::mostrarCamposDaOrigem(ImportadorDaSolicitacao::consultarOrigem($chamado, $formularios));

            ?>
        <?php

        }

        ?>
        <?php

        // Mostra os painéis vazios quando ainda não existe uma revisão utilizável.

        if ($base === null || $rascunho === null || $origem_mudou) {

            ?>
            <div class="contas-detalhes">
                <?php

                InterfaceDaFerramenta::mostrarFormularioVazio();

                ?>
                <?php

                InterfaceDaFerramenta::mostrarDestinoPendente();

                ?>
            </div>
        <?php

        }

        ?>
    </div>
</div>
<?php

InterfaceDaFerramenta::mostrarFim();

// Encerra a apresentação depois dos formulários ou da mensagem de impedimento.

Html::footer();

