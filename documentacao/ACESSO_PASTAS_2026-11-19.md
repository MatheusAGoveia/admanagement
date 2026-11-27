# Acesso a pastas de rede — definição de 19/11/2026

O usuário incluiu `SOLICITAR ACESSO À PASTA DE REDE` entre os atendimentos do plugin. O caminho vem do formulário; não há um catálogo prévio que associe cada pasta a um grupo. O plugin deve limpar o texto, utilizar o localizador G-ADM- existente e permitir a inclusão dos grupos conferidos na conta identificada.

## Comportamento confirmado

- `ESCRITA UBS-Vila-Exemplo$ (\\SERVIDOR-EXEMPLO) (T) > Formularios` produz o termo `UBS Vila Exemplo Formularios`.
- `Scanner` e `Recursos Humanos` mantêm o contexto `UBS Vila Exemplo`, evitando busca apenas por nomes genéricos de subpastas.
- Remover da consulta rótulos ESCRITA/LEITURA, servidor, letra de unidade, `$` e separadores; conservar o caminho original e a permissão fora do termo.
- Utilizar resultados reais do localizador G-ADM-. Nenhum nome de grupo será fabricado pela concatenação do caminho.
- Identificar a conta, apresentar os grupos encontrados para revisão e adicionar os escolhidos depois da confirmação. Conservar associações preexistentes e conferir o resultado.

## Decisões de implementação

- Conservar PHP 8.3 e GLPI 12.0.0/12.0.1, as autorizações, a aprovação da origem e a correção que permite compartilhar chamados entre serviços.
- Novo tipo interno `pastas`, com rótulo `Acesso a pastas`. Reutilizar importação, revisão, prévia de cinco minutos, confirmação e persistência de tentativas.
- A busca por todos os caminhos é uma ação explícita de leitura. Cada resultado guarda a referência/permissão que originou a busca. Busca manual permanece disponível e deve ser vinculada à referência escolhida.
- Seleção explícita pelo técnico, inclusive quando só houver um resultado. Prefixo G-ADM- e semelhança de nomes não provam a ACL da pasta nem distinguem, sozinhos, escrita de leitura; apresentar a permissão solicitada e exigir conferência dessa correspondência.
- Exigir ao menos um grupo escolhido para cada referência solicitada; não executar silenciosamente apenas parte do pedido. Um grupo pode atender mais de uma referência quando confirmado na seleção.
- Resolver o usuário com as regras de identidade já existentes, conferindo os dois domínios, homônimos, CPF e login informado. Este serviço não altera validade, senha, CPF, OU, scripts ou estado de habilitação.
- Reler cada grupo por domínio/GUID e exigir grupo de segurança G-ADM- ainda existente. Adicionar apenas o DN confirmado do usuário ao atributo `member`, sem substituir a lista de membros.
- Verificar associação direta antes/depois de cada envio. Associação já presente é resultado confirmado sem novo envio. Erros, respostas perdidas e sucesso parcial permanecem explícitos por grupo e requerem releitura; nunca repetir automaticamente uma escrita incerta.
- A reserva durável pertence à solicitação, conta e seleção de grupos. Conservar o bloqueio por conta compartilhado com renovação/bloqueio. Não reaproveitar a semântica de desativação para o novo tipo.
- Reconciliar somente por leitura, inclusive se o rascunho não estiver mais na sessão; conservar o sucesso histórico já comprovado. Uma tentativa SEM_ENVIO pode ser reaberta apenas após nova prévia e confirmação; repetição da confirmação antiga, resultado parcial ou incerto não autorizam novo envio. Não finalizar o chamado nem conceder direitos do GLPI.
- Testes locais usam adaptadores isolados, sem alteração em grupos reais. Preparar pacote limpo e identificar o caminho remoto correto, sem pasta admanagement duplicada.

## Fontes técnicas

- [Microsoft — objetos de grupo e atributo member](https://learn.microsoft.com/en-us/windows/win32/ad/group-objects).
- [PHP — ldap_mod_add](https://www.php.net/manual/en/function.ldap-mod-add.php).
- [PHP — ldap_compare](https://www.php.net/manual/en/function.ldap-compare.php).

## Verificação da entrega 0.8.8

- Suítes de serviços, execução, descoberta/seleção/inclusão de pastas e adaptadores LDAP utilizam contas, grupos, banco e funções de rede isolados. Nenhum grupo real foi modificado.
- Os cenários incluem o termo exato solicitado, UNC/HTML/acentos e parênteses significativos; escolha separada para cada pasta; grupos compartilhados; catálogo expirado e seleção forjada; confirmação obrigatória; conta homônima e grupo de distribuição; conexão em leitura; associação preexistente; sucesso, reenvio, falta de resposta, execução parcial, falha de banco, perda de posse e remoção concorrente de uma associação anterior.
- A apresentação é testada com o renderizador PHP do produto, incluindo escape de texto, títulos e campos pertinentes ao serviço. A execução real no AD e as ACLs das pastas do servidor não foram homologadas por esses testes.
- Regressão final: 18 suítes aprovadas, com 54 verificações de pastas, 11 dos adaptadores de grupos e 78 arquivos PHP/1810 declarações e controles conferidos. O ensaio nativo adicional não pôde prosseguir porque o banco loopback do laboratório não estava disponível; nenhum banco remoto foi acessado para contornar isso.
- O ZIP deve ser extraído e a pasta `admanagement` enviada para `/var/www/html/glpi/plugins/`. Conferir que `setup.php` fica diretamente em `/var/www/html/glpi/plugins/admanagement/setup.php`, com versão 0.8.8. Evitar `/plugins/admanagement/admanagement/`. Atualizar pela administração nativa do GLPI após substituir os arquivos; preservar os dados privados e a configuração do servidor.
