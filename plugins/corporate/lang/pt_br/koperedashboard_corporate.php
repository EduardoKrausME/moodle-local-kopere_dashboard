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

$string['accessdenied'] = 'Você não possui acesso a este recurso corporativo.';
$string['activate'] = 'Ativar';
$string['active'] = 'Ativa';
$string['address'] = 'Endereço';
$string['cap_manageall'] = 'Gerenciar todas as empresas';
$string['cap_manageall_desc'] = 'Permite administração corporativa global, incluindo empresas inativas.';
$string['cap_managecompanies'] = 'Gerenciar empresas';
$string['cap_managecompanies_desc'] = 'Cria empresas com acesso corporativo global ou edita empresas explicitamente autorizadas.';
$string['cap_managemanagers'] = 'Gerenciar gestores empresariais';
$string['cap_managemanagers_desc'] = 'Delegar permissões corporativas disponíveis nas empresas autorizadas.';
$string['cap_view'] = 'Acessar a gestão corporativa';
$string['cap_view_desc'] = 'Permite acessar a gestão corporativa. O acesso delegado também exige autorizações empresariais.';
$string['city'] = 'Cidade';
$string['companies'] = 'Empresas';
$string['company'] = 'Empresa';
$string['contacts'] = 'Contatos';
$string['contactuserid'] = 'ID Moodle do contato pessoal (opcional)';
$string['contactuserid_help'] = 'Use apenas para dados pessoais de contato vinculados a um usuário existente. Caso contrário, informe somente dados institucionais. Campos complementares não devem conter dados pessoais.';
$string['corporate:manageall'] = 'Gerenciar todas as empresas';
$string['corporate:managecompanies'] = 'Gerenciar empresas';
$string['corporate:managemanagers'] = 'Gerenciar gestores empresariais';
$string['corporate:view'] = 'Acessar a gestão corporativa';
$string['country'] = 'País';
$string['customfields'] = 'Campos complementares da empresa';
$string['deactivate'] = 'Desativar';
$string['duplicateidnumber'] = 'Este identificador já está em uso.';
$string['editcompany'] = 'Editar empresa';
$string['editmanager'] = 'Editar permissões';
$string['email'] = 'E-mail institucional';
$string['eventcompanyactivated'] = 'Empresa ativada';
$string['eventcompanycreated'] = 'Empresa criada';
$string['eventcompanydeactivated'] = 'Empresa desativada';
$string['eventcompanyupdated'] = 'Empresa atualizada';
$string['eventmanagerassigned'] = 'Gestor corporativo associado';
$string['eventmanagerrevoked'] = 'Gestor corporativo revogado';
$string['eventmanagerupdated'] = 'Permissões do gestor corporativo atualizadas';
$string['findmanager'] = 'Localizar usuário existente';
$string['foundation'] = 'A estrutura da gestão corporativa está disponível. A administração de empresas será disponibilizada na próxima etapa de desenvolvimento.';
$string['globalfield'] = 'Somente um administrador corporativo global pode alterar este campo.';
$string['history'] = 'Histórico recente da empresa';
$string['identity'] = 'Identificação';
$string['idnumber'] = 'Identificador interno';
$string['inactive'] = 'Inativa';
$string['invalidcontact'] = 'O usuário vinculado não existe.';
$string['invalidfield'] = 'Verifique os dados informados da empresa.';
$string['invalididnumber'] = 'Use de 1 a 100 letras ASCII, números, pontos, sublinhados ou hífens, começando com letra ou número.';
$string['invalidlogo'] = 'Use imagem JPEG, PNG ou WebP válida de até 2 MB e 4096 pixels por lado.';
$string['logo'] = 'Logotipo da empresa';
$string['managerformhint'] = 'Desmarque todas as permissões para revogar o acesso. O usuário deve possuir previamente as capabilities Moodle correspondentes.';
$string['managername'] = 'Gestor';
$string['managerpermissions'] = 'Permissões';
$string['managerrequiresview'] = 'A permissão de visualização da empresa é necessária para as demais permissões.';
$string['managers'] = 'Gestores corporativos';
$string['managersearchhint'] = 'Informe pelo menos três caracteres do nome ou sobrenome. Somente contas elegíveis no seu escopo são exibidas, até 30 resultados.';
$string['menu_desc'] = 'Gerencie treinamentos corporativos dentro do Kopere Dashboard.';
$string['menu_title'] = 'Gestão corporativa';
$string['missingmanagercapability'] = 'O usuário não possui a capability Moodle necessária.';
$string['name'] = 'Nome da empresa';
$string['newcompany'] = 'Nova empresa';
$string['nocompanies'] = 'Nenhuma empresa está disponível para sua conta.';
$string['nohistory'] = 'Nenhuma alteração registrada.';
$string['nomanagers'] = 'Nenhum gestor associado.';
$string['nomatchingmanagers'] = 'Nenhum usuário elegível encontrado.';
$string['operationbusy'] = 'Outra operação empresarial está em andamento. Tente novamente.';
$string['permission_managecompanies'] = 'Editar empresa';
$string['permission_managemanagers'] = 'Gerenciar gestores empresariais';
$string['permission_view'] = 'Visualizar empresa';
$string['phone'] = 'Telefone';
$string['pluginname'] = 'Gestão corporativa';
$string['postcode'] = 'CEP ou código postal';
$string['privacy:metadata:company'] = 'Dados de contato da empresa associados a um usuário.';
$string['privacy:metadata:companyid'] = 'A empresa associada ao vínculo.';
$string['privacy:metadata:contactdata'] = 'Dados pessoais de contato ou fiscais quando vinculados a um usuário.';
$string['privacy:metadata:contactuserid'] = 'Usuário Moodle associado aos dados pessoais de contato.';
$string['privacy:metadata:customfield'] = 'Campos complementares nativos da empresa para informações institucionais não pessoais.';
$string['privacy:metadata:grant'] = 'Permissões corporativas atribuídas a um usuário.';
$string['privacy:metadata:member'] = 'Vínculos empresariais de um usuário.';
$string['privacy:metadata:permission'] = 'A operação corporativa autorizada ao usuário.';
$string['privacy:metadata:status'] = 'A situação do vínculo.';
$string['privacy:metadata:timecreated'] = 'A data de criação do vínculo.';
$string['privacy:metadata:timeended'] = 'A data de encerramento do vínculo.';
$string['privacy:metadata:timemodified'] = 'A data da última alteração do vínculo.';
$string['privacy:metadata:userid'] = 'O usuário Moodle associado ao vínculo.';
$string['status'] = 'Situação';
$string['statusnotice'] = 'A alteração da situação preserva as contas e os registros acadêmicos.';
$string['taxid'] = 'Identificação fiscal';
