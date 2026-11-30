<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    check.php
 * \ingroup eosvalidation
 * \brief   Check page of the module: run an EORI check on the EOS
 *          interface and show the last results (FR-1, FR-6, FR-8).
 *
 * Two entries reach this page:
 * - third party card, via the idprofurl link (FR-5): socid=<id>;
 * - own company page, via the admincompany link (FR-7): mode=owncompany.
 * A direct access with socid works too: the page is self contained.
 */

if (!file_exists(__DIR__.'/core/bootstrap.php')) {
	die('Module eosvalidation is not installed or the bootstrap is missing.');
}
require_once __DIR__.'/core/bootstrap.php';

// Dolibarr environment of a module page.
global $conf, $db, $langs, $user;

// Load the module classes and helpers.
require_once __DIR__.'/class/eosvalidationclient.class.php';
require_once __DIR__.'/class/eosvalidationcheck.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
dol_include_once('/eosvalidation/lib/eosvalidation.lib.php');

// Module right on every entry of this page (NFR-2).
if (!$user->hasRight('eosvalidation', 'read')) {
	accessforbidden();
}

// Only the target of the check is read from the request.
$socid = GETPOSTINT('socid');
$mode = GETPOST('mode', 'aZ09');
$owncompany = ($mode === 'owncompany' && $socid <= 0);
$backtopage = '';

$object = null;
$eori = '';
if ($socid > 0) {
	$object = new Societe($db);
	if ($object->fetch($socid) <= 0) {
		$langs->loadLangs(array('companies', 'errors'));
		setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
		$socid = 0;
		$object = null;
	}
}
if (is_object($object) && $object->id > 0) {
	$eori = eosvalidation_thirdparty_eori($object);
	$backtopage = '/societe/card.php?socid='.$object->id;
} elseif ($owncompany) {
	$eori = eosvalidation_owncompany_eori();
	$backtopage = '/admin/company.php';
} else {
	// No target: nothing to check on this page.
	$langs->load('companies');
	setEventMessages($langs->trans('ErrorBadParameters'), null, 'errors');
	accessforbidden();
}

$langs->load('eosvalidation@eosvalidation');

/*
 * Run the check (FR-1). Result goes to the table (FR-6) then the
 * page is shown again with the result of the run first.
 */
$action = GETPOST('action', 'aZ09');
$checkErrors = array();
$lastStatus = null;
$lastStatusDescr = null;
$lastResult = array();
$displayedNumber = $eori;

if ($action === 'check' && $eori !== '' && GETPOST('token', 'alpha') === newToken()) {
	if (!EosValidationClient::isValidEoriNumber($eori)) {
		// Format rejected locally: no call is made to the interface.
		$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidFormat');
		$lastStatus = -1;
	} else {
		try {
			$timeout = max(1, (int) getDolGlobalString('EOSVALIDATION_SOAP_TIMEOUT', '10'));
			$client = new EosValidationClient($timeout);
			$result = $client->validateEori(array($eori));
			$first = is_array($result) && !empty($result['results']) ? $result['results'][0] : null;
			if (is_array($first)) {
				$lastStatus = (int) $first['status'];
				$lastStatusDescr = (string) $first['statusDescr'];
				$lastResult = $result['results'];
				// One history row per run (FR-6): the raw normalized
				// answer is kept as JSON.
				$check = new EosValidationCheck($db);
				$check->createFromRun(
					$user,
					$socid > 0 ? (int) $socid : 0,
					$owncompany ? 1 : 0,
					'eori',
					$eori,
					$lastStatus,
					$lastStatusDescr,
					// json_encode returns false on a value it cannot
					// encode (invalid UTF-8 from the interface); the
					// row then stores NULL, like a run without a raw
					// answer.
					(string) json_encode($result)
				);
			} else {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorEmptyAnswer');
				$lastStatus = -1;
			}
		} catch (Exception $e) {
			dol_syslog('eosvalidation check: '.$e->getMessage(), LOG_WARNING);
			$checkErrors[] = $e->getMessage();
			$lastStatus = -1;
		}
	}
}

/*
 * View.
 */
$title = $langs->transnoentities('EosValidationCheckOnEOS');
$helpUrl = 'module-eosvalidation-Check';

llxHeader('', $title, $helpUrl);

if (is_object($object) && $object->id > 0) {
	// Standard card header of the third party.
	$head = societe_prepare_head($object);
	print dol_get_fiche_head($head, 'eosvalidation', $langs->transnoentities('ThirdParty'), 0, 'company');
}

print load_fiche_titre($title, '', 'globe');

// Target summary.
print '<div class="fichecenter">';
print '<div class="fichehalfleft">';
print '<table class="border centpercent">';
if (is_object($object) && $object->id > 0) {
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('ThirdParty').'</td><td>'.$object->getNomUrl(1).'</td></tr>';
} else {
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('Company').'</td><td>'.$langs->transnoentities('MyCompany').': '.dol_escape_htmltag($conf->global->MAIN_INFO_SOCIETE_NOM).'</td></tr>';
}
$slot = eosvalidation_eori_idprof_slot();
print '<tr><td>'.$langs->transnoentities('EosValidationEoriSlot', (string) $slot)."</td><td id=\"eosvalidation_eori_value\">".dol_escape_htmltag($eori !== '' ? $eori : $langs->transnoentities('NotDefined')).'</td></tr>';
print '</table>';
print '</div>';
print '</div>';
print '<div class="clearboth"></div>';

if (!empty($checkErrors)) {
	setEventMessages(null, $checkErrors, 'errors');
}

if ($eori !== '') {
	// Check form. The target id travels with the form.
	print '<form id="eosvalidation_check_form" name="check_eori" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="socid" value="'.(int) $socid.'">';
	if ($owncompany) {
		print '<input type="hidden" name="mode" value="owncompany">';
	}
	print '<input type="hidden" name="action" value="check">';
	print '<div class="center">';
	print '<input type="submit" class="button" name="run_check" value="'.dol_escape_htmltag($langs->transnoentities('EosValidationRunCheck')).'">';
	print '</div>';
	print '</form>';
} else {
	print '<div class="opacitymedium small">'.$langs->transnoentities('EosValidationNoEori', (string) $slot).'</div>';
}

/*
 * Result of the last run (FR-1), status line of each answer item.
 */
if ($lastStatus !== null) {
	print '<br>';
	print load_fiche_titre($langs->transnoentities('EosValidationLastResult'), '', 'globe');
	print '<table class="border centpercent">';
	print '<tr>';
	print '<td class="titlefieldcreate">'.$langs->transnoentities('EosValidationNumber').'</td><td>'.dol_escape_htmltag($displayedNumber).'</td>';
	print '</tr>';
	print '<tr>';
	print '<td>'.$langs->transnoentities('EosValidationStatus').'</td><td>'.eosvalidation_status_label($lastStatus, $lastStatusDescr, $langs).'</td>';
	print '</tr>';
	if (is_array($lastResult) && !empty($lastResult)) {
		$first = $lastResult[0];
		foreach (array('name', 'street', 'postalCode', 'city', 'country') as $field) {
			if (!empty($first[$field])) {
				// phpcs:ignore
				print '<tr><td>'.dol_escape_htmltag($langs->transnoentities('EosValidationField'.ucfirst($field))).'</td><td>'.dol_escape_htmltag((string) $first[$field]).'</td></tr>';
			}
		}
	}
	print '</table>';
}

/*
 * History of the checks of the target (FR-6), newest first.
 */
$checkHistory = new EosValidationCheck($db);
$history = $checkHistory->listForTarget($socid > 0 ? (int) $socid : 0, $owncompany ? 1 : 0, 10);
print '<br>';
print load_fiche_titre($langs->transnoentities('EosValidationHistory'), '', 'globe');
if (is_array($history) && !empty($history)) {
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th>'.$langs->transnoentities('Date').'</th>';
	print '<th>'.$langs->transnoentities('EosValidationType').'</th>';
	print '<th>'.$langs->transnoentities('EosValidationNumber').'</th>';
	print '<th>'.$langs->transnoentities('EosValidationStatus').'</th>';
	print '</tr>';
	// phpcs:ignore
	foreach ($history as $item) {
		print '<tr class="oddeven">';
		print '<td>'.dol_print_date($item['datec'], '%Y-%m-%d %H:%M').'</td>';
		print '<td>'.dol_escape_htmltag($langs->transnoentities('EosValidationType'.ucfirst($item['check_type']))).'</td>';
		print '<td>'.dol_escape_htmltag($item['number']).'</td>';
		print '<td>'.eosvalidation_status_label((int) $item['status'], $item['status_descr'], $langs).'</td>';
		print '</tr>';
	}
	print '</table>';
} else {
	print '<div class="opacitymedium small">'.$langs->transnoentities('EosValidationNoHistory').'</div>';
}

// Back link to the target page. The resolution of the target above
// always sets the page: the branch without a target ends in
// accessforbidden(), so no comparison is needed here.
print '<br><a class="backtolist" href="'.DOL_URL_ROOT.$backtopage.'">'.$langs->transnoentities('BackToList').'</a>';
// Dolibarr footer.
llxFooter();

/**
 * The label of a check status, with its description when present.
 *
 * The EOS interface answers status 0 for a valid number and another
 * code otherwise (the description carries the exact reason).
 *
 * @param  int         $status Status code of the EOS answer
 * @param  string|null $descr  Description of the EOS answer
 * @param  Translate   $langs  Translator
 * @return string              HTML label
 */
function eosvalidation_status_label($status, $descr, $langs)
{
	// phpcs:ignore
	$key = ((int) $status === 0) ? 'EosValidationStatusOk' : 'EosValidationStatusKo';
	// phpcs:ignore
	$label = '<span class="'.(((int) $status === 0) ? 'ok' : 'error').'">'.dol_escape_htmltag($langs->transnoentities($key)).'</span>';
	$label .= ' <span class="opacitymedium">['.dol_escape_htmltag((string) $status).']</span>';
	if (!empty($descr)) {
		$label .= ' <span class="opacitymedium">('.dol_escape_htmltag($descr).')</span>';
	}

	return $label;
}

// End of file.
