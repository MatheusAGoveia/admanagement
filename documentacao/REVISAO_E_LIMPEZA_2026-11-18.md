# Revisão e limpeza do ADManagement

Base: 0.8.5, revisão `2126d12`. O usuário autorizou code review e limpeza. Preservar estrutura simples, nomes/comentários em português, interface PHP e decisões de negócio; não implementar gerência nativa de grupos, criação/alteração de contas ou finalização nesta revisão.

## Achados e correções entregues — 0.8.6

- [x] **Alta — confirmação indevida de reconciliação.** `DBmysql::update()` executado sem atingir a posse esperada podia aparecer como sucesso. Agora é exigida uma linha efetivamente atualizada.
- [x] **Alta — resultado externo apagado na sessão.** O rollback local podia restaurar o rascunho anterior após envio ao AD se a auditoria em arquivo falhasse. Execução agora salva o resultado antes dessa auditoria, por caminho separado. Falha complementar preserva ID/estado e aparece como pendência; não concede novo envio. Correções puramente locais continuam com rollback.
- [x] **Alta — segunda exceção ocultando a tentativa.** Se o banco falhasse depois do envio e também falhasse a gravação de recuperação, o ID reservado não chegava ao painel. O executor devolve `INCERTO`, ID e `persistencia_confirmada=false`, sem repetir LDAP.
- [x] **Média — recuperação dependente de rascunho.** A revisão consulta metadados das últimas 20 tentativas próprias por técnico, entidade e chamado autorizado. Reconciliação por ID usa o formulário armazenado, sem depender de rascunho nem substituí-lo por um resultado antigo. POST de outro técnico/entidade/chamado ou formulário diferente é recusado.
- [x] **Média — falsa disponibilidade.** Um único domínio podia resultar em login disponível e o domínio opcional podia ser omitido. Disponibilidade e ausência de duplicidades exigem os dois domínios distintos e todas as consultas completas. A raiz é confirmada por RootDSE; grupos e outros principais também ocupam o SAM. Candidatos acima de 20 caracteres não são sugeridos nem truncados.
- [x] **Limpeza compatível.** Retirada a opção de tornar a conferência de domínio facultativa; cadastros antigos são conservados e essa marcação é ignorada. Eliminados comentários duplicados nos trechos revisados; unificada a validação de raiz no leitor; versão de `Migration` reutiliza a declaração do plugin; removida condição inalcançável de mensagem/mapeamento no controlador. Mantidas estrutura simples, nomenclatura e barreiras existentes.
- [x] **Rastreabilidade mínima.** Eventos complementares de execução/conferência guardam ID e estado da tentativa, sem copiar CPF, nome ou credenciais. Isso não equivale à auditoria ampliada de duração e motivo ainda planejada.
- [x] **Regressão e laboratório.** Verificações abaixo; nenhum teste desta entrega alterou o AD.

## Validação esperada

Zero linhas afetadas recusa confirmação; auditoria indisponível conserva ID/estado e não repete LDAP; falha de banco após envio deixa tentativa reconciliável; outro técnico/entidade/chamado não pode recuperar a execução; disponibilidade incompleta não vira livre. Testes isolados usam adaptadores controlados; não representam homologação de escrita real.

## Validação executada

- 16 suítes passaram; incluem 40 verificações de fluxo, 38 HTTP de revisão, 88 de regras, 23 de execução/idempotência, 5 do leitor LDAP sem rede e cenário de concorrência com quatro processos. A suíte LDAP usa o leitor do produto e substitui somente as funções de transporte; verifica conflito com grupo, escape literal, raiz diferente, resultado parcial e referral.
- Sintaxe dos 74 arquivos PHP conferida; 1.624 declarações/controles com comentários na validação completa. `git diff --check` sem erros.
- Laboratório autorizado: GLPI **12.0.1**, PHP **8.3.36**, MariaDB **10.11.19**. Plugin atualizado pelo ciclo nativo para **0.8.6**. Não comprova atualização do servidor remoto nem homologa outras releases.
- HTTP local: fila, visão geral, revisão, histórico, pendências, auditoria e configurações retornaram 200. Lotes retornou **403 esperado**, pois o perfil local não recebeu sua permissão adicional; nenhuma concessão foi feita para contornar isso.
- Banco local real: a tentativa de reconciliação com ID inexistente foi recusada; consulta de metadados válida; registros de execução preservados. Nenhuma tentativa AD foi criada para produzir esse teste.
- Após o ciclo nativo, plugin ativo em 0.8.6; hashes de configurações, direitos e arquivos privados iguais aos anteriores. O código PHP alterado foi comparado por hash com a cópia carregada no laboratório, sem divergências. Após os ajustes finais de apresentação, as suítes de fluxo, HTTP de revisão, execução, leitura LDAP e comentários foram repetidas e passaram.
- Evidências e backup local ficam no diretório privado de trabalho `trabalho/revisao-20261118`, fora do plugin distribuído. Não foram criados dados demonstrativos no produto.

## Pesquisa oficial aplicada

Consulta em 18/11/2026, America/Sao_Paulo, com `glpi-official-docs-research` para delimitar a API nativa. A pesquisa é evidência; a autorização de alterar o produto veio do pedido de revisão/limpeza do usuário.

| Afirmação | Tipo / fonte / versão / símbolo | Confiança e aplicabilidade | Lacuna |
| --- | --- | --- | --- |
| Êxito do UPDATE e número de linhas afetadas são verificações distintas. | Observada no [código oficial de DBmysql](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/DBmysql.php), GLPI 12.0.1, `update`, `doQuery`, `getAffectedRows`. | Alta no contrato lido; caminho corrigido verificado no GLPI 12.0.1 local. | Não foram executados testes oficiais do core; o teste desta entrega exerce a chamada nativa no banco local. |
| Limite de 20 caracteres é uma política de compatibilidade do sAMAccountName; o atributo pertence a principais de segurança. | Documentada em [SAM-Account-Name](https://learn.microsoft.com/en-us/windows/win32/adschema/a-samaccountname), documentação Microsoft do AD, versão de servidor instalada não identificada. | Alta para a orientação documental; aplicada à geração/validação local de candidatos. | A página também informa limite de esquema superior; não se afirma que todo AD rejeita universalmente nomes maiores. Escrita real não homologada. |

## Limites e próximos incrementos

A recuperação continua restrita ao chamado acessível pela consulta operacional; chamados já solucionados/fechados não passam a ganhar uma entrada de escrita. O painel lista as últimas 20 tentativas próprias e não vira uma auditoria global da equipe. A pendência do evento complementar permanece na sessão; a prova durável da tentativa fica na tabela própria, mas ainda não há reprocessador automático dessa auditoria.

Permanece necessário entregar separadamente: supervisão pela marcação nativa de gerente de grupo; auditoria ampliada com motivo/duração; criação e alteração efetivas; frases de solução/acompanhamento e finalização do chamado; homologação autenticada dos dois domínios, árvore de OUs e operações reais. Configurar dois cadastros sem conseguir consultá-los não libera disponibilidade nem execução.

Falha ou ausência de efeito observável não foi convertida em permissão de reenvio. Não foi criado mecanismo de retry ou alteração retroativa das reservas. O formmanager original, o servidor remoto, suas credenciais e o AD permaneceram fora das alterações desta revisão.
