<?php

namespace GlpiPlugin\Admanagement;

use DomainException;

/**
 * Prepara a consulta da origem antes da importação, sem criar revisão ou executar efeitos.
 */

final class ResumoDaSolicitacao {

    /**
     * Identifica o serviço declarado; o rótulo visual não concede permissão de importação.
     */

    public static function identificarServico(string $servico): array {

        // Somente valores explícitos recebem um rótulo específico; o título do chamado não participa.

        return match ($servico) {

            'CADASTRO' => [

                'rotulo' => 'Criação',

                'classe' => 'criacao',

                'descricao' => 'Solicitação de nova conta. Confira os dados da pessoa, o login e o destino antes de importar.',

            ],

            'RENOVAR USUÁRIO' => [

                'rotulo' => 'Renovação',

                'classe' => 'renovacao',

                'descricao' => 'Solicitação de renovação de validade. A conta existente será identificada antes de qualquer alteração.',

            ],

            'BLOQUEIO DE ACESSO' => [

                'rotulo' => 'Bloqueio',

                'classe' => 'bloqueio',

                'descricao' => 'Solicitação de desativação de conta. O bloqueio não exclui o usuário nem remove seus grupos.',

            ],

            'SOLICITAR ACESSO À PASTA DE REDE' => [
                'rotulo' => 'Acesso a pastas',
                'classe' => 'pastas',
                'descricao' => 'Localize os grupos correspondentes às pastas e permissões solicitadas e confira a conta antes de incluir.',
            ],

            'ALTERAÇÃO', 'ALTERAÇÃO DE USUÁRIO', 'ALTERAR USUÁRIO' => [

                'rotulo' => 'Alteração',

                'classe' => 'alteracao',

                'descricao' => 'Serviço de alteração informado na origem. A edição do perfil AD ainda não está habilitada nesta entrega.',

            ],

            // Um serviço desconhecido permanece explícito para revisão, sem assumir criação ou bloqueio.

            default => [

                'rotulo' => 'Serviço a conferir',

                'classe' => 'indefinido',

                'descricao' => 'O serviço da origem precisa de revisão antes de qualquer processamento.',

            ],

        };

    }

    /**
     * Compartilha a conferência de vínculo e entidade com o importador, sem exigir nem registrar importação.
     */

    public static function preparar(array $chamado, array $formularios): array {

        try {

            $formulario = ImportadorDaSolicitacao::consultarOrigem($chamado, $formularios);

            $servico = (string) ($formulario['tipo_servico_rede'] ?? '');

            return self::identificarServico($servico) + [

                'servico_origem' => $servico,

                'formulario' => $formulario,

                'erro' => null,

            ];

        } catch (DomainException $erro) {

            // Ambiguidade ou divergência não autoriza escolher uma pessoa nem expor seu cadastro na prévia.

            return [

                'rotulo' => 'Revisão necessária',

                'classe' => 'indefinido',

                'descricao' => 'Não foi possível confirmar uma origem única para este chamado.',

                'servico_origem' => '',

                'formulario' => null,

                'erro' => $erro->getMessage(),

            ];

        }

    }

}
