# Configurar acesso a chamados e operações

Em **ADManagement → Permissões**, selecione uma função, conceda acesso por usuário, grupo ou perfil e confira a lista de autorizações. O modo padrão conserva as autorizações existentes. O modo restrito exige uma concessão cadastrada, inclusive depois da remoção da última concessão. O Super-Admin preserva o acesso administrativo. Para **Renova 2 dias**, o Super-Admin tem acesso automático e as concessões anteriores estão na mesma aba.

Autorize **Solicitações** junto com as operações por chamado que a pessoa precisa realizar. Uma concessão da aba a um técnico sem direito anterior usa as atribuições pessoais. A leitura nativa de cada chamado e o alcance por entidade e setor também são verificados. Para permissões por grupo, vale o vínculo atual do usuário no GLPI. Somente o perfil ativo conta para as concessões por perfil.

A configuração administrativa exige a reautenticação nativa do GLPI 12 quando a identidade recente estiver pendente. Após essa confirmação, o GLPI retoma a tela ou ação. A verificação de autorização ocorre antes do pedido de reautenticação; esse mecanismo não aprova solicitações nem altera o alcance dos perfis.

## Direitos e hierarquia

| Perfil/capacidade | Chamados visíveis | Configuração global |
| --- | --- | --- |
| Superadministrador nativo com `config/UPDATE` | Todos os permitidos pelo GLPI nas entidades ativas | Sim |
| Perfil com `plugin_admanagement/UPDATE` | Somente setores vinculados ao perfil, nas entidades correspondentes | Não |
| Perfil com `plugin_admanagement/READ` | Somente chamados atribuídos individualmente ao próprio técnico | Não |
| Perfil sem essas capacidades | Sem acesso | Não |

A identificação do superadministrador usa o critério nativo de perfil central que pode editar outros perfis; não depende do nome “Super-Admin”. O direito `config/UPDATE` também é obrigatório. Supervisão (UPDATE) prevalece sobre operação pessoal (READ): um supervisor sem setores vinculados fica sem acesso, inclusive quando READ está marcado.

As entidades e a leitura de cada chamado continuam sujeitas ao GLPI. Ter direito do plugin não substitui `Ticket::can(READ)`. O técnico precisa estar em **Atribuído** como usuário; requerente e observador não correspondem a essa atribuição. Para supervisão, o setor corresponde aos grupos responsáveis em **Atribuído**, sem usar lotação do formulário ou localização como autorização.

## Instalação ou atualização

1. Atualize os arquivos do plugin e execute a atualização pela administração de plugins do GLPI. Preserve a configuração existente e a pasta privada de operações.
2. O hook registra a chave nativa `plugin_admanagement` sem conceder direitos. A instalação é idempotente e não promove o perfil instalador.
3. Entre com o perfil administrativo nativo autorizado e abra **Administração → Perfis → perfil da interface central → ADManagement**.
4. Para técnicos, marque **Operar atribuições pessoais**. Para administradores de setor, marque **Supervisionar setores vinculados**. Salve o formulário nativo de perfil.
5. Ative o perfil correspondente na sessão para conferir seu resultado. Direitos de outros perfis vinculados ao usuário não são somados.

## Setores e vínculos de supervisão

1. Abra **ADManagement → Configurações → Setores e vínculos de perfil**.
2. Cadastre um setor, selecione seus grupos responsáveis reais e as entidades em que atua. Um setor pode ter mais de um grupo.
3. No formulário de vínculo, selecione o perfil central, os setores atendidos e as entidades explícitas; mantenha o vínculo ativo e salve.
4. Confira o cadastro na tabela. Edição e exclusão conferem a revisão atual do documento para impedir sobrescrita por uma aba antiga. A exclusão exige confirmação; retire o setor dos vínculos antes de excluí-lo.
5. Categorias ITIL foram retiradas da configuração e da elegibilidade. Defina o escopo pelos perfis, entidades e atribuições descritos acima; não há lista de categorias a preencher.

O mapa não concede READ ou UPDATE: ele apenas limita o alcance de um perfil que já tenha supervisão nativa. Grupos e entidades permanecem pareados por setor para não cruzar permissões. Selecione explicitamente subgrupos e entidades filhas necessários. A seleção nativa de entidades também precisa incluí-los.

## Exemplos

| Capacidade do perfil ativo | Mapa | Resultado |
| --- | --- | --- |
| Técnico Rede: READ | Nenhum vínculo necessário | Somente chamados atribuídos ao técnico conectado |
| Gestor Rede: UPDATE | Setor Rede nas entidades selecionadas | Chamados dos grupos responsáveis desse setor, mesmo com outro técnico atribuído |
| Gestor Saúde: UPDATE | Setor Suporte Saúde nas entidades selecionadas | Somente os chamados desse setor no alcance nativo |
| Perfil sem direito de operar chamados | Participação em qualquer grupo | Sem acesso à fila |

Dois usuários com o mesmo perfil ativo compartilham suas capacidades e o mapa desse perfil. Para administrar setores diferentes, use perfis distintos ou contextos de entidade que os distingam. A atribuição individual continua separando a fila dos técnicos.

## Migração de uma configuração anterior

Documentos de visibilidade versão 1 não são interpretados como permissões atuais. O superadministrador vê uma prévia e confirma a atualização. A migração preserva o documento anterior em backup, todos os setores válidos e somente os vínculos administrativos cuja origem já era perfil. Concessões por usuário, grupo e regras técnicas antigas não se transformam em direitos de perfil.

Depois da confirmação, configure os direitos na matriz nativa. Se o documento não tiver estrutura recuperável, a recuperação explícita preserva o original e reinicia o mapa vazio. A recuperação não apaga uma política atual válida.

## Revisão e limites

Fila, URL direta, GET/POST, visão geral, histórico, pendências e auditoria revalidam o mesmo alcance no servidor. Histórico inclui solucionados e fechados; lixeira não aparece. Vínculo de rede ausente/ambíguo ou origem sem aprovação impedem importação e apresentam o motivo. A categoria do chamado não limita sua importação.

Troca de perfil, direitos, entidades ou mapa invalida o resumo observado. A entidade ativa é distinta da entidade do chamado: abrir um chamado de entidade filha autorizada não invalida seu resumo por si só. Uma troca real de contexto observada torna o desafio anterior inutilizável.

O cadastro não cria perfis/grupos nem altera atribuições. A confirmação registra somente revisão local; não grava no AD e não fecha chamados. As suítes locais usam dublês. Homologação no GLPI real continua necessária.

## Lotes independentes — versão 0.8.0

Na aba ADManagement do perfil, o direito adicional **Lotes independentes de chamados → Revisar e executar renovação/bloqueio em lotes** usa a chave nativa `plugin_admanagement_lotes` com UPDATE. Exige também o acesso operacional existente ao plugin. A instalação registra a chave com zero; nenhum perfil recebe a capacidade automaticamente, inclusive o perfil Super-Admin.

Esse direito permite operar a planilha independentemente de chamados. A autoria e a entidade ativa ficam fixadas no lote; trocar o contexto invalida confirmações. A entidade registra o contexto do operador, não restringe os usuários AD por correspondência automática. Homônimos nos dois domínios bloqueiam cada transação e não há seleção manual para contornar esse impedimento.

Os modelos `Lote` e `ExecucaoDoDiretorio` herdam `CommonDBTM`, mas não oferecem CRUD genérico: inclusão e transições passam pelos fluxos protegidos da ferramenta. Resultados de lote são acessíveis somente ao operador na entidade correspondente.
