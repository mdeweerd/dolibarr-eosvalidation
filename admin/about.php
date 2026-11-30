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
 * \file    admin/about.php
 * \ingroup eosvalidation
 * \brief   About page of the module: description, source links.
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

/*
 * View.
 */
$title = $langs->transnoentities('About').' - '.$langs->transnoentities('EosValidationDesc');
llxHeader('', $title);

// Tabs of the module admin area.
$head = array();
$h = 0;
$head[$h][0] = dol_buildpath('/custom/eosvalidation/admin/config.php', 1);
$head[$h][1] = $langs->transnoentities('Setup');
$head[$h][2] = 'settings';
$h++;
$head[$h][0] = dol_buildpath('/custom/eosvalidation/admin/about.php', 1);
$head[$h][1] = $langs->transnoentities('About');
$head[$h][2] = 'about';
$h++;

print dol_get_fiche_head($head, 'about', $langs->transnoentities('EosValidationDesc'), 0, 'globe');

print load_fiche_titre($langs->transnoentities('EosValidationDesc'), '', 'globe');
print '<br>';
print '<div class="abouttext">'.dol_htmlwithnojs($langs->transnoentities('EosValidationDescLong')).'</div>';

print '<br>';
print '<div class="small opacitymedium">';
print $langs->transnoentities('EosValidationAboutInterface');
print '</div>';

print dol_get_fiche_end();

// Back to the module list.
print '<div class="center"><a class="backtolist" href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->transnoentities('BackToModuleList').'</a></div>';

llxFooter();

// End of file.
