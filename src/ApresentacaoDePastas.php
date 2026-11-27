<?php

namespace GlpiPlugin\Admanagement;

/** Apresenta referências solicitadas, grupos realmente encontrados e entrada manual separadas. */
final class ApresentacaoDePastas {

    /** Renderiza o bloco dentro do formulário PHP existente, sem criar formulários aninhados. */
    public static function mostrar(array $rascunho): void {
        $solicitadas = $rascunho['pastas_solicitadas'] ?? [];
        $consulta = $rascunho['consulta_pastas'] ?? [];
        $servico_pastas = $rascunho['tipo'] === 'pastas';
        $termo = $consulta['termo'] ?? BuscaDePastas::termoDoCaminho($solicitadas[0]['caminho'] ?? '');
        echo '<section class="contas-bloco-pastas"><h3 class="contas-subtitulo"><i class="ti ti-folder-search"></i> Acesso a pastas</h3>';
        echo '<p class="contas-nota">Localize grupos G-ADM- por um trecho do nome. Buscar e guardar a seleção não concedem acesso. Confira qual grupo corresponde à pasta e à permissão solicitadas.</p>';
        echo '<details class="mb-3"' . ($servico_pastas ? ' open' : '') . '><summary>Conferir referências e termos de busca</summary>';
        // Os caminhos originais permanecem visíveis para conferir a limpeza dos termos.
        foreach ($solicitadas as $pasta) {
            echo '<div class="contas-origem"><span>' . htmlescape($pasta['permissao']) . '</span><span>' . htmlescape($pasta['caminho']) . '</span></div>';
            echo '<p class="form-hint">Termo para o localizador: <strong>' . htmlescape(BuscaDePastas::termoDoCaminho($pasta['caminho'])) . '</strong></p>';
        }
        echo '</details>';
        // O novo serviço permite buscar todas as referências e refinar uma delas manualmente.
        if ($servico_pastas) {
            try {
                $referencias = BuscaDePastas::prepararReferencias($solicitadas);
            } catch (\DomainException $erro) {
                // Origem incompleta permanece consultável, sem oferecer uma busca geral ou execução.
                echo '<p class="alert alert-warning">' . htmlescape($erro->getMessage()) . '</p></section>';
                return;
            }
            echo '<button class="btn btn-outline-primary mb-3" name="acao" value="buscar_pastas_solicitadas">Buscar todas as pastas solicitadas</button>';
            echo '<label class="form-label" for="indice_pasta">Referência para refinar a busca</label><select class="form-select mb-2" name="indice_pasta" id="indice_pasta">';
            // A escolha de referência não seleciona automaticamente nenhum grupo encontrado.
            foreach ($referencias as $referencia) {
                echo '<option value="' . $referencia['indice'] . '"' . (($consulta['indices_consultados'] ?? []) === [$referencia['indice']] ? ' selected' : '') . '>'
                    . htmlescape($referencia['permissao'] . ' · ' . $referencia['termo']) . '</option>';
            }
            echo '</select>';
        }
        echo '<label class="form-label" for="busca_pasta">Buscar grupo por parte do nome</label>';
        echo '<div class="input-group mb-2"><input id="busca_pasta" name="busca_pasta" class="form-control" list="termos_pastas" maxlength="200" value="' . htmlescape($termo) . '" placeholder="Digite um trecho, por exemplo protecaoanimal">';
        echo '<button class="btn btn-outline-primary" name="acao" value="buscar_pastas">Buscar grupos</button></div><datalist id="termos_pastas">';
        // Cada referência da origem oferece um termo inicial, sem inventar um resultado AD.
        foreach ($solicitadas as $pasta) {
            echo '<option value="' . htmlescape(BuscaDePastas::termoDoCaminho($pasta['caminho'])) . '"></option>';
        }
        echo '</datalist>';
        // Falhas não aparecem como linhas de grupo e não são confundidas com ausência.
        foreach ($consulta['falhas'] ?? [] as $falha) {
            echo '<p class="alert alert-warning">' . htmlescape($falha) . '</p>';
        }
        // Catálogo expirado não oferece seleções como se ainda tivessem sido verificadas.
        if (($consulta['expira'] ?? 0) > time()) {
            echo '<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Selecionar</th>' . ($servico_pastas ? '<th>Pasta e permissão solicitadas</th>' : '') . '<th>Grupo encontrado</th><th>Domínio e localização</th></tr></thead><tbody>';
            $escolhidos = array_column($rascunho['grupos_de_pastas'] ?? [], 'chave');
            // O valor do checkbox é somente a chave validada contra o catálogo mantido na sessão.
            foreach ($consulta['itens'] ?? [] as $grupo) {
                echo '<tr><td><input class="form-check-input" type="checkbox" name="grupos_pastas[]" value="' . htmlescape($grupo['chave']) . '"' . (in_array($grupo['chave'], $escolhidos, true) ? ' checked' : '') . '></td>';
                // A mesma identidade de grupo pode aparecer em linhas distintas, uma por referência a conferir.
                if ($servico_pastas) {
                    echo '<td>' . htmlescape($grupo['referencia']['permissao'] . ' · ' . $grupo['referencia']['termo']) . '</td>';
                }
                echo '<td><strong>' . htmlescape($grupo['nome']) . '</strong><br><small>' . htmlescape($grupo['descricao']) . '</small></td><td>' . htmlescape($grupo['dominio']) . '<br><small>' . htmlescape($grupo['dn']) . '</small></td></tr>';
            }
            echo '</tbody></table></div>';
            // Ausência em uma referência não desaparece quando outra pasta obteve resultados.
            foreach ($consulta['referencias'] ?? [] as $referencia) {
                $encontrados = array_filter($consulta['itens'] ?? [],
                    /** Conta somente os grupos encontrados para esta referência específica. */
                    static fn(array $grupo): bool => ($grupo['referencia']['indice'] ?? null) === $referencia['indice']);
                // A consulta parcial distingue ausência de resultado de ausência comprovada de grupo.
                if ($encontrados === []) {
                    echo '<p class="alert alert-warning">' . htmlescape($referencia['termo']) . ': '
                        . (($consulta['falhas'] ?? []) === [] ? 'nenhum grupo encontrado; refine a busca.' : 'consulta incompleta; confira as falhas informadas.') . '</p>';
                }
            }
            // Zero resultados só é ausência confirmada quando a cobertura não contém falhas.
            if (($consulta['itens'] ?? []) === []) {
                echo '<p class="contas-nota">' . (($consulta['falhas'] ?? []) === [] ? 'Nenhum grupo correspondente encontrado.' : 'Consulta incompleta. Não foi possível confirmar ausência de grupos.') . '</p>';
            }
            // A correspondência de escrita/leitura depende de conferência, não de uma inferência pelo nome.
            if ($servico_pastas) {
                echo '<label class="form-check my-2"><input class="form-check-input" type="checkbox" name="confirmar_correspondencia_pastas" value="1"> Conferi os grupos escolhidos e sua correspondência com cada pasta e permissão solicitada.</label>';
            }
            echo '<button class="btn btn-outline-primary mb-2" name="acao" value="selecionar_pastas">Guardar seleção de grupos</button>';
        }
        // Seleções anteriores permanecem explícitas; este bloco não aplica membros no AD.
        foreach ($rascunho['grupos_de_pastas'] ?? [] as $grupo) {
            $referencia = $grupo['referencia'] ?? null;
            echo '<div class="badge bg-blue-lt me-1 mb-1">' . htmlescape(($referencia === null ? '' : $referencia['permissao'] . ' ' . $referencia['termo'] . ' → ') . $grupo['nome'] . ' · ' . $grupo['dominio']) . '</div>';
        }
        echo '<p class="contas-nota">Para informar do zero, use o campo de pastas manual abaixo. Texto digitado permanece não verificado.</p></section>';
    }
}
