# Configuração do Active Directory no painel

Abra **ADManagement → Configurações → Conexões com o Active Directory** como superadministrador. Use **Adicionar domínio** para cadastrar cada conexão. Após salvar, a lista mostra o protocolo, o modo e os botões de edição e teste de cada domínio.

1. Preencha nome, servidor DNS e a Base DN da raiz de cada domínio.
2. Escolha **LDAPS** (normalmente porta 636) ou **LDAP + StartTLS** (normalmente porta 389). Deixe a porta em branco para usar o padrão ou informe a porta do servidor. StartTLS começa na porta LDAP e exige a negociação de TLS antes de enviar a credencial. [Microsoft Learn](https://learn.microsoft.com/en-us/windows-server/identity/ad-ds/ldap-channel-binding)
3. Em **Origem da credencial**, indique a conta de serviço existente e a senha ou as referências por variáveis de ambiente. Escolha **Leitura e escrita após confirmação** para domínios nos quais a conta tenha as permissões delegadas de alteração. O GLPI usa as permissões que a conta já possui no AD.
4. Em **Atributos LDAP para consultar CPF**, liste os nomes LDAP dos campos usados naquele domínio, um por linha ou separados por vírgulas. Configure um atributo de gravação dedicado se a renovação precisar preencher o CPF ausente em todas as fontes. Um atributo de gravação também é consultado.
5. Cole a CA pública em PEM quando a cadeia de confiança ainda precisar ser provisionada no cliente LDAP. Salve e use **Testar conexão e leitura**. O teste faz bind, lê OUs e, quando há atributos de CPF configurados, confere seus nomes no esquema. A delegação de escrita precisa ser homologada separadamente.

A senha fica no mecanismo nativo `Config`/`GLPIKey`, declarada em `Hooks::SECURED_CONFIGS`: o banco recebe texto criptografado, o histórico nativo mascara esse documento e a rotação de chave do GLPI reconhece o segredo. Preserve a chave de segurança do GLPI junto aos procedimentos de backup/restauração. Nenhum arquivo de senha é gerado.

Ao editar, o campo de senha fica vazio. Vazio conserva a credencial somente para a mesma conta já salva; trocar a conta exige fornecer nova senha. Caso a reautenticação administrativa expire durante o preenchimento, a senha é descartada antes de o GLPI guardar os dados do POST para repetição. Após reautenticar, o administrador precisa digitá-la novamente; o replay não salva silenciosamente uma configuração diferente.

**Somente leitura** permite consultas e impede o envio de alterações. **Leitura e escrita após confirmação** permite as operações que o plugin já executa, com revisão, confirmação do técnico e delegação no AD. A criação de contas e a edição geral de perfil continuam pendentes.

Disponibilidade de login, duplicidades e preparação de operações exigem ao menos dois domínios distintos e cobertura de todas as conexões cadastradas. O leitor confirma a raiz do domínio no servidor. A disponibilidade de login considera todos os objetos que usam `sAMAccountName`. Se uma consulta ou a verificação do esquema falhar, a cobertura fica incompleta.

A verificação de identidade usa o CPF como documento. Ela lê CPFs com ou sem máscara, inclusive valores de atributos alternativos e multivalorados. Valores válidos contraditórios na mesma conta impedem a identificação. Nome e login continuam como sinais de possível duplicidade. A matrícula permanece disponível nos dados do formulário de origem.

Cadastros da versão anterior continuam lendo o atributo de CPF já configurado e o campo Escritório. Ao editar, a lista inicial mostra essas fontes para conferência. Antes de mudar a configuração LDAP, reconcilie tentativas pendentes que dependam da conexão original.

Candidatos de login respeitam o limite de compatibilidade de 20 caracteres do sAMAccountName, sem truncamento nem alteração da ordem aprovada. Se nenhum candidato seguro couber ou estiver disponível, o técnico precisa informar outra composição e submetê-la às mesmas verificações.

Na revisão do chamado, **Suas tentativas neste chamado** recupera as últimas 20 tentativas duráveis do próprio técnico e entidade, mesmo sem rascunho. **Conferir resultado por leitura** não renova nem bloqueia novamente. O chamado ainda precisa estar acessível no escopo operacional; esta recuperação não amplia acesso nem finaliza chamados. Falha no arquivo complementar de auditoria conserva o resultado e sinaliza a pendência na sessão, sem autorizar repetição do AD.

O laboratório foi validado em GLPI 12.0.1/PHP 8.3.36. No domínio primário houve TLS e RootDSE reais; a autenticação com a conta do usuário ainda depende de seu preenchimento no painel. O servidor secundário informado na consulta autorizada ao DocGov não concluiu LDAPS/STARTTLS; nenhum parâmetro de segurança foi reduzido. Dados internos dos servidores e evidências locais ficam fora deste documento distribuível.
