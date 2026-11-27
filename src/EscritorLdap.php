<?php

namespace GlpiPlugin\Admanagement;

use DomainException;

/** Limita escritas aos atributos confirmados, com alvo GUID e comparação do valor anterior. */
final class EscritorLdap extends ConexaoLdap {

    /** Recusa abrir o adaptador de escrita quando a conexão está limitada a consultas. */
    public function __construct(array $dominio) {
        // A barreira também existe no adaptador, sem depender somente do botão ou do coordenador.
        if (($dominio['somente_leitura'] ?? true) !== false) {
            throw new DomainException('Conexão em modo somente leitura. Nenhuma escrita no AD é permitida.');
        }
        parent::__construct($dominio);
    }

    /** Acrescenta CPF apenas em atributo simples vazio, preservando estado e validade da conta. */
    public function preencherCpf(array $conta, string $cpf): void {
        $atributo = $this->dominio['atributo_cpf'] ?? '';
        // A validação é repetida na fronteira de escrita, mesmo depois da consulta ao esquema.
        if ($atributo === '' || IdentidadeDoDiretorio::evidenciasCpf($conta)['tem_cpf']
            || in_array(strtolower($atributo), ['office', 'physicaldeliveryofficename'], true)) {
            throw new DomainException('O CPF não está vazio ou o atributo de destino não foi homologado.');
        }
        $mudancas = self::troca('userAccountControl', $conta['controle'], $conta['controle']);
        $mudancas = array_merge($mudancas, self::troca('accountExpires', $conta['validade'], $conta['validade']));
        $mudancas[] = ['attrib' => $atributo, 'modtype' => LDAP_MODIFY_BATCH_ADD, 'values' => [IdentidadeDoDiretorio::normalizarCpf($cpf)]];
        $this->enviar($conta['guid'], $mudancas);
    }

    /** Atualiza a validade sem reativar uma conta que mudou de estado depois da consulta. */
    public function renovar(array $conta, string $validade): void {
        $mudancas = array_merge(self::troca('accountExpires', $conta['validade'], $validade), self::troca('userAccountControl', $conta['controle'], $conta['controle']));
        $this->enviar($conta['guid'], $mudancas);
    }

    /** Acrescenta somente ACCOUNTDISABLE, mantendo todos os demais indicadores da conta. */
    public function bloquear(array $conta): void {
        $novo = (string) ((int) $conta['controle'] | 2);
        $mudancas = array_merge(self::troca('userAccountControl', $conta['controle'], $novo), self::troca('accountExpires', $conta['validade'], $conta['validade']));
        $this->enviar($conta['guid'], $mudancas);
    }

    /** Acrescenta somente o DN da conta confirmada, sem substituir nenhum membro preexistente. */
    public function adicionarMembro(array $grupo, array $conta): void {
        // A fronteira de escrita repete identidade, tipo e domínio do grupo selecionado.
        if (!preg_match('/^[a-f0-9]{32}$/D', (string) ($grupo['guid'] ?? ''))
            || !preg_match('/^[a-f0-9]{32}$/D', (string) ($conta['guid'] ?? ''))
            || !str_starts_with(mb_strtoupper((string) ($grupo['nome'] ?? ''), 'UTF-8'), 'G-ADM-')
            || (((int) ($grupo['tipo_grupo'] ?? 0) & 0x80000000) === 0)
            || !NomeDistinto::pertenceAoDominio((string) ($grupo['dn'] ?? ''), $this->dominio['base_dn'])
            || !is_string($conta['dn'] ?? null) || $conta['dn'] === '') {
            throw new DomainException('Conta ou grupo não confirmado para a inclusão.');
        }
        // ADD preserva a lista de membros e permite que o próprio AD valide escopo e delegação.
        if (!@ldap_mod_add($this->conexao, '<GUID=' . $grupo['guid'] . '>', ['member' => [$conta['dn']]])) {
            throw new DomainException('Inclusão não confirmada. Confira o resultado por leitura antes de tentar novamente.');
        }
    }

    /** Remove o valor esperado e adiciona o novo na mesma modificação atômica LDAP. */
    public static function troca(string $atributo, string $anterior, string $novo): array {
        return [
            ['attrib' => $atributo, 'modtype' => LDAP_MODIFY_BATCH_REMOVE, 'values' => [$anterior]],
            ['attrib' => $atributo, 'modtype' => LDAP_MODIFY_BATCH_ADD, 'values' => [$novo]],
        ];
    }

    /** Envia um único Modify por GUID; falhas exigem releitura em vez de tentativa automática. */
    private function enviar(string $guid, array $mudancas): void {
        // Não recebe DN ou instruções LDAP diretamente do formulário.
        if (!preg_match('/^[a-f0-9]{32}$/D', $guid)) {
            throw new DomainException('O identificador estável da conta não foi confirmado.');
        }
        // Sem permissive-modify, a remoção de um valor concorrente diferente deve falhar.
        if (!@ldap_modify_batch($this->conexao, '<GUID=' . $guid . '>', $mudancas)) {
            throw new DomainException('Alteração LDAP não confirmada. Consulte a conta e reconcilie antes de tentar novamente.');
        }
    }
}
