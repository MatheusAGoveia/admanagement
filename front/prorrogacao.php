<?php

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GlpiPlugin\Admanagement\AcessoGlpi;
use GlpiPlugin\Admanagement\EnderecoDaFerramenta;
use GlpiPlugin\Admanagement\EntradaDaFerramenta;
use GlpiPlugin\Admanagement\ExecucaoDoDiretorio;
use GlpiPlugin\Admanagement\InterfaceDaFerramenta;
use GlpiPlugin\Admanagement\MenuDaFerramenta;
use GlpiPlugin\Admanagement\OperadorDoDiretorio;
use GlpiPlugin\Admanagement\PoliticaDeProrrogacao;
use GlpiPlugin\Admanagement\PoliticaDeRenovacao;
use GlpiPlugin\Admanagement\ProrrogacaoTemporaria;

global $DB;
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$url_plugin = EnderecoDaFerramenta::raiz();
header('Cache-Control: no-store');
$contexto = AcessoGlpi::contextoDaProrrogacao();
if ($contexto === null) {
    unset($_SESSION['admanagement_prorrogacao_previa']);
    AcessoGlpi::exigirAcesso();
    if ($metodo !== 'GET') {
        throw new AccessDeniedHttpException('Você não tem permissão para renovar contas por 2 dias úteis.');
    }
    Html::header('Renova 2 dias', $_SERVER['PHP_SELF'], 'plugins', MenuDaFerramenta::class);
    InterfaceDaFerramenta::mostrarInicio($url_plugin, 'prorrogacao', AcessoGlpi::podeConfigurar());
    echo '<p class="alert alert-warning" role="note">Solicite ao administrador uma autorização em '
        . '<strong>ADManagement → Permissões → Renova 2 dias</strong>.</p>';
    InterfaceDaFerramenta::mostrarFim();
    Html::footer();
    return;
}
$url = $url_plugin . '/front/prorrogacao.php';
$operador = new ProrrogacaoTemporaria();
$termo = '';
$contas = null;
$limite = null;
$previa = null;
$historico = [];
$erro = null;
$sessao_previa = 'admanagement_prorrogacao_previa';
$mensagens = [
    'RESERVADA' => 'Registrada',
    'EM_ANDAMENTO' => 'Em andamento',
    'SUCESSO_COMPROVADO' => 'Confirmada no AD',
    'SEM_ENVIO' => 'Sem envio ao AD',
    'SEM_EFEITO_OBSERVADO' => 'Validade anterior observada',
    'INCERTO' => 'Aguardando conferência no AD',
];

try {
    if (!$DB->tableExists(ExecucaoDoDiretorio::getTable())) {
        throw new DomainException('Atualize o ADManagement em Configurar > Plug-ins para preparar o registro de operações.');
    }
    $historico = ExecucaoDoDiretorio::prorrogacoesDoTecnico($contexto);
    if ($metodo === 'POST') {
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'buscar') {
            unset($_SESSION[$sessao_previa]);
            $termo = EntradaDaFerramenta::lerTexto($_POST['busca'] ?? '', 120);
            $contas = $operador->buscar($termo);
            $limite = ProrrogacaoTemporaria::calcularLimite($contexto['entidade_id']);
        } elseif ($acao === 'preparar') {
            unset($_SESSION[$sessao_previa]);
            $dominio = EntradaDaFerramenta::lerIdentificador($_POST['dominio'] ?? null);
            $guid = EntradaDaFerramenta::lerTexto($_POST['conta'] ?? '', 32);
            $previa = $operador->preparar($dominio, $guid, $contexto);
            $_SESSION[$sessao_previa] = $previa;
        } elseif ($acao === 'confirmar' || $acao === 'cancelar') {
            $confirmacao = $_SESSION[$sessao_previa] ?? null;
            $desafio = $_POST['desafio'] ?? null;
            if ($confirmacao === null || !is_string($desafio) || !hash_equals($confirmacao['desafio'], $desafio)) {
                throw new DomainException('Confirmação inválida ou já utilizada. Pesquise a conta novamente.');
            }
            unset($_SESSION[$sessao_previa]);
            if ($acao === 'cancelar') {
                Html::redirect($url);
            }
            $resultado = $operador->executar($confirmacao, $contexto);
            $texto = $mensagens[$resultado['estado']] . ' (registro #' . $resultado['id'] . ').';
            if ($resultado['estado'] === 'SUCESSO_COMPROVADO') {
                $expiracao = PoliticaDeRenovacao::deFiletime($confirmacao['validade']['nova']);
                $texto = 'Renovação confirmada no AD. A conta fica válida até o fim de ' . $expiracao->modify('-1 day')->format('d/m/Y') . '.';
            }
            Session::addMessageAfterRedirect($texto, false, $resultado['estado'] === 'SUCESSO_COMPROVADO' ? INFO : WARNING);
            Html::redirect($url);
        } elseif ($acao === 'reconciliar') {
            $id = EntradaDaFerramenta::lerIdentificador($_POST['execucao'] ?? null);
            $resultado = (new OperadorDoDiretorio())->reconciliar($id, ProrrogacaoTemporaria::ORIGEM, $contexto);
            Session::addMessageAfterRedirect($mensagens[$resultado['estado']], false, INFO);
            Html::redirect($url);
        } else {
            throw new InvalidArgumentException('Ação de prorrogação desconhecida.');
        }
    } elseif ($metodo !== 'GET') {
        throw new InvalidArgumentException('Use o formulário para pesquisar ou confirmar uma renovação.');
    }
} catch (RedirectException $redirecionamento) {
    throw $redirecionamento;
} catch (DomainException | InvalidArgumentException $excecao) {
    $erro = $excecao->getMessage();
    http_response_code(409);
} catch (Throwable) {
    $erro = 'Não foi possível concluir a ação. Confira a conexão do domínio e o registro das tentativas.';
    http_response_code(500);
}

Html::header('Renova 2 dias', $_SERVER['PHP_SELF'], 'plugins', MenuDaFerramenta::class);
InterfaceDaFerramenta::mostrarInicio($url_plugin, 'prorrogacao', AcessoGlpi::podeConfigurar());
?>
<?php if ($erro !== null): ?>
    <p class="alert alert-danger" role="alert"><?= htmlescape($erro) ?></p>
<?php endif; ?>

<form class="card card-body mb-4" method="post" action="<?= htmlescape($url) ?>">
    <label class="form-label" for="contas-prorrogacao-busca">Nome ou login</label>
    <div class="d-flex flex-wrap gap-2">
        <div class="flex-fill">
            <input class="form-control" type="search" id="contas-prorrogacao-busca" name="busca"
                   value="<?= htmlescape($termo) ?>" minlength="2" maxlength="120" required>
        </div>
        <button class="btn btn-primary" type="submit" name="acao" value="buscar">Pesquisar usuários</button>
    </div>
<?php Html::closeForm(); ?>

<?php if ($contas !== null && $limite !== null): ?>
    <?php if ($contas === []): ?>
        <p class="alert alert-info">Nenhum usuário encontrado. Tente outro trecho do nome ou do login.</p>
    <?php else: ?>
        <section aria-label="Usuários encontrados" class="row row-cards mb-4">
            <?php foreach ($contas as $conta): ?>
                <?php
                $validade = PoliticaDeProrrogacao::lerValidade($conta);
                $impedimento = PoliticaDeProrrogacao::impedimento($conta, $limite)
                    ?? ($conta['somente_leitura'] ? 'A conexão deste domínio permite apenas consulta.' : null);
                ?>
                <article class="col-sm-6 col-xl-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <h2 class="card-title"><?= htmlescape($conta['nome_exibicao'] ?: $conta['nome']) ?></h2>
                            <p class="text-secondary"><?= htmlescape($conta['login'] . ' · ' . $conta['dominio_nome']) ?></p>
                            <p class="mb-0">Validade atual <strong><?= htmlescape($validade['rotulo']) ?></strong></p>
                        </div>
                        <div class="card-footer">
                            <?php if ($impedimento !== null): ?>
                                <p class="mb-0 text-secondary"><?= htmlescape($impedimento) ?></p>
                            <?php else: ?>
                                <form method="post" action="<?= htmlescape($url) ?>">
                                    <?= Html::hidden('dominio', ['value' => $conta['dominio']]) ?>
                                    <?= Html::hidden('conta', ['value' => $conta['guid']]) ?>
                                    <button class="btn btn-outline-primary" type="submit" name="acao" value="preparar">Renovar por 2 dias úteis</button>
                                <?php Html::closeForm(); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php if ($previa !== null): ?>
    <?php
    $conta = $previa['conta'];
    $validade = PoliticaDeProrrogacao::lerValidade($conta);
    $ultimo_dia = PoliticaDeRenovacao::deFiletime($previa['validade']['nova'])->modify('-1 day')->format('d/m/Y');
    ?>
    <section class="card mb-4" aria-labelledby="contas-prorrogacao-confirmar">
        <div class="card-body">
            <h2 class="card-title" id="contas-prorrogacao-confirmar">Confirmar renovação por 2 dias úteis</h2>
            <p><strong><?= htmlescape($conta['nome_exibicao'] ?: $conta['nome']) ?></strong>
                · <?= htmlescape($conta['login'] . ' · ' . $previa['dominio_nome']) ?></p>
            <dl>
                <dt>Validade atual</dt>
                <dd><?= htmlescape($validade['rotulo']) ?></dd>
                <dt>Nova validade</dt>
                <dd>Até o fim de <strong><?= htmlescape($ultimo_dia) ?></strong> no horário de Brasília.</dd>
            </dl>
            <form class="d-flex flex-wrap gap-2" method="post" action="<?= htmlescape($url) ?>">
                <?= Html::hidden('desafio', ['value' => $previa['desafio']]) ?>
                <button class="btn btn-primary" type="submit" name="acao" value="confirmar">Confirmar renovação</button>
                <button class="btn btn-outline-secondary" type="submit" name="acao" value="cancelar">Cancelar</button>
            <?php Html::closeForm(); ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($historico !== []): ?>
    <section class="card" aria-labelledby="contas-prorrogacao-historico">
        <div class="card-header">
            <h2 class="card-title" id="contas-prorrogacao-historico">Minhas últimas tentativas</h2>
        </div>
        <div class="table-responsive">
            <table class="table card-table">
                <thead><tr><th scope="col">Registro</th><th scope="col">Data</th><th scope="col">Resultado</th><th scope="col">Ação</th></tr></thead>
                <tbody>
                <?php foreach ($historico as $registro): ?>
                    <tr>
                        <td>#<?= (int) $registro['id'] ?></td>
                        <td><?= htmlescape(Html::convDateTime($registro['date_creation'])) ?></td>
                        <td><?= htmlescape($mensagens[$registro['estado']] ?? 'Conferir resultado') ?></td>
                        <td>
                            <?php if (in_array($registro['estado'], ['RESERVADA', 'EM_ANDAMENTO', 'INCERTO', 'SEM_EFEITO_OBSERVADO'], true)): ?>
                                <form method="post" action="<?= htmlescape($url) ?>">
                                    <?= Html::hidden('execucao', ['value' => (int) $registro['id']]) ?>
                                    <button class="btn btn-sm btn-outline-secondary" type="submit" name="acao" value="reconciliar">Conferir no AD</button>
                                <?php Html::closeForm(); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php
InterfaceDaFerramenta::mostrarFim();
Html::footer();
