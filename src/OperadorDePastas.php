<?php

namespace GlpiPlugin\Admanagement;

use Closure;
use DomainException;

/** Identifica a conta, confirma os grupos revisados e acrescenta somente associações solicitadas. */
final class OperadorDePastas {

    private Closure $criar_leitor;
    private Closure $criar_escritor;
    private array $leitores = [];

    /** Injeta somente adaptadores nos testes; a execução normal utiliza as conexões LDAP configuradas. */
    public function __construct(?callable $leitor = null, ?callable $escritor = null) {
        $this->criar_leitor = $leitor === null
            ? /** Consultas nunca abrem uma conexão de escrita. */
                static fn(array $dominio): object => new LeitorLdap($dominio)
            : Closure::fromCallable($leitor);
        $this->criar_escritor = $escritor === null
            ? /** O escritor só é criado após revalidação e reserva da conta. */
                static fn(array $dominio): object => new EscritorLdap($dominio)
            : Closure::fromCallable($escritor);
    }

    /** Reutiliza uma conexão por domínio nesta requisição, sem persistir credenciais na prévia. */
    private function leitor(int $dominio): object {
        return $this->leitores[$dominio] ??= ($this->criar_leitor)(ConfiguracaoDoDiretorio::obter($dominio));
    }

    /** Exige o mesmo objeto selecionado, ainda como grupo de segurança G-ADM- no domínio esperado. */
    private function confirmarGrupo(array $selecionado): array {
        $grupo = $this->leitor($selecionado['dominio_id'])->lerGrupo($selecionado['guid'], $selecionado['dominio_id']);
        // Renomear/mover o grupo exige nova revisão da correspondência entre caminho e permissão.
        if ($grupo['guid'] !== $selecionado['guid'] || $grupo['dominio_id'] !== $selecionado['dominio_id']
            || $grupo['nome'] !== $selecionado['nome'] || strcasecmp($grupo['dn'], $selecionado['dn']) !== 0
            || !str_starts_with(mb_strtoupper($grupo['nome'], 'UTF-8'), 'G-ADM-') || (((int) ($grupo['tipo_grupo'] ?? 0) & 0x80000000) === 0)) {
            throw new DomainException('Um grupo selecionado mudou ou não é de segurança. Pesquise e revise novamente.');
        }
        return $grupo;
    }

    /** Identifica a conta e oferece efeitos por grupo durante cinco minutos, sem enviar qualquer inclusão. */
    public function preparar(array $pessoa, array $origem, array $contexto, ?array $catalogo = null): array {
        // Este executor não interpreta criação, renovação ou bloqueio como pedido de associação.
        if (($pessoa['tipo'] ?? '') !== 'pastas') {
            throw new DomainException('O executor de pastas exige uma solicitação de acesso a pastas.');
        }
        $selecao = BuscaDePastas::conferirSelecao($pessoa['pastas_solicitadas'] ?? [], $pessoa['grupos_de_pastas'] ?? []);
        $catalogo ??= (new OperadorDoDiretorio($this->criar_leitor))->consultarCatalogo();
        $identidade = IdentidadeDoDiretorio::avaliar($pessoa, $catalogo);
        // As mesmas regras de homônimos, documento e login protegem a inclusão de grupos.
        if ($identidade['estado'] !== 'IDENTIFICADA') {
            return $identidade;
        }
        $conta = $identidade['conta'];
        // A inclusão não reativa contas nem concede grupos a uma conta desabilitada.
        if (!$conta['ativa']) {
            return ['estado' => 'SEM_ALTERACAO', 'detalhe' => 'A conta está desativada. Nenhuma associação será enviada.'];
        }
        $dominios = ConfiguracaoDoDiretorio::consultar();
        $grupos = [];
        $pode_executar = true;
        // Cada grupo físico é relido apenas uma vez, preservando todas as escolhas por referência.
        foreach ($selecao as $selecionado) {
            $grupo = $this->confirmarGrupo($selecionado);
            $membro = $this->leitor($grupo['dominio_id'])->grupoContemConta($grupo['guid'], $conta['dn']);
            $grupos[] = $grupo + ['referencias' => $selecionado['referencias'], 'dominio' => $dominios[$grupo['dominio_id']]['nome'],
                'membro_inicial' => $membro, 'membro' => $membro, 'estado' => $membro ? 'JA_ASSOCIADO' : 'PENDENTE'];
            // Somente o domínio de um grupo que precisa receber inclusão exige conexão de escrita.
            if (!$membro && ($dominios[$grupo['dominio_id']]['somente_leitura'] ?? true) !== false) {
                $pode_executar = false;
            }
        }
        // A tabela existente usa TEXT; a prévia preserva espaço para os estados posteriores sem truncamento.
        if (strlen(json_encode($grupos, JSON_THROW_ON_ERROR)) > 50000) {
            throw new DomainException('A seleção excede o tamanho de uma operação. Revise a quantidade de grupos e referências.');
        }
        return ['estado' => 'PRONTO', 'tipo' => 'pastas', 'conta' => $conta, 'metodo' => $identidade['metodo'],
            'dominio_nome' => $dominios[$conta['dominio']]['nome'], 'grupos' => $grupos, 'pode_executar' => $pode_executar,
            'assinatura_selecao' => Lote::assinar($selecao), 'assinatura_conta' => Lote::assinar($conta),
            'assinatura_cpf' => Lote::assinar(IdentidadeDoDiretorio::normalizarCpf($pessoa['cpf'])), 'validade' => [],
            'expira' => time() + 300, 'desafio' => bin2hex(random_bytes(32)), 'pessoa' => Lote::assinar($pessoa),
            'origem' => Lote::assinar($origem), 'contexto' => RevisaoDaOperacao::assinaturaDoContexto($contexto),
            'configuracao' => Lote::assinar($dominios)];
    }

    /** Devolve estado e resultados persistidos sem repetir uma tentativa da mesma seleção. */
    private function resultadoExistente(array $registro): array {
        $efeitos = json_decode($registro['efeitos'], true, 24, JSON_THROW_ON_ERROR);
        return ['estado' => $registro['estado'], 'execucao_id' => (int) $registro['id'], 'itens' => $efeitos['grupos'] ?? [],
            'detalhe' => 'Esta seleção já possui uma tentativa registrada. Nenhuma inclusão foi repetida.'];
    }

    /** Revalida a prévia e confirma a posse antes de acrescentar cada membro, sem substituir outros membros. */
    public function executar(array $pessoa, array $previa, array $origem, array $contexto): array {
        // O desafio é consumido pelo coordenador; assinaturas e vigência também são exigidas nesta fronteira.
        if (($previa['estado'] ?? '') !== 'PRONTO' || ($previa['tipo'] ?? '') !== 'pastas' || ($previa['expira'] ?? 0) <= time()
            || !hash_equals($previa['pessoa'], Lote::assinar($pessoa)) || !hash_equals($previa['origem'], Lote::assinar($origem))
            || !hash_equals($previa['contexto'], RevisaoDaOperacao::assinaturaDoContexto($contexto))
            || !hash_equals($previa['configuracao'], Lote::assinar(ConfiguracaoDoDiretorio::consultar()))) {
            throw new DomainException('A prévia de pastas mudou ou expirou. Consulte e revise novamente.');
        }
        $existente = ExecucaoDoDiretorio::localizarNecessidade($previa, $origem, $contexto);
        $reabrir = false;
        // Só uma nova confirmação permite tentar novamente depois de uma falha anterior a qualquer ADD.
        if ($existente !== null && $existente['estado'] === 'SEM_ENVIO') {
            $efeitos_anteriores = json_decode($existente['efeitos'], true, 24, JSON_THROW_ON_ERROR);
            $reabrir = ($efeitos_anteriores['confirmacao'] ?? '') !== Lote::assinar($previa['desafio']);
        }
        // O sucesso ou a incerteza anterior são recuperados antes de comparar associações já modificadas.
        if ($existente !== null && !$reabrir) {
            return $this->resultadoExistente($existente);
        }
        $atual = $this->preparar($pessoa, $origem, $contexto);
        // Alteração de alvo, identidade, grupo, associação ou seleção exige uma nova conferência humana.
        if (($atual['estado'] ?? '') !== 'PRONTO' || $atual['assinatura_conta'] !== $previa['assinatura_conta']
            || $atual['assinatura_selecao'] !== $previa['assinatura_selecao'] || Lote::assinar($atual['grupos']) !== Lote::assinar($previa['grupos'])) {
            throw new DomainException('A conta ou os grupos mudaram desde a prévia. Revise novamente antes de incluir.');
        }
        // Nenhum grupo de leitura pode receber escrita, mesmo em um POST fabricado fora da interface.
        if (!$atual['pode_executar']) {
            throw new DomainException('Um domínio de grupo está em modo somente leitura. Nenhuma inclusão foi enviada.');
        }
        $reserva = $reabrir ? ExecucaoDoDiretorio::reabrirPastasSemEnvio($existente, $previa)
            : ExecucaoDoDiretorio::reservar($previa, $origem, $contexto);
        // Uma disputa pela mesma necessidade reutiliza o resultado sem abrir escritor.
        if (!($reserva['nova'] ?? false)) {
            return $this->resultadoExistente($reserva);
        }
        $grupos = $atual['grupos'];
        $enviado = false;
        $enviando_grupo = false;
        $pendente = null;
        $escritores = [];
        try {
            // Cada etapa renova a posse; uma reconciliação concorrente impede o próximo envio.
            foreach ($grupos as $indice => $grupo) {
                $enviando_grupo = false;
                $conta = $this->leitor($atual['conta']['dominio'])->lerConta($atual['conta']['guid'], $atual['conta']['dominio']);
                // A conta movida, renomeada, desativada ou alterada deixa de corresponder ao alvo revisado.
                if (Lote::assinar($conta) !== $atual['assinatura_conta']) {
                    throw new DomainException('A conta mudou durante a operação de pastas.');
                }
                $this->confirmarGrupo($grupo);
                $leitor = $this->leitor($grupo['dominio_id']);
                $presente = $leitor->grupoContemConta($grupo['guid'], $conta['dn']);
                // Uma associação removida depois de revisada não vira uma inclusão nova implicitamente.
                if (!$presente && $grupo['membro_inicial']) {
                    throw new DomainException('Uma associação existente foi removida durante a revisão.');
                }
                // Uma associação já observada não exige outro ADD nem uma conexão de escrita.
                if ($presente) {
                    $grupos[$indice]['membro'] = true;
                    $grupos[$indice]['estado'] = 'JA_ASSOCIADO';
                } else {
                    // O estado pendente é persistido imediatamente antes do efeito externo.
                    $pendente = $indice;
                    ExecucaoDoDiretorio::registrarGrupos($reserva, $grupos, 'GRUPO_' . $indice . '_PENDENTE');
                    $escritores[$grupo['dominio_id']] ??= ($this->criar_escritor)(ConfiguracaoDoDiretorio::obter($grupo['dominio_id']));
                    $enviado = true;
                    $enviando_grupo = true;
                    $escritores[$grupo['dominio_id']]->adicionarMembro($grupo, $conta);
                    // Uma resposta positiva não substitui a comprovação da associação por leitura.
                    if (!$leitor->grupoContemConta($grupo['guid'], $conta['dn'])) {
                        throw new DomainException('A inclusão não foi confirmada por releitura.');
                    }
                    $grupos[$indice]['membro'] = true;
                    $grupos[$indice]['estado'] = 'ADICIONADO';
                    $pendente = null;
                }
                ExecucaoDoDiretorio::registrarGrupos($reserva, $grupos, 'GRUPO_' . $indice . '_CONFIRMADO');
            }
            $conta_final = $this->leitor($atual['conta']['dominio'])->lerConta($atual['conta']['guid'], $atual['conta']['dominio']);
            // Mudanças concorrentes não podem ser anunciadas como preservação integral das propriedades da conta.
            if (Lote::assinar($conta_final) !== $atual['assinatura_conta']) {
                throw new DomainException('A conta mudou antes da conferência final.');
            }
            // Um grupo anterior pode perder a associação enquanto os seguintes são processados.
            foreach ($grupos as $indice => $grupo) {
                $this->confirmarGrupo($grupo);
                $presente = $this->leitor($grupo['dominio_id'])->grupoContemConta($grupo['guid'], $conta_final['dn']);
                // Somente a presença final de todos os grupos permite liberar a reserva como sucesso integral.
                if (!$presente) {
                    $grupos[$indice]['membro'] = false;
                    $grupos[$indice]['estado'] = 'NAO_ASSOCIADO';
                    throw new DomainException('Uma associação deixou de estar presente na conferência final.');
                }
            }
            ExecucaoDoDiretorio::registrarGrupos($reserva, $grupos, 'CONFIRMADA', 'SUCESSO_COMPROVADO');
            return ['estado' => 'SUCESSO_COMPROVADO', 'execucao_id' => (int) $reserva['id'], 'itens' => $grupos,
                'detalhe' => 'Associações aos grupos confirmadas. As demais propriedades da conta foram preservadas.'];
        } catch (\Throwable) {
            // O grupo cujo envio perdeu a resposta continua incerto, sem apagar os anteriores confirmados.
            if ($pendente !== null) {
                $grupos[$pendente]['estado'] = $enviando_grupo ? 'INCERTO' : 'NAO_ENVIADO';
            }
            $confirmados = count(array_filter($grupos,
                /** Somente inclusão seguida de releitura comprova uma etapa enviada pelo plugin. */
                static fn(array $grupo): bool => $grupo['estado'] === 'ADICIONADO'));
            $estado = !$enviado ? 'SEM_ENVIO' : ($confirmados > 0 ? 'PARCIAL' : 'INCERTO');
            try {
                ExecucaoDoDiretorio::registrarGrupos($reserva, $grupos, 'RECONCILIAR', $estado);
            } catch (\Throwable) {
                // Falha de persistência não apaga o ID reservado nem transforma a tentativa em autorização de reenvio.
                return ['estado' => 'INCERTO', 'execucao_id' => (int) $reserva['id'], 'itens' => $grupos,
                    'persistencia_confirmada' => false, 'detalhe' => 'Tentativa preservada, com registro final pendente. Confira por leitura; não repita a inclusão.'];
            }
            return ['estado' => $estado, 'execucao_id' => (int) $reserva['id'], 'itens' => $grupos,
                'detalhe' => 'A operação não foi concluída integralmente. Confira cada grupo por leitura antes de qualquer nova tentativa.'];
        }
    }

    /** Recebe somente o registro cujo acesso e prazo de atividade já foram conferidos pelo operador comum. */
    public function reconciliarRegistro(array $registro): array {
        $efeitos = json_decode($registro['efeitos'], true, 24, JSON_THROW_ON_ERROR);
        // A evidência histórica de sucesso integral não é apagada por alterações posteriores feitas por terceiros.
        if ($registro['estado'] === 'SUCESSO_COMPROVADO') {
            return ['estado' => 'SUCESSO_COMPROVADO', 'execucao_id' => (int) $registro['id'], 'itens' => $efeitos['grupos'],
                'detalhe' => 'Sucesso anterior já comprovado. Nenhuma inclusão foi repetida e o resultado histórico foi preservado.'];
        }
        // O destino original não pode ser reinterpretado depois de uma troca de configuração LDAP.
        if (($registro['tipo'] ?? '') !== 'pastas' || ($efeitos['configuracao'] ?? '') !== Lote::assinar(ConfiguracaoDoDiretorio::consultar())) {
            throw new DomainException('O destino original das associações mudou. É necessária conferência administrativa.');
        }
        $conta = $this->leitor((int) $registro['dominio_id'])->lerConta($registro['guid'], (int) $registro['dominio_id']);
        // Reconciliar não adota outra conta nem considera um DN alterado equivalente ao estado originalmente revisado.
        if (Lote::assinar($conta) !== $efeitos['assinatura_conta']) {
            throw new DomainException('A conta mudou desde a tentativa. A reconciliação exige revisão administrativa.');
        }
        $todos = true;
        $novos_presentes = 0;
        // Conferir usa apenas leitura, mesmo para os grupos cuja tentativa ficou pendente ou incerta.
        foreach ($efeitos['grupos'] as $indice => $grupo) {
            $this->confirmarGrupo($grupo);
            $presente = $this->leitor($grupo['dominio_id'])->grupoContemConta($grupo['guid'], $conta['dn']);
            $todos = $todos && $presente;
            $novos_presentes += (int) ($presente && !$grupo['membro_inicial']);
            $efeitos['grupos'][$indice]['membro'] = $presente;
            $efeitos['grupos'][$indice]['estado'] = !$presente ? 'NAO_ASSOCIADO'
                : ($grupo['membro_inicial'] ? 'JA_ASSOCIADO' : ($grupo['estado'] === 'ADICIONADO' ? 'ADICIONADO' : 'ASSOCIACAO_CONFIRMADA'));
        }
        $estado = $todos ? 'SUCESSO_COMPROVADO' : ($novos_presentes > 0 ? 'PARCIAL' : 'SEM_EFEITO_OBSERVADO');
        ExecucaoDoDiretorio::reconciliarResultado($registro, $estado, $efeitos);
        return ['estado' => $estado, 'execucao_id' => (int) $registro['id'], 'itens' => $efeitos['grupos'],
            'detalhe' => 'Associações conferidas por leitura. Nenhuma inclusão foi reenviada.'];
    }
}
