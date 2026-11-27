<?php

namespace GlpiPlugin\Admanagement;

use Calendar;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Entity;
use InvalidArgumentException;

final class ProrrogacaoTemporaria {
    public const ORIGEM = ['prorrogacao' => true];
    private const LIMITE_RESULTADOS = 30;

    private Closure $criar_leitor;
    private Closure $criar_escritor;

    public function __construct(?callable $leitor = null, ?callable $escritor = null) {
        $this->criar_leitor = $leitor === null
            ? static fn(array $dominio): LeitorLdap => new LeitorLdap($dominio)
            : Closure::fromCallable($leitor);
        $this->criar_escritor = $escritor === null
            ? static fn(array $dominio): EscritorLdap => new EscritorLdap($dominio)
            : Closure::fromCallable($escritor);
    }

    public function buscar(string $termo): array {
        if (mb_strlen($termo, 'UTF-8') < 2) {
            throw new InvalidArgumentException('Digite pelo menos dois caracteres do nome ou login.');
        }
        $dominios = ConfiguracaoDoDiretorio::consultar();
        if ($dominios === []) {
            throw new DomainException('Cadastre uma conexão com o Active Directory para pesquisar contas.');
        }
        $contas = [];
        foreach ($dominios as $id => $dominio) {
            $leitor = ($this->criar_leitor)($dominio);
            foreach ($leitor->buscarContas($termo, (int) $id, self::LIMITE_RESULTADOS) as $conta) {
                $contas[] = $conta + ['dominio_nome' => $dominio['nome'], 'somente_leitura' => $dominio['somente_leitura'] ?? true];
                if (count($contas) > self::LIMITE_RESULTADOS) {
                    throw new DomainException('Mais de 30 contas encontradas. Use um trecho mais específico.');
                }
            }
        }
        usort($contas, static fn(array $a, array $b): int => [$a['nome_exibicao'] ?: $a['nome'], $a['login'], $a['dominio_nome']]
            <=> [$b['nome_exibicao'] ?: $b['nome'], $b['login'], $b['dominio_nome']]);
        return $contas;
    }

    public static function calcularLimite(int $entidade, ?DateTimeImmutable $agora = null): DateTimeImmutable {
        $agora ??= new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
        $id = (int) Entity::getUsedConfig('calendars_strategy', $entidade, 'calendars_id', 0);
        if ($id <= 0) {
            return PoliticaDeProrrogacao::calcularLimite($agora);
        }
        $calendario = new Calendar();
        if (!$calendario->getFromDB($id)) {
            throw new DomainException('O calendário da entidade não está disponível. Confira a configuração do GLPI.');
        }
        $duracoes = $calendario->getDaysDurations();
        return PoliticaDeProrrogacao::calcularLimite($agora, static fn(DateTimeImmutable $dia): bool =>
            ($duracoes[(int) $dia->format('w')] ?? 0) > 0 && !$calendario->isHoliday($dia->format('Y-m-d')));
    }

    public function preparar(int $id, string $guid, array $contexto): array {
        $dominios = ConfiguracaoDoDiretorio::consultar();
        $dominio = $dominios[$id] ?? null;
        if ($dominio === null || ($dominio['somente_leitura'] ?? true) !== false) {
            throw new DomainException('A conexão deste domínio precisa permitir escrita para renovar a validade.');
        }
        $leitor = ($this->criar_leitor)($dominio);
        $conta = $leitor->lerContaParaProrrogacao($guid, $id);
        $limite = self::calcularLimite($contexto['entidade_id']);
        $impedimento = PoliticaDeProrrogacao::impedimento($conta, $limite);
        if ($impedimento !== null) {
            throw new DomainException($impedimento);
        }
        return [
            'tipo' => 'prorrogacao', 'conta' => $conta, 'dominio_nome' => $dominio['nome'],
            'validade' => ['nova' => PoliticaDeRenovacao::paraFiletime($limite)],
            'contexto' => RevisaoDaOperacao::assinaturaDoContexto($contexto),
            'configuracao' => Lote::assinar($dominios), 'desafio' => bin2hex(random_bytes(32)), 'expira' => time() + 300,
        ];
    }

    public function executar(array $previa, array $contexto): array {
        if ($previa['expira'] <= time() || $previa['contexto'] !== RevisaoDaOperacao::assinaturaDoContexto($contexto)
            || $previa['configuracao'] !== Lote::assinar(ConfiguracaoDoDiretorio::consultar())) {
            throw new DomainException('A confirmação mudou ou expirou. Pesquise a conta novamente.');
        }
        $conta = $previa['conta'];
        $atual = $this->preparar($conta['dominio'], $conta['guid'], $contexto);
        if ($atual['conta'] !== $conta || $atual['validade'] !== $previa['validade'] || $atual['configuracao'] !== $previa['configuracao']) {
            throw new DomainException('A conta ou a nova validade mudou. Pesquise novamente para conferir os dados.');
        }

        $dominio = ConfiguracaoDoDiretorio::obter($conta['dominio']);
        $escritor = ($this->criar_escritor)($dominio);
        $leitor = ($this->criar_leitor)($dominio);
        $reserva = ExecucaoDoDiretorio::reservar($previa, self::ORIGEM, $contexto);
        if (!($reserva['nova'] ?? false)) {
            return ['id' => (int) $reserva['id'], 'estado' => $reserva['estado']];
        }

        $enviado = false;
        try {
            ExecucaoDoDiretorio::registrarEtapa($reserva, 'VALIDADE_PENDENTE');
            $enviado = true;
            $nova = $previa['validade']['nova'];
            $escritor->renovar($conta, $nova);
            $depois = $leitor->lerContaParaProrrogacao($conta['guid'], $conta['dominio']);
            if ($depois !== array_replace($conta, ['validade' => $nova])) {
                throw new DomainException('A releitura não confirmou a validade esperada.');
            }
            ExecucaoDoDiretorio::registrarEtapa($reserva, 'CONFIRMADA', 'SUCESSO_COMPROVADO');
            $estado = 'SUCESSO_COMPROVADO';
        } catch (\Throwable) {
            $estado = $enviado ? 'INCERTO' : 'SEM_ENVIO';
            try {
                ExecucaoDoDiretorio::registrarEtapa($reserva, 'RECONCILIAR', $estado);
            } catch (\Throwable) {
                // A reserva permanece disponível para conferência quando o banco voltar.
                $estado = 'INCERTO';
            }
        }
        return ['id' => (int) $reserva['id'], 'estado' => $estado];
    }
}
