<?php

namespace GlpiPlugin\Admanagement;

use Config;
use GLPIKey;
use Glpi\Plugin\Hooks;
use RuntimeException;

/** Guarda credenciais no cofre nativo de configurações, sem criar criptografia própria. */
final class CredencialDoDiretorio {

    private const CONTEXTO = 'plugin:admanagement';
    private const CHAVE = 'credenciais_ldap';

    /** Declara o segredo para criptografia, histórico mascarado e rotação da chave nativa. */
    public static function registrarProtecao(): void {
        global $PLUGIN_HOOKS;
        $PLUGIN_HOOKS[Hooks::SECURED_CONFIGS]['admanagement'] = [self::CHAVE];
    }

    /** Recupera o documento somente em memória e falha sem revelar o conteúdo em mensagens. */
    private static function consultar(): array {
        self::registrarProtecao();
        $valores = Config::getConfigurationValues(self::CONTEXTO, [self::CHAVE]);

        // Ausência permite o primeiro cadastro, mas documento inválido nunca vira cofre vazio.
        if (!array_key_exists(self::CHAVE, $valores)) {
            return [];
        }
        $texto = (new GLPIKey())->decrypt((string) $valores[self::CHAVE]);
        $dados = is_string($texto) ? json_decode($texto, true) : null;

        // Falta de chave, cifra alterada ou JSON inválido exige recuperação administrativa.
        if (!is_array($dados)) {
            throw new RuntimeException('A credencial protegida não pôde ser lida. Confira a chave de segurança do GLPI.');
        }
        return $dados;
    }

    /** Salva nova referência ou conserva a anterior; mudança de login sempre exige nova senha. */
    public static function guardar(string $usuario, string $senha, string $referencia = ''): string {
        AcessoGlpi::exigirAdministracaoDaFuncao('config_ldap');

        // O próprio cofre recusa uma identidade vazia, mesmo se chamado fora do formulário administrativo.
        if (trim($usuario) === '' || strlen($usuario) > 255 || strlen($senha) > 4096) {
            throw new \InvalidArgumentException('Informe uma conta válida e uma senha de até 4096 bytes.');
        }
        $cofre = self::consultar();
        $anterior = $cofre[$referencia] ?? null;

        // Uma senha omitida só pode conservar a mesma identidade já provisionada.
        if ($senha === '') {
            // Recusa reutilizar a senha de outra conta ou anunciar segredo inexistente como configurado.
            if (!is_array($anterior) || ($anterior['usuario'] ?? '') !== $usuario || ($anterior['senha'] ?? '') === '') {
                throw new \InvalidArgumentException('Informe a senha ao cadastrar a conexão ou alterar a conta de serviço.');
            }
            return $referencia;
        }

        // A referência nova mantém a configuração anterior utilizável se o salvamento dos parâmetros falhar.
        $referencia = bin2hex(random_bytes(16));
        $cofre[$referencia] = ['usuario' => $usuario, 'senha' => $senha];
        Config::setConfigurationValues(self::CONTEXTO, [self::CHAVE => json_encode($cofre, JSON_THROW_ON_ERROR)]);
        $persistido = self::consultar()[$referencia] ?? [];

        // Config retorna void; confirma o segredo sem registrar nem devolver seus valores.
        if (($persistido['usuario'] ?? '') !== $usuario || !hash_equals($senha, (string) ($persistido['senha'] ?? ''))) {
            throw new RuntimeException('A gravação da credencial protegida não foi confirmada.');
        }
        return $referencia;
    }

    /** Resolve somente a referência cadastrada, para uso transitório no bind LDAP. */
    public static function obter(string $referencia): array {
        $credencial = self::consultar()[$referencia] ?? [];

        // Referência ausente não autoriza bind anônimo ou uso de outra conta por alternativa.
        if (!is_string($credencial['usuario'] ?? null) || $credencial['usuario'] === '' || !is_string($credencial['senha'] ?? null) || $credencial['senha'] === '') {
            throw new \DomainException('A credencial desta conexão ainda não foi configurada no plugin.');
        }
        return $credencial;
    }
}
