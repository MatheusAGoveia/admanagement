<?php

namespace GlpiPlugin\Admanagement;

use DomainException;
use Normalizer;

/** Compara diferentes apresentações do mesmo caminho sem abandonar suas palavras significativas. */
final class PesquisaDeGrupos {

    /** Uniformiza caixa, acentos e separadores somente para comparar e consultar nomes. */
    private static function normalizar(string $texto): string {
        $decomposto = Normalizer::normalize($texto, Normalizer::FORM_D);
        // Texto incompatível não pode virar uma busca vazia ou uma correspondência presumida.
        if ($decomposto === false) {
            throw new DomainException('O texto da pesquisa precisa de revisão.');
        }
        $texto = mb_strtolower(preg_replace('/\p{Mn}/u', '', $decomposto), 'UTF-8');
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', $texto));
    }

    /** Extrai as mesmas palavras com acentos, caminho completo, hífens, caixa ou ordem diferentes. */
    public static function preparar(string $entrada): array {
        $texto = EntradaDaFerramenta::lerTexto($entrada, 1000);
        $texto = Normalizer::normalize($texto, Normalizer::FORM_C);
        $texto = preg_replace('/(\p{Lu})(\p{Lu}\p{Ll})/u', '$1 $2', $texto);
        $texto = preg_replace('/(\p{Ll})(\p{Lu})/u', '$1 $2', $texto);
        $texto = self::normalizar(BuscaDePastas::termoDoCaminho($texto));
        $texto = preg_replace('/^g adm(?: |$)/', '', $texto);
        $termos = [];
        // Palavras de ligação não podem impedir a localização quando foram omitidas no nome do grupo.
        foreach (explode(' ', $texto) as $palavra) {
            // O caminho original permanece preservado; somente a consulta ignora essas ligações comuns.
            if ($palavra === '' || in_array($palavra, ['de', 'da', 'do', 'das', 'dos', 'e'], true)) {
                continue;
            }
            // Singular e plural simples compartilham um trecho, como Formulario/Formularios e Scanner/Scanners.
            if (mb_strlen($palavra, 'UTF-8') > 4 && preg_match('/[aeiou]s$/D', $palavra)) {
                $palavra = substr($palavra, 0, -1);
            }
            $termos[$palavra] = $palavra;
        }
        // Prefixo, conectivos ou separadores sozinhos não autorizam enumerar todos os grupos.
        if ($termos === []) {
            throw new DomainException('Digite um trecho significativo do nome da unidade ou pasta para pesquisar.');
        }
        sort($termos, SORT_STRING);
        return $termos;
    }

    /** Exige todas as palavras em qualquer ordem e aceita separadores dentro de cada uma delas. */
    public static function filtro(array $termos): string {
        $filtro = '(&(objectCategory=group)(name=G-ADM-*)';
        // Cada condição mantém o contexto solicitado; nenhuma etapa reduz a busca apenas à subpasta.
        foreach ($termos as $termo) {
            $partes = preg_split('//u', $termo, -1, PREG_SPLIT_NO_EMPTY);
            $escapadas = [];
            // Até as partes normalizadas passam pelo escape LDAP na fronteira do filtro.
            foreach ($partes as $parte) {
                $escapadas[] = ldap_escape($parte, '', LDAP_ESCAPE_FILTER);
            }
            $padrao = '*' . implode('*', $escapadas) . '*';
            $filtro .= '(|(name=' . $padrao . ')(sAMAccountName=' . $padrao . '))';
        }
        return $filtro . ')';
    }

    /** Confere os candidatos reais retirando apenas diferenças de apresentação, sem aceitar letras faltantes. */
    public static function corresponde(array $termos, string $nome, string $sam): bool {
        $identificadores = [str_replace(' ', '', self::normalizar($nome)), str_replace(' ', '', self::normalizar($sam))];
        // A consulta flexível pode trazer candidatos adicionais; todas as palavras precisam continuar presentes.
        foreach ($termos as $termo) {
            // Qualquer identificador do mesmo objeto pode confirmar a palavra, preservando a identidade por GUID.
            if (!str_contains($identificadores[0], $termo) && !str_contains($identificadores[1], $termo)) {
                return false;
            }
        }
        return true;
    }
}
