# ADManagement 0.8.16

Plugin para GLPI que integra a gestão de contas e acessos do Active Directory aos chamados. A equipe pode revisar solicitações, confirmar operações no diretório e acompanhar o histórico pelo GLPI.

[Funcionalidades](#funcionalidades) · [Instalação e configuração](#instalação-e-configuração) · [Arquitetura](#documentação-da-arquitetura)

## Notas de versão

A aba **Permissões** reúne as concessões por usuário, grupo ou perfil para as abas, as operações por chamado e as configurações. O Super-Admin com direito nativo de configurar o GLPI administra a aba. Em cada função operacional, é possível manter os direitos existentes ou restringir o acesso às concessões cadastradas. A concessão usa o usuário autenticado, os grupos atuais do GLPI e o perfil ativo.

A aba **Renova 2 dias**, ao lado de **Histórico**, permite localizar contas do Active Directory por nome ou login e renovar por **2 dias úteis** antes da abertura do chamado. O Super-Admin nativo tem acesso automático. As autorizações anteriores de usuários, grupos e perfis aparecem em **Permissões → Renova 2 dias**.

O técnico revisa o domínio, o login e a nova validade antes de confirmar. O prazo termina à meia-noite após o segundo dia útil seguinte à liberação, no horário de Brasília. Fins de semana são pulados, assim como dias sem expediente e feriados cadastrados no calendário da entidade. Sem calendário, o cálculo considera segunda a sexta.

A fila **Chamados pendentes** mostra somente chamados vinculados como serviço de rede no FormManager. O vínculo é conferido antes da paginação.

A versão 0.8.11 corrige a exibição da seção de conexões LDAP em navegadores com filtros de anúncios.

Cada domínio tem uma conexão própria, com escolha entre LDAPS e LDAP + StartTLS e entre leitura e operações de escrita confirmadas. O plugin procura CPF em todos os atributos configurados para cada domínio. A verificação cruza todos os domínios cadastrados e usa nome, login e CPF como critérios de possíveis duplicidades. Veja a [configuração do Active Directory](documentacao/CONFIGURACAO_LDAP.md).

A entrega 0.8.9 melhora somente a correspondência da pesquisa de pastas, conservando a apresentação e o fluxo de confirmação. O localizador aceita caminhos completos, caixa/acentos, espaços/hífens/sublinhados, palavras em outra ordem, conectivos omitidos e singular/plural simples. Cada palavra significativa continua sendo conferida nos nomes reais retornados do AD; referências equivalentes compartilham a consulta sem misturar permissões ou escolhas. Veja os [exemplos e limites da pesquisa](documentacao/PESQUISA_TOLERANTE_2026-11-19.md).

A entrega 0.8.8 aceita **SOLICITAR ACESSO À PASTA DE REDE**. Limpa cada caminho preservando unidade e subpastas: `UBS-Vila-Exemplo$ (\\SERVIDOR-EXEMPLO) (T) > Formularios` gera `UBS Vila Exemplo Formularios`. O localizador consulta grupos G-ADM- reais, preserva LEITURA/ESCRITA por referência e exige seleção e conferência pelo técnico. A prévia identifica a conta nos dois domínios e mostra grupos já associados e grupos a incluir. A confirmação acrescenta somente os membros ausentes, conserva as demais propriedades, registra resultados por grupo e permite reconciliação sem novo envio. A atualização também remove o impedimento de chamado compartilhado entre serviços. Veja a [definição e validação do acesso a pastas](documentacao/ACESSO_PASTAS_2026-11-19.md).

A entrega 0.8.7 acompanha o tema nativo do GLPI. `Html::header()` já carrega o tema escolhido; foram retiradas as cores fixas que o sobrescreviam no plugin. Campos e botões usam seus estilos nativos, e o layout específico consulta diretamente as variáveis de cor do GLPI. Veja a [correção do tema](documentacao/CORRECAO_TEMA_NATIVO_2026-11-18.md).

A entrega 0.8.6 corrige a recuperação das tentativas no AD: resultado externo não sofre rollback por falha da auditoria complementar, reconciliação exige atualização confirmada no banco e tentativas próprias podem ser recuperadas sem rascunho. A disponibilidade de login exige os dois domínios distintos, considera outros principais além de usuários e limita candidatos a 20 caracteres sem truncar nomes. Veja a [revisão e limpeza](documentacao/REVISAO_E_LIMPEZA_2026-11-18.md).

A entrega 0.8.5 retira a configuração e o bloqueio por categorias ITIL. Documentos antigos são preservados no banco e ignorados. Veja a [decisão e os critérios de aceite](documentacao/INCREMENTO_4_RETIRADA_ITIL_2026-11-18.md).

A prévia de **Ver dados da solicitação** mostra a apresentação original registrada no chamado, com os cartões e o trâmite produzidos pelo formmanager, seguida de **Importar e continuar**. Os dados atuais ficam em consulta complementar recolhível; a importação continua usando o registro atual e a elegibilidade revalidada. Conteúdo sem apresentação original recebe aviso, sem inventar aprovação. Veja o [incremento da prévia original](documentacao/INCREMENTO_3_PREVIA_ORIGINAL_2026-11-18.md).

Ferramenta PHP para técnicos do GLPI revisarem solicitações reais de criação, renovação e bloqueio de contas de rede. Esta versão incorpora as decisões do projeto **Pluguin Glpi Estagiario Ad**, com as correções posteriores que eliminaram dados simulados.

A entrega 0.8.3 exige vínculo reconhecido para criar ou renovar: estagiário (6 meses), contratado e comissionado (1 ano), efetivo (conta nunca expira). A validade não aceita data livre. Renovação preserva a janela de 90 dias; exceções exigem revisão manual. A consulta agora lê todas as colunas reais do formulário e as apresenta antes e depois de importar, sem copiá-las integralmente para sessão, POST ou auditoria. Campos de credenciais ficam protegidos. Veja os [critérios e a validação deste incremento](documentacao/INCREMENTO_2_VINCULO_FORMULARIO_E_LDAPS_2026-11-18.md).

A fila conserva etiqueta/descrição do serviço e a sugestão `generico.bat` somente quando a origem confirma que nenhuma pasta foi solicitada. Categorias ITIL não limitam a fila ou a importação. A migração da supervisão para a marcação nativa de gerente de grupo, a auditoria ampliada, a criação efetiva da conta, a alteração do perfil AD e as frases de finalização continuam em incrementos posteriores. A conexão real exige CA confiável e credencial provisionada; RootDSE anônimo não comprova leitura autenticada de usuários.

## Funcionalidades

- Fila por papel: Super-Admin, administrador de setor ou técnico; direitos nativos exclusivamente pelo perfil ativo. Categoria ITIL não participa da configuração, da fila nem da importação; os limites de acesso e elegibilidade permanecem.
- Visão geral, histórico, pendências e ID direto respeitam o mesmo setor/atribuição; histórico inclui solucionados e fechados.
- Importação somente de chamado de rede existente, vinculado sem ambiguidade ao formulário corrente aprovado (status 3).
- Correções locais, nome social, candidatos de login na ordem aprovada e entrada manual.
- Domínio e OU selecionados manualmente em árvore real com busca; todas as OUs do domínio permitidas.
- Setor e Scripts manuais; referências de pastas importadas, busca por trecho de grupos G-ADM- e entrada manual não verificada.
- Consultas AD de disponibilidade, OUs, grupos e identidade. Renovação e bloqueio possuem executores explícitos, prévia, reserva e confirmação por releitura.
- Aba Lotes: XLSX/CSV com CPF, nome e objetivo; vínculo obrigatório para renovar. Lotes independentes de chamados, com permissão nativa adicional.
- Busca em todos os domínios cadastrados e bloqueio da transação se houver mais de uma conta com o mesmo nome, mesmo que o CPF diferencie as contas.
- Resumo com prazo, desafio consumível e invalidação por correção, cancelamento ou mudança observada da origem, acesso e configuração.
- Auditoria mínima privada e políticas duráveis de posse, repetição e resultados independentes AD/GLPI.

**Salvar revisão não executa AD.** Renovação e bloqueio exigem consultar todos os domínios cadastrados, preparar a prévia e confirmar os efeitos explicitamente. Contrato recebe +1 ano; estagiário, +6 meses; conta vencida ou a até 90 dias do vencimento. Conta desativada não é reativada. A renovação preserva o CPF encontrado em qualquer fonte consultada. O preenchimento é proposto quando todas as fontes estão vazias e o domínio tem um atributo dedicado de gravação.

A criação permanece em revisão: sua matriz completa de atributos e o executor não foram liberados nesta ampliação. Guardar uma seleção de grupos não executa alterações; o serviço de acesso a pastas exige sua própria prévia e confirmação para acrescentar membros. ACLs não são modificadas. A transição final do chamado (solucionar ou fechar) continua pendente e não é executada automaticamente.

## Instalação e configuração

Alvo desta entrega: **GLPI 12.0.0 e 12.0.1**, com PHP **8.3 de 64 bits**, JSON, mbstring e intl. LDAP é necessário para consultas/escritas; ZIP e PhpSpreadsheet são necessários para XLSX. O requisito PHP declarado é >=8.3 e <9.0; a validação foi executada em **PHP 8.3.36 CLI e web**, com MariaDB 10.11.19. Outras releases do GLPI e sufixos de desenvolvimento são recusados até nova verificação. Esta entrega não modifica a instalação do GLPI nem o PHP global. Consulte a [correção de compatibilidade com 12.0.0](documentacao/CORRECAO_GLPI1200_2026-11-12.md), que complementa o [relatório anterior de compatibilidade](documentacao/HOMOLOGACAO_GLPI12_PHP83.md).

1. Coloque a pasta `admanagement` em `plugins/` ou `marketplace/` da instalação GLPI.
2. Instale ou atualize para 0.8.16 pela administração nativa. O hook registra os direitos nativos sem concedê-los e usa `Migration` para criar as tabelas próprias, incluindo a de permissões por função. Ao substituir os arquivos, preserve a configuração no banco e os dados privados em `GLPI_VAR_DIR/_plugins/admanagement`. Guarde cópias antigas fora de `plugins/` e `marketplace/`.
3. O superadministrador nativo com `config/UPDATE` configura o plugin. Em **Administração → Perfis → ADManagement**, marque **Operar atribuições pessoais (READ)** para técnicos ou **Supervisionar setores vinculados (UPDATE)** para administradores de setor. Em **ADManagement → Configurações**, cadastre setores com grupos responsáveis atribuídos e entidades explícitas e vincule os perfis supervisores. Supervisão prevalece sobre operação pessoal e exige um mapa válido. Técnicos não precisam de vínculo setorial para acessar suas atribuições. Um documento antigo exige migração confirmada, com backup, sem converter concessões por usuário/grupo nem atribuir direitos nativos. Veja o [passo a passo](documentacao/CONFIGURACAO_DE_ACESSO.md).
4. Confira a existência e os metadados de `glpi_plugin_formmanager_forms_atual`. A origem é lida pelo adaptador próprio, sem carregar código ou alterar registros do formmanager.
5. Em **ADManagement → Configurações → Conexões com o Active Directory**, use **Adicionar domínio** para cada servidor. Informe a raiz do domínio, a conta de serviço, os atributos LDAP que podem guardar CPF e o protocolo. Use **Leitura e escrita após confirmação** nos domínios em que a conta tiver delegação para as operações. **Testar conexão e leitura** confere a autenticação, a leitura de OUs e a existência dos atributos no esquema. Veja o [guia da conexão](documentacao/CONFIGURACAO_LDAP.md).
6. Para lotes independentes, conceda **Revisar e executar renovação/bloqueio em lotes** na aba ADManagement do perfil, além do acesso operacional existente. Nenhum perfil recebe esse direito automaticamente.
7. Garanta acesso privado e gravável, pelo usuário do PHP, a `GLPI_VAR_DIR/_plugins/admanagement`. A auditoria usa arquivos mínimos com lock e substituição atômica. Falha de gravação reverte o rascunho da ação; corrupção bloqueia a continuidade e preserva o arquivo para conferência. Rascunhos em sessão são temporários.
8. Abra **ADManagement → Permissões** e selecione a função. A lista permite conferir e revogar concessões por usuário, grupo ou perfil. Para operar um serviço por chamado, autorize também **Solicitações**. Editar conexões e credenciais LDAP exige o direito nativo de configuração do GLPI. A autorização **Testar conexões LDAP** permite validar conexões salvas separadamente.

Nenhuma conexão de rede é feita ao salvar configuração. As consultas LDAP ocorrem somente por comando explícito do técnico. Senhas não são copiadas para configuração ou histórico.

O GLPI 12 pode pedir que o administrador confirme sua identidade ao entrar em **Configurações**. A ferramenta utiliza a reautenticação nativa antes de consultar grupos e perfis sensíveis. Isso não concede permissões nem cria outra aprovação de solicitações.

As entradas PHP são executadas pelo kernel nativo, sem incluir o carregamento legado `inc/includes.php`. Os formulários mantêm `Html::closeForm()` e utilizam a proteção CSRF do GLPI 12 por cabeçalhos de origem; não exigem o token oculto das versões anteriores.

## Verificação

Execute as verificações da renovação e do controle de acesso com PHP 8.3 na raiz do projeto.

```sh
php tests/prorrogacao_temporaria.php
php tests/permissoes_por_funcao.php
```

Os dois testes usam dados simulados e estão disponíveis também pelo Composer. O conjunto anterior em `tests/run.ps1` ainda precisa de ajustes para contratos que mudaram desde a 0.8.1, como a retirada do filtro por categoria ITIL e a nova assinatura da consulta da fila. Para verificar XLSX com a suíte de planilhas, defina `ADMANAGEMENT_AUTOLOAD_GLPI` para o `vendor/autoload.php` do GLPI.

## Uso dos novos serviços

1. Importe um chamado aprovado: o serviço vem do campo `tipo_servico_rede`, sem troca livre de operação.
2. Salve correções. Use **Buscar grupos** no bloco de pastas; selecione objetos encontrados no AD ou mantenha referência manual identificada como não verificada.
3. Em renovação/bloqueio, clique **Consultar e preparar**, confira a conta e confirme os efeitos. Mais de um nome correspondente impede o envio.
4. Em **Lotes**, importe, consulte, selecione linhas prontas e confirme. **Executar próxima linha confirmada** processa uma linha por POST. Recarregar a página não executa o lote.
5. Resultados parciais/incertos oferecem conferência por leitura, sem reenviar a operação. Sucesso comprovado nunca é repetido para a mesma necessidade.

## Documentação da arquitetura

- [Mapa mental interativo](documentacao/MAPA_MENTAL.html) — abra no navegador e explore as responsabilidades e os arquivos.
- [Diagrama UML de classes](documentacao/UML_CLASSES.html) — atributos, métodos e dependências das 31 classes próprias.
- [Estrutura e arquitetura do código](documentacao/ESTRUTURA_E_ARQUITETURA.md) — pastas, entradas, fluxos, armazenamento e limites atuais.
- [Configuração de acesso por perfil](documentacao/CONFIGURACAO_DE_ACESSO.md).
- [Compatibilidade GLPI 12 e PHP 8.3](documentacao/HOMOLOGACAO_GLPI12_PHP83.md) — alterações, fontes oficiais, ensaios nativos e pendências do servidor.
- [Índice da documentação](documentacao/README.md).

## Comentários e manutenção

O código próprio utiliza nomes em português brasileiro. Classes e funções têm comentários de responsabilidade; cada condição, ramo alternativo e laço tem sua finalidade explicada. O PHP tem uma linha em branco entre cada linha de código, com assinaturas, listas e expressões extensas distribuídas em múltiplas linhas. Comentários permanecem agrupados, e o conteúdo literal de strings, HTML e CSS é preservado. A classe de menu é `MenuDaFerramenta`.

Nomes exigidos pelo GLPI/PHP, como `getMenuContent`, hooks e métodos dos modelos nativos, permanecem estáveis e são explicados nos comentários. O [guia da arquitetura](documentacao/ESTRUTURA_E_ARQUITETURA.md) apresenta o roteiro de leitura e manutenção. A suíte `documentacao` verifica a cobertura de comentários em todo o PHP, inclusive callbacks, templates e testes.

- [Ampliação de serviços, pastas e lotes: entrega e limites](documentacao/ENTREGA_SERVICOS_PASTAS_E_LOTES_2026-11-12.md).
