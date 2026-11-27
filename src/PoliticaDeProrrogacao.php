<?php

namespace GlpiPlugin\Admanagement;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PoliticaDeProrrogacao {
    /** A conta permanece válida durante todo o segundo dia útil seguinte à liberação. */
    public static function calcularLimite(DateTimeImmutable $agora, ?callable $dia_de_expediente = null): DateTimeImmutable {
        $data = $agora->setTimezone(new DateTimeZone('America/Sao_Paulo'))->setTime(0, 0);
        $uteis = 0;
        for ($tentativa = 0; $tentativa < 366; $tentativa++) {
            $data = $data->modify('+1 day');
            if ((int) $data->format('N') > 5 || ($dia_de_expediente !== null && !$dia_de_expediente($data))) {
                continue;
            }
            if (++$uteis === 2) {
                return $data->modify('+1 day');
            }
        }
        throw new DomainException('O calendário da entidade não tem dois dias úteis disponíveis para calcular a validade.');
    }

    public static function lerValidade(array $conta): array {
        try {
            $validade = PoliticaDeRenovacao::deFiletime($conta['validade']);
        } catch (DomainException) {
            return ['rotulo' => 'Indisponível', 'erro' => 'O AD não informou uma validade utilizável.'];
        }
        return [
            'rotulo' => $validade?->format('d/m/Y H:i') ?? 'Sem expiração',
            'erro' => $validade === null ? 'A conta não tem data de expiração.' : null,
        ];
    }

    public static function impedimento(array $conta, DateTimeImmutable $limite): ?string {
        if (!$conta['ativa']) {
            return 'A conta está desativada.';
        }
        $validade = self::lerValidade($conta);
        if ($validade['erro'] !== null) {
            return $validade['erro'];
        }
        if ($conta['validade'] >= PoliticaDeRenovacao::paraFiletime($limite)) {
            return 'A validade atual já cobre o prazo.';
        }
        return null;
    }
}
