# Gestão corporativa — etapa 01

Subplugin interno do Kopere Dashboard, GPL v3 ou posterior. Componente `koperedashboard_corporate`.
Requer Moodle 4.5 LTS e Kopere Dashboard build 2026120800 ou superior.
A instalação utiliza o upgrade nativo, sem alteração da versão do plugin principal.
Na etapa 01 não havia operações de escrita. A etapa 02 adiciona operações de empresas e configuração nativa de campos complementares. Não há atribuições automáticas de papéis, cobranças ou tarefas agendadas.

## Dados e autorização

- `koperedashboard_corp_company`: dados institucionais, identificador interno único e referência opcional e única à coorte.
- `koperedashboard_corp_member`: vínculo único entre empresa e usuário, situação e datas.
- `koperedashboard_corp_grant`: autorização única por empresa, usuário e operação, independente do vínculo de colaborador. A etapa 01 reconhecia `view`; a etapa 02 acrescenta `managecompanies`.

Status 1 representa ativo e 0 inativo. As chaves XMLDB descrevem relacionamentos; a validação no serviço continua obrigatória porque o Moodle não impõe todas as chaves estrangeiras em todos os bancos.

A capability de sistema `koperedashboard/corporate:view` permite entrada. O acesso delegado exige adicionalmente empresa e autorização `view` ativas. `manageall` junto com `view` permite leitura corporativa global, inclusive empresas inativas, respeitando a exceção nativa do administrador do site. Nenhuma capability global do Dashboard é atribuída. Revogação e suspensão são verificadas a cada acesso. Operações desconhecidas são negadas. Os repositórios são internos; as futuras operações devem verificar empresa e recurso, limitar consultas por empresa e revalidar antes de escrever.

Vínculo de colaborador não concede autorização administrativa. Coortes e grupos serão projeções nativas, não fronteiras de segurança. Não há duplicação de informações acadêmicas; cursos compartilhados não possuem históricos acadêmicos separados por empresa.

Os campos de contato estão reservados a informações institucionais nesta etapa, sem interface de entrada. Antes de permitir contatos pessoais ou dados de empresário individual na etapa 02, definir vínculo de titular, retenção e exclusão, ampliando a Privacy API. O provider atual exporta e remove vínculos e autorizações pessoais no contexto de sistema aprovado, sem excluir contas Moodle. Futuras sincronizações com coortes e grupos devem ampliar esses fluxos.

O módulo utiliza menu e layout do Dashboard, sem KPI global. A pesquisa de auditoria central não possui escopo empresarial e não deve ser exposta a gestores. Auditoria empresarial, arquivos, eventos, serviços e transações serão introduzidos apenas nas etapas autorizadas. O layout existente contém URL externa de logotipo; o subplugin não adiciona dependência externa.

## Validação

Executar PHPUnit Moodle para o componente e o validador oficial em modo check. A CI existente contém versões anteriores ao requisito mínimo deste subplugin; não modificar o plugin principal ou workflows sem autorização separada.

## Etapa 02
Cadastro, edição, pesquisa paginada, logotipo raster protegido, campos complementares nativos e eventos. Somente administradores corporativos globais com managecompanies podem criar ou alterar situação. Edição delegada exige capabilities e autorizações explícitas. Contactuserid vincula os dados pessoais de contato e fiscais a um usuário Moodle para exportação e exclusão; nome e identificador interno devem identificar a organização e campos complementares não devem conter dados pessoais. A identificação fiscal é internacional, sem restrição exclusiva ao CNPJ. Alterar situação não modifica contas ou matrículas. Configuração de campos limitada ao administrador global e sem arquivos incorporados. A matriz CI original inclui versões não suportadas; workflows preservados.

Gestores delegados não alteram identificadores internos nem vínculos de titular de contato. O histórico recente é restrito aos administradores corporativos globais e não registra valores pessoais.

## Etapa 03 — Delegação de gestores
Atribua previamente as capabilities corporativas nativas pelos mecanismos do Moodle antes de conceder view, managecompanies ou managemanagers por empresa. Nenhum papel é atribuído automaticamente. Administradores corporativos globais com managemanagers pesquisam usuários elegíveis; gestores delegados pesquisam somente colaboradores ativos ou usuários com autorizações existentes na empresa. Somente administradores globais podem delegar managemanagers. São bloqueados edição de si mesmo, administradores do site como alvo, administradores globais como alvo de delegados e alvos com autorizações superiores. Seleção vazia revoga as autorizações suportadas, preservando registros inativos. O lock companies serializa alterações de autorizações e situação empresarial. Eventos nativos usam relateduserid; a auditoria central referencia o registro de autorização sem repetir o ID do titular. A Privacy API exporta e remove autorizações ativas e revogadas; retenção de logs nativos e auditoria central permanece independente. Nenhuma conta, matrícula ou associação de colaborador é alterada.

## Etapa 04 — Colaboradores e coortes
Manageusers controla vínculos empresariais. Administradores corporativos globais associam contas existentes; criação manual exige também moodle/user:create. Gestores delegados operam somente sobre vínculos existentes da empresa. Nenhum papel ou suspensão de conta é alterado. Contas novas utilizam recuperação de senha Moodle, sem envio de senha. Coortes dedicadas invisíveis são identificadas pelo componente e ID empresarial; coortes externas jamais são adotadas. Qualquer instância de matrícula por coorte bloqueia alterações que modifiquem a projeção. Reconciliação adiciona vínculos ativos ausentes, informa vínculos externos e coortes excluídas, sem remover inclusões externas automaticamente. Referências excluídas ou conflitantes exigem tratamento administrativo. CSV UTF-8 separado por vírgula, cabeçalhos username,firstname,lastname,email, até 100 linhas/256 KiB; prévia vinculada à sessão, empresa e usuário por 10 minutos, confirmação atômica, somente administração global. Convites para contas existentes, segredo de 256 bits enviado pelo e-mail nativo, não gravado no histórico de mensagens; somente hash no banco, vínculo ao usuário, uso único por sete dias, até 20 por empresa/hora. Gestores delegados não convidam contas externas ao escopo. Privacidade contempla metadados de convite, sem exportar hashes, e exclui registros de convite quando solicitado; coortes e contas nativas permanecem sob a Privacy API do core. Não há limpeza automática de convites expirados nem tarefa agendada; reconciliação manual. Alterações externas em instâncias de matrícula não compartilham o lock e devem ser coordenadas administrativamente.

## Etapa 05 — Catálogo de cursos
A relação empresa/curso é única e reversível. Administradores corporativos globais com managecatalog pesquisam e associam cursos nativos; gestores delegados alteram somente vínculos existentes, e todos os atores devem respeitar a visibilidade nativa de cursos e categorias. O curso do site é excluído. Apenas informações cadastrais são exibidas, sem conceder acesso acadêmico ou matrícula. Pesquisa por nome, nome breve e categoria, filtros por categoria/situação e 25 resultados visíveis por página. A contagem ocorre após verificar permissões nativas; catálogos extensos podem exigir varredura dos registros correspondentes e devem ser medidos antes da produção. Alterações individuais e em lote por página usam formulários Moodle, lock companies e uma transação. A tabela não contém identificadores pessoais; dados de autoria da auditoria seguem a retenção existente. Cursos excluídos são omitidos pela junção, sem remoção automática dos vínculos históricos. Desativar vínculo de colaborador revoga convites pendentes dessa empresa/conta. Não são criadas licenças, turmas ou matrículas.
