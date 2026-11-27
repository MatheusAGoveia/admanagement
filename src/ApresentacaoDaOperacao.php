<?php

namespace GlpiPlugin\Admanagement;

/** Mostra a confirmação dos efeitos reais separada do salvamento da revisão local. */
final class ApresentacaoDaOperacao {

    /** Exibe apenas metadados próprios e oferece conferência sem depender da revisão da sessão. */
    public static function mostrarTentativas(array $tentativas, int $chamado_id, string $url): void {
        // Não adiciona um painel vazio aos chamados que ainda não tiveram operação no AD.
        if ($tentativas === []) {
            return;
        }
        echo '<section class="contas-cartao mt-3"><div class="contas-cabecalho"><h2>Suas tentativas neste chamado</h2></div><div class="contas-corpo">';
        echo '<p class="contas-nota">Últimas 20 tentativas do técnico nesta entidade. Conferir consulta o resultado anterior e não repete a operação no AD.</p>';
        // Identificadores de conta e dados pessoais não são necessários para recuperar o resultado.
        foreach ($tentativas as $tentativa) {
            echo '<form method="post" action="' . htmlescape($url) . '" class="mb-3">';
            echo \Html::hidden('chamado_id', ['value' => $chamado_id]) . \Html::hidden('execucao_id', ['value' => $tentativa['id']]);
            echo '<p>#' . htmlescape($tentativa['id']) . ' · ' . htmlescape($tentativa['tipo']) . ' · ' . htmlescape($tentativa['estado']) . '</p>';
            echo '<p class="contas-nota">Atualizada em ' . htmlescape(\Html::convDateTime($tentativa['date_mod'] ?? $tentativa['date_creation'] ?? '')) . '</p>';
            echo '<button class="btn btn-outline-secondary" name="acao" value="reconciliar_ad">Conferir resultado por leitura</button>';
            \Html::closeForm();
        }
        echo '</div></section>';
    }

    /** Apresenta renovação/bloqueio com POST explícito e desafio guardado na sessão. */
    public static function mostrar(array $rascunho, string $url): void {
        // Criação conserva o fluxo planejado e não ganha um executor incompleto nesta ampliação.
        if ($rascunho['tipo'] === 'criacao') {
            return;
        }
        $previa = $rascunho['previa_ad'] ?? [];
        $pastas = $rascunho['tipo'] === 'pastas';
        $nome = match ($rascunho['tipo']) {
            'pastas' => 'inclusão nos grupos de pastas',
            'renovacao' => 'renovação',
            // Os outros serviços executáveis já passaram pela importação validada.
            default => 'bloqueio',
        };
        echo '<section class="contas-cartao mt-3"><div class="contas-cabecalho"><h2>Operação no Active Directory</h2></div><div class="contas-corpo">';
        // O resultado de execução não é substituído pelo aviso genérico de salvar revisão.
        if (isset($rascunho['resultado_ad'])) {
            echo '<p class="alert alert-info">' . htmlescape($rascunho['resultado_ad']['estado'] . ' · ' . $rascunho['resultado_ad']['detalhe']) . '</p>';
            // Cada grupo mantém seu próprio resultado, inclusive quando a operação ficou parcial.
            if ($pastas) {
                self::mostrarGrupos($rascunho['resultado_ad']['itens'] ?? []);
            }
        }
        // Falha complementar não apaga a tentativa nem deve aparecer como auditoria concluída.
        if (!empty($rascunho['auditoria_pendente'])) {
            echo '<p class="alert alert-warning">A tentativa foi preservada, mas houve falha na auditoria complementar. Informe o ID da tentativa ao administrador; não repita a operação para gerar outro registro.</p>';
        }
        echo '<form method="post" action="' . htmlescape($url) . '">';
        echo \Html::hidden('chamado_id', ['value' => $rascunho['chamado_id']]) . \Html::hidden('revisao', ['value' => $rascunho['revisao']]);
        echo '<p class="contas-nota">Salve os dados acima. Depois consulte os domínios cadastrados para preparar a operação. Mais de uma conta com o mesmo nome impede a transação.</p>';
        // Conferir uma tentativa incerta não encaminha outra escrita no diretório.
        if (isset($rascunho['resultado_ad']['execucao_id']) && $rascunho['resultado_ad']['estado'] !== 'SUCESSO_COMPROVADO') {
            echo \Html::hidden('execucao_id', ['value' => $rascunho['resultado_ad']['execucao_id']]);
            echo '<button class="btn btn-outline-secondary me-2" name="acao" value="reconciliar_ad">Conferir resultado por leitura</button>';
        }
        echo '<button class="btn btn-outline-primary" name="acao" value="preparar_ad">Consultar e preparar ' . htmlescape($nome) . '</button>';
        // Prévia expirada não deve exibir botão de envio de efeitos.
        if (($previa['estado'] ?? '') === 'PRONTO' && ($previa['expira'] ?? 0) > time()) {
            echo '<hr><dl class="row"><dt class="col-sm-4">Conta e domínio</dt><dd class="col-sm-8">' . htmlescape($previa['conta']['login'] . ' · ' . $previa['dominio_nome']) . '</dd>';
            echo '<dt class="col-sm-4">Identificação</dt><dd class="col-sm-8">' . htmlescape($previa['metodo']) . '</dd>';
            $efeito = $pastas ? 'Acrescentar somente os grupos abaixo. Preservar os demais grupos e propriedades da conta.'
                : ($rascunho['tipo'] === 'renovacao' ? 'Nova validade: ' . $previa['validade']['data'] : 'Desativar a conta, preservando as demais propriedades.');
            echo '<dt class="col-sm-4">Efeito proposto</dt><dd class="col-sm-8">' . htmlescape($efeito) . '</dd></dl>';
            // A prévia lista cada grupo e as referências expressamente conferidas antes da confirmação.
            if ($pastas) {
                self::mostrarGrupos($previa['grupos']);
            }
            // Preenchimento de CPF é mostrado como efeito adicional, nunca escondido na confirmação.
            if ($rascunho['tipo'] === 'renovacao' && $previa['metodo'] === 'NOME_UNICO') {
                echo '<p class="alert alert-warning">O CPF será preenchido e confirmado antes de renovar. A conta foi identificada pelo nome completo único.</p>';
            }
            $dominio = ConfiguracaoDoDiretorio::obter((int) $previa['conta']['dominio']);

            // A prévia permanece consultável, mas uma conexão de leitura não oferece confirmação de escrita.
            if ($pastas ? ($previa['pode_executar'] ?? false) : (($dominio['somente_leitura'] ?? true) === false)) {
                echo \Html::hidden('desafio_ad', ['value' => $previa['desafio']]);
                echo '<label class="form-check my-3"><input class="form-check-input" type="checkbox" name="confirmar_ad" value="1"> '
                    . ($pastas ? 'Conferi a conta, os grupos e a correspondência com cada pasta e permissão solicitada. Autorizo as inclusões apresentadas.' : 'Conferi a conta e autorizo os efeitos apresentados.') . '</label>';
                echo '<button class="btn btn-danger" name="acao" value="executar_ad">' . ($pastas ? 'Confirmar grupos de pastas' : ($rascunho['tipo'] === 'renovacao' ? 'Renovar validade' : 'Desativar conta')) . '</button>';
            } else {
                // O bloqueio também é conferido no servidor e no adaptador LDAP.
                echo '<p class="alert alert-info">Conexão em modo somente leitura. A prévia não pode ser executada no AD.</p>';
            }
        } elseif ($previa !== []) {
            // Exibe o impedimento específico e não disponibiliza uma opção para ignorá-lo.
            echo '<p class="alert alert-warning mt-3">' . htmlescape($previa['detalhe'] ?? 'Prévia expirada. Consulte novamente.') . '</p>';
        }
        \Html::closeForm();
        echo '<p class="contas-nota mt-3">A finalização do chamado permanece separada; solucionar ou fechar ainda depende da definição registrada no projeto.</p></div></section>';
    }

    /** Mostra presença inicial e resultado por grupo sem anunciar ACLs ou atribuir efeitos não comprovados. */
    private static function mostrarGrupos(array $grupos): void {
        echo '<div class="table-responsive"><table class="table"><thead><tr><th>Grupo e domínio</th><th>Pastas e permissões conferidas</th><th>Resultado</th></tr></thead><tbody>';
        // Um envio físico pode atender múltiplas referências escolhidas separadamente pelo técnico.
        foreach ($grupos as $grupo) {
            echo '<tr><td>' . htmlescape($grupo['nome'] . ' · ' . $grupo['dominio']) . '</td><td>';
            // Caminho e permissão permanecem ligados até a confirmação e no resultado posterior.
            foreach ($grupo['referencias'] as $referencia) {
                echo '<div>' . htmlescape($referencia['permissao'] . ' · ' . $referencia['termo']) . '</div>';
            }
            $estado = match ($grupo['estado']) {
                'JA_ASSOCIADO' => 'Já associado; sem nova inclusão',
                'ADICIONADO' => 'Inclusão confirmada por leitura',
                'ASSOCIACAO_CONFIRMADA' => 'Associação presente na conferência',
                'NAO_ASSOCIADO' => 'Associação não observada',
                'NAO_ENVIADO' => 'Inclusão não enviada',
                'INCERTO' => 'Resultado incerto; conferir por leitura',
                // A ausência anterior é somente proposta de inclusão, não uma alteração executada.
                default => 'A incluir após confirmação',
            };
            echo '</td><td>' . htmlescape($estado) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
