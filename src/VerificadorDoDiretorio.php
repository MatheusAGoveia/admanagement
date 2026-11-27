<?php

namespace GlpiPlugin\Admanagement;

/**
 * Separa candidatos, disponibilidade e duplicidades, com cobertura explícita de todos os domínios.
 */

final class VerificadorDoDiretorio {

    private \Closure $fabrica;

    /**
     * Usa LDAP real no produto e aceita adaptador de contrato nos testes isolados.
     */

    public function __construct(

        ?callable $fabrica = null

    ) {

        $this->fabrica = $fabrica === null ?

            /**
             * Cria o leitor LDAP real de um domínio quando não foi fornecido um adaptador exclusivo de
             * teste.
             */

            static fn(

                array $dominio

            ): LeitorLdap => new LeitorLdap($dominio)

            : \Closure::fromCallable($fabrica);

    }

    /**
     * Não transforma cobertura parcial ou falha de qualquer domínio em um login disponível.
     */

    public function consultarDisponibilidade(

        string $login,

        array $dominios,

        int $selecionado

    ): array {

        // Evita consulta de um login que já falha na verificação inicial de formato ou proteção linguística.

        if (!PoliticaDeLogin::passaNaVerificacaoInicial($login)) {

            return [

                'estado' => 'inadequado',

                'cobertura' => [],

                'consultado_em' => gmdate(DATE_ATOM),

                'expira' => time() + 300

            ];

        }

        $cobertura = [];

        $ocupado = false;

        // A regra exige todos os domínios cadastrados, inclusive os que usavam a marcação antiga de opcional.

        foreach ($dominios as $id => $dominio) {

            try {

                $ocupacao = ($this->fabrica)($dominio)->loginOcupado($login);

                $cobertura[$id] = $ocupacao ? 'ocupado' : 'disponivel';

                $ocupado = $ocupado || $ocupacao;

            } catch (\Throwable) {

                // Marca falha de um domínio como cobertura incompleta, nunca como login disponível.

                $cobertura[$id] = 'incompleto';

            }

        }

        $estado = 'nao_consultado';

        // Conclui o estado agregado somente quando existe cobertura do domínio alvo.

        if ($cobertura !== [] && isset($cobertura[$selecionado])) {

            $estado = $ocupado ? 'ocupado' : (in_array('incompleto', $cobertura, true) ? 'incompleto' : 'disponivel');

        }

        // Cadastros da mesma raiz não completam a cobertura de domínios distintos.
        if ($estado === 'disponivel' && !self::temDominiosDistintos($dominios)) {

            $estado = 'incompleto';

        }

        return [

            'estado' => $estado,

            'cobertura' => $cobertura,

            'consultado_em' => gmdate(DATE_ATOM),

            'expira' => time() + 300

        ];

    }

    /**
     * Compara CPF sem formatação e demais critérios sem persistir os identificadores ou respostas
     * LDAP.
     */

    public function consultarDuplicidades(

        array $pessoa,

        array $dominios,

        int $selecionado

    ): array {

        $cobertura = [];

        $conflitos = ['nome' => 0, 'login' => 0, 'cpf' => 0];
        $nome = self::normalizarTexto((string) ($pessoa['nome'] ?? ''));
        $login = self::normalizarTexto((string) ($pessoa['login'] ?? ''));
        try {
            $cpf = IdentidadeDoDiretorio::normalizarCpf((string) ($pessoa['cpf'] ?? ''));
        } catch (\DomainException) {
            // Documento inválido não permite concluir a pesquisa de duplicidades.
            $cpf = null;
        }

        // Todos os domínios participam da mesma comparação de nome, login e CPF.
        foreach ($dominios as $id => $dominio) {
            // Não consulta o diretório com identificadores incompletos.
            if ($cpf === null || $nome === '' || $login === '') {
                $cobertura[$id] = 'incompleto';
                continue;
            }
            try {
                // Cada conta conta no máximo uma vez por critério, inclusive quando repete o CPF em vários campos.
                foreach (($this->fabrica)($dominio)->listarIdentidades() as $conta) {
                    $evidencia = IdentidadeDoDiretorio::evidenciasCpf($conta);
                    $conflitos['nome'] += (int) ($nome === self::normalizarTexto($conta['nome'] ?? ''));
                    $conflitos['login'] += (int) ($login === self::normalizarTexto($conta['login'] ?? ''));
                    $conflitos['cpf'] += (int) in_array($cpf, $evidencia['cpfs'], true);
                }
                $cobertura[$id] = 'completo';
            } catch (\Throwable) {
                // Uma falha de leitura ou do esquema impede uma conclusão de ausência.
                $cobertura[$id] = 'incompleto';
            }
        }

        $estado = $cobertura === [] || !isset($cobertura[$selecionado]) ? 'nao_consultado' : (

            in_array('incompleto', $cobertura, true) ? 'incompleto' : (array_sum($conflitos) > 0 ? 'possivel_duplicidade' : 'sem_conflitos')

        );

        // Ausência de conflito só é conclusiva com cobertura completa de domínios distintos.
        if ($estado === 'sem_conflitos' && !self::temDominiosDistintos($dominios)) {

            $estado = 'incompleto';

        }

        return [

            'estado' => $estado,

            'cobertura' => $cobertura,

            'contagens' => $conflitos,

            'consultado_em' => gmdate(DATE_ATOM),

            'expira' => time() + 300

        ];

    }

    /** Exige ao menos dois domínios, cada um com raiz própria. O leitor confirma o RootDSE de cada servidor. */
    public static function temDominiosDistintos(array $dominios): bool {
        $raizes = [];
        // IDs ou hosts distintos podem apontar para a mesma raiz de domínio.
        foreach ($dominios as $dominio) {
            $raiz = NomeDistinto::normalizarBaseDn((string) ($dominio['base_dn'] ?? ''));
            // Raiz ausente ou repetida impede concluir a cobertura.
            if ($raiz === '' || isset($raizes[$raiz])) {
                return false;
            }
            $raizes[$raiz] = true;
        }
        return count($raizes) >= 2;
    }

    /** Normaliza nome e login para a comparação transitória de duplicidades. */
    private static function normalizarTexto(string $valor): string {
        return mb_strtolower(trim($valor), 'UTF-8');
    }

}

