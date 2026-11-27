# Incremento 1 — fila com serviço e prévia da origem

**Pedido que autoriza esta entrega:** implementar uma mudança por vez, começando pela interface; identificar o serviço antes de importar; apresentar os dados disponíveis da solicitação; sugerir `generico.bat` quando nenhuma pasta tiver sido solicitada. Mantém a interface PHP e o padrão de código existente.

## Resultado observável

- Cada chamado mostra etiqueta e descrição do serviço obtido do formulário de vínculo único, sem deduzir o serviço pelo título do ticket.
- Um link de consulta abre uma prévia na própria fila, sem importar, salvar revisão ou consultar AD.
- A prévia apresenta os dados cadastrais e de trabalho relevantes disponíveis: identificação da origem, nome civil/social, matrícula, vínculo, conta informada, cargo, contatos, setor de origem e referências de pastas. Colunas ausentes são diferenciadas de campos vazios. Não usa SELECT * nem amplia o escopo de leitura do ticket.
- Origem ambígua ou incompatível não é escolhida pela ordem de retorno; aparece o impedimento, sem atribuir uma etiqueta específica inventada.
- Criação, renovação e bloqueio mantêm o fluxo atual. Um serviço de alteração é apresentado como tal quando vier explicitamente da origem, mas permanece indisponível para importar/executar até seu incremento próprio.
- O botão de importação é separado da consulta. Aprovação, vínculo, entidade e demais regras atuais continuam sendo verificadas no servidor.
- `generico.bat` é preenchido somente na importação inicial/reimportação quando o campo de pastas existe e é reconhecidamente vazio. Coluna ausente ou JSON inválido não significa ausência confirmada; pastas solicitadas não recebem esse padrão. Salvar correções preserva o script escolhido pelo técnico.

## Arquivos e interfaces

- Criar `src/ResumoDaSolicitacao.php`: resumo somente de leitura, com serviço, descrição e origem vinculada.
- Modificar `src/LeitorDoFormmanager.php`: projeção explícita dos campos cadastrais relevantes que existirem.
- Modificar `src/ImportadorDaSolicitacao.php`: compartilhar conferência do vínculo para a prévia e aplicar o script padrão sem confundir erro de pastas com lista vazia.
- Modificar `src/FormularioDaSolicitacao.php`, `front/index.php` e `src/InterfaceDaFerramenta.php`: etiqueta, prévia por GET e estilos restritos ao plugin.
- Acrescentar cenários nas suítes existentes para ambiguidade, escape HTML, consulta sem efeitos e regra do script. Nenhum novo modo de demonstração no produto.

## Validação

1. Reproduzir as expectativas novas antes da alteração do produto.
2. Testar fonte única, múltiplos formulários de rede e outra entidade. O mesmo chamado pode estar vinculado também a e-mail, sistema de saúde e SEI, conforme ajuste solicitado em 19/11/2026.
3. Verificar etiqueta de cada serviço, texto escapado e ausência de execução no GET da prévia.
4. Testar pastas vazias, preenchidas, inválidas e coluna ausente; nenhuma sobrescrita de correção salva.
5. Executar as suítes existentes e conferir a interface no laboratório local, sem escrita AD.
6. Apresentar o resultado e o impacto nos arquivos para revisão antes de iniciar o próximo incremento.

## Próximos incrementos registrados, fora desta entrega

- Substituir a trava ITIL por gerência nativa de grupos, conservando superadmin/supervisor/técnico, entidades e leitura nativa.
- Auditoria intuitiva: quem, ação, tempos, motivo, resultado, filtros e investigação rápida de erros pelo superadmin; corrigir antes as falhas de persistência/reconciliação já identificadas.
- Revalidar renovação/bloqueio e a matriz nova de vínculos; habilitar criação somente com o executor e suas etapas completos.
- Alteração de usuário: carregar o perfil cadastral real por identidade comprovada, editar os campos cadastrais e manter atributos imutáveis somente de leitura. Senha exige fluxo específico. Não enviar atributos LDAP arbitrários vindos do POST.
- Frases padrão do superadmin para solução e acompanhamento, com destino por perfil e grupo, conforme confirmado pelo usuário. Definir o alcance de cada frase e sua finalidade, registrar seu uso e respeitar o ciclo nativo do ticket.
- A solicitação de fechamento após conclusão fica registrada. O fechamento efetivo exige sucesso AD comprovado, texto aplicável e transição nativa válida; falha nessa etapa jamais repete a alteração AD.

Este incremento não modifica autorização, executor AD, auditoria durável ou estado de chamado. Não publica nem implanta a mudança automaticamente.

## Resultado verificado

Implementado como **ADManagement 0.8.2**, na branch local `codex/interface-fila-20261118`.

- As 14 suítes passaram após a alteração: 19 cenários de carregamento, 174 verificações da suíte de refatoração, 42 de serviços e as demais verificações existentes. Os 72 PHP e 1502 declarações/controles comentados foram conferidos.
- Testes novos cobrem serviço antes de importar, origem ambígua, outra entidade, alteração sem executor, escape HTML, botão de importação bloqueado e preservação de script corrigido manualmente.
- GLPI real de laboratório **12.0.1, PHP 8.3.36**, em loopback: atualização nativa para 0.8.2; quatro prévias HTTP 200 com chamados de teste já existentes; uma importação local confirmou `generico.bat` no campo Scripts. Nenhuma ação AD foi enviada e nenhum chamado foi criado para esta entrega.
- Identificador fora da página autorizada não retornou prévia nem dados de outro formulário.
- Configuração e direitos nativos permaneceram com as mesmas assinaturas antes/depois. A auditoria privada recebeu o evento esperado da importação de ensaio; esses registros não fazem parte do pacote.
- Conferência visual no navegador local em larguras efetivas de 1440 e 500 pixels, sem rolagem horizontal da página. Os metadados de origem têm espaçamento próprio e o setor de ID zero aparece como não informado. Uma captura da prévia ficou no diretório de trabalho.
- A navegação de recarga excedeu uma vez o tempo de espera do navegador; a verificação posterior confirmou documento completo e os estilos atualizados. Os ensaios HTTP da aplicação passaram.

A tela foi conferida no laboratório, não no servidor remoto. O comportamento visual em 12.0.0 não foi novamente homologado nesta entrega. O controle de versão continua aceitando somente 12.0.0/12.0.1 conforme a matriz anterior; este incremento não introduziu dependência nova de API GLPI.

Próxima entrega a revisar: gerência nativa de grupos e substituição da trava ITIL. Auditoria detalhada, edição do perfil AD e fechamento com frases não são apresentados como concluídos por esta primeira mudança visual.
