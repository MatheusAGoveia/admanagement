<?php

namespace GlpiPlugin\Admanagement;

use DomainException;

/** Registra intenção e resultado pelo modelo GLPI e reserva a conta entre lotes e chamados. */
final class ExecucaoDoDiretorio extends \CommonDBTM {

    public bool $auto_message_on_action = false;

    public static string $rightname = 'plugin_admanagement';

    public bool $no_form_page = true;

    /** Modelo interno: a leitura pública ocorre somente nas entradas que conferem autoria e contexto. */
    public static function canView(): bool { return false; }

    /** Inclusão exige o fluxo próprio, que valida upload, necessidade e autorização nativa. */
    public static function canCreate(): bool { return false; }

    /** Alterações de estado não podem ser feitas por formulários CRUD genéricos. */
    public static function canUpdate(): bool { return false; }

    /** Resultados duráveis não podem ser removidos por operações genéricas de exclusão. */
    public static function canDelete(): bool { return false; }

    /** Uma purga pública não pode apagar a prova de idempotência. */
    public static function canPurge(): bool { return false; }

    /** Fixa a tabela própria dos efeitos, separada das tabelas internas do GLPI. */
    public static function getTable($classname = null) {
        return 'glpi_plugin_admanagement_execucoes';
    }

    /** Reserva a necessidade e o alvo por índices únicos antes de qualquer envio LDAP. */
    public static function reservar(array $previa, array $origem, array $contexto): array {
        global $DB;
        $conta = $previa['conta'];
        $alvo = Lote::assinar([$conta['dominio'], $conta['guid']]);
        $necessidade = self::identificarNecessidade($previa, $origem, $contexto);
        $modelo = new self();
        // Sucesso e resultado incerto nunca são uma autorização para repetir o efeito.
        if ($modelo->getFromDBByCrit(['necessidade' => $necessidade])) {
            return $modelo->fields;
        }
        $esperada = $conta;
        $cpf_intermediario = $conta;
        $preencher_cpf = $previa['tipo'] === 'renovacao' && ($previa['metodo'] ?? '') === 'NOME_UNICO';
        // O histórico guarda assinaturas dos estados, permitindo reconciliar sem CPF/nome em claro.
        if (in_array($previa['tipo'], ['renovacao', 'prorrogacao'], true)) {
            $esperada['validade'] = $previa['validade']['nova'];
            // Apenas CPF vazio é preenchido; formato de documento já existente fica preservado.
            if ($preencher_cpf) {
                $esperada['cpf'] = $previa['cpf_para_preencher'];
                $cpf_intermediario['cpf'] = $previa['cpf_para_preencher'];
            }
        } elseif ($previa['tipo'] === 'bloqueio') {
            // Bloqueio preserva os demais indicadores, nomes, login e validade.
            $esperada['controle'] = (string) ((int) $conta['controle'] | 2);
            $esperada['ativa'] = false;
        } elseif ($previa['tipo'] !== 'pastas') {
            // Nenhum serviço desconhecido pode herdar os efeitos de desativação da conta.
            throw new DomainException('Tipo de operação sem executor registrado.');
        }
        $efeitos = [
            'validade_anterior' => $conta['validade'], 'validade_nova' => $previa['validade']['nova'] ?? '',
            'controle_anterior' => $conta['controle'], 'cpf_esperado' => $previa['assinatura_cpf'] ?? '',
            'preencher_cpf' => $preencher_cpf,
            'configuracao' => $previa['configuracao'], 'estado_esperado' => Lote::assinar($esperada),
            'estado_anterior' => Lote::assinar($conta), 'estado_cpf' => Lote::assinar($cpf_intermediario),
        ];
        // Inclusão em grupos conserva o estado da conta e registra os alvos/estados separadamente.
        if ($previa['tipo'] === 'pastas') {
            $efeitos = ['configuracao' => $previa['configuracao'], 'assinatura_conta' => $previa['assinatura_conta'],
                'assinatura_selecao' => $previa['assinatura_selecao'], 'confirmacao' => Lote::assinar($previa['desafio']), 'grupos' => $previa['grupos']];
        }
        $dados = [
            'entities_id' => $contexto['entidade_id'], 'users_id' => $contexto['tecnico_id'],
            'lotes_id' => $origem['lote_id'] ?? null, 'tickets_id' => $origem['chamado_id'] ?? null,
            'formularios_id' => $origem['formulario_id'] ?? null, 'necessidade' => $necessidade,
            'alvo' => $alvo, 'alvo_reservado' => $alvo, 'dominio_id' => $conta['dominio'], 'guid' => $conta['guid'],
            'tipo' => $previa['tipo'], 'estado' => 'RESERVADA', 'etapa' => 'SEM_ENVIO',
            'posse' => bin2hex(random_bytes(32)), 'efeitos' => json_encode($efeitos, JSON_THROW_ON_ERROR),
        ];
        // Não mantém uma transação SQL aberta durante a comunicação externa.
        try {
            $id = $modelo->add($dados, [], false);
            // Nunca executar uma operação que não tenha reserva durável confirmada.
            if (!$id) {
                throw new DomainException('Reserva não confirmada. A conta pode estar em outra operação.');
            }
            $modelo->getFromDB($id);
        } catch (\Throwable $erro) {
            // Corrida da mesma necessidade retorna seu resultado; corrida de outro alvo impede prosseguir.
            if ($modelo->getFromDBByCrit(['necessidade' => $necessidade])) {
                $existente = $modelo->fields;
                $existente['reutilizada'] = true;
                return $existente;
            }
            throw new DomainException('A conta está reservada ou o banco não confirmou a operação. Nenhuma alteração foi enviada.', 0, $erro);
        }
        $reserva = $modelo->fields;
        $reserva['nova'] = true;
        return $reserva;
    }

    /** Inclui a seleção e o contexto na identidade da necessidade específica de acesso a pastas. */
    private static function identificarNecessidade(array $previa, array $origem, array $contexto): string {
        $dados = [$origem, Lote::assinar([$previa['conta']['dominio'], $previa['conta']['guid']]), $previa['tipo']];
        // Outra seleção precisa de sua própria necessidade e não pode reutilizar um sucesso anterior.
        if ($previa['tipo'] === 'pastas') {
            $dados[] = [$previa['assinatura_selecao'], $contexto['tecnico_id'], $contexto['entidade_id']];
        }
        if ($previa['tipo'] === 'prorrogacao') {
            $dados[] = $previa['desafio'];
        }
        return Lote::assinar($dados);
    }

    /** Localiza um resultado próprio antes de reavaliar associações já alteradas pela mesma tentativa. */
    public static function localizarNecessidade(array $previa, array $origem, array $contexto): ?array {
        $modelo = new self();
        // A consulta não reserva, não libera o alvo e não autoriza reenviar uma tentativa existente.
        if (!$modelo->getFromDBByCrit(['necessidade' => self::identificarNecessidade($previa, $origem, $contexto)])) {
            return null;
        }
        // Mesmo a recuperação idempotente não pode divulgar uma tentativa de outro operador/entidade.
        if ((int) $modelo->fields['users_id'] !== $contexto['tecnico_id'] || (int) $modelo->fields['entities_id'] !== $contexto['entidade_id']) {
            throw new DomainException('Esta tentativa pertence a outro contexto.');
        }
        return $modelo->fields;
    }

    /** Uma nova prévia confirmada pode reservar outra vez uma tentativa comprovadamente sem envio. */
    public static function reabrirPastasSemEnvio(array $registro, array $previa): array {
        global $DB;
        $anteriores = json_decode($registro['efeitos'], true, 24, JSON_THROW_ON_ERROR);
        // Resposta incerta, parcial ou repetição da mesma confirmação nunca permite reabertura.
        if ($registro['tipo'] !== 'pastas' || $registro['estado'] !== 'SEM_ENVIO'
            || $anteriores['assinatura_selecao'] !== $previa['assinatura_selecao']
            || ($anteriores['confirmacao'] ?? '') === Lote::assinar($previa['desafio'])) {
            throw new DomainException('Uma nova tentativa exige nova prévia e ausência comprovada de envio.');
        }
        $efeitos = ['configuracao' => $previa['configuracao'], 'assinatura_conta' => $previa['assinatura_conta'],
            'assinatura_selecao' => $previa['assinatura_selecao'], 'confirmacao' => Lote::assinar($previa['desafio']), 'grupos' => $previa['grupos']];
        $dados = ['estado' => 'RESERVADA', 'etapa' => 'SEM_ENVIO', 'posse' => bin2hex(random_bytes(32)),
            'alvo_reservado' => $registro['alvo'], 'efeitos' => json_encode($efeitos, JSON_THROW_ON_ERROR), 'date_mod' => date('Y-m-d H:i:s')];
        try {
            // O índice único por conta também impede reabrir enquanto outra operação a tiver reservado.
            if (!$DB->update(self::getTable(), $dados, ['id' => $registro['id'], 'posse' => $registro['posse'],
                'estado' => 'SEM_ENVIO', 'alvo_reservado' => null]) || $DB->getAffectedRows() !== 1) {
                throw new DomainException('A conta ou a tentativa mudou antes da nova reserva.');
            }
        } catch (\Throwable $erro) {
            // Sem nova reserva confirmada, o operador não recebe autorização de inclusão.
            throw new DomainException('Não foi possível reservar a nova tentativa. Nenhuma inclusão foi enviada.', 0, $erro);
        }
        return array_replace($registro, $dados, ['nova' => true]);
    }

    /** Persiste e renova a posse antes de cada inclusão, conservando os resultados por grupo. */
    public static function registrarGrupos(array &$reserva, array $grupos, string $etapa, string $estado = 'EM_ANDAMENTO'): void {
        global $DB;
        $efeitos = json_decode($reserva['efeitos'], true, 24, JSON_THROW_ON_ERROR);
        $efeitos['grupos'] = $grupos;
        $dados = ['efeitos' => json_encode($efeitos, JSON_THROW_ON_ERROR), 'etapa' => $etapa, 'estado' => $estado, 'date_mod' => date('Y-m-d H:i:s')];
        // Só conclusão integral ou ausência comprovada de envio libera a reserva comum da conta.
        if (in_array($estado, ['SUCESSO_COMPROVADO', 'SEM_ENVIO'], true)) {
            $dados['alvo_reservado'] = null;
        }
        // Etapa e posse impedem que um executor antigo continue após reconciliação ou avanço concorrente.
        if (!$DB->update(self::getTable(), $dados, ['id' => $reserva['id'], 'posse' => $reserva['posse'],
            'estado' => ['RESERVADA', 'EM_ANDAMENTO'], 'etapa' => $reserva['etapa']]) || $DB->getAffectedRows() !== 1) {
            throw new DomainException('A posse da operação de pastas mudou. Nenhuma nova inclusão pode ser enviada.');
        }
        $reserva = array_replace($reserva, $dados);
    }

    /** Atualiza somente o registro próprio cuja posse ainda pertence a esta tentativa. */
    public static function registrarEtapa(array $reserva, string $etapa, string $estado = 'EM_ANDAMENTO'): void {
        global $DB;
        $dados = ['etapa' => $etapa, 'estado' => $estado, 'date_mod' => date('Y-m-d H:i:s')];
        // Reserva incerta continua retida; só efeito comprovado ou nenhum envio libera a conta.
        if (in_array($estado, ['SUCESSO_COMPROVADO', 'SEM_ENVIO'], true)) {
            $dados['alvo_reservado'] = null;
        }
        // Compare-and-swap é em tabela própria; evita sobrescrever resultado de outra posse.
        if (!$DB->update(self::getTable(), $dados, ['id' => $reserva['id'], 'posse' => $reserva['posse'], 'estado' => ['RESERVADA', 'EM_ANDAMENTO']]) || $DB->getAffectedRows() !== 1) {
            throw new DomainException('A posse da operação não foi confirmada. Reconciliar antes de continuar.');
        }
    }

    /** Lista metadados do lote sem guardar nomes ou documentos pessoais no histórico durável. */
    public static function doLote(int $id): array {
        global $DB;
        return iterator_to_array($DB->request(['FROM' => self::getTable(), 'WHERE' => ['lotes_id' => $id], 'ORDER' => ['id DESC']]));
    }

    /** Recupera tentativas próprias do chamado autorizado, mesmo sem rascunho na sessão. */
    public static function doChamado(int $id, array $contexto): array {
        global $DB;
        return iterator_to_array($DB->request([
            'SELECT' => ['id', 'formularios_id', 'tipo', 'estado', 'etapa', 'date_creation', 'date_mod'],
            'FROM' => self::getTable(),
            'WHERE' => ['tickets_id' => $id, 'entities_id' => $contexto['entidade_id'], 'users_id' => $contexto['tecnico_id']],
            'ORDER' => ['id DESC'], 'LIMIT' => 20,
        ]));
    }

    public static function prorrogacoesDoTecnico(array $contexto): array {
        global $DB;
        return iterator_to_array($DB->request([
            'SELECT' => ['id', 'estado', 'date_creation'],
            'FROM' => self::getTable(),
            'WHERE' => ['tipo' => 'prorrogacao', 'entities_id' => $contexto['entidade_id'], 'users_id' => $contexto['tecnico_id']],
            'ORDER' => ['id DESC'], 'LIMIT' => 20,
        ]));
    }

    /** Registra reconciliação somente de um resultado incerto, sem repetir nenhuma escrita AD. */
    public static function reconciliarResultado(array $registro, string $estado, ?array $efeitos = null): void {
        global $DB;
        // O chamador só pode registrar os estados demonstrados pela releitura assinada.
        if (!in_array($estado, ['SUCESSO_COMPROVADO', 'SEM_EFEITO_OBSERVADO', 'PARCIAL', 'INCERTO'], true)) {
            throw new DomainException('Resultado de reconciliação inválido.');
        }
        $dados = ['estado' => $estado, 'etapa' => 'RELEITURA_CONFERIDA', 'date_mod' => date('Y-m-d H:i:s')];
        $criterios = ['id' => $registro['id'], 'posse' => $registro['posse'], 'estado' => $registro['estado']];
        // Pastas conservam os resultados lidos por grupo e não sobrescrevem progresso posterior à leitura.
        if ($efeitos !== null && ($registro['tipo'] ?? '') === 'pastas') {
            $dados['efeitos'] = json_encode($efeitos, JSON_THROW_ON_ERROR);
            $criterios['etapa'] = $registro['etapa'];
        }
        // Só sucesso integral demonstrado libera automaticamente o alvo; ausência atual não prova ausência passada.
        if ($estado === 'SUCESSO_COMPROVADO') {
            $dados['alvo_reservado'] = null;
        }
        // Não sobrescreve uma tentativa ou posse alterada enquanto a leitura estava em andamento.
        if (!$DB->update(self::getTable(), $dados, $criterios) || $DB->getAffectedRows() !== 1) {
            throw new DomainException('A reconciliação não foi registrada. Nenhuma operação AD foi repetida.');
        }
    }
}
