<?php

namespace GlpiPlugin\Admanagement;

use DomainException;

/** Consulta o diretório sem modificar contas, grupos ou permissões. */
final class LeitorLdap extends ConexaoLdap {

    private array $esquema_cpf = [];

    /** Localiza grupos G-ADM- aceitando variações de escrita sem alterar as palavras significativas do caminho. */
    public function buscarGrupos(string $termo): array {
        $termos = PesquisaDeGrupos::preparar($termo);
        $linhas = $this->pesquisar(PesquisaDeGrupos::filtro($termos), ['name', 'sAMAccountName', 'objectGUID', 'description'], 500);
        $grupos = [];
        // Retém somente identidades reais que também passam pela comparação do caminho normalizado.
        foreach ($linhas as $linha) {
            $nome = (string) ($linha['name'][0] ?? '');
            $guid = (string) ($linha['objectguid'][0] ?? '');
            // Um objeto malformado não pode ser omitido como se a consulta tivesse sido completa.
            if (!str_starts_with(mb_strtoupper($nome), 'G-ADM-') || strlen($guid) !== 16) {
                throw new DomainException('O AD devolveu um grupo sem identidade válida.');
            }
            // Separadores podem variar; a unidade e a pasta informadas continuam sendo exigidas juntas.
            if (PesquisaDeGrupos::corresponde($termos, $nome, (string) ($linha['samaccountname'][0] ?? ''))) {
                $grupos[] = ['nome' => $nome, 'guid' => bin2hex($guid), 'dn' => $linha['dn'], 'descricao' => (string) ($linha['description'][0] ?? '')];
            }
        }
        return $grupos;
    }

    /** Reler por GUID confirma o mesmo grupo de segurança, seu nome e seu domínio atuais. */
    public function lerGrupo(string $guid, int $dominio): array {
        // Um identificador livre não pode virar DN ou filtro LDAP fornecido pelo navegador.
        if (!preg_match('/^[a-f0-9]{32}$/D', $guid)) {
            throw new DomainException('Identificador de grupo inválido.');
        }
        $resultado = @ldap_read($this->conexao, '<GUID=' . $guid . '>', '(objectCategory=group)', ['name', 'objectGUID', 'groupType']);
        $codigo = 0;
        $referrals = [];
        // Erros e referências externas nunca são interpretados como um grupo ainda válido.
        if ($resultado === false || !ldap_parse_result($this->conexao, $resultado, $codigo, $dn, $mensagem, $referrals) || $codigo !== 0 || $referrals !== []) {
            throw new DomainException('Não foi possível confirmar o grupo selecionado. Pesquise novamente.');
        }
        $linhas = ldap_get_entries($this->conexao, $resultado);
        $linha = $linhas[0] ?? [];
        $nome = (string) ($linha['name'][0] ?? '');
        $tipo = (string) ($linha['grouptype'][0] ?? '');
        // Apenas grupos de segurança G-ADM- dentro da raiz configurada podem receber uma associação.
        if (($linhas['count'] ?? 0) !== 1 || bin2hex((string) ($linha['objectguid'][0] ?? '')) !== $guid
            || !str_starts_with(mb_strtoupper($nome, 'UTF-8'), 'G-ADM-') || !preg_match('/^-?[0-9]+$/D', $tipo) || (((int) $tipo & 0x80000000) === 0)
            || !NomeDistinto::pertenceAoDominio((string) ($linha['dn'] ?? ''), $this->dominio['base_dn'])) {
            throw new DomainException('O grupo não é um grupo de segurança G-ADM- válido neste domínio.');
        }
        return ['guid' => $guid, 'dominio_id' => $dominio, 'nome' => $nome, 'dn' => $linha['dn'], 'tipo_grupo' => $tipo];
    }

    /** Compara uma associação direta sem enumerar ou substituir a lista de membros do grupo. */
    public function grupoContemConta(string $guid, string $conta_dn): bool {
        // Os dois alvos vêm exclusivamente de releituras verificadas, nunca de campos livres do POST.
        if (!preg_match('/^[a-f0-9]{32}$/D', $guid) || trim($conta_dn) === '') {
            throw new DomainException('Grupo ou conta não confirmado para conferir a associação.');
        }
        $presente = @ldap_compare($this->conexao, '<GUID=' . $guid . '>', 'member', $conta_dn);
        // ldap_compare devolve um erro distinto de false; falha não comprova ausência de associação.
        if ($presente !== true && $presente !== false) {
            throw new DomainException('A leitura da associação ao grupo ficou inconclusiva.');
        }
        return $presente;
    }

    /** Exige consulta na raiz real: uma OU isolada não comprova ausência no domínio inteiro. */
    private function conferirRaizDoDominio(): void {
        $resultado = @ldap_read($this->conexao, '', '(objectClass=*)', ['defaultNamingContext']);
        $raiz = $resultado === false ? [] : ldap_get_entries($this->conexao, $resultado);
        $contexto = (string) ($raiz[0]['defaultnamingcontext'][0] ?? '');
        // Busca limitada a uma OU não comprova ausência de homônimos no domínio inteiro.
        if ($contexto === '' || NomeDistinto::normalizarBaseDn($contexto) !== NomeDistinto::normalizarBaseDn($this->dominio['base_dn'])) {
            throw new DomainException('A consulta de identidade exige Base DN igual à raiz do domínio confirmada pelo servidor.');
        }
    }

    /** Lê contas para confirmar nomes completos no domínio, incluindo desativadas. */
    public function listarContasParaOperacao(int $dominio): array {
        $this->conferirRaizDoDominio();
        $this->conferirEsquemaCpf();
        return $this->lerContas('(&(objectCategory=person)(objectClass=user))', $dominio);
    }

    /** Resolve a conta pelo GUID, que permanece estável mesmo após renomeação ou mudança de OU. */
    public function lerConta(string $guid, int $dominio): array {
        // GUID nunca é um filtro LDAP arbitrário recebido do navegador.
        if (!preg_match('/^[a-f0-9]{32}$/D', $guid)) {
            throw new DomainException('Identificador de conta inválido.');
        }
        $filtro = '(objectGUID=' . ldap_escape(hex2bin($guid), '', LDAP_ESCAPE_FILTER) . ')';
        $contas = $this->lerContas($filtro, $dominio);
        // Ausência e multiplicidade impedem usar a identidade revisada anteriormente.
        if (count($contas) !== 1) {
            throw new DomainException('A conta identificada não corresponde mais a uma ocorrência única.');
        }
        return $contas[0];
    }

    /** Busca contas de pessoas pelo nome ou login, sem coletar CPF. */
    public function buscarContas(string $termo, int $dominio, int $limite): array {
        $trecho = ldap_escape($termo, '', LDAP_ESCAPE_FILTER);
        $filtro = '(&(objectCategory=person)(objectClass=user)(|(displayName=*' . $trecho
            . '*)(name=*' . $trecho . '*)(sAMAccountName=*' . $trecho . '*)))';
        return $this->lerContas($filtro, $dominio, false, $limite);
    }

    public function lerContaParaProrrogacao(string $guid, int $dominio): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $guid)) {
            throw new DomainException('Identificador de conta inválido.');
        }
        $filtro = '(&(objectCategory=person)(objectClass=user)(objectGUID=' . ldap_escape(hex2bin($guid)) . '))';
        $contas = $this->lerContas($filtro, $dominio, false);
        if (count($contas) !== 1 || $contas[0]['guid'] !== $guid) {
            throw new DomainException('A conta selecionada não está mais disponível. Pesquise novamente.');
        }
        return $contas[0];
    }

    /** Confirma que todos os atributos configurados para leitura existem no esquema deste domínio. */
    public function conferirEsquemaCpf(): void {
        $atributos = ConfiguracaoDoDiretorio::atributosCpf($this->dominio);
        // Sem fontes configuradas, uma consulta não pode concluir que o CPF está ausente.
        if ($atributos === []) {
            throw new DomainException('Cadastre os atributos LDAP de CPF deste domínio.');
        }
        // O mesmo leitor é reutilizado durante a operação, sem repetir a consulta ao esquema.
        if ($this->esquema_cpf !== []) {
            return;
        }
        $raiz = @ldap_read($this->conexao, '', '(objectClass=*)', ['schemaNamingContext']);
        $dados = $raiz === false ? [] : ldap_get_entries($this->conexao, $raiz);
        $base = $dados[0]['schemanamingcontext'][0] ?? '';
        // Falha ao localizar o esquema impede concluir a cobertura dos campos configurados.
        if ($base === '') {
            throw new DomainException('Não foi possível localizar o esquema para conferir os atributos de CPF.');
        }
        $alternativas = [];
        // Consulta os nomes de todos os campos em uma única busca no esquema.
        foreach ($atributos as $atributo) {
            $alternativas[] = '(lDAPDisplayName=' . ldap_escape($atributo, '', LDAP_ESCAPE_FILTER) . ')';
        }
        $filtro = '(&(objectClass=attributeSchema)(|' . implode('', $alternativas) . '))';
        $consulta = @ldap_search($this->conexao, $base, $filtro, ['lDAPDisplayName', 'isSingleValued', 'systemOnly'], 0, count($atributos) + 1, 5);
        $codigo = 0;
        $referrals = [];
        // Resposta parcial ou encaminhada não confirma o esquema do domínio ativo.
        if ($consulta === false
            || !ldap_parse_result($this->conexao, $consulta, $codigo, $dn, $mensagem, $referrals, $controles)
            || $codigo !== 0 || $referrals !== []) {
            throw new DomainException('Não foi possível conferir o esquema dos atributos de CPF.');
        }
        $linhas = ldap_get_entries($this->conexao, $consulta) ?: [];
        unset($linhas['count']);
        $esquema = [];
        // Os nomes presentes no resultado são comparados sem distinção de caixa.
        foreach ($linhas as $linha) {
            $esquema[strtolower((string) ($linha['ldapdisplayname'][0] ?? ''))] = $linha;
        }
        // O AD pode omitir silenciosamente um atributo inexistente de uma projeção LDAP.
        if (array_diff($atributos, array_keys($esquema)) !== []) {
            throw new DomainException('O esquema do AD não confirmou todos os atributos LDAP configurados para CPF.');
        }
        $this->esquema_cpf = $esquema;
    }

    /** Confere se o destino de gravação de CPF é um atributo simples e administrável. */
    public function conferirAtributoCpf(): void {
        $atributo = strtolower($this->dominio['atributo_cpf'] ?? '');
        // A escrita exige escolha explícita e não usa Escritório como destino.
        if ($atributo === '' || in_array($atributo, ['office', 'physicaldeliveryofficename'], true)) {
            throw new DomainException('Homologue o atributo CPF de destino antes de renovar.');
        }
        $this->conferirEsquemaCpf();
        $esquema = $this->esquema_cpf[$atributo];
        // O efeito existente escreve somente em atributo de valor único que não é de sistema.
        if (strtoupper($esquema['issinglevalued'][0] ?? '') !== 'TRUE' || strtoupper($esquema['systemonly'][0] ?? '') === 'TRUE') {
            throw new DomainException('O esquema não confirmou um atributo CPF simples para gravação.');
        }
    }

    /** Projeta somente os valores de CPF necessários à identidade, sem copiar os campos auxiliares. */
    private function projetarCpf(array $linha, array $atributos, bool $ler_multivalorados): array {
        $principal = strtolower($this->dominio['atributo_cpf'] ?? '');
        $escritorio = 'physicaldeliveryofficename';
        $campos = [
            'cpf' => (string) ($linha[$principal][0] ?? ''),
            'escritorio' => (string) ($linha[$escritorio][0] ?? ''),
        ];
        $textos = [];
        // Contas de configurações antigas mantêm a mesma projeção usada nas tentativas já registradas.
        if ($ler_multivalorados) {
            // Novas consultas consideram todos os valores dos campos escolhidos.
            foreach ($atributos as $atributo) {
                // O primeiro valor de CPF principal e Escritório já foi projetado acima.
                foreach ($linha[$atributo] ?? [] as $indice => $valor) {
                    $ja_projetado = $indice === 0 && in_array($atributo, [$principal, $escritorio], true);
                    // ldap_get_entries também devolve a chave textual count, que não contém um valor.
                    if (is_int($indice) && is_string($valor) && !$ja_projetado) {
                        $textos[] = $valor;
                    }
                }
            }
        }
        $adicionais = IdentidadeDoDiretorio::extrairCpfs($textos);
        // Preserva somente evidência de CPF, sem levar descrições e outros dados para a prévia.
        if ($adicionais['tem_cpf']) {
            $campos['cpf_adicionais'] = $adicionais;
        }
        return $campos;
    }

    /** Normaliza uma projeção mínima sem armazenar respostas LDAP completas na auditoria. */
    private function lerContas(string $filtro, int $dominio, bool $incluir_cpf = true, ?int $limite = null): array {
        $atributos_cpf = $incluir_cpf ? ConfiguracaoDoDiretorio::atributosCpf($this->dominio) : [];
        $atributos = ['name', 'displayname', 'samaccountname', 'objectguid', 'useraccountcontrol', 'accountexpires'];
        $atributos = [...$atributos, ...$atributos_cpf];
        $ler_multivalorados = array_key_exists('atributos_cpf', $this->dominio);
        $contas = [];
        // Nenhum filtro elimina contas desativadas da verificação de homônimos.
        foreach ($this->pesquisar($filtro, $atributos, $limite) as $linha) {
            $guid = (string) ($linha['objectguid'][0] ?? '');
            $controle = $linha['useraccountcontrol'][0] ?? '';
            // Identidade ou estado incompletos não serão interpretados como uma conta ativa.
            if (strlen($guid) !== 16 || !ctype_digit((string) $controle)) {
                throw new DomainException('O AD não confirmou identidade e estado de todas as contas consultadas.');
            }
            $contas[] = [
                'guid' => bin2hex($guid), 'dominio' => $dominio, 'dn' => $linha['dn'],
                'nome' => (string) ($linha['name'][0] ?? ''), 'nome_exibicao' => (string) ($linha['displayname'][0] ?? ''),
                'login' => (string) ($linha['samaccountname'][0] ?? ''), 'controle' => (string) $controle,
                'ativa' => (((int) $controle & 2) === 0), 'validade' => (string) ($linha['accountexpires'][0] ?? ''),
            ] + ($incluir_cpf ? $this->projetarCpf($linha, $atributos_cpf, $ler_multivalorados) : []);
        }
        return $contas;
    }

    /**
     * Consulta todas as OUs da Base DN, incluindo subárvores, sem restrição por operação ou
     * entidade.
     */

    public function listarOus(): array {

        $ous = [];

        // Transforma cada OU real consultada em nome e DN utilizáveis na árvore.

        foreach (

            $this->pesquisar('(objectClass=organizationalUnit)', [

                'ou',

                'distinguishedName'

            ]) as $linha

        ) {

            $dn = (string) ($linha['distinguishedname'][0] ?? $linha['dn'] ?? '');

            // Recusa um caminho fora da Base DN cadastrada em vez de apresentá-lo como destino válido.

            if (!NomeDistinto::pertenceAoDominio($dn, $this->dominio['base_dn'])) {

                throw new DomainException('A consulta retornou um caminho fora do domínio.');

            }

            $ous[] = [

                'dn' => $dn,

                'nome' => (string) ($linha['ou'][0] ?? $dn)

            ];

        }

        usort(

            $ous,

            /**
             * Ordena os caminhos das OUs sem distinguir maiúsculas de minúsculas.
             */

            static fn(

                array $primeira_ou,

                array $segunda_ou

            ): int => strcasecmp($primeira_ou['dn'], $segunda_ou['dn'])

        );

        return $ous;

    }

    /**
     * Retorna ocupação comprovada por consulta exata; falhas são exceções, nunca disponibilidade.
     */

    public function loginOcupado(

        string $login

    ): bool {

        $this->conferirRaizDoDominio();

        // Grupos e outros principais também podem ocupar o mesmo sAMAccountName no domínio.
        $filtro = '(sAMAccountName=' . ldap_escape($login, '', LDAP_ESCAPE_FILTER) . ')';

        return $this->pesquisar($filtro, ['sAMAccountName']) !== [];

    }

    /** Lê nome, login e os atributos de CPF para comparar possíveis duplicidades. */
    public function listarIdentidades(): array {
        $this->conferirRaizDoDominio();
        $this->conferirEsquemaCpf();
        $atributos_cpf = ConfiguracaoDoDiretorio::atributosCpf($this->dominio);
        $atributos = ['displayname', 'samaccountname', ...$atributos_cpf];
        $usuarios = [];
        // A comparação local reconhece CPFs com pontuação ou rótulo em qualquer campo configurado.
        foreach ($this->pesquisar('(&(objectClass=user)(objectCategory=person))', $atributos) as $linha) {
            $usuarios[] = [
                'nome' => (string) ($linha['displayname'][0] ?? ''),
                'login' => (string) ($linha['samaccountname'][0] ?? ''),
            ] + $this->projetarCpf($linha, $atributos_cpf, true);
        }
        return $usuarios;
    }

    /**
     * Percorre páginas LDAP e recusa limites, referrals ou erros que tornariam a cobertura
     * incompleta.
     */

    protected function pesquisar(

        string $filtro,

        array $atributos,

        ?int $limite = null

    ): array {

        $cookie = '';

        $linhas = [];

        $inicio = microtime(true);

        // Percorre no máximo duzentas páginas LDAP, respeitando o prazo total de leitura.

        for ($pagina = 0; $pagina < 200; $pagina++) {

            $controles = [

                [

                    'oid' => LDAP_CONTROL_PAGEDRESULTS,

                    'iscritical' => true,

                    'value' => [

                        'size' => 500,

                        'cookie' => $cookie

                    ]

                ]

            ];

            $resultado = @ldap_search(

                $this->conexao,

                $this->dominio['base_dn'],

                $filtro,

                array_values(array_unique($atributos)),

                0,

                0,

                5,

                LDAP_DEREF_NEVER,

                $controles

            );

            // Interrompe a consulta quando o servidor não devolve um resultado LDAP utilizável.

            if ($resultado === false) {

                throw new DomainException('Consulta LDAP incompleta.');

            }

            $codigo = 0;

            $retorno = [];

            $referrals = [];

            // Recusa erro, referral ou resultado não confirmado para não anunciar uma cobertura parcial como completa.

            if (

                !ldap_parse_result($this->conexao, $resultado, $codigo, $dn, $mensagem, $referrals, $retorno)

                || $codigo !== 0

                || $referrals !== []

            ) {

                throw new DomainException('O diretório não confirmou uma consulta completa.');

            }

            $entradas = ldap_get_entries($this->conexao, $resultado);

            // Bloqueia a leitura quando as entradas retornadas não podem ser interpretadas.

            if ($entradas === false) {

                throw new DomainException('Não foi possível ler o resultado LDAP.');

            }

            // Acumula as entradas da página atual antes de solicitar a continuação.

            for ($indice = 0; $indice < $entradas['count']; $indice++) {

                $linhas[] = $entradas[$indice];

                // Buscas por trecho param quando comprovam excesso de resultados.
                if ($limite !== null && count($linhas) > $limite) {
                    $item = in_array('accountexpires', $atributos, true)
                        ? 'contas encontradas' : 'grupos encontrados';
                    throw new DomainException('Mais de ' . $limite . ' ' . $item . '. Use um trecho mais específico.');
                }

            }

            $cookie = (string) ($retorno[LDAP_CONTROL_PAGEDRESULTS]['value']['cookie'] ?? '');

            // Encerra com sucesso a paginação quando o servidor não informa um cookie de continuação.

            if ($cookie === '') {

                return $linhas;

            }

            // Interrompe novas páginas ao exceder o prazo, mantendo o resultado como incompleto.

            if (microtime(true) - $inicio > 20) {

                break;

            }

        }

        throw new DomainException('A consulta atingiu o limite de leitura e permanece incompleta.');

    }

}

