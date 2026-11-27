<?php

namespace GlpiPlugin\Admanagement;

use DomainException;

/**
 * Transforma um formulário aprovado e vinculado ao chamado em dados locais de revisão.
 */

final class ImportadorDaSolicitacao {

    /**
     * Confere aprovação, entidade e serviço antes de formar o rascunho de trabalho.
     */

    public static function importar(

        array $chamado,

        array $formularios,

        array $contexto

    ): array {

        $formulario = self::consultarOrigem($chamado, $formularios);

        $formulario_id = $formulario['id'];

        // Na origem, status 3 significa aprovado e req_servico_rede 1 solicita serviço de rede.

        if (($formulario['status'] ?? null) !== 3 || ($formulario['req_servico_rede'] ?? null) !== 1) {

            throw new DomainException('O formulário não está aprovado ou não solicita serviço de rede.');

        }

        $tipos = [

            'CADASTRO' => 'criacao',

            'RENOVAR USUÁRIO' => 'renovacao',

            'BLOQUEIO DE ACESSO' => 'bloqueio',

            'SOLICITAR ACESSO À PASTA DE REDE' => 'pastas',

        ];

        $tipo = $tipos[$formulario['tipo_servico_rede'] ?? ''] ?? null;

        // A tradução aceita somente os serviços exatos definidos na origem.

        if ($tipo === null) {

            throw new DomainException('O serviço solicitado não corresponde a criação, renovação, bloqueio ou acesso a pastas.');

        }

        $usar_nome_social = match ((string) ($formulario['usar_nome_social'] ?? '')) {

            '1' => true,

            '0' => false,

            // Ausência de indicação permanece pendente, sem escolher outro nome automaticamente.

            default => null,

        };

        $avisos_importacao = [];

        // Pastas malformadas exigem revisão manual, mas não inventam uma lista de grupos encontrados.

        try {

            $pastas_solicitadas = BuscaDePastas::extrairSolicitadas($formulario['pastas_rede_json'] ?? null);

        } catch (DomainException $erro) {

            // A entrada manual permanece disponível para corrigir a informação não reconhecida.

            $pastas_solicitadas = [];

            $avisos_importacao[] = $erro->getMessage();

        }

        $origem_relevante = $formulario;

        // Uma mudança isolada de data não representa alteração dos dados efetivamente importados.

        unset($origem_relevante['date_mod']);

        ksort($origem_relevante);

        // Importar cria dados locais; não grava no formulário, no chamado ou no diretório.

        return [

            'chamado_id' => $chamado['id'],

            'formulario_id' => $formulario_id,

            'entidade_id' => $chamado['entities_id'],

            'tecnico_id' => $contexto['tecnico_id'],

            'tecnico_original' => $contexto['tecnico_id'],

            'papel' => 'rede',

            'tipo' => $tipo,

            'servico_origem' => (string) $formulario['tipo_servico_rede'],

            'vinculo' => (string) ($formulario['vinculo'] ?? ''),

            'pastas_solicitadas' => $pastas_solicitadas,

            'assinatura_origem' => hash('sha256', json_encode($origem_relevante, JSON_THROW_ON_ERROR)),

            'nome_civil' => (string) ($formulario['name'] ?? ''),

            'nome_social' => (string) ($formulario['nome_social'] ?? ''),

            'usar_nome_social' => $usar_nome_social,

            'uso_nome_na_origem' => $usar_nome_social,

            'matricula' => (string) ($formulario['matricula'] ?? ''),

            // usuario_rede identifica a conta atendida; login_rede é espelhamento e não é importado.

            'conta_atendida' => $tipo !== 'criacao' ? (string) ($formulario['usuario_rede'] ?? '') : '',

            'login_pretendido' => '',

            'dominio' => '',

            'ou' => '',

            'grupos' => '',

            'scripts' => $tipo === 'pastas' ? '' : self::scriptPadrao($formulario),

            'pastas' => '',

            'validade_proposta' => '',

            'avisos_estrutura' => array_merge($formulario['avisos_estrutura'] ?? [], $avisos_importacao),

            'revisao' => 1,

            'revisado_em' => null,

        ];

    }

    /**
     * Confere a origem única e a entidade também para a consulta anterior à importação.
     */

    public static function consultarOrigem(array $chamado, array $formularios): array {

        $formulario = self::localizarFormulario($chamado['id'], $formularios);

        $formulario_id = $formulario['id'] ?? null;

        // O adaptador entrega IDs normalizados; uma origem incompleta não pode gerar uma prévia confiável.

        if (!is_int($formulario_id) || $formulario_id <= 0) {

            throw new DomainException('O registro do formulário não possui identificador válido.');

        }

        // Uma origem de outra entidade não pode ser usada nem para consulta do cadastro deste chamado.

        if (($formulario['entities_id'] ?? null) !== $chamado['entities_id']) {

            throw new DomainException('As entidades do formulário e do chamado divergem. Revise o vínculo.');

        }

        return $formulario;

    }

    /**
     * Sugere o script somente quando o campo existente confirma que não há pastas solicitadas.
     */

    public static function scriptPadrao(array $formulario): string {

        // Coluna ausente não comprova ausência de solicitação e precisa de revisão manual.

        if (!array_key_exists('pastas_rede_json', $formulario)) {

            return '';

        }

        try {

            return BuscaDePastas::extrairSolicitadas($formulario['pastas_rede_json']) === [] ? 'generico.bat' : '';

        } catch (DomainException) {

            // JSON malformado não pode produzir a mesma conclusão de uma lista vazia reconhecida.

            return '';

        }

    }

    /**
     * Exige vínculo único de rede, permitindo o mesmo chamado em outros serviços.
     */

    private static function localizarFormulario(

        int $chamado_id,

        array $formularios

    ): array {

        $correspondencias = [];

        // Examina todas as origens antes de escolher; a ordem dos registros não define o vínculo.

        foreach ($formularios as $formulario) {

            // A correspondência precisa apontar exatamente para o chamado de rede selecionado.

            if (($formulario['tickets_id_rede'] ?? null) === $chamado_id) {

                $correspondencias[] = $formulario;

            }

        }

        // Não inventa uma origem quando nenhum vínculo de rede foi encontrado.

        if ($correspondencias === []) {

            throw new DomainException('Não há formulário vinculado a este chamado de rede. É necessária revisão do vínculo.');

        }

        // Múltiplas origens precisam de revisão humana, sem escolha automática da primeira.

        if (count($correspondencias) > 1) {

            throw new DomainException('Há mais de um formulário vinculado ao chamado. A importação não pode escolher um deles automaticamente.');

        }

        return $correspondencias[0];

    }

}
