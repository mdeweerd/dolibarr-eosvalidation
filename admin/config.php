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
 * \file    admin/config.php
 * \ingroup eosvalidation
 * \brief   Setup page of the module (FR-9): EORI slot and timeout.
 */

if (!file_exists(__DIR__.'/../core/bootstrap.php')) {
	die('Module eosvalidation is not installed or the bootstrap is missing.');
}
require_once __DIR__.'/../core/bootstrap.php';

// Dolibarr environment of a module admin page.
global $conf, $db, $langs, $user;

// Admin pages of a module: administrators only.
if (!$user->admin) {
	accessforbidden();
}

$langs->load('eosvalidation@eosvalidation');
$langs->load('admin');

// Existing values, with the module defaults (FR-9).
$slot = max(1, min(10, (int) getDolGlobalString('EOSVALIDATION_EORI_IDPROF', '5')));
$timeout = max(1, (int) getDolGlobalString('EOSVALIDATION_SOAP_TIMEOUT', '10'));

/*
 * Actions: save the two constants of the module.
 */
$action = GETPOST('action', 'aZ09');
if ($action === 'update' && GETPOST('token', 'alpha') === newToken()) {
	$newslot = GETPOSTINT('EOSVALIDATION_EORI_IDPROF');
	$newtimeout = GETPOSTINT('EOSVALIDATION_SOAP_TIMEOUT');
	$error = 0;

	if ($newslot < 1 || $newslot > 10) {
		setEventMessages($langs->transnoentities('ErrorBadParameters'), null, 'errors');
		$error++;
	}
	if ($newtimeout < 1 || $newtimeout > 120) {
		setEventMessages($langs->transnoentities('ErrorBadParameters'), null, 'errors');
		$error++;
	}

	if (!$error) {
		// dolibarr_set_const saves and clears the const cache.
		if (dolibarr_set_const($db, 'EOSVALIDATION_EORI_IDPROF', (string) $newslot, 'int', 1, 'Slot of the professional id that holds the EORI number', $conf->entity) > 0
			&& dolibarr_set_const($db, 'EOSVALIDATION_SOAP_TIMEOUT', (string) $newtimeout, 'int', 1, 'Timeout of the SOAP calls to the EOS interface', $conf->entity) > 0) {
			setEventMessages($langs->transnoentities('SetupSaved'), null);
			$slot = $newslot;
			$timeout = $newtimeout;
		} else {
			setEventMessages($langs->transnoentities('Error'), null, 'errors');
		}
	} else {
		$slot = $newslot >= 1 && $newslot <= 10 ? $newslot : $slot;
		$timeout = $newtimeout >= 1 && $newtimeout <= 120 ? $newtimeout : $timeout;
	}
}

/*
 * View.
 */
$title = $langs->transnoentities('ModuleSetup', 'EosValidation');
$helpUrl = 'EN:Module_EosValidation|FR:Module_EosValidation|DE:Module_EosValidation';

llxHeader('', $title, $helpUrl);

// Tabs of the module admin area.
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->transnoentities('BackToModuleList').'</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

print '<br>';

print '<form id="eosvalidation_config_form" name="eosvalidation_config" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

print '<table class="border centpercent">';

// Slot of the professional id that holds the EORI number.
print '<tr>';
print '<td class="titlefield fieldrequired">'.$langs->transnoentities('EosValidationConfigEoriSlot').'</td>';
print '<td class="valueforfield">';
print '<select class="flat" id="EOSVALIDATION_EORI_IDPROF" name="EOSVALIDATION_EORI_IDPROF">';
for ($i = 1; $i <= 10; $i++) {
	// ProfId1..ProfId10 are core translation keys of the third party ids.
	print '<option value="'.$i.'"'.($slot === $i ? ' selected' : '').'>'.dol_escape_htmltag($i.' - '.$langs->transnoentities('ProfId'.$i)).'</option>';
}
print '</select>';
print ' '.img_picto($langs->transnoentities('EosValidationConfigEoriSlotHelp'), 'help', 'class="pictohelp"');
print '</td>';
print '</tr>';

// Timeout of the SOAP calls.
print '<tr>';
print '<td class="fieldrequired">'.$langs->transnoentities('EosValidationConfigTimeout').'</td>';
print '<td class="valueforfield">';
print '<input type="number" class="flat" id="EOSVALIDATION_SOAP_TIMEOUT" name="EOSVALIDATION_SOAP_TIMEOUT" value="'.$timeout.'" min="1" max="120"> '.$langs->transnoentities('seconds');
print ' '.img_picto($langs->transnoentities('EosValidationConfigTimeoutHelp'), 'help', 'class="pictohelp"');
print '</td>';
print '</tr>';

print '</table>';

print '<br>';
print '<div class="center">';
print '<input type="submit" class="button" name="save" value="'.dol_escape_htmltag($langs->transnoentities('Save')).'">';
print '</div>';
print '</form>';

print '<br>';
// Link to the about page of the module (tabs of the admin area).
print '<div class="center"><a class="inline-block" href="'.DOL_URL_ROOT.'/custom/eosvalidation/admin/about.php">'.$langs->transnoentities('About').'</a></div>';

llxFooter();

// End of file.
