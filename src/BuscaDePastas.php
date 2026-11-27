<?php

namespace GlpiPlugin\Admanagement;

use DomainException;

/** Prepara referências de pastas sem declarar existência física nem inventar grupos AD. */
final class BuscaDePastas {

    /** Decodifica os pares caminho/permissão do formmanager e preserva seu texto original. */
    public static function extrairSolicitadas(mixed $valor): array {
        // A origem pode não ter solicitado nenhuma pasta de rede.
        if ($valor === null || $valor === '') {
            return [];
        }
        // JSON é limitado antes de decodificar para não carregar um inventário arbitrário na sessão.
        if (!is_string($valor) || strlen($valor) > 20000) {
            throw new DomainException('O campo de pastas da origem precisa de revisão manual.');
        }
        // JSON malformado deve aparecer como impedimento, nunca como lista vazia confirmada.
        try {
            $lista = json_decode($valor, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // JSON inválido preserva o impedimento em vez de fingir ausência de pasta solicitada.
            throw new DomainException('O JSON de permissões de pastas da origem está inválido.');
        }
        // A estrutura da origem é uma lista de objetos, não um texto HTML.
        if (!is_array($lista) || !array_is_list($lista) || count($lista) > 50) {
            throw new DomainException('A lista de pastas da origem precisa de revisão manual.');
        }
        $pastas = [];
        // Cada permissão permanece associada ao caminho específico recebido.
        foreach ($lista as $item) {
            // Rejeita estrutura divergente sem converter arrays em texto.
            if (!is_array($item) || !is_string($item['caminho'] ?? null) || !is_string($item['permissao'] ?? null)) {
                throw new DomainException('Há uma referência de pasta inválida na origem.');
            }
            $pastas[] = [
                'caminho' => EntradaDaFerramenta::lerTexto($item['caminho'], 1000),
                'permissao' => EntradaDaFerramenta::lerTexto($item['permissao'], 40),
            ];
        }
        return $pastas;
    }

    /** Conserva unidade e subpastas, retirando somente a apresentação e os metadados do caminho. */
    public static function termoDoCaminho(string $caminho): string {
        $texto = html_entity_decode(strip_tags($caminho), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = \Normalizer::normalize($texto, \Normalizer::FORM_C) ?: $texto;
        $texto = preg_replace('/^\s*(ESCRITA|LEITURA)(?:\s*\/\s*ESCRITA)?\s+/iu', '', $texto);
        $texto = preg_replace('~\(\s*(?:[\\\\/]{2,}[^)]*|[a-z]:?|servidor)\s*\)~iu', ' ', $texto);
        $texto = preg_replace('~^[\s\x{00A0}]*[\\\\/]{2,}[^\\\\/]+[\\\\/]+~u', '', $texto);
        $texto = preg_replace('~^[\s\x{00A0}]*[a-z]:[\\\\/]*~iu', '', $texto);
        return mb_substr(trim(preg_replace('/[^\pL\pN]+/u', ' ', $texto)), 0, 150, 'UTF-8');
    }

    /** Mantém cada referência e permissão independentes, inclusive caminhos iguais na origem. */
    public static function prepararReferencias(array $pastas): array {
        // Uma solicitação executável precisa conter uma lista limitada de pastas reconhecidas.
        if (!array_is_list($pastas) || $pastas === [] || count($pastas) > 50) {
            throw new DomainException('Informe de uma a cinquenta referências de pasta na origem.');
        }
        $referencias = [];
        // O termo limpo serve à busca; o caminho e a permissão originais continuam disponíveis para revisão.
        foreach ($pastas as $indice => $pasta) {
            // Não interpreta estruturas livres ou permissões desconhecidas como autorização de escrita.
            if (!is_array($pasta) || !is_string($pasta['caminho'] ?? null) || !in_array($pasta['permissao'] ?? null, ['ESCRITA', 'LEITURA'], true)) {
                throw new DomainException('Confira o caminho e a permissão de cada pasta na origem.');
            }
            $termo = self::termoDoCaminho($pasta['caminho']);
            // Metadados sem unidade ou pasta não podem disparar uma enumeração geral de grupos.
            if ($termo === '') {
                throw new DomainException('Uma referência não contém um nome de pasta utilizável na busca.');
            }
            $referencias[] = ['indice' => $indice, 'caminho' => $pasta['caminho'], 'permissao' => $pasta['permissao'], 'termo' => $termo];
        }
        return $referencias;
    }

    /** Consulta o localizador por referência e mantém uma escolha independente para cada pasta. */
    public static function consultarSolicitadas(array $pastas, ?callable $fabrica = null): array {
        $referencias = self::prepararReferencias($pastas);
        $itens = [];
        $falhas = [];
        $fabrica ??= /** Abre somente o leitor configurado; buscar não cria conexões de escrita. */
            static fn(array $dominio): object => new LeitorLdap($dominio);
        $dominios = ConfiguracaoDoDiretorio::consultar();
        // Reutiliza uma conexão e uma resposta por termo no mesmo domínio.
        foreach ($dominios as $id => $dominio) {
            try {
                $leitor = $fabrica($dominio);
                $cache = [];
                // Referências iguais compartilham a consulta, mas não a confirmação humana.
                foreach ($referencias as $referencia) {
                    $termo = $referencia['termo'];
                    $chave_busca = implode('|', PesquisaDeGrupos::preparar($termo));
                    $cache[$chave_busca] ??= $leitor->buscarGrupos($termo);
                    // Uma linha por referência impede que um checkbox confirme outras pastas implicitamente.
                    foreach ($cache[$chave_busca] as $grupo) {
                        $itens[] = $grupo + ['dominio_id' => (int) $id, 'dominio' => $dominio['nome'],
                            'chave' => $referencia['indice'] . ':' . $id . ':' . $grupo['guid'], 'referencia' => $referencia];
                    }
                    // Limita a resposta acumulada sem apresentar um catálogo truncado como completo.
                    if (count($itens) > 2500) {
                        throw new DomainException('Muitos resultados. Refine a busca por referência.');
                    }
                }
            } catch (DomainException $erro) {
                // Resultados obtidos permanecem candidatos; a falha de cobertura fica explícita.
                $falhas[] = $dominio['nome'] . ': ' . $erro->getMessage();
            }
        }
        // Ausência de conexão não é confundida com ausência dos grupos solicitados.
        if ($dominios === []) {
            $falhas[] = 'Nenhum domínio LDAP configurado.';
        }
        // O catálogo não pode transformar uma solicitação em um inventário arbitrário na sessão.
        if (strlen(json_encode($itens, JSON_THROW_ON_ERROR)) > 1024 * 1024) {
            throw new DomainException('O catálogo excede o tamanho de revisão. Refine a busca por referência.');
        }
        return ['itens' => $itens, 'falhas' => $falhas, 'referencias' => $referencias,
            'indices_consultados' => array_column($referencias, 'indice'), 'expira' => time() + 300];
    }

    /** Exige seleção explícita por referência antes de deduplicar os grupos físicos a modificar. */
    public static function conferirSelecao(array $pastas, array $selecionados): array {
        $referencias = self::prepararReferencias($pastas);
        // Uma escolha vazia ou ilimitada não pode preparar uma operação de associação de grupos.
        if (!array_is_list($selecionados) || $selecionados === [] || count($selecionados) > 50) {
            throw new DomainException('Selecione os grupos encontrados para cada pasta solicitada, até cinquenta escolhas.');
        }
        $cobertas = [];
        $grupos = [];
        // A chave estável identifica o grupo, enquanto a referência preserva o aceite da pasta/permissão.
        foreach ($selecionados as $grupo) {
            $indice = $grupo['referencia']['indice'] ?? null;
            // Somente referências e grupos provenientes do catálogo revisado podem chegar à prévia.
            if (!is_int($indice) || !isset($referencias[$indice]) || $grupo['referencia'] !== $referencias[$indice]
                || !is_int($grupo['dominio_id'] ?? null) || $grupo['dominio_id'] <= 0
                || !is_string($grupo['guid'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $grupo['guid'])
                || !str_starts_with(mb_strtoupper((string) ($grupo['nome'] ?? ''), 'UTF-8'), 'G-ADM-') || !is_string($grupo['dn'] ?? null) || $grupo['dn'] === '') {
                throw new DomainException('A seleção não corresponde às referências e aos grupos consultados. Pesquise novamente.');
            }
            $chave = $grupo['dominio_id'] . ':' . $grupo['guid'];
            $grupos[$chave] ??= array_intersect_key($grupo, array_flip(['dominio_id', 'guid', 'nome', 'dn', 'dominio'])) + ['referencias' => []];
            $grupos[$chave]['referencias'][$indice] = $referencias[$indice];
            $cobertas[$indice] = true;
        }
        // Não concede apenas uma parte do pedido sem que todas as referências tenham sido conferidas.
        if (count($cobertas) !== count($referencias)) {
            throw new DomainException('Ainda há pastas sem grupo selecionado. Confira cada referência antes de preparar.');
        }
        ksort($grupos);
        // A ordem dos checkboxes não altera a identidade da seleção nem permite repetir a mesma necessidade.
        foreach ($grupos as &$grupo) {
            ksort($grupo['referencias']);
        }
        unset($grupo);
        return array_values($grupos);
    }

    /** Consulta os domínios configurados, preservando resultados parciais e grupos homônimos. */
    public static function consultar(string $termo): array {
        $grupos = [];
        $falhas = [];
        // Cada domínio é consultado separadamente; erro não será interpretado como ausência.
        foreach (ConfiguracaoDoDiretorio::consultar() as $id => $dominio) {
            // A apresentação guarda somente objetos reais e os metadados necessários à seleção.
            try {
                $leitura = (new LeitorLdap($dominio))->buscarGrupos($termo);
                // Identidade de grupo é domínio e GUID; nome sozinho não elimina ocorrências.
                foreach ($leitura as $grupo) {
                    $grupo['dominio_id'] = (int) $id;
                    $grupo['dominio'] = $dominio['nome'];
                    $grupo['chave'] = $id . ':' . $grupo['guid'];
                    $grupos[] = $grupo;
                }
            } catch (DomainException $erro) {
                // Informa a falha de domínio sem inventar uma linha de grupo.
                $falhas[] = $dominio['nome'] . ': ' . $erro->getMessage();
            }
        }
        // Nenhum domínio configurado é situação diferente de uma busca completa sem resultados.
        if (ConfiguracaoDoDiretorio::consultar() === []) {
            $falhas[] = 'Nenhum domínio LDAP configurado.';
        }
        return ['itens' => $grupos, 'falhas' => $falhas, 'termo' => $termo, 'expira' => time() + 300];
    }
}
