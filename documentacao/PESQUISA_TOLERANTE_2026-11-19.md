# Pesquisa de pastas — 0.8.9, 19/11/2026

O usuário pediu manter a apresentação atual e melhorar somente a localização quando o caminho for digitado de formas diferentes. Os arquivos de apresentação e estilos não foram alterados nesta entrega.

## Variações reconhecidas

Os exemplos abaixo procuram a unidade UBS Vila Exemplo e a pasta Formularios, preservando as referências e permissões originais:

- `UBS Vila Exemplo Formularios`;
- `formularios caxias duque ubs`;
- `UBS_VILA_EXEMPLO_FORMULÁRIOS`;
- `UBS-Vila-Exemplo/Formulario`;
- `ESCRITA UBS-Vila-Exemplo$ (\\SERVIDOR-EXEMPLO) (T) > Formulários`;
- caminho UNC ou por unidade de disco;
- palavras juntas em CamelCase ou separadores dentro do nome;
- acentos compostos/decompostos e espaços repetidos.

Palavras de ligação de/da/do/das/dos/e não precisam estar presentes no nome do grupo. O plural simples terminado em vogal+s usa o trecho comum com o singular. Anos, números e demais palavras significativas são preservados.

## Correspondência e limites

`PesquisaDeGrupos` prepara as palavras, gera o filtro e verifica os candidatos reais. O filtro exige todas as palavras sem impor ordem, tolerando separadores entre letras. A conferência posterior normaliza o nome e o sAMAccountName e exige que os trechos significativos realmente estejam presentes, evitando aceitar as letras dispersas trazidas pelo filtro mais amplo.

O escopo continua sendo grupos G-ADM-. Não se pesquisa somente a subpasta abandonando a unidade informada. A busca não resolve automaticamente palavras erradas, sinônimos ou abreviações cujo significado não foi definido; o refinamento manual da tela permanece disponível. Encontrar um nome não seleciona nem inclui o grupo automaticamente.

Consultas equivalentes são reaproveitadas dentro da mesma requisição e domínio. Cada referência conserva sua permissão e escolha independente. A coleta para ao comprovar mais de 500 candidatos e informa necessidade de refinamento, sem carregar as páginas restantes nem anunciar um subconjunto como completo.

## Verificação

A suíte `pesquisa_pastas` exercita o leitor do produto com funções LDAP isoladas que avaliam os filtros AND/OR, substrings e paginação. Abrange os formatos acima, nomes compactos e separados coexistentes, unidade/subpasta diferentes, anos, prefixo vazio, texto com sintaxe LDAP, resultado parcial e interrupção antecipada de paginação. O teste falhou na implementação anterior antes da mudança.

As identidades, os nomes e os grupos usados nos testes são fictícios. A descoberta no diretório e a latência do servidor real ainda dependem de homologação no ambiente do usuário. Nenhuma alteração no AD real foi realizada nesta entrega.

Regressão final: 19 suítes aprovadas, incluindo 32 verificações de pesquisa tolerante e 56 do fluxo de acesso a pastas. Os sete arquivos de apresentação, formulário e estilos mantêm os mesmos hashes anteriores. A suíte de documentação conferiu 80 PHP e 1848 declarações/controles.

## Fontes técnicas

- [Microsoft — sintaxe dos filtros LDAP](https://learn.microsoft.com/en-us/windows/win32/adsi/search-filter-syntax).
- [Microsoft — comparação Unicode no AD](https://learn.microsoft.com/en-us/openspecs/windows_protocols/ms-adts/dbb175fb-40f3-42a4-9257-4fc02a6fa943).
- [PHP — ldap_search e limites/paginação](https://www.php.net/manual/en/function.ldap-search.php).
