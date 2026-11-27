# Tema nativo do GLPI — ADManagement 0.8.7

O plugin acompanha o tema escolhido no GLPI. A causa do problema era o CSS local fixar fundos brancos, textos escuros e um destaque roxo, sobrepondo o tema já carregado pelo cabeçalho nativo.

## Uso do recurso existente

As entradas já utilizam `Html::header()`. Esse fluxo resolve o tema por `ThemeManager::getCurrentTheme()`, carrega as folhas nativas e informa o tema ao HTML. Não é necessário chamar o gerenciador novamente no plugin nem manter configuração própria de tema.

`InterfaceDaFerramenta` mantém somente o layout específico e usa diretamente as variáveis `--tblr-*` e `--glpi-*` do GLPI. Campos, botões, seus estados de foco/desabilitação e textos `text-muted` conservam as classes nativas. Foram removidos os valores de cor fixos, as substituições desses controles e os aliases locais de paleta. O produto não ganhou JavaScript, seletor de tema, detecção própria de modo escuro ou alteração das preferências do usuário.

## Evidências oficiais

Pesquisa com `glpi-official-docs-research`, em 18/11/2026, America/Sao_Paulo. Código oficial aberto; afirmações observadas no código, confiança alta para as releases consultadas.

| Conclusão | Fonte e versão | Aplicabilidade / limite |
| --- | --- | --- |
| O cabeçalho já obtém e carrega o tema atual. | GLPI 12.0.1: [`Html::includeHeader` / `Html::header`](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/Html.php) e [`ThemeManager::getCurrentTheme`](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/Glpi/UI/ThemeManager.php). | Fluxo usado nas páginas do plugin e verificado no laboratório 12.0.1. Não substitui a verificação da cópia instalada no servidor remoto. |
| Cores e modo escuro pertencem ao GLPI. | Releases 12.0.0 e 12.0.1: [`_base.scss` 12.0.0](https://github.com/glpi-project/glpi/blob/cd812fbc82eaa8d0356d0fb650842069c1c18f4e/css/includes/_base.scss), [`_base.scss` 12.0.1](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/css/includes/_base.scss), [`_palette_dark.scss`](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/css/includes/_palette_dark.scss) e [`head.html.twig` 12.0.0](https://github.com/glpi-project/glpi/blob/cd812fbc82eaa8d0356d0fb650842069c1c18f4e/templates/layout/parts/head.html.twig). | Variáveis usadas conferidas nas releases citadas; verificação visual executada somente no laboratório 12.0.1. Temas de terceiros não foram homologados. |

Não foram executados testes oficiais do core. A verificação do comportamento foi feita nas páginas do produto carregadas pelo GLPI local.

## Validação

- GLPI 12.0.1, PHP 8.3.36, ciclo nativo de atualização do plugin para 0.8.7.
- Navegador: Auror, Dark Auror, Purple Haze e Midnight. Área/cartões acompanham as cores nativas; campos e botões conferidos contra elementos com as mesmas classes fora do plugin. Nenhum transbordamento horizontal na resolução verificada.
- Etiquetas de criação, renovação, bloqueio e alteração: contraste mínimo medido de 4,86:1 no conjunto dos quatro temas; rótulo preserva o significado além da cor. Isso não representa auditoria completa de acessibilidade.
- A conferência de paletas alterou somente os atributos da página de teste, restaurados ao final. Nenhuma preferência de tema foi gravada; transporte LDAP e operações de AD não foram acionados.
- Suítes de carregamento, refatoração, fluxo, revisão HTTP e comentários executadas; sintaxe dos PHP alterados e `git diff --check` conferidos. Evidências locais ficam em `trabalho/temas-glpi-20261118`, fora da distribuição.
- Configurações e direitos apresentaram os mesmos hashes antes e depois. O histórico privado recebeu eventos `IMPORTADO` durante a janela de trabalho; o conteúdo corrente foi preservado, sem restaurar um snapshot antigo.

## Aplicação

Substitua os arquivos da pasta `admanagement` pela versão 0.8.7, atualize pelo gerenciamento nativo do GLPI e recarregue o navegador com `Ctrl+F5`. O nome da pasta permanece `admanagement`. Esta entrega não inclui alteração de regras de acesso, chamados, banco ou AD.
