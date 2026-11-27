# Prévia no layout original do formulário

**Pedido confirmado:** o botão de ver dados deve abrir, na própria área de trabalho, o formulário no layout original mostrado no chamado, com ação **Importar e continuar**.

**Abordagem:** ler a descrição do chamado selecionado, depois de conferir seu escopo e sua origem única, e apresentá-la com `Glpi\RichText\RichText::getSafeHtml`. O formmanager original monta os cartões em `Form::getConteudoForChamadoRede`, incluindo `getPipelineHtml`, e grava esse HTML no chamado. Não carregar suas páginas, instanciar suas classes ou executar novamente suas rotinas para obter a apresentação.

**Importação:** continua lendo o registro atual do formulário e revalidando vínculo, entidade, aprovação e elegibilidade. O HTML exibido não define tipo, pessoa, prazo ou aprovação da operação. Explicar que a apresentação é a registrada no chamado e manter os dados atuais em seção recolhível. Conteúdo ausente não deve gerar um trâmite fictício.

## Plano

- [x] Consulta: incluir `content` somente na releitura do chamado selecionado e autorizado, sem buscar descrições para toda a fila.
- [x] Prévia: colocar a descrição original como apresentação principal, respeitando seus cartões, seções, texto e trâmite existentes. Conteúdo vazio mantém consulta dos dados atuais, com aviso claro.
- [x] Apresentação: trocar a ação por **Importar e continuar**, preservar POST nativo e deixar evidente que ver dados não importa nem executa AD.
- [x] Verificar escopo, HTML original, sanitização, conteúdo vazio e ação de continuidade; conferir visualmente no GLPI local e executar as suítes afetadas.

## Critérios de aceite

1. A descrição original aparece dentro da prévia do item selecionado, na mesma página, antes de importar.
2. Cartão, seções, permissões e trâmite presentes no HTML original são preservados pelo tratamento nativo. Não criar aprovação, nome de aprovador ou fase que a descrição não contenha.
3. Scripts, manipuladores de evento e controles de formulário do conteúdo não se tornam ações executáveis na prévia. O contêiner não cobre os controles externos da ferramenta.
4. Um ID fora da página autorizada, sem leitura nativa ou sem origem única não revela a descrição.
5. GET não cria rascunho nem altera chamado, formulário ou AD. O único botão de continuidade da prévia envia a importação para a revisão existente.
6. Campo original ausente/vazio recebe aviso; os dados atuais permanecem consultáveis. Alterações da origem continuam invalidando a revisão anterior conforme a regra existente.

## Fontes e limites

Pesquisa explícita com `glpi-official-docs-research` para o sanitizador nativo, GLPI 12.0.1, commit oficial `7edb847cceb7ebf950171f6ab031aea8b95e45b1`. O layout próprio do formmanager é evidência do código local autorizado de Robson, não API oficial do GLPI. Descrição é um registro do chamado e pode diferir do formulário atual; não reconstruir o histórico de aprovação a partir de suposições.

| Evidência | Conclusão e alcance |
|---|---|
| [RichText.php, GLPI 12.0.1](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/Glpi/RichText/RichText.php), `getSafeHtml`, `normalizeHtmlContent`, `getHtmlSanitizer` | Observada no código oficial: sanitiza conteúdo e preserva atributos de apresentação `class`/`style`; remove elementos ativos e bloqueia controles de formulário. Confiança alta, aplicável ao código exato usado pelo laboratório. |
| [Descrição principal do chamado, mesma revisão](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/templates/components/itilobject/timeline/main_description.html.twig) | Observada: o GLPI apresenta a descrição em `rich_text_container` via `enhanced_html`, que passa por `getSafeHtml`. Aqui a prévia utiliza a sanitização sem materializar galerias, vídeos ou novos scripts de interface. Não afirmar que todo comportamento interativo da timeline foi reproduzido. |
| Formmanager local autorizado, `src/Form.php`, `getConteudoForChamadoRede` e `getPipelineHtml` | Observada no código de Robson: o cartão da imagem é composto na descrição do chamado. O plugin novo lê o resultado armazenado; não reexecuta essas rotinas. |

## Resultado do incremento 0.8.4

- Regressão final: as quinze suítes passaram; 74 arquivos PHP e 1.593 declarações/controles com comentários conferidos.
- Nova suíte `tests/previa_original.php`: treze verificações utilizando o sanitizador oficial, sem kernel, banco ou AD. Confere cartão, trâmite existente, diferenças entre original/atual, bloqueios de origem, conteúdo vazio, script/evento/controle embutido e botão fora dos painéis recolhidos.
- Consulta: testes verificam a projeção individual de `content`, a projeção mínima na consulta comum e a recusa por permissão nativa.
- GLPI local 12.0.1 / PHP 8.3.36: atualização nativa para 0.8.4, prévia HTTP 200, descrição no formato original, trâmite preservado e POST de **Importar e continuar** abrindo a revisão com HTTP 200. Nenhum comando AD enviado.
- GET não modificou o repositório privado nem criou evento de importação. ID fora da página autorizada não revelou a descrição.
- Navegador: cartão original presente, nenhum script/evento de teste executado, nenhum formulário/input/botão no conteúdo original e ausência de rolagem horizontal da página a 1920 px. A captura automatizada da imagem não concluiu; não declarar comparação visual pixel a pixel com a imagem do usuário.
- O teste usou temporariamente a descrição de um chamado fictício já existente no laboratório, por `Ticket::update`, com notificações desabilitadas e status preservado. A descrição anterior foi restaurada por método nativo; o hash do registro de origem permaneceu igual. Nenhum formulário, chamado real do servidor remoto ou conta AD foi alterado.
- Evidências sanitizadas no workspace: `trabalho/previa-original-20261118/`. O servidor remoto e os pacotes antigos de Downloads/GitHub não foram atualizados neste incremento local.
