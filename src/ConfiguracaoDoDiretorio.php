<?php

namespace GlpiPlugin\Admanagement;

use InvalidArgumentException;

/**
 * Configura as conexões LDAP por domínio, com credenciais no GLPI ou no ambiente.
 */

final class ConfiguracaoDoDiretorio {

    /**
     * Devolve conexões próprias cadastradas; lista vazia significa integração não configurada.
     */

    public static function consultar(): array {

        return ConfiguracaoOperacional::consultar('diretorios', []);

    }

    /** Resolve a lista de leitura e conserva as fontes usadas em conexões antigas. */
    public static function atributosCpf(array $dominio): array {
        $atributos = $dominio['atributos_cpf'] ?? ['physicalDeliveryOfficeName'];
        $destino = $dominio['atributo_cpf'] ?? '';
        // Uma configuração inválida não pode ser interpretada como uma lista vazia.
        if (!is_array($atributos) || !array_is_list($atributos)) {
            throw new InvalidArgumentException('A lista de atributos LDAP de CPF está inválida.');
        }
        // O atributo de gravação também precisa ser consultado para preservar um CPF existente.
        if ($destino !== '') {
            $atributos[] = $destino;
        }
        $validos = [];
        // A projeção e a consulta ao esquema usam nomes LDAP sem opções ou caracteres de filtro.
        foreach ($atributos as $atributo) {
            // O formato também é verificado ao recuperar conexões já cadastradas.
            if (!is_string($atributo) || !preg_match('/^[a-z][a-z0-9-]{0,79}$/iD', $atributo)) {
                throw new InvalidArgumentException('Informe nomes válidos de atributos LDAP para CPF.');
            }
            $validos[strtolower($atributo)] = true;
        }
        return array_keys($validos);
    }

    /**
     * Valida a conexão TLS e encaminha a senha ao cofre nativo, sem misturá-la aos parâmetros públicos.
     */

    public static function salvar( array $entrada ): void {
        AcessoGlpi::exigirAdministracaoDaFuncao('config_ldap');

        $dominio = [];

        // Valida e limita os textos administrativos antes de formar a configuração de conexão LDAP.

        foreach (

            [

                'nome' => 120,

                'host' => 255,

                'base_dn' => 500,

                'bind_env' => 100,

                'senha_env' => 100,

                'usuario_bind' => 255,

                'atributo_cpf' => 80

            ] as $campo => $limite

        ) {

            $dominio[$campo] = EntradaDaFerramenta::lerTexto($entrada[$campo] ?? '', $limite);

        }

        $origem_credencial = $entrada['origem_credencial'] ?? 'AMBIENTE';

        // A origem do segredo é explícita; não buscar outro provedor depois de uma falha de autenticação.
        if (!in_array($origem_credencial, ['AMBIENTE', 'PLUGIN'], true)) {
            throw new InvalidArgumentException('Origem da credencial inválida.');
        }

        $obrigatorios = ['nome', 'host', 'base_dn'];
        $obrigatorios = array_merge($obrigatorios, $origem_credencial === 'PLUGIN' ? ['usuario_bind'] : ['bind_env', 'senha_env']);

        // Confere os parâmetros da conexão e apenas as referências exigidas pelo provedor escolhido.

        foreach ($obrigatorios as $campo) {

            // Recusa salvar uma conexão que não possui todos os parâmetros obrigatórios.

            if ($dominio[$campo] === '') {

                throw new InvalidArgumentException('Preencha nome, servidor, Base DN e as referências das credenciais.');

            }

        }

        // Aceita apenas um nome DNS como servidor, sem esquema ou caminho inserido no campo.

        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/iD', $dominio['host'])) {

            throw new InvalidArgumentException('Informe somente o nome DNS do servidor.');

        }

        // Valida os nomes das variáveis de ambiente usadas para obter bind e senha transitoriamente.

        foreach ([

            'bind_env',

            'senha_env'

        ] as $campo) {

            // Recusa referências de credenciais fora do formato permitido para nomes de variáveis.

            if ($dominio[$campo] !== '' && !preg_match('/^[A-Z_][A-Z0-9_]*$/iD', $dominio[$campo])) {

                throw new InvalidArgumentException('Referência de credencial inválida.');

            }

        }

        $lista_cpf = EntradaDaFerramenta::lerTexto($entrada['atributos_cpf'] ?? '', 4096, true);
        $dominio['atributos_cpf'] = preg_split('/[\s,;]+/u', $lista_cpf, -1, PREG_SPLIT_NO_EMPTY);
        $dominio['atributos_cpf'] = self::atributosCpf($dominio);

        // Escritório pode conter CPF junto a outros dados e serve apenas de fonte de leitura.
        if (in_array(strtolower($dominio['atributo_cpf']), ['office', 'physicaldeliveryofficename'], true)) {
            throw new InvalidArgumentException('Use Escritório somente na lista de atributos de consulta de CPF.');
        }

        $dominio['seguranca'] = $entrada['seguranca'] ?? 'LDAPS';

        // Recusa conexão sem um dos modos TLS admitidos pelo leitor.

        if (!in_array($dominio['seguranca'], [

            'LDAPS',

            'STARTTLS'

        ], true)) {

            throw new InvalidArgumentException('A conexão precisa usar LDAPS ou STARTTLS.');

        }

        $porta = $entrada['porta'] ?? '';
        $dominio['porta'] = EntradaDaFerramenta::lerIdentificador(
            $porta === '' ? ($dominio['seguranca'] === 'STARTTLS' ? 389 : 636) : $porta
        );

        // Rejeita uma porta fora do intervalo técnico permitido.

        if ($dominio['porta'] > 65535) {

            throw new InvalidArgumentException('Porta inválida.');

        }

        // Mantém a chave legada compatível com a cobertura de todos os domínios cadastrados.
        $dominio['obrigatorio'] = true;

        $modo_operacao = $entrada['modo_operacao'] ?? 'LEITURA';

        // Novos cadastros ou atualizações começam em leitura; operar exige escolha administrativa explícita.
        if (!in_array($modo_operacao, ['LEITURA', 'OPERACAO'], true)) {
            throw new InvalidArgumentException('Modo da conexão inválido.');
        }
        $dominio['somente_leitura'] = $modo_operacao === 'LEITURA';
        $dominio['ca_pem'] = self::validarCa($entrada['ca_pem'] ?? '');
        $dominio['origem_credencial'] = $origem_credencial;

        $dominios = self::consultar();

        // O identificador é técnico e estável; mudar a conexão exige novas consultas/revisões.

        $id = isset($entrada['dominio_id']) && $entrada['dominio_id'] !== ''

            ? EntradaDaFerramenta::lerIdentificador($entrada['dominio_id'])

            : 1 + max(array_merge([0], array_map('intval', array_keys($dominios))));

        // Uma edição com identificador inválido não pode cadastrar outra conexão.
        if (($entrada['dominio_id'] ?? '') !== '' && !isset($dominios[$id])) {
            throw new InvalidArgumentException('A conexão selecionada não está mais cadastrada.');
        }

        $raiz = NomeDistinto::normalizarBaseDn($dominio['base_dn']);
        // Domínios são distinguidos pela raiz, mesmo quando vários servidores atendem à mesma raiz.
        foreach ($dominios as $id_existente => $existente) {
            // Permite editar a mesma conexão e recusa duplicar outro domínio cadastrado.
            if ((int) $id_existente !== $id && NomeDistinto::normalizarBaseDn($existente['base_dn']) === $raiz) {
                throw new InvalidArgumentException('Já existe uma conexão com essa Base DN. Edite o domínio cadastrado.');
            }
        }

        // Senha em branco conserva somente a mesma conta anteriormente cadastrada neste domínio.
        if ($origem_credencial === 'PLUGIN') {
            $senha = $entrada['senha_bind'] ?? '';

            // Senhas não são aparadas ou normalizadas; o valor exato é encaminhado ao cofre nativo.
            if (!is_string($senha) || strlen($senha) > 4096) {
                throw new InvalidArgumentException('Senha inválida. Informe um texto de até 4096 bytes.');
            }
            $dominio['credencial_ref'] = CredencialDoDiretorio::guardar($dominio['usuario_bind'], $senha, (string) ($dominios[$id]['credencial_ref'] ?? ''));
            unset($senha);
        }

        $dominios[$id] = $dominio;

        ConfiguracaoOperacional::salvar('diretorios', $dominios);

    }

    /** Confere certificados públicos PEM; chaves privadas e conteúdo residual são recusados. */
    private static function validarCa(mixed $entrada): string {
        $pem = EntradaDaFerramenta::lerTexto($entrada, 65536, true);

        // Campo vazio mantém a confiança já configurada no cliente LDAP do servidor.
        if ($pem === '') {
            return '';
        }
        preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $certificados);
        $restante = preg_replace('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', '', $pem);

        // Aceita somente certificados, nunca chave privada ou opções arbitrárias de OpenSSL.
        if ($certificados[0] === [] || trim($restante) !== '' || !extension_loaded('openssl')) {
            throw new InvalidArgumentException('Informe somente certificado(s) CA em formato PEM, sem chave privada.');
        }

        // Cada bloco precisa ser interpretável como certificado X.509 antes de ser armazenado.
        foreach ($certificados[0] as $certificado) {
            // Formato inválido não pode ser salvo como se a CA estivesse preparada.
            if (@openssl_x509_read($certificado) === false) {
                throw new InvalidArgumentException('Certificado CA PEM inválido.');
            }
        }
        return implode("\n", $certificados[0]) . "\n";
    }

    /** Materializa certificados públicos em cache privado para o cliente LDAP, sem mudar confiança global do SO. */
    public static function arquivoDaCa(): ?string {
        $certificados = [];
        $arquivo_ambiente = getenv('LDAPTLS_CACERT');

        // Conserva a CA provisionada anteriormente no servidor, quando há arquivo válido indicado.
        if (is_string($arquivo_ambiente) && $arquivo_ambiente !== '' && is_readable($arquivo_ambiente)) {
            $certificados[] = file_get_contents($arquivo_ambiente);
        }

        // Um único conjunto estável evita alternar a confiança global entre os domínios na mesma requisição.
        foreach (self::consultar() as $dominio) {
            // Só inclui certificados que foram explicitamente cadastrados pelo administrador.
            if (($dominio['ca_pem'] ?? '') !== '') {
                $certificados[] = $dominio['ca_pem'];
            }
        }

        // Sem CA própria, respeita os caminhos e autoridades já provisionados no cliente LDAP.
        if ($certificados === []) {
            return null;
        }
        $conteudo = implode("\n", array_unique($certificados));
        $hash = hash('sha256', $conteudo);
        $pasta = GLPI_VAR_DIR . '/_plugins/admanagement/certificados';

        // O cache fica fora da pasta pública de plugins e não recebe nomes ou caminhos do formulário.
        if (!is_dir($pasta) && !mkdir($pasta, 0700, true) && !is_dir($pasta)) {
            throw new \DomainException('Não foi possível preparar o certificado no diretório privado do GLPI.');
        }
        $arquivo = $pasta . '/' . $hash . '.pem';

        // Conteúdo endereçado pelo hash é imutável; arquivos divergentes ou links são recusados.
        if (is_link($arquivo) || (is_file($arquivo) && hash_file('sha256', $arquivo) !== $hash)) {
            throw new \DomainException('A integridade do certificado LDAP não foi confirmada.');
        }

        // Grava apenas certificado público; senha não é transportada para arquivo algum.
        if (!is_file($arquivo) && file_put_contents($arquivo, $conteudo, LOCK_EX) !== strlen($conteudo)) {
            throw new \DomainException('A gravação do certificado LDAP não foi confirmada.');
        }
        return $arquivo;
    }

    /** Testa explicitamente bind e consulta de OUs usando o mesmo leitor da ferramenta, sem escrita AD. */
    public static function testar(int $id): string {
        AcessoGlpi::exigirAdministracaoDaFuncao('testar_ldap');
        $dominio = self::obter($id);
        $leitor = new LeitorLdap($dominio);
        $ous = $leitor->listarOus();
        $mensagem = 'Conexão autenticada e leitura de ' . count($ous) . ' OUs confirmadas.';
        // Permite validar o transporte antes de conhecer os nomes dos atributos de CPF.
        if (self::atributosCpf($dominio) === []) {
            return $mensagem . ' Cadastre os atributos de CPF para verificar identidades.';
        }
        $leitor->conferirEsquemaCpf();
        return $mensagem . ' Atributos de CPF confirmados no esquema do domínio.';
    }

    /** Resolve somente uma conexão explicitamente cadastrada pelo administrador. */

    public static function obter( int $id ): array {

        $dominios = self::consultar();

        // Recusa selecionar um domínio que não está explicitamente cadastrado.

        if (!isset($dominios[$id])) {

            throw new InvalidArgumentException('O domínio não está configurado.');

        }

        return $dominios[$id];

    }

}

