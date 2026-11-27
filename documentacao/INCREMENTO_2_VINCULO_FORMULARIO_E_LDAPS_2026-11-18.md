# Vínculo obrigatório, formulário completo e LDAPS — plano e critérios de aceite

**Objetivo:** exigir vínculo conhecido para criação e renovação, ler todos os campos reais da origem e preparar a conexão real de consulta do AD no laboratório GLPI 12.0.1/PHP 8.3.36.

**Decisões confirmadas:** estagiário: seis meses; contratado: um ano; comissionado: um ano; efetivo: conta sem expiração. A validade pertence ao vínculo e não admite data livre. Renovação mantém a janela inclusiva de noventa dias; contas desativadas não são reativadas. Conforme resposta de 18/11, exceções exigem revisão manual, sem autorização de conversão automática: vínculo temporário com conta sem expiração e efetivo com vencimento fora da janela.

**Limites:** execução de criação continua indisponível neste incremento. Nenhuma escrita no AD será realizada nos testes reais. Não alterar o formmanager original, credenciais, direitos nativos, grupos de visibilidade ou servidor remoto.

## Trabalho

**Precisão posterior do usuário:** a conexão deve ser configurável dentro do plugin. Substituir a necessidade do terminal por formulário administrativo: domínio/servidor/porta/Base DN, credencial protegida pelo GLPI, CA PEM opcional e teste explícito somente de leitura. Manter suporte às referências de ambiente existentes. Senha em branco conserva a credencial somente quando o login não mudar; nunca devolvê-la em HTML, logs ou auditoria. O modo inicial é somente leitura; salvar não faz bind nem altera AD. A exceção de TLS do domínio Saúde continua impedida, sem opção de ignorar certificado.

**Arquivos deste complemento:** `CredencialDoDiretorio.php` (segredo no mecanismo nativo `Config`/`GLPIKey` e `Hooks::SECURED_CONFIGS`), `ConfiguracaoDoDiretorio.php` (parâmetros/validação), `ConexaoLdap.php` (resolução transitória e CA), `ApresentacaoDaConfiguracao.php` e `front/config.php` (edição e teste de leitura), `OperadorDoDiretorio.php`/`EscritorLdap.php` (respeitar modo somente leitura). Não criar tabelas de credenciais nem criptografia própria.

- [x] `PoliticaDeRenovacao.php`: centralizar os quatro vínculos e o cálculo de criação/renovação; testar calendário, sentinelas e exceções.
- [x] `RevisorDaOperacao.php`, `OperadorDoDiretorio.php`, `FormularioDaSolicitacao.php` e apresentação de lotes: exigir vínculo reconhecido antes da preparação; substituir validade livre pela regra derivada. Bloqueio não exige vínculo.
- [x] `LeitorDoFormmanager.php`: projetar explicitamente todas as colunas obtidas pelos metadados nativos, sem escrever na origem; normalizar nomes de campos, incluindo CPF maiúsculo. Preservar checagem de vínculo e entidade.
- [x] `FormularioDaSolicitacao.php` e entrada de revisão: mostrar todos os campos existentes em seção de consulta, com valores escapados, nulos/vazios distintos e sem transportar o cadastro inteiro em POST, rascunho ou auditoria. Campos com nome de credencial ficam protegidos.
- [x] Testar regressões e fluxo HTTP no GLPI local real. Registrar os limites de cobertura.
- [x] Conferir LDAPS usando o servidor efetivamente cadastrado, CA validada e adaptador PHP real. Preparar inicialização web; se faltarem credenciais, registrar autenticação pendente sem confundir RootDSE anônimo com consulta autenticada.

## Aceite verificável

1. Vínculo vazio/desconhecido impede a preparação da renovação antes de consultar o AD e aparece como pendência na criação. Alterar um POST de validade não substitui a política.
2. Os quatro vínculos geram somente seus prazos autorizados; nunca expira se refere a `accountExpires`, não à senha.
3. Vencida usa o instante da preparação; ainda válida usa o vencimento atual. Calendário limita o dia ao último dia válido do mês. Exceções retornam revisão manual, sem prévia executável.
4. Todo campo existente do formulário vinculado aparece na consulta, inclusive campos antes não previstos. Origem ambígua ou de outra entidade não revela um cadastro arbitrário. HTML e JSON são texto, não execução.
5. A origem completa não é copiada para auditoria, planilhas de evidência, POST ou sessão de revisão. CPF e outros dados pessoais não aparecem em evidências dos testes.
6. Conexão real só é anunciada como autenticada depois de bind e leitura pelo leitor do produto. Falta de conta, segundo domínio ou atributos é declarada, sem simulação.

## Evidência oficial consultada

| Questão | Fonte e revisão | Conclusão / alcance |
|---|---|---|
| Metadados e leitura do banco | [DBmysql, GLPI 12.0.1, commit 7edb847](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/DBmysql.php) — `listFields`, `request` | Observada no código oficial: reutilizar a conexão e os critérios nativos para leitura; nenhuma escrita direta em tabelas GLPI. Confiança alta para esta versão; não certifica o servidor remoto. |
| Conta sem expiração | [Microsoft — accountExpires](https://learn.microsoft.com/en-us/windows/win32/adschema/a-accountexpires) | Documentada: `0` e `9223372036854775807` significam conta sem expiração. Confiança alta. Os prazos por vínculo são regra do projeto, não regra fornecida pelo AD. |
| Credencial protegida | [Config](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/Config.php), [GLPIKey](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/GLPIKey.php), [Hooks](https://github.com/glpi-project/glpi/blob/7edb847cceb7ebf950171f6ab031aea8b95e45b1/src/Glpi/Plugin/Hooks.php) — GLPI 12.0.1 | Observada no código e confirmada no banco local: `Config::setConfigurationValues` cifra valores declarados em `SECURED_CONFIGS`, contexto `plugin:admanagement`; `getConfigurationValues` devolve a cifra, decifrada explicitamente pelo adaptador de credenciais. Histórico mascara esse documento. O registro participa da rotação nativa; não foi executada uma rotação da chave real do laboratório. Confiança alta para esses caminhos; símbolos também encontrados no código local oficial 12.0.0, sem nova homologação funcional dessa versão neste incremento. |

Pesquisa explícita com `glpi-official-docs-research`, em 18/11/2026. Nenhum teste oficial novo de GLPI foi executado; a integração foi validada somente no laboratório local descrito abaixo.

## Resultado de validação

- GLPI local 12.0.1, PHP web/CLI 8.3.36: plugin 0.8.3 atualizado pelo ciclo nativo; nenhuma concessão automática de direitos.
- Consulta nativa do banco: quatro origens verificadas, todas as 74 colunas existentes presentes. HTTP: quatro prévias com 74 campos, revisão completa e recusa 409 de renovação sem vínculo antes da consulta AD. Data livre não substitui a regra; nenhuma execução AD enviada.
- Regressão final: as 14 suítes passaram; 73 arquivos PHP e 1.570 declarações/controles com comentário conferidos. Os testes isolados usam adaptadores de teste, sem conexão AD.
- Cadastro administrativo HTTP real: credencial sintética transitória cifrada no banco, ausente do HTML e do histórico. Espaços da senha preservados; vazio conserva a mesma conta; mudança de conta sem senha e chave privada no campo CA recebem 400. Dados transitórios de teste foram restaurados.
- Reautenticação expirada em sessão descartável de teste: a senha foi removida antes do replay nativo e foi exigida nova digitação; não entrou no HTML da repetição. Nenhuma autorização foi ampliada.
- LDAPS real do domínio primário: certificado exigido e RootDSE confirmados. CA já conferida incluída no painel local, em modo somente leitura; cache da CA do painel também comprovou TLS e raiz pelo cliente LDAP PHP, sem depender do script PowerShell. Bind e consulta de usuários/OUs com a conta do usuário continuam pendentes de preenchimento pelo painel.
- Segundo domínio: parâmetros lidos na aba do DocGov mediante autorização do usuário. LDAPS não concluiu a negociação; STARTTLS retornou indisponibilidade. Não foi habilitado LDAP em claro nem ignorada a validação do certificado. Este domínio continua sem conexão TLS homologada.
- Evidências sanitizadas em `trabalho/validade-formulario-20261118/` no workspace local. Não contêm CPF, senha, cookies ou cadastro completo de pessoas. Códigos de teste usam apenas o banco de laboratório guardado e não pertencem ao plugin distribuído.

Limites: sem escrita real no AD; criação e alteração de perfil continuam sem executor; vínculo efetivo com exceção não ganha um botão de liberação manual; grupos nativos da fila, auditoria ampliada e frases de finalização permanecem nos incrementos próprios. Formmanager original e servidor remoto não foram alterados. Artefatos antigos de Downloads/GitHub não são automaticamente atualizados por esta implementação local.
