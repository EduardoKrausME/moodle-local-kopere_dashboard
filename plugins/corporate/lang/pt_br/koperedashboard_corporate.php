<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Corporate management language strings.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$string['acceptinvite'] = 'Aceitar convite';
$string['accessdenied'] = 'Você não possui acesso a este recurso corporativo.';
$string['accountsuspended'] = 'Conta suspensa';
$string['activate'] = 'Ativar';
$string['active'] = 'Ativa';
$string['address'] = 'Endereço';
$string['associatemember'] = 'Associar conta';
$string['cap_manageall'] = 'Gerenciar todas as empresas';
$string['cap_manageall_desc'] = 'Permite administração corporativa global, incluindo empresas inativas.';
$string['cap_managecatalog'] = 'Gerenciar catálogo empresarial';
$string['cap_managecatalog_desc'] = 'Gerenciar vínculos autorizados do catálogo de cursos sem matricular usuários.';
$string['cap_manageclasses'] = 'Gerenciar turmas corporativas';
$string['cap_manageclasses_desc'] = 'Gerenciar turmas das empresas autorizadas. Alterações de grupos também exigem a permissão nativa do curso.';
$string['cap_managecompanies'] = 'Gerenciar empresas';
$string['cap_managecompanies_desc'] = 'Cria empresas com acesso corporativo global ou edita empresas explicitamente autorizadas.';
$string['cap_managelicenses'] = 'Gerenciar licenças empresariais';
$string['cap_managelicenses_desc'] = 'Consultar lotes autorizados; somente administradores corporativos globais alteram condições contratuais.';
$string['cap_managemanagers'] = 'Gerenciar gestores empresariais';
$string['cap_managemanagers_desc'] = 'Delegar permissões corporativas disponíveis nas empresas autorizadas.';
$string['cap_manageusers'] = 'Gerenciar colaboradores';
$string['cap_manageusers_desc'] = 'Gerenciar vínculos empresariais e projeções em coortes próprias dentro das empresas autorizadas.';
$string['cap_view'] = 'Acessar a gestão corporativa';
$string['cap_view_desc'] = 'Permite acessar a gestão corporativa. O acesso delegado também exige autorizações empresariais.';
$string['catalog'] = 'Catálogo de cursos';
$string['catalogactivate'] = 'Associar ou ativar';
$string['catalogdeactivate'] = 'Desativar vínculo';
$string['catalogedit'] = 'Editar seleção de cursos';
$string['cataloglinked'] = 'Cursos associados';
$string['catalognocourses'] = 'Nenhum curso visível corresponde aos filtros.';
$string['catalognotice'] = 'Alterações no catálogo não matriculam nem desmatriculam usuários e não alteram registros acadêmicos.';
$string['catalogselectrequired'] = 'Selecione pelo menos um curso.';
$string['catalogunlinked'] = 'Não associado';
$string['city'] = 'Cidade';
$string['classcapacity'] = 'Capacidade planejada';
$string['classduplicate'] = 'Este código de turma já é utilizado nesta empresa e curso.';
$string['classedit'] = 'Editar turma';
$string['classes'] = 'Turmas';
$string['classgroup_conflict'] = 'Conflito de propriedade';
$string['classgroup_drift'] = 'Nome do grupo alterado externamente';
$string['classgroup_missing'] = 'Grupo ausente';
$string['classgroup_ok'] = 'Consistente';
$string['classgroupconflict'] = 'O grupo está ausente, conflitante ou foi alterado externamente. Nenhum grupo externo foi adotado ou sobrescrito.';
$string['classgrouphelp'] = 'A turma pode ser desativada sem alterar o grupo. Resolva conflitos externos administrativamente antes de editar ou reativar a turma. Grupos excluídos não são recriados automaticamente.';
$string['classgroupstatus'] = 'Consistência do grupo';
$string['classidnumber'] = 'Código interno da turma';
$string['classname'] = 'Nome da turma';
$string['classnew'] = 'Criar turma';
$string['classnone'] = 'Nenhuma turma corresponde aos filtros.';
$string['classnotice'] = 'A capacidade planejada não reserva licenças. Uma turma não matricula usuários nem altera o modo de grupos do curso. Alterações de grupos também exigem a permissão nativa de gerenciamento.';
$string['classrevision'] = 'A turma foi alterada. Recarregue antes de salvar.';
$string['classtimeend'] = 'Encerramento';
$string['classtimestart'] = 'Início';
$string['cohortconflict'] = 'A coorte da empresa não existe ou há conflito com um vínculo existente. Nenhuma coorte externa foi adotada.';
$string['cohortenrolblocked'] = 'Esta coorte está vinculada a uma instância de matrícula. Alterações de membros foram bloqueadas para proteger dados acadêmicos.';
$string['cohortextra'] = 'Vínculos externos preservados na coorte: {$a}';
$string['cohortmissing'] = 'Vínculos ausentes na coorte: {$a}';
$string['companies'] = 'Empresas';
$string['company'] = 'Empresa';
$string['confirmimport'] = 'Confirmar importação';
$string['contacts'] = 'Contatos';
$string['contactuserid'] = 'ID Moodle do contato pessoal (opcional)';
$string['contactuserid_help'] = 'Use apenas para dados pessoais de contato vinculados a um usuário existente. Caso contrário, informe somente dados institucionais. Campos complementares não devem conter dados pessoais.';
$string['corporate:manageall'] = 'Gerenciar todas as empresas';
$string['corporate:managecatalog'] = 'Gerenciar catálogo empresarial';
$string['corporate:manageclasses'] = 'Gerenciar turmas corporativas';
$string['corporate:managecompanies'] = 'Gerenciar empresas';
$string['corporate:managelicenses'] = 'Gerenciar licenças empresariais';
$string['corporate:managemanagers'] = 'Gerenciar gestores empresariais';
$string['corporate:manageusers'] = 'Gerenciar colaboradores';
$string['corporate:view'] = 'Acessar a gestão corporativa';
$string['country'] = 'País';
$string['csv_associate'] = 'Associar conta existente';
$string['csv_create'] = 'Criar conta';
$string['csv_error'] = 'Conta inválida ou em conflito';
$string['csvfile'] = 'Arquivo CSV';
$string['csvhint'] = 'UTF-8, separado por vírgulas, cabeçalhos exatos: username,firstname,lastname,email. Máximo de 100 linhas e 256 KiB. Contas existentes devem corresponder ao usuário e e-mail; seus dados nunca serão sobrescritos.';
$string['csvpreview'] = 'Visualizar prévia';
$string['customfields'] = 'Campos complementares da empresa';
$string['deactivate'] = 'Desativar';
$string['duplicateaccount'] = 'O nome de usuário ou e-mail já pertence a uma conta. Nenhuma conta foi alterada.';
$string['duplicateidnumber'] = 'Este identificador já está em uso.';
$string['editcompany'] = 'Editar empresa';
$string['editmanager'] = 'Editar permissões';
$string['email'] = 'E-mail institucional';
$string['eventcatalogactivated'] = 'Vínculo do catálogo empresarial ativado';
$string['eventcatalogassociated'] = 'Curso associado ao catálogo empresarial';
$string['eventcatalogdeactivated'] = 'Vínculo do catálogo empresarial desativado';
$string['eventclasschanged'] = 'Turma corporativa alterada';
$string['eventcompanyactivated'] = 'Empresa ativada';
$string['eventcompanycreated'] = 'Empresa criada';
$string['eventcompanydeactivated'] = 'Empresa desativada';
$string['eventcompanyupdated'] = 'Empresa atualizada';
$string['eventlicensechanged'] = 'Lote de licenças empresarial alterado';
$string['eventmanagerassigned'] = 'Gestor corporativo associado';
$string['eventmanagerrevoked'] = 'Gestor corporativo revogado';
$string['eventmanagerupdated'] = 'Permissões do gestor corporativo atualizadas';
$string['eventmemberassociated'] = 'Colaborador associado à empresa';
$string['eventmemberdeactivated'] = 'Vínculo empresarial desativado';
$string['findmanager'] = 'Localizar usuário existente';
$string['findmember'] = 'Localizar contas existentes';
$string['foundation'] = 'A estrutura da gestão corporativa está disponível. A administração de empresas será disponibilizada na próxima etapa de desenvolvimento.';
$string['globalfield'] = 'Somente um administrador corporativo global pode alterar este campo.';
$string['history'] = 'Histórico recente da empresa';
$string['identity'] = 'Identificação';
$string['idnumber'] = 'Identificador interno';
$string['importmembers'] = 'Importar CSV';
$string['inactive'] = 'Inativa';
$string['invalidallocation'] = 'Foi encontrada uma alocação inválida. Não é possível calcular a disponibilidade com segurança.';
$string['invalidclassterms'] = 'Nome, código, descrição, capacidade ou datas da turma inválidos.';
$string['invalidcontact'] = 'O usuário vinculado não existe.';
$string['invalidcsv'] = 'Arquivo CSV inválido ou limites excedidos.';
$string['invalidfield'] = 'Verifique os dados informados da empresa.';
$string['invalididnumber'] = 'Use de 1 a 100 letras ASCII, números, pontos, sublinhados ou hífens, começando com letra ou número.';
$string['invalidinvite'] = 'Convite inválido, expirado, revogado ou já utilizado.';
$string['invalidlicenseterms'] = 'Capacidade, política ou período de validade inválidos.';
$string['invalidlogo'] = 'Use imagem JPEG, PNG ou WebP válida de até 2 MB e 4096 pixels por lado.';
$string['inviteaccepted'] = 'Convite aceito.';
$string['invitebody'] = 'Entre em sua conta Moodle e acesse {$a->url}. Informe este código de uso único: {$a->token}. Ele expira em sete dias.';
$string['invitelimit'] = 'Limite de convites atingido para esta empresa.';
$string['invitemailfailed'] = 'Não foi possível enviar o convite por e-mail.';
$string['invites'] = 'Convites';
$string['invitestatus0'] = 'Pendente';
$string['invitestatus1'] = 'Aceito';
$string['invitestatus2'] = 'Revogado';
$string['invitestatus3'] = 'Expirado';
$string['invitesubject'] = 'Convite para treinamento corporativo';
$string['invitetoken'] = 'Código do convite';
$string['licenseaction_activated'] = 'Lote ativado';
$string['licenseaction_created'] = 'Lote criado';
$string['licenseaction_deactivated'] = 'Lote desativado';
$string['licenseaction_updated'] = 'Condições atualizadas';
$string['licenseafter'] = 'Depois';
$string['licenseavailable'] = 'Disponíveis agora';
$string['licensebefore'] = 'Antes';
$string['licensecapacity'] = 'A capacidade é inferior às unidades comprometidas ou consumidas.';
$string['licenseconflict'] = 'Esta solicitação já foi utilizada para outras condições ou o lote foi alterado. Recarregue antes de salvar.';
$string['licenseedit'] = 'Editar lote de licenças';
$string['licensehistory'] = 'Histórico de movimentações';
$string['licenselot'] = 'Lote';
$string['licensenew'] = 'Adicionar lote de licenças';
$string['licensenolimit'] = 'Sem limite';
$string['licensenone'] = 'Nenhum lote de licenças visível encontrado.';
$string['licensepolicylocked'] = 'A política de reutilização não pode mudar após o registro de uma alocação.';
$string['licensequantity'] = 'Capacidade';
$string['licensereusable'] = 'Reutilizável';
$string['licenses'] = 'Licenças';
$string['licensetermshint'] = 'Os lotes são independentes. Alterações nas licenças não distribuem vagas nem modificam matrículas. O instante final é exclusivo; alterações contratuais exigem administração corporativa global.';
$string['licenseunavailable'] = 'Indisponível no momento';
$string['licenseunlimited'] = 'Ilimitada';
$string['licenseused'] = 'Comprometidas ou consumidas';
$string['licensevalidfrom'] = 'Válida a partir de';
$string['licensevaliduntil'] = 'Válida até (exclusivo)';
$string['logo'] = 'Logotipo da empresa';
$string['managerformhint'] = 'Desmarque todas as permissões para revogar o acesso. O usuário deve possuir previamente as capabilities Moodle correspondentes.';
$string['managername'] = 'Gestor';
$string['managerpermissions'] = 'Permissões';
$string['managerrequiresview'] = 'A permissão de visualização da empresa é necessária para as demais permissões.';
$string['managers'] = 'Gestores corporativos';
$string['managersearchhint'] = 'Informe pelo menos três caracteres do nome ou sobrenome. Somente contas elegíveis no seu escopo são exibidas, até 30 resultados.';
$string['members'] = 'Colaboradores';
$string['menu_desc'] = 'Gerencie treinamentos corporativos dentro do Kopere Dashboard.';
$string['menu_title'] = 'Gestão corporativa';
$string['missingmanagercapability'] = 'O usuário não possui a capability Moodle necessária.';
$string['name'] = 'Nome da empresa';
$string['newaccounthint'] = 'Uma senha aleatória é gerada e nunca exibida. O usuário deverá utilizar a recuperação de senha do Moodle para acessar a conta.';
$string['newcompany'] = 'Nova empresa';
$string['newmember'] = 'Cadastrar colaborador';
$string['nocompanies'] = 'Nenhuma empresa está disponível para sua conta.';
$string['nohistory'] = 'Nenhuma alteração registrada.';
$string['noinvites'] = 'Nenhum convite.';
$string['nomanagers'] = 'Nenhum gestor associado.';
$string['nomatchingmanagers'] = 'Nenhum usuário elegível encontrado.';
$string['nomembers'] = 'Nenhum colaborador encontrado.';
$string['operationbusy'] = 'Outra operação empresarial está em andamento. Tente novamente.';
$string['permission_managecatalog'] = 'Gerenciar catálogo de cursos';
$string['permission_manageclasses'] = 'Gerenciar turmas';
$string['permission_managecompanies'] = 'Editar empresa';
$string['permission_managelicenses'] = 'Gerenciar licenças';
$string['permission_managemanagers'] = 'Gerenciar gestores empresariais';
$string['permission_manageusers'] = 'Gerenciar colaboradores';
$string['permission_view'] = 'Visualizar empresa';
$string['phone'] = 'Telefone';
$string['pluginname'] = 'Gestão corporativa';
$string['postcode'] = 'CEP ou código postal';
$string['previewchanged'] = 'A prévia expirou, contém erros ou não corresponde mais aos dados das contas. Gere outra prévia.';
$string['privacy:metadata:company'] = 'Dados de contato da empresa associados a um usuário.';
$string['privacy:metadata:companyid'] = 'A empresa associada ao vínculo.';
$string['privacy:metadata:contactdata'] = 'Dados pessoais de contato ou fiscais quando vinculados a um usuário.';
$string['privacy:metadata:contactuserid'] = 'Usuário Moodle associado aos dados pessoais de contato.';
$string['privacy:metadata:customfield'] = 'Campos complementares nativos da empresa para informações institucionais não pessoais.';
$string['privacy:metadata:grant'] = 'Permissões corporativas atribuídas a um usuário.';
$string['privacy:metadata:invite'] = 'Convites empresariais vinculados a contas.';
$string['privacy:metadata:member'] = 'Vínculos empresariais de um usuário.';
$string['privacy:metadata:permission'] = 'A operação corporativa autorizada ao usuário.';
$string['privacy:metadata:status'] = 'A situação do vínculo.';
$string['privacy:metadata:timecreated'] = 'A data de criação do vínculo.';
$string['privacy:metadata:timeended'] = 'A data de encerramento do vínculo.';
$string['privacy:metadata:timeexpires'] = 'Data de expiração do convite.';
$string['privacy:metadata:timemodified'] = 'A data da última alteração do vínculo.';
$string['privacy:metadata:tokenhash'] = 'Hash unidirecional do código do convite.';
$string['privacy:metadata:userid'] = 'O usuário Moodle associado ao vínculo.';
$string['reconcile'] = 'Reparar vínculos ausentes';
$string['revokeinvite'] = 'Revogar convite';
$string['sendinvite'] = 'Enviar convite';
$string['status'] = 'Situação';
$string['statusnotice'] = 'A alteração da situação preserva as contas e os registros acadêmicos.';
$string['taxid'] = 'Identificação fiscal';
