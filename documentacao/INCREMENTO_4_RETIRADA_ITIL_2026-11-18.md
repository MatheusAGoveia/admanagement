# Retirada das categorias ITIL da ferramenta

**Decisão confirmada:** retirar categorias ITIL da configuração e da limitação de importação. O usuário confirmou expressamente a retirada, após esclarecer a grafia inicial.

**Escopo:** remover o seletor, avisos, bloqueio do importador e dependência da configuração antiga em fila, revisão e acompanhamento. Simplificar assinaturas que recebiam categorias sem função de autorização. Excluir a classe de configuração que deixa de ter consumidores. Preservar os valores antigos no banco, sem utilizá-los para decidir acesso ou elegibilidade.

**Fronteiras preservadas:** perfil/capacidade, entidade, atribuição pessoal ou grupos do escopo vigente, leitura nativa de cada chamado, aprovação e estado da origem, serviço de rede, vínculo determinístico e validade por vínculo. Remover categoria não autoriza importar um chamado fora do escopo. A adoção da marcação nativa de gerente de grupo continua sendo um incremento separado.

## Plano e aceite

- [x] Importador aceita origem elegível independentemente de categoria ausente, diferente ou configuração antiga vazia/inválida; aprovação, entidade e vínculo ambíguo continuam bloqueando.
- [x] Fila, abertura direta e acompanhamento não recebem filtro ITIL nem carregam a configuração legada para autorizar operações.
- [x] Configuração não apresenta seletor ou ação de gravação de categorias. POST antigo não altera permissões nem restaura o filtro.
- [x] Dados nativos das categorias e dos chamados no GLPI não são apagados ou reclassificados.
- [x] Rever testes de negócio, acesso, configuração e HTTP; atualizar a cópia local e validar importação e configuração no GLPI real de laboratório, sem AD.

Arquivos principais: `ImportadorDaSolicitacao`, `ConsultaDeChamados`, `AcompanhamentoDaEquipe`, `PaginaDaEquipe`, `RevisaoDaOperacao`, `FormularioDaSolicitacao`, `PoliticaDeVisibilidade`, entradas `front/index.php`, `front/revisao.php`, `front/config.php` e exclusão de `ConfiguracaoDaFila.php` após remover referências.

## Resultado 0.8.5

- As quinze suítes passaram: acesso, carregamento, revisão, fluxo HTTP, visibilidade, consultas, serviços, execução/idempotência, arquivos e apresentação original. Foram conferidos 73 arquivos PHP e 1.581 declarações/controles comentados.
- Os testes de categorias/catalogação que pertenciam à classe removida foram substituídos pelas regras atuais; a recusa de gravação sem administrador e a falha de persistência continuam verificadas na configuração operacional. Origem sem aprovação, entidade divergente, vínculo ambíguo, atribuição indevida e leitura nativa negada continuam testados.
- GLPI local 12.0.1/PHP 8.3.36 atualizado pelo ciclo nativo para 0.8.5. Três cenários reais de configuração antiga (vazia, categoria diferente e JSON inválido) abriram a fila e importaram uma solicitação elegível com HTTP 200.
- Configuração sem seletor ITIL; POST da ação antiga `salvar_fila` recebeu HTTP 400. A origem permanece revalidada antes de importar e executar.
- Categorias nativas e classificação dos chamados preservadas por comparação de hashes. O documento legado alterado temporariamente para o teste foi restaurado exatamente, por `Config`, sem dados sensíveis exportados. Nenhuma escrita AD foi enviada.
- Evidências agregadas em `trabalho/retirada-itil-20261118/` no workspace local. Nenhuma alteração no formmanager original ou no servidor remoto. A restauração da versão anterior pode reutilizar o documento legado preservado; ele não tem efeito nesta versão.
