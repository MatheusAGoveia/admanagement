<?php

namespace GlpiPlugin\Admanagement;

/**
 * Apresenta permissões e a configuração de cada conexão com o Active Directory.
 */

final class ApresentacaoDaConfiguracao {

    /**
     * Encaminha a configuração de direitos para a aba do plugin nos perfis nativos do GLPI.
     */

    public static function mostrarAcesso(): void {

        echo '<section class="contas-cartao mt-3"><div class="contas-cabecalho"><h2>Permissões por perfil</h2></div><div class="contas-corpo">';

        echo '<p>Em Administração → Perfis, abra um perfil da interface central e use a aba ADManagement. O direito do perfil ativo define a operação pessoal ou a supervisão dos setores vinculados abaixo.</p>';

        echo '<p>As entidades continuam limitadas pelas autorizações nativas do GLPI. Os grupos atribuídos aos chamados identificam os setores atendidos.</p>';

        echo '<a class="btn btn-outline-primary" href="'

            . htmlescape(\Profile::getSearchURL())

            . '">Abrir perfis do GLPI</a></div></section>';

    }

    /** Apresenta edição por domínio, credencial protegida, CA e teste explícito de leitura. */
    public static function mostrarDiretorios(string $url, bool $pode_editar = true, bool $pode_testar = true): void {
        $dominios = ConfiguracaoDoDiretorio::consultar();
        $selecionado = [];
        $id_selecionado = '';

        // Somente o administrador já autorizado chega à tela; IDs desconhecidos não escolhem outro domínio.
        if ($pode_editar && isset($_GET['diretorio'])) {
            try {
                $id_selecionado = EntradaDaFerramenta::lerIdentificador($_GET['diretorio']);
                $selecionado = ConfiguracaoDoDiretorio::obter($id_selecionado);
            } catch (\InvalidArgumentException $erro) {
                // A seleção inválida não preenche o formulário com parâmetros de outra conexão.
                echo '<p class="alert alert-warning">' . htmlescape($erro->getMessage()) . '</p>';
                $id_selecionado = '';
            }
        }

        echo '<section class="contas-cartao mt-3" id="conexoes-ldap"><div class="contas-cabecalho d-flex align-items-center justify-content-between flex-wrap gap-2">';
        echo '<h2>Conexões com o Active Directory</h2>';
        if ($pode_editar) {
            echo '<a class="btn btn-sm btn-outline-primary" href="' . htmlescape($url . '#conexao-ldap-form') . '">Adicionar domínio</a>';
        }
        echo '</div><div class="contas-corpo">';
        if ($dominios === [] && !$pode_editar) {
            echo '<p>Nenhum domínio configurado.</p>';
        }

        // Cada conexão possui edição e teste próprios, sem transportar senha no link ou no botão.
        foreach ($dominios as $id => $dominio) {
            $protocolo = ($dominio['seguranca'] ?? 'LDAPS') === 'STARTTLS' ? 'LDAP + StartTLS' : 'LDAPS';
            $modo = ($dominio['somente_leitura'] ?? true) ? 'Somente leitura' : 'Leitura e escrita';
            echo '<div class="contas-origem"><span><strong>' . htmlescape($dominio['nome']) . '</strong> · ' . htmlescape($dominio['host']) . ':' . (int) $dominio['porta'] . ' · ' . $protocolo . '</span>';
            echo '<span class="badge bg-secondary">' . $modo . '</span>';
            if ($pode_editar) {
                echo '<a class="btn btn-sm btn-outline-primary" aria-label="' . htmlescape('Editar ' . $dominio['nome'])
                    . '" href="' . htmlescape($url . '?diretorio=' . (int) $id . '#conexao-ldap-form') . '">Editar</a>';
            }
            if ($pode_testar) {
                echo '<form method="post" action="' . htmlescape($url) . '" aria-label="' . htmlescape('Testar ' . $dominio['nome']) . '">'
                    . \Html::hidden('acao_configuracao', ['value' => 'testar_diretorio']) . \Html::hidden('dominio_id', ['value' => $id]);
                echo '<button class="btn btn-sm btn-outline-secondary">Testar conexão e leitura</button>';
                \Html::closeForm();
            }
            echo '</div>';
        }
        if (!$pode_editar) {
            echo '</div></section>';
            return;
        }

        $titulo = $id_selecionado === '' ? 'Novo domínio' : 'Editar ' . $selecionado['nome'];
        $acao = $id_selecionado === '' ? $url : $url . '?diretorio=' . (int) $id_selecionado;
        $atributos_cpf = $selecionado === [] ? [] : ConfiguracaoDoDiretorio::atributosCpf($selecionado);
        $destino_cpf = $selecionado['atributo_cpf'] ?? '';
        // Uma configuração antiga podia usar Escritório como CPF de consulta, mas a escrita já era recusada.
        if (in_array(strtolower($destino_cpf), ['office', 'physicaldeliveryofficename'], true)) {
            $destino_cpf = '';
        }
        echo '<h3 class="h3 mt-3" id="conexao-ldap-form">' . htmlescape($titulo) . '</h3>';
        echo '<form method="post" action="' . htmlescape($acao . '#conexao-ldap-form') . '" aria-labelledby="conexao-ldap-form">';
        echo \Html::hidden('acao_configuracao', ['value' => 'salvar_diretorio']) . \Html::hidden('dominio_id', ['value' => $id_selecionado]);
        echo '<div class="contas-campos">';

        $campos = [
            'nome' => 'Nome do domínio',
            'host' => 'Servidor LDAP (DNS)',
            'porta' => 'Porta',
            'base_dn' => 'Base DN do domínio',
            'usuario_bind' => 'Conta de serviço do AD (UPN ou DN)',
            'bind_env' => 'Variável do bind (opção ambiente)',
            'senha_env' => 'Variável da senha (opção ambiente)',
        ];

        // Os parâmetros editáveis são escapados pelos helpers nativos.
        foreach ($campos as $campo => $rotulo) {
            echo '<div class="contas-campo"><label for="diretorio_' . $campo . '">' . htmlescape($rotulo) . '</label>';
            echo \Html::input($campo, [
                'id' => 'diretorio_' . $campo,
                'class' => 'form-control',
                'value' => $selecionado[$campo] ?? '',
                'maxlength' => $campo === 'porta' ? 5 : 500,
                'placeholder' => $campo === 'porta' ? '636 (LDAPS) ou 389 (StartTLS)' : '',
            ]);
            echo '</div>';
        }
        echo '<div class="contas-campo"><label for="diretorio_senha_bind">Senha da conta de serviço</label>';
        echo \Html::input('senha_bind', ['id' => 'diretorio_senha_bind', 'type' => 'password', 'class' => 'form-control', 'value' => '', 'autocomplete' => 'new-password', 'maxlength' => 4096]);
        echo '<p class="contas-nota">Para manter a senha da mesma conta cadastrada, deixe em branco. A senha é protegida pela chave do GLPI.</p></div>';

        $selecoes = [
            'origem_credencial' => [
                'Origem da credencial',
                ['PLUGIN' => 'Configurar aqui no plugin', 'AMBIENTE' => 'Variáveis de ambiente do servidor'],
                $selecionado['origem_credencial'] ?? ($id_selecionado === '' ? 'PLUGIN' : 'AMBIENTE'),
            ],
            'seguranca' => [
                'Protocolo da conexão',
                ['LDAPS' => 'LDAPS (porta usual 636)', 'STARTTLS' => 'LDAP + StartTLS (porta usual 389)'],
                $selecionado['seguranca'] ?? 'LDAPS',
            ],
            'modo_operacao' => [
                'Modo da conexão',
                ['LEITURA' => 'Somente leitura', 'OPERACAO' => 'Leitura e escrita após confirmação'],
                ($selecionado['somente_leitura'] ?? true) ? 'LEITURA' : 'OPERACAO',
            ],
        ];

        // Cada modo informa claramente quais campos serão utilizados, sem depender de JavaScript.
        foreach ($selecoes as $campo => [$rotulo, $opcoes, $valor]) {
            echo '<div class="contas-campo"><label for="diretorio_' . $campo . '">' . $rotulo . '</label><select class="form-select" name="' . $campo . '" id="diretorio_' . $campo . '">';
            // O servidor revalida todas as opções e nunca recebe instruções LDAP livres deste select.
            foreach ($opcoes as $chave => $descricao) {
                echo '<option value="' . $chave . '"' . ($chave === $valor ? ' selected' : '') . '>' . $descricao . '</option>';
            }
            echo '</select></div>';
        }
        echo '</div><p class="contas-nota mt-2">Com a porta em branco, o plugin usa a porta padrão do protocolo. Para escrever, a conta de serviço precisa de permissões delegadas no AD.</p>';
        echo '<label class="form-label mt-3" for="diretorio_atributos_cpf">Atributos LDAP para consultar CPF</label>';
        echo '<textarea class="form-control" id="diretorio_atributos_cpf" name="atributos_cpf" rows="3" maxlength="4096" spellcheck="false" aria-describedby="diretorio_atributos_cpf_ajuda">'
            . htmlescape(implode("\n", $atributos_cpf)) . '</textarea>';
        echo '<p class="contas-nota" id="diretorio_atributos_cpf_ajuda">Informe os nomes LDAP usados neste domínio, um por linha ou separados por vírgulas.</p>';
        echo '<label class="form-label mt-3" for="diretorio_atributo_cpf">Atributo para gravar CPF na renovação (opcional)</label>';
        echo \Html::input('atributo_cpf', ['id' => 'diretorio_atributo_cpf', 'class' => 'form-control', 'value' => $destino_cpf, 'maxlength' => 80]);
        echo '<p class="contas-nota">Use um atributo dedicado se quiser preencher o CPF quando ele estiver ausente em todos os campos consultados.</p>';
        echo '<label class="form-label mt-3" for="diretorio_ca_pem">Certificado CA confiável (PEM, opcional se já provisionado no servidor)</label>';
        echo '<textarea class="form-control" id="diretorio_ca_pem" name="ca_pem" rows="5" maxlength="65536" spellcheck="false">' . htmlescape($selecionado['ca_pem'] ?? '') . '</textarea>';
        echo '<p class="contas-nota">Use o certificado público da CA que emitiu o certificado do servidor. LDAPS e StartTLS validam o certificado e o nome DNS informado.</p>';
        echo '<p class="contas-nota">As verificações de identidade exigem ao menos dois domínios, com consulta a todas as conexões cadastradas. O teste verifica autenticação e leitura. A escrita exige revisão e confirmação do técnico.</p>';
        echo '<button class="btn btn-primary">Salvar conexão LDAP</button>';
        \Html::closeForm();
        echo '</div></section>';
    }
}
