<?php

namespace GlpiPlugin\Admanagement;

use Html;

use Glpi\RichText\RichText;

/**
 * Mostra a fila e os formulários em PHP, escapando os textos vindos dos dados.
 */

final class FormularioDaSolicitacao {

    /**
     * Mostra a fila real e permite importar somente as linhas sem impedimento identificado.
     */

    public static function mostrarFila(

        array $chamados,

        array $impedimentos,

        string $url_revisao,

        ?int $chamado_selecionado = null,

        array $resumos = [],

        string $url_fila = ''

    ): void {

        // A quantidade corresponde somente à página consultada, sem presumir um total global.

        echo '<aside class="contas-cartao contas-fila" aria-labelledby="contas-titulo-fila">';

        echo '<div class="contas-cabecalho"><div><h2 id="contas-titulo-fila">Chamados pendentes</h2>';

        echo '<p>Confira o serviço e os dados antes de importar.</p></div>';

        echo '<span class="contas-etiqueta" title="Chamados nesta página">' . count($chamados) . '</span></div>';

        echo '<div class="contas-lista">';

        // A lista vazia mantém a explicação e a mesma estrutura visual das demais páginas.

        if ($chamados === []) {

            echo '<div class="contas-vazio">Nenhum chamado com vínculo de rede no FormManager foi encontrado nesta página para seu perfil e entidades.</div>';

        }

        // Monta um item lateral para cada chamado realmente retornado pela consulta autorizada.

        foreach ($chamados as $chamado) {

            $chamado_id = $chamado['id'];

            $classe_selecao = '';

            // Destaca o chamado cuja revisão está aberta no painel de trabalho.

            if ($chamado_id === $chamado_selecionado) {

                $classe_selecao = ' contas-item-ativo';

            }

            // O título pertence ao chamado real; não extrai nome ou CPF de seu conteúdo.

            echo '<article class="contas-item' . $classe_selecao . '">';

            echo '<div class="contas-item-topo"><strong>#' . $chamado_id . '</strong>';

            $resumo = $resumos[$chamado_id] ?? ResumoDaSolicitacao::identificarServico('');

            echo '<span class="contas-etiqueta contas-servico-' . htmlescape($resumo['classe']) . '">'

                . htmlescape($resumo['rotulo']) . '</span></div>';

            echo '<p class="contas-titulo-chamado">' . htmlescape($chamado['name']) . '</p>';

            echo '<p class="contas-servico-descricao">' . htmlescape($resumo['descricao']) . '</p>';

            // A consulta usa GET e permanece separada da importação que cria o trabalho da sessão.

            if ($url_fila !== '') {

                $separador = str_contains($url_fila, '?') ? '&' : '?';

                echo '<a class="btn btn-outline-secondary btn-sm w-100 mb-2" href="'

                    . htmlescape($url_fila . $separador . 'chamado=' . $chamado_id)

                    . '"' . ($chamado_id === $chamado_selecionado ? ' aria-current="true"' : '')

                    . '>Ver dados da solicitação</a>';

            }

            echo '<p class="contas-metadados">Estado: '

                . htmlescape((string) \Ticket::getStatus((int) $chamado['status']))

                . '</p>';

            // Chamados com impedimento mostram a razão; os demais oferecem a importação.

            if (isset($impedimentos[$chamado_id])) {

                echo '<p class="contas-impedimento">' . htmlescape($impedimentos[$chamado_id]) . '</p>';

            } else {

                // Oferece importação somente quando a elegibilidade do item foi conferida sem impedimento.

                echo '<form method="post" action="' . htmlescape($url_revisao) . '">';

                echo Html::hidden('chamado_id', ['value' => $chamado_id]);

                echo '<button class="btn btn-outline-primary btn-sm w-100" name="acao" value="importar">Importar e continuar</button>';

                // O helper fecha o formulário; o GLPI 12 valida a origem no listener nativo.

                Html::closeForm();

            }

            echo '</article>';

        }

        echo '</div></aside>';

    }

    /**
     * Mostra a origem vinculada sem importar trabalho nem oferecer execução de efeitos no AD.
     */

    public static function mostrarPrevia(

        array $chamado,

        array $resumo,

        string $url_revisao,

        ?string $impedimento = null

    ): void {

        $origem = $resumo['formulario'];

        echo '<section class="contas-cartao contas-previa" aria-labelledby="contas-titulo-previa">';

        echo '<div class="contas-cabecalho"><div class="contas-item-topo"><h2 id="contas-titulo-previa">Dados da solicitação #'

            . (int) $chamado['id'] . '</h2><span class="contas-etiqueta contas-servico-'

            . htmlescape($resumo['classe']) . '">' . htmlescape($resumo['rotulo']) . '</span></div>';

        echo '<p class="contas-subtitulo">' . htmlescape($resumo['descricao']) . '</p></div><div class="contas-corpo">';

        // Sem origem única, mostra o impedimento sem escolher ou expor os dados de um formulário.

        if ($origem === null) {

            echo '<p class="alert alert-warning">' . htmlescape($resumo['erro'] ?? 'Origem não confirmada.') . '</p></div></section>';

            return;

        }

        echo '<div class="contas-origem"><span>Formulário <strong>#' . (int) $origem['id'] . '</strong></span>';

        echo '<span>Serviço informado: <strong>' . htmlescape($resumo['servico_origem']) . '</strong></span>';

        echo '<span>' . (($origem['status'] ?? null) === 3 ? 'Aprovação confirmada na origem' : 'Aprovação não confirmada') . '</span></div>';

        $tem_original = self::mostrarFormularioOriginal($chamado);

        // Os dados atuais continuam consultáveis, mas o formulário original ocupa a apresentação principal.

        if ($tem_original) {

            echo '<details class="contas-origem-completa mt-3"><summary>Dados atuais do formulário para importação</summary>';

        } else {

            // Conteúdo ausente não autoriza fabricar o layout ou o trâmite do chamado.

            echo '<p class="alert alert-info">O chamado não possui apresentação original disponível. Confira abaixo os dados atuais do formulário.</p>';

        }

        echo '<dl class="contas-dados-origem">';

        // O resumo destaca os campos principais; a seção completa abaixo acompanha as colunas reais.

        foreach ([

            'name' => 'Nome civil',

            'nome_social' => 'Nome social',

            'matricula' => 'Matrícula',

            'vinculo' => 'Vínculo',

            'usuario_rede' => 'Conta informada',

            'cargo' => 'Cargo',

            'email' => 'E-mail',

            'telefone' => 'Telefone',

            'celular' => 'Celular',

            'locations_id' => 'Setor da origem (ID)',

        ] as $campo => $rotulo) {

            self::mostrarDadoDaOrigem($origem, $campo, $rotulo);

        }

        echo '</dl>';

        self::mostrarCamposDaOrigem($origem);

        // Observações são texto da solicitação, nunca HTML confiável ou instruções executáveis.

        if (isset($origem['observacao']) && is_string($origem['observacao']) && trim($origem['observacao']) !== '') {

            echo '<h3 class="contas-subtitulo">Observações da solicitação</h3><p class="contas-observacao">'

                . htmlescape(mb_substr($origem['observacao'], 0, 4000, 'UTF-8')) . '</p>';

        }

        echo '<h3 class="contas-subtitulo mt-3">Pastas solicitadas</h3>';

        try {

            // Coluna ausente não comprova que nenhuma pasta tenha sido solicitada.

            if (!array_key_exists('pastas_rede_json', $origem)) {

                throw new \DomainException('Informação de pastas não disponível na origem. Revise antes de definir o script.');

            }

            $pastas = BuscaDePastas::extrairSolicitadas($origem['pastas_rede_json']);

            // A prévia explica a sugestão que a importação inicial aplicará, sem gravar a revisão.

            if ($pastas === []) {

                echo '<p class="contas-nota">Nenhuma pasta foi solicitada. Script sugerido na importação: <strong>generico.bat</strong>.</p>';

            }

            // Caminho e permissão permanecem associados; esta lista não anuncia grupos já encontrados no AD.

            foreach ($pastas as $pasta) {

                echo '<div class="contas-origem"><span>' . htmlescape($pasta['permissao'])

                    . '</span><span>' . htmlescape($pasta['caminho']) . '</span></div>';

            }

        } catch (\DomainException $erro) {

            // Falha da informação de pastas não vira lista vazia ou script padrão confirmado.

            echo '<p class="alert alert-warning">' . htmlescape($erro->getMessage()) . '</p>';

        }

        // Fecha somente a consulta complementar; o botão de continuidade permanece sempre visível.

        if ($tem_original) {

            echo '</details>';

        }

        // Uma origem consultável pode continuar impedida para importação, por aprovação ou outra regra.

        if ($impedimento !== null) {

            echo '<p class="alert alert-warning mt-3">Importação indisponível: ' . htmlescape($impedimento) . '</p>';

        } else {

            // O POST continua passando pelo controlador que relê origem e autorização antes de importar.

            echo '<form method="post" action="' . htmlescape($url_revisao) . '" class="contas-rodape">';

            echo Html::hidden('chamado_id', ['value' => $chamado['id']]);

            echo '<span class="contas-nota">Conferir os dados não importou nem executou a solicitação.</span>';

            echo '<button class="btn btn-primary" name="acao" value="importar">Importar e continuar</button>';

            Html::closeForm();

        }

        echo '</div></section>';

    }

    /** Apresenta a descrição original com o sanitizador do GLPI, preservando o layout sem executar o formmanager. */
    private static function mostrarFormularioOriginal(array $chamado): bool {

        $conteudo = $chamado['content'] ?? '';

        // A ausência do conteúdo precisa permanecer distinta de um formulário original confirmado.
        if (!is_string($conteudo) || trim($conteudo) === '') {
            return false;
        }

        $html = RichText::getSafeHtml($conteudo);

        // Um conteúdo removido integralmente pelo sanitizador não produz uma prévia aparentemente válida.
        if (trim($html) === '' || (trim(strip_tags($html)) === '' && !preg_match('/<(?:img|video|audio|table|hr)\b/i', $html))) {
            return false;
        }

        echo '<p class="contas-nota">Formulário registrado no chamado. Ao importar, serão consultados os dados atuais da solicitação.</p>';
        echo '<div class="contas-formulario-original rich_text_container" aria-label="Formulário original do chamado">' . $html . '</div>';

        return true;
    }

    /**
     * Distingue campo ausente, valor vazio e informação disponível, escapando seu conteúdo.
     */

    private static function mostrarDadoDaOrigem(array $origem, string $campo, string $rotulo): void {

        $valor = 'Não disponível na origem';

        // Campos opcionais inexistentes não recebem um valor inventado para completar o cadastro.

        if (array_key_exists($campo, $origem)) {

            $dado = $origem[$campo];

            $valor = is_scalar($dado) && trim((string) $dado) !== '' ? (string) $dado : 'Não informado';

            // Zero no catálogo de localizações não identifica um setor cadastrado.

            if ($campo === 'locations_id' && ($dado === 0 || $dado === '0')) {

                $valor = 'Não informado';

            }

        }

        echo '<div><dt>' . htmlescape($rotulo) . '</dt><dd>' . htmlescape($valor) . '</dd></div>';

    }

    /** Mostra cada coluna da origem como consulta, sem campos POST nem cópia para a revisão. */
    public static function mostrarCamposDaOrigem(array $origem): void {

        // O aviso é metadado do leitor, não uma coluna do formulário.
        unset($origem['avisos_estrutura']);

        echo '<details class="contas-origem-completa mt-3"><summary>Todos os campos do formulário (' . count($origem) . ') — somente leitura</summary>';
        echo '<p class="contas-nota mt-2">Dados pessoais da solicitação selecionada. As correções de trabalho não alteram esta origem. Campos de credencial ficam protegidos.</p>';
        echo '<dl class="contas-dados-origem">';

        // Nenhuma nova coluna da origem depende de uma alteração no layout para ser consultada.
        foreach ($origem as $campo => $dado) {
            $valor = $dado === null ? 'Não informado (nulo)' : (string) $dado;

            // Um campo vazio difere de um campo ausente e conserva a indicação do banco.
            if ($valor === '') {
                $valor = 'Não informado (vazio)';
            }

            // Conteúdo estruturado continua sendo texto; nunca vira HTML ou instrução executável.
            if (str_ends_with((string) $campo, '_json') && is_string($dado)) {
                $estrutura = json_decode($dado, true);

                // JSON inválido continua visível exatamente como foi recebido, sem lista inventada.
                if (json_last_error() === JSON_ERROR_NONE) {
                    $valor = json_encode($estrutura, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                }
            }

            // A leitura abrangente não deve revelar uma credencial adicionada futuramente à origem.
            if (preg_match('/senha|password|passwd|secret|token|credential|credencial|private_key/i', (string) $campo)) {
                $valor = 'Conteúdo protegido';
            }

            echo '<div><dt>' . htmlescape((string) $campo) . '</dt><dd class="contas-valor-origem">' . htmlescape($valor) . '</dd></div>';
        }

        echo '</dl></details>';
    }

    /** Permite corrigir o vínculo e apresenta somente a validade derivada da política confirmada. */
    private static function mostrarVinculo(array $rascunho): void {

        $vinculo = (string) ($rascunho['vinculo'] ?? '');
        $normalizado = null;
        $descricao = 'Defina um vínculo reconhecido. Criação e renovação ficam bloqueadas sem essa informação.';

        try {
            $regra = PoliticaDeRenovacao::regraDoVinculo($vinculo);
            $normalizado = $regra['vinculo'];
            $descricao = $regra['descricao'];
        } catch (\DomainException) {
            // O valor desconhecido da origem permanece indicado até a decisão explícita do técnico.
        }

        echo '<div class="contas-campos"><div class="contas-campo"><label for="vinculo">Vínculo — obrigatório para criar e renovar</label><select class="form-select" id="vinculo" name="vinculo">';
        echo '<option value=""' . ($vinculo === '' ? ' selected' : '') . '>Selecione o vínculo</option>';

        // Vínculo não reconhecido não deve ser convertido silenciosamente para o primeiro prazo da lista.
        if ($normalizado === null && $vinculo !== '') {
            echo '<option value="' . htmlescape($vinculo) . '" selected>Revisar: ' . htmlescape($vinculo) . '</option>';
        }

        // Todas as opções compartilham a mesma política usada no servidor e nos lotes.
        foreach (['ESTAGIARIO' => 'Estagiário', 'CONTRATO' => 'Contratado', 'COMISSIONADO' => 'Comissionado', 'EFETIVO' => 'Efetivo'] as $valor => $rotulo) {
            echo '<option value="' . $valor . '"' . ($normalizado === $valor ? ' selected' : '') . '>' . $rotulo . '</option>';
        }

        echo '</select></div><div class="contas-campo"><label>Validade da conta pelo vínculo</label><p class="form-control-plaintext">' . htmlescape($descricao) . '</p>';
        echo '<p class="contas-nota">Renovação: vencida ou até 90 dias do vencimento; exceções exigem revisão manual. Não altera a política de senha.</p></div></div>';
    }

    /**
     * Apresenta origem e dados de trabalho, sem transformar salvar revisão em autorização de AD.
     */

    public static function mostrarRevisao(

        array $rascunho,

        string $url_revisao,

        ?array $funcoes = null

    ): void {

        $nome_operacao = 'Renovação';

        $titulo_operacao = 'Renovação de usuário';

        // Adapta o título do formulário ao cadastro, mantendo renovação como operação distinta.

        if ($rascunho['tipo'] === 'criacao') {

            $nome_operacao = 'Criação';

            $titulo_operacao = 'Cadastro de usuário';

        }

        // Bloqueio tem título próprio para não ser apresentado como renovação.

        if ($rascunho['tipo'] === 'bloqueio') {

            $nome_operacao = 'Bloqueio';

            $titulo_operacao = 'Bloqueio de acesso';

        }

        // O atendimento de pastas tem efeito e título próprios, sem herdar a apresentação de renovação.
        if ($rascunho['tipo'] === 'pastas') {
            $nome_operacao = 'Acesso a pastas';
            $titulo_operacao = 'Solicitar acesso à pasta de rede';
        }

        // O formulário permanece separado dos POSTs da fila e do descarte do rascunho.

        echo '<form class="contas-formulario-revisao" method="post" action="' . htmlescape($url_revisao) . '">';

        self::mostrarIdentificadores($rascunho);

        echo '<div class="contas-detalhes"><section class="contas-cartao contas-revisao">';

        echo '<div class="contas-cabecalho"><div><h2>'

            . $titulo_operacao

            . '</h2><p>Revise os dados da solicitação antes de salvar.</p></div></div>';

        echo '<div class="contas-corpo"><div class="contas-origem">';

        echo '<span>Chamado <strong>#' . $rascunho['chamado_id'] . '</strong></span>';

        echo '<span>Formulário <strong>#' . $rascunho['formulario_id'] . '</strong></span>';

        echo '<span>Revisão <strong>' . $rascunho['revisao'] . '</strong></span></div>';

        // O tipo e os vínculos continuam fixados pela importação aprovada, sem seletor de operação.

        echo '<p class="contas-nota">Operação solicitada: <strong>'

            . $nome_operacao

            . '</strong>. A origem permanece somente de leitura; suas correções ficam na sessão.</p>';

        echo '<div class="contas-campos">';

        self::mostrarCampo('nome_civil', 'Nome civil', $rascunho['nome_civil'], 240);

        self::mostrarCampo('nome_social', 'Nome social', $rascunho['nome_social'], 240);

        self::mostrarCampo('matricula', 'Matrícula', $rascunho['matricula'], 80);

        echo '<div class="contas-campo">';

        // O acesso a pastas não compõe nem renomeia o login existente.
        if ($rascunho['tipo'] !== 'pastas') {
            self::mostrarUsoDoNome($rascunho);
        }

        echo '</div></div>';

        // Acesso a pastas conserva o vínculo informado, mas não solicita prazo de contrato ou estágio.
        if ($rascunho['tipo'] !== 'pastas') {
            self::mostrarVinculo($rascunho);
        }

        if ($funcoes === null || isset($funcoes['pastas'])) {
            ApresentacaoDePastas::mostrar($rascunho);
        }

        // A composição de login é exibida separadamente dos dados de domínio e OU.

        self::mostrarLogin($rascunho);

        // O serviço de pastas usa apenas conta, caminhos e grupos; campos de outros atendimentos ficam omitidos.
        if ($rascunho['tipo'] !== 'pastas') {

            // Os campos manuais aceitam mais de uma linha, mas não executam seus valores.

            echo '<h3 class="contas-subtitulo">Preenchimento manual</h3><div class="contas-campos">';

            // Mantém a chave das revisões existentes e apresenta o campo manual como Setor.

            self::mostrarCampo('grupos', 'Setor', $rascunho['grupos'], 2000, true);

            self::mostrarCampo('scripts', 'Scripts', $rascunho['scripts'], 500, true);

            self::mostrarCampo(

                'pastas',

                'Pastas e permissões propostas (sem aplicação automática)',

                $rascunho['pastas'] ?? '',

                2000,

                true

            );

            // A regra de validade aparece junto ao vínculo; uma data livre nunca a substitui.

            if ($funcoes === null || isset($funcoes['consultas_ad'])) {
                echo '<button class="btn btn-outline-primary mt-2" name="acao" value="consultar_diretorio">Consultar login e duplicidades no AD configurado</button>';
                ApresentacaoDeConsultas::mostrar($rascunho);
            }

            echo '</div><p class="contas-nota">Setor e Scripts são dados de trabalho. Não são aplicados ao AD nem executados como scripts.</p>';

        }

        echo '<div class="contas-rodape"><span class="contas-nota">Salvar mantém suas correções para continuar a revisão.</span>';

        echo '<button class="btn btn-primary" name="acao" value="salvar"><i class="ti ti-device-floppy" aria-hidden="true"></i> Salvar revisão de trabalho</button></div>';

        echo '</div></section>';

        // O destino vem de um catálogo real e sua seleção é validada na próxima ação.

        // Só a criação exige escolher uma OU de destino; renovar e bloquear preservam a OU atual.

        if ($rascunho['tipo'] === 'criacao' && ($funcoes === null || isset($funcoes['consultas_ad']))) {

            DestinoDaOperacao::mostrar($rascunho);

        }

        echo '</div>';

        Html::closeForm();

        // Cada serviço possui uma única área de confirmação, adequada aos seus efeitos disponíveis.

        if ($rascunho['tipo'] === 'criacao') {

            RevisaoDaOperacao::mostrar($rascunho, $url_revisao);

        } else {

            // Renovação e bloqueio usam a prévia real, sem repetir a antiga confirmação local.

            ApresentacaoDaOperacao::mostrar($rascunho, $url_revisao);

        }

        $pendencias = RevisorDaOperacao::listarPendencias($rascunho);

        self::mostrarPendencias($pendencias);

        // O descarte usa outro formulário e exige confirmação explícita do técnico.

        echo '<details class="contas-descarte"><summary>Descartar este rascunho</summary>';

        echo '<form method="post" action="' . htmlescape($url_revisao) . '">';

        self::mostrarIdentificadores($rascunho);

        echo '<label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="confirmar_descarte" value="1" required> Confirmo o descarte somente das minhas correções locais.</label>';

        echo '<button class="btn btn-outline-danger mt-2" name="acao" value="descartar">Descartar rascunho</button>';

        Html::closeForm();

        echo '</details>';

    }

    /**
     * Exibe a escolha de nome e só permite alterá-la quando não veio definida da origem.
     */

    private static function mostrarUsoDoNome(

        array $rascunho

    ): void {

        // Uma escolha já definida pela origem é apenas informada ao técnico.

        if ($rascunho['uso_nome_na_origem'] !== null) {

            $nome_utilizado = 'civil';

            // Indica o nome social quando essa é a escolha definida pela origem.

            if ($rascunho['usar_nome_social']) {

                $nome_utilizado = 'social';

            }

            echo '<span class="form-label">Nome para composição do login</span>';

            echo '<p class="contas-nota">Nome utilizado: <strong>'

                . $nome_utilizado

                . '</strong>, conforme a origem.</p>';

            return;

        }

        // Sem definição na origem, o select mostra a escolha atual do rascunho.

        $selecionado = '';

        // Recupera a escolha local já preenchida quando o uso de nome ainda não veio definido na origem.

        if ($rascunho['usar_nome_social'] !== null) {

            // Marca a opção de nome social correspondente ao estado atual do rascunho.

            if ($rascunho['usar_nome_social']) {

                $selecionado = '1';

            } else {

                // Marca a opção de nome civil quando essa é a escolha atual.

                $selecionado = '0';

            }

        }

        $opcoes = [

            '' => 'Precisa de revisão',

            '0' => 'Usar nome civil',

            '1' => 'Usar nome social',

        ];

        echo '<label class="form-label" for="dropdown_usar_nome_social_admanagement">Uso de nome social não determinado na origem</label>';

        // O helper nativo escapa os rótulos e mantém os valores vazio, zero e um distintos.

        \Dropdown::showFromArray(

            'usar_nome_social',

            $opcoes,

            [

                'value' => $selecionado,

                'rand' => '_admanagement',

                'class' => 'form-select mb-3',

                'width' => '100%',

                'noselect2' => true

            ]

        );

    }

    /**
     * Permite iniciar ou refazer a importação com ação POST explícita, preservando o trabalho por
     * padrão.
     */

    public static function mostrarImportacao(

        int $chamado_id,

        string $url_revisao,

        ?array $rascunho = null

    ): void {

        // Um trabalho já existente oferece reimportação; um novo oferece importação.

        $acao = 'importar';

        $texto_botao = 'Importar solicitação';

        // Inclui a revisão esperada quando a importação vai substituir trabalho já existente.

        if ($rascunho !== null) {

            $acao = 'reimportar';

            $texto_botao = 'Reimportar dados atuais';

        }

        echo '<form method="post" action="' . htmlescape($url_revisao) . '">';

        echo Html::hidden('chamado_id', ['value' => $chamado_id]);

        // Exige confirmação de substituição quando o técnico está reimportando um rascunho corrigido.

        if ($rascunho !== null) {

            echo Html::hidden('revisao', ['value' => $rascunho['revisao']]);

            echo '<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmar_reimportacao" value="1" required> Confirmo substituir minhas correções pelos dados atuais da origem.</label>';

        }

        echo '<button class="btn btn-primary" name="acao" value="' . $acao . '">' . $texto_botao . '</button>';

        Html::closeForm();

    }

    /**
     * Exibe composições textuais sem atribuir disponibilidade ou segurança ainda não comprovadas.
     */

    private static function mostrarLogin(

        array $rascunho

    ): void {

        echo '<h3 class="contas-subtitulo">Conta de rede</h3>';

        // A renovação informa a conta existente e não sugere um novo nome para ela.

        if ($rascunho['tipo'] !== 'criacao') {

            self::mostrarCampo('conta_atendida', 'Login da conta atendida', $rascunho['conta_atendida'], 120);

            echo '<p class="form-hint">Informado pela solicitação; a conta ainda não foi identificada no AD. A operação não sugere renomear a conta.</p>';

            return;

        }

        // Na criação, as sugestões são apenas composições textuais, ainda sem consulta ao AD.

        self::mostrarCampo(

            'login_pretendido',

            'Login pretendido para revisão',

            $rascunho['login_pretendido'],

            120

        );

        $nome_para_login = RevisorDaOperacao::obterNomeParaLogin($rascunho);

        $candidatos = PoliticaDeLogin::gerarCandidatos($nome_para_login);

        echo '<div class="contas-sugestoes"><p>Composições na ordem definida, <strong>sem consulta de disponibilidade</strong>:</p>';

        // Orienta inserir um login manual quando a política não consegue gerar candidatos adequados.

        if ($candidatos === []) {

            echo '<p class="text-warning">Não foi possível compor candidatos com a regra inicial. Revise o nome e o login manualmente.</p>';

        } else {

            // Apresenta as composições autorizadas sem afirmar que estão disponíveis no diretório.

            echo '<ol>';

            // Exibe os candidatos na mesma ordem determinada pela política de login.

            foreach ($candidatos as $candidato) {

                echo '<li><code>' . htmlescape($candidato) . '</code> - não verificado no AD.</li>';

            }

            echo '</ol>';

        }

        echo '<p class="contas-nota">A política linguística completa também permanece pendente. Nenhum destes nomes é apresentado como login disponível.</p></div>';

    }

    /**
     * Mantém HTML e escape dos campos em uma única implementação legível.
     */

    private static function mostrarCampo(

        string $campo,

        string $rotulo,

        string $valor,

        int $limite,

        bool $multilinha = false

    ): void {

        // O mesmo helper mostra um input simples ou uma área de texto com várias linhas.

        echo '<div class="contas-campo"><label class="form-label" for="'

            . $campo

            . '">'

            . htmlescape($rotulo)

            . '</label>';

        // Usa área de texto para os campos manuais que admitem múltiplas linhas.

        if ($multilinha) {

            echo '<textarea class="form-control" rows="3" id="'

                . $campo

                . '" name="'

                . $campo

                . '" maxlength="'

                . $limite

                . '">'

                . htmlescape($valor)

                . '</textarea>';

        } else {

            // Usa campo de uma linha para textos que não admitem quebras de linha.

            echo Html::input(

                $campo,

                [

                    'id' => $campo,

                    'maxlength' => $limite,

                    'value' => $valor

                ]

            );

        }

        echo '</div>';

    }

    /**
     * Inclui identificadores de transporte, sempre conferidos contra o estado do servidor no POST.
     */

    private static function mostrarIdentificadores(

        array $rascunho

    ): void {

        // Campos ocultos transportam o ID e a revisão; não substituem a conferência no servidor.

        echo Html::hidden('chamado_id', ['value' => $rascunho['chamado_id']]);

        echo Html::hidden('revisao', ['value' => $rascunho['revisao']]);

    }

    /**
     * Mostra as lacunas atuais sem convertê-las em aprovações ou validações concluídas.
     */

    private static function mostrarPendencias(

        array $pendencias

    ): void {

        echo '<section class="contas-cartao contas-pendencias" aria-labelledby="contas-titulo-pendencias">';

        echo '<div class="contas-cabecalho"><h2 id="contas-titulo-pendencias">Pendências da revisão</h2><span class="contas-etiqueta">'

            . count($pendencias)

            . '</span></div>';

        echo '<div class="contas-corpo"><ul>';

        // Lista cada pendência ainda existente para orientar a revisão do técnico.

        foreach ($pendencias as $pendencia) {

            echo '<li>' . htmlescape($pendencia) . '</li>';

        }

        echo '</ul><p class="contas-nota mb-0">Salvar o rascunho não executa AD, não altera a origem e não fecha o chamado.</p></div></section>';

    }

}

