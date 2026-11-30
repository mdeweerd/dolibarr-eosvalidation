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
 * \brief   Check page of the module: run a check on the EOS interface
 *          (EORI FR-1, REX FR-2, CD FR-3, AEO FR-4) and show the last
 *          results and the history (FR-6, FR-8).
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

// Only the target of the check, the check type and the popup flag are
// read from the request. dol_openinpopup=1 is set by the check links,
// which open this page in an in-page dialog: the core reads the same
// parameter to render the page without the top and left menus.
$socid = GETPOSTINT('socid');
$mode = GETPOST('mode', 'aZ09');
$popup = (GETPOSTINT('dol_openinpopup') > 0);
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

// Check type selector (FR-2, FR-3, FR-4): whitelist of the four types.
$checkTypes = eosvalidation_check_types();
$checktype = GETPOST('checktype', 'aZ09');
if (!array_key_exists($checktype, $checkTypes)) {
	$checktype = 'eori';
}

/*
 * Run the check (FR-1..FR-4). Result goes to the table (FR-8) then the
 * page is shown again with the result of the run first.
 */
$action = GETPOST('action', 'aZ09');
$checkErrors = array();
$lastStatus = null;
$lastStatusDescr = null;
$lastResult = array();
$displayedNumber = '';
$result = null;

if ($action === 'check' && GETPOST('token', 'alpha') === newToken()) {
	$runType = GETPOST('checktype', 'aZ09');
	if (!array_key_exists($runType, $checkTypes)) {
		$runType = 'eori';
	}
	$checktype = $runType;
	$timeout = max(1, (int) getDolGlobalString('EOSVALIDATION_SOAP_TIMEOUT', '10'));
	$client = new EosValidationClient($timeout);

	try {
		if ($runType === 'eori') {
			// FR-1: the EORI of the target.
			$displayedNumber = $eori;
			if ($eori === '') {
				$checkErrors[] = $langs->transnoentities('EosValidationNoEori', (string) eosvalidation_eori_idprof_slot());
				$lastStatus = -1;
			} elseif (!EosValidationClient::isValidEoriNumber($eori)) {
				// Format rejected locally: no call is made to the interface (NFR-4).
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidFormat');
				$lastStatus = -1;
			} else {
				$result = $client->validateEori(array($eori));
				$lastResult = $result['results'];
				$first = !empty($lastResult) ? $lastResult[0] : null;
				if (is_array($first)) {
					$lastStatus = (int) $first['status'];
					$lastStatusDescr = (string) $first['statusDescr'];
				} else {
					$checkErrors[] = $langs->transnoentities('EosValidationErrorEmptyAnswer');
					$lastStatus = -1;
				}
				if ($result['errorDescription'] !== '') {
					$checkErrors[] = $result['errorDescription'];
				}
			}
		} elseif ($runType === 'rex') {
			// FR-2: REX number, optionally completed by EORI or TIN.
			$rex = dol_strtoupper(trim(GETPOST('rexnumber', 'aZ09')));
			$rexEori = trim(GETPOST('rexeori', 'aZ09'));
			$rexTin = trim(GETPOST('rextin', 'aZ09'));
			$displayedNumber = $rex;
			if (!EosValidationClient::isValidRexNumber($rex)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidRex');
				$lastStatus = -1;
			} elseif ($rexEori !== '' && !EosValidationClient::isValidEoriNumberLoose($rexEori)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidEoriLoose');
				$lastStatus = -1;
			} elseif ($rexTin !== '' && !EosValidationClient::isValidTinNumber($rexTin)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidTin');
				$lastStatus = -1;
			} else {
				$result = $client->validateRex(
					array($rex),
					$rexEori !== '' ? array($rexEori) : array(),
					$rexTin !== '' ? array($rexTin) : array()
				);
				$lastResult = $result['results'];
				$first = !empty($lastResult) ? $lastResult[0] : null;
				if (is_array($first)) {
					$lastStatus = (int) $first['status'];
					$lastStatusDescr = (string) $first['statusDescr'];
				} else {
					$checkErrors[] = $langs->transnoentities('EosValidationErrorEmptyAnswer');
					$lastStatus = -1;
				}
				if ($result['errorDescription'] !== '') {
					$checkErrors[] = $result['errorDescription'];
				}
			}
		} elseif ($runType === 'cd') {
			// FR-3: CD number, optionally completed by EORI.
			$cd = trim(GETPOST('cdnumber', 'nohtml'));
			$cdEori = trim(GETPOST('cdeori', 'aZ09'));
			$displayedNumber = $cd;
			if (!EosValidationClient::isValidCdNumber($cd)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidCd');
				$lastStatus = -1;
			} elseif ($cdEori !== '' && !EosValidationClient::isValidEoriNumberLoose($cdEori)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidEoriLoose');
				$lastStatus = -1;
			} else {
				$result = $client->validateCd(
					array($cd),
					$cdEori !== '' ? array($cdEori) : array()
				);
				$lastResult = $result['results'];
				$first = !empty($lastResult) ? $lastResult[0] : null;
				if (is_array($first)) {
					$lastStatus = (int) $first['status'];
					$lastStatusDescr = (string) $first['statusDescr'];
				} else {
					$checkErrors[] = $langs->transnoentities('EosValidationErrorEmptyAnswer');
					$lastStatus = -1;
				}
				if ($result['errorDescription'] !== '') {
					$checkErrors[] = $result['errorDescription'];
				}
			}
		} else {
			// FR-4: AEO retrieval by holder name, issuing country and types.
			$holder = trim(GETPOST('aeoholder', 'nohtml'));
			$country = dol_strtoupper(trim(GETPOST('aeocountry', 'aZ09')));
			$types = isset($_POST['aeotypes']) && is_array($_POST['aeotypes']) ? $_POST['aeotypes'] : array();
			$types = array_values(array_intersect($types, EosValidationClient::AEO_TYPES));
			$displayedNumber = $holder !== '' ? $holder : $country;
			if ($holder !== '' && (dol_strlen($holder) > 512 || strpos(GETPOST('aeoholder', 'nohtml'), "\n") !== false)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidAeoHolder');
				$lastStatus = -1;
			} elseif ($country !== '' && !EosValidationClient::isValidIssuingCountry($country)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorInvalidAeoCountry');
				$lastStatus = -1;
			} elseif (empty($types)) {
				$checkErrors[] = $langs->transnoentities('EosValidationErrorNoAeoType');
				$lastStatus = -1;
			} else {
				$request = array('authorisationType' => $types);
				if ($holder !== '') {
					$request['authorisationHolderName'] = $holder;
				}
				if ($country !== '') {
					$request['issuingCountry'] = $country;
				}
				$result = $client->retrieveAeo(array($request));
				$lastResult = $result['results'];
				$lastStatus = 0;
				$lastStatusDescr = $langs->transnoentities('EosValidationAeoResultCount', (string) count($lastResult));
				if ($result['errorDescription'] !== '') {
					$checkErrors[] = $result['errorDescription'];
				}
			}
		}

		// History: one row per checked number (FR-8), entity bound. The
		// raw normalized answer is kept as JSON.
		if (empty($checkErrors)) {
			$check = new EosValidationCheck($db);
			if ($runType === 'aeo') {
				// One row per returned authorisation; an empty list is
				// logged as one row without authorisation.
				if (empty($lastResult)) {
					$check->createFromRun($user, $socid > 0 ? (int) $socid : 0, $owncompany ? 1 : 0, 'aeo', $displayedNumber, 1, $langs->transnoentities('EosValidationAeoEmptyList'), (string) json_encode($result));
				} else {
					foreach ($lastResult as $item) {
						$descr = (string) $item['authorisationType'].($item['issuingCountry'] !== '' ? ' ('.$item['issuingCountry'].')' : '');
						$check->createFromRun($user, $socid > 0 ? (int) $socid : 0, $owncompany ? 1 : 0, 'aeo', $displayedNumber, 0, $descr, (string) json_encode($item));
					}
				}
			} else {
				foreach ($lastResult as $item) {
					$check->createFromRun(
						$user,
						$socid > 0 ? (int) $socid : 0,
						$owncompany ? 1 : 0,
						$runType,
						(string) $item['number'],
						(int) $item['status'],
						(string) $item['statusDescr'],
						// json_encode returns false on a value it cannot
						// encode (invalid UTF-8 from the interface); the
						// row then stores NULL, like a run without a raw
						// answer.
						(string) json_encode($item)
					);
				}
			}
		}
	} catch (Exception $e) {
		dol_syslog('eosvalidation check: '.$e->getMessage(), LOG_WARNING);
		$checkErrors[] = $e->getMessage();
		$lastStatus = -1;
	}
}

/*
 * View.
 */
$title = $langs->transnoentities('EosValidationCheckOnEOS');
$helpUrl = 'module-eosvalidation-Check';

// In a dialog popup the body gets the marginpopup class, like the
// core VAT check popup page (checkVatPopup.php) does; the menus are
// already skipped by the core through dol_openinpopup.
llxHeader('', $title, $helpUrl, '', 0, 0, '', '', '', $popup ? 'marginpopup' : '');

if (is_object($object) && $object->id > 0) {
	// Standard card header of the third party.
	$head = societe_prepare_head($object);
	print dol_get_fiche_head($head, 'eosvalidation', $langs->transnoentities('ThirdParty'), 0, 'company');
}

// Picto 'check', not 'globe': the globe renders as an external-link
// icon, which reads as clickable while the title is not a link.
print load_fiche_titre($title, '', 'check');

// Target summary.
print '<div class="fichecenter">';
print '<div class="fichehalfleft">';
print '<table class="border centpercent">';
if (is_object($object) && $object->id > 0) {
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('ThirdParty').'</td><td>'.$object->getNomUrl(1).'</td></tr>';
} else {
	// Own company target: the label is the core Company key, the value
	// the configured name of the own company (MAIN_INFO_SOCIETE_NOM).
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('Company').'</td><td>'.dol_escape_htmltag((string) $conf->global->MAIN_INFO_SOCIETE_NOM).'</td></tr>';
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

/*
 * Type selector (FR-2, FR-3, FR-4): a GET filter form, no state change.
 */
print '<form id="eosvalidation_type_form" name="check_type" method="GET" action="'.$_SERVER['PHP_SELF'].'">';
if ($socid > 0) {
	print '<input type="hidden" name="socid" value="'.(int) $socid.'">';
}
if ($owncompany) {
	print '<input type="hidden" name="mode" value="owncompany">';
}
print '<table class="border centpercent">';
print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationCheckType').'</td><td>';
print '<select class="flat" id="eosvalidation_check_type" name="checktype">';
foreach ($checkTypes as $typeKey => $typeLabel) {
	print '<option value="'.$typeKey.'"'.($checktype === $typeKey ? ' selected' : '').'>'.dol_escape_htmltag($typeLabel).'</option>';
}
print '</select>';
print ' <input type="submit" class="button" name="change_type" value="'.dol_escape_htmltag($langs->transnoentities('EosValidationChangeType')).'">';
print ' '.img_picto($langs->transnoentities('EosValidationHelpCheckType'), 'help', 'class="pictohelp"');
print '</td></tr>';
print '</table>';
print '</form>';

/*
 * Check form of the selected type. The target id and the type travel
 * with the form (POST, token, NFR-6).
 */
print '<form id="eosvalidation_check_form" name="check_'.$checktype.'" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="socid" value="'.(int) $socid.'">';
if ($owncompany) {
	print '<input type="hidden" name="mode" value="owncompany">';
}
print '<input type="hidden" name="action" value="check">';
print '<input type="hidden" name="checktype" value="'.$checktype.'">';

print '<br>';
print '<table class="border centpercent">';

if ($checktype === 'eori') {
	// FR-1: the number is the EORI of the target, nothing to type.
	if ($eori !== '') {
		print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationNumber').'</td><td>'.dol_escape_htmltag($eori).'</td></tr>';
	} else {
		print '<tr><td colspan="2" class="opacitymedium small">'.$langs->transnoentities('EosValidationNoEori', (string) $slot).'</td></tr>';
	}
} elseif ($checktype === 'rex') {
	// FR-2.
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->transnoentities('EosValidationRexNumber').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_rex_number" name="rexnumber" value="" maxlength="35">'
		.' '.img_picto($langs->transnoentities('EosValidationHelpRexNumber'), 'help', 'class="pictohelp"').'</td></tr>';
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationOptionalEori').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_rex_eori" name="rexeori" value="" maxlength="17"></td></tr>';
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationOptionalTin').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_rex_tin" name="rextin" value="" maxlength="19"></td></tr>';
} elseif ($checktype === 'cd') {
	// FR-3.
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->transnoentities('EosValidationCdNumber').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_cd_number" name="cdnumber" value="" maxlength="35">'
		.' '.img_picto($langs->transnoentities('EosValidationHelpCdNumber'), 'help', 'class="pictohelp"').'</td></tr>';
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationOptionalEori').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_cd_eori" name="cdeori" value="" maxlength="17"></td></tr>';
} else {
	// FR-4: AEO retrieval.
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationAeoHolderName').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_aeo_holder" name="aeoholder" value="" maxlength="512">'
		.' '.img_picto($langs->transnoentities('EosValidationHelpAeoHolder'), 'help', 'class="pictohelp"').'</td></tr>';
	print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationAeoIssuingCountry').'</td><td>'
		.'<input type="text" class="flat" id="eosvalidation_aeo_country" name="aeocountry" value="" maxlength="2">'
		.' '.img_picto($langs->transnoentities('EosValidationHelpAeoCountry'), 'help', 'class="pictohelp"').'</td></tr>';
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->transnoentities('EosValidationAeoTypes').'</td><td>';
	foreach (EosValidationClient::AEO_TYPES as $aeoType) {
		print '<label class="marginleftonly"><input type="checkbox" class="flat" name="aeotypes[]" value="'.$aeoType.'" checked> '.$aeoType.'</label>';
	}
	print '</td></tr>';
}

print '</table>';

print '<br><div class="center">';
print '<input type="submit" class="button" name="run_check" value="'.dol_escape_htmltag($langs->transnoentities('EosValidationRunCheck')).'">';
print '</div>';
print '</form>';

/*
 * Result of the last run (FR-1..FR-4): status line of each answer item,
 * then its published fields.
 */
if ($lastStatus !== null) {
	// Fields published per check type, with their lang label.
	$typeFields = array(
		'eori' => array('name', 'street', 'postalCode', 'city', 'country'),
		'rex' => array('eoriNumber', 'tinNumber'),
		'cd' => array('subtype', 'customsOffice', 'holderName', 'eoriNumber'),
		'aeo' => array('authorisationHolderName', 'issuingCountry', 'competentCustomsAuthority', 'authorisationType', 'effectiveDate'),
	);
	$fields = isset($typeFields[$checktype]) ? $typeFields[$checktype] : array();

	print '<br>';
	print load_fiche_titre($langs->transnoentities('EosValidationLastResult'), '', 'check');
	if ($checktype !== 'aeo' && $displayedNumber !== '') {
		print '<table class="border centpercent">';
		print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationNumber').'</td><td>'.dol_escape_htmltag($displayedNumber).'</td></tr>';
		print '<tr><td>'.$langs->transnoentities('EosValidationStatus').'</td><td>'.eosvalidation_status_label($lastStatus, $lastStatusDescr, $langs).'</td></tr>';
		print '</table>';
	}
	foreach ($lastResult as $item) {
		print '<table class="border centpercent">';
		if ($checktype !== 'aeo') {
			print '<tr><td class="titlefieldcreate">'.$langs->transnoentities('EosValidationNumber').'</td><td>'.dol_escape_htmltag((string) $item['number']).'</td></tr>';
			print '<tr><td>'.$langs->transnoentities('EosValidationStatus').'</td><td>'.eosvalidation_status_label((int) $item['status'], isset($item['statusDescr']) ? (string) $item['statusDescr'] : '', $langs).'</td></tr>';
			if (!empty($item['errorReason'])) {
				print '<tr><td>'.dol_escape_htmltag($langs->transnoentities('EosValidationFieldErrorReason')).'</td><td>'.dol_escape_htmltag((string) $item['errorReason']).'</td></tr>';
			}
		}
		foreach ($fields as $field) {
			if (isset($item[$field]) && (string) $item[$field] !== '') {
				print '<tr><td>'.dol_escape_htmltag($langs->transnoentities('EosValidationField'.ucfirst($field))).'</td><td>'.dol_escape_htmltag((string) $item[$field]).'</td></tr>';
			}
		}
		print '</table>';
		print '<br>';
	}
	if ($checktype === 'aeo' && empty($lastResult)) {
		print '<div class="opacitymedium small">'.$langs->transnoentities('EosValidationAeoEmptyList').'</div>';
	}
}

/*
 * History of the checks of the target (FR-6), newest first.
 */
$checkHistory = new EosValidationCheck($db);
$history = $checkHistory->listForTarget($socid > 0 ? (int) $socid : 0, $owncompany ? 1 : 0, 10);
print '<br>';
print load_fiche_titre($langs->transnoentities('EosValidationHistory'), '', 'list');
if (is_array($history) && !empty($history)) {
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th>'.$langs->transnoentities('Date').'</th>';
	print '<th>'.$langs->transnoentities('EosValidationType').'</th>';
	print '<th>'.$langs->transnoentities('EosValidationNumber').'</th>';
	print '<th>'.$langs->transnoentities('EosValidationStatus').'</th>';
	print '</tr>';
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

// Back link to the target page, hidden in a popup (the popup has its
// own close). The resolution of the target above always sets the page:
// the branch without a target ends in accessforbidden(), so no
// comparison is needed here.
if (!$popup) {
	print '<br><a class="backtolist" href="'.DOL_URL_ROOT.$backtopage.'">'.$langs->transnoentities('BackToList').'</a>';
}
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
	$key = ((int) $status === 0) ? 'EosValidationStatusOk' : 'EosValidationStatusKo';
	$label = '<span class="'.(((int) $status === 0) ? 'ok' : 'error').'">'.dol_escape_htmltag($langs->transnoentities($key)).'</span>';
	$label .= ' <span class="opacitymedium">['.dol_escape_htmltag((string) $status).']</span>';
	if (!empty($descr)) {
		$label .= ' <span class="opacitymedium">('.dol_escape_htmltag($descr).')</span>';
	}

	return $label;
}

// End of file.
