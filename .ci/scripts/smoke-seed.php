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
 * \file    .ci/scripts/smoke-seed.php
 * \brief   Seeds the demo data the page smoke markers read: an EORI
 *          number in slot 5 of the own company (MAIN_INFO_PROFID5) and
 *          of the third party the smoke opens (idprof5 of socid 1), so
 *          the check links the hooks inject on admin/company.php and
 *          societe/card.php appear deterministically. Idempotent:
 *          re-running rewrites the same values. Reads DOLIBARR_HTDOCS
 *          from the environment (see .github/workflows/test.yml).
 */

if (PHP_SAPI !== 'cli') {
	echo "Error: this script must be run from the command line.\n";
	exit(1);
}

global $conf, $db, $langs, $user, $mysoc;

$htdocs = getenv('DOLIBARR_HTDOCS');
if (!$htdocs || !file_exists($htdocs . '/master.inc.php')) {
	fwrite(STDERR, "DOLIBARR_HTDOCS must point at an htdocs directory (see .github/workflows/test.yml).\n");
	exit(2);
}

require_once $htdocs . '/master.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

// FR + a 9 digit SIREN: a syntactically valid French EORI (NFR-4
// pattern), inert for the smoke, which never calls the service.
$eori = 'FR123456789';

// Own company EORI, the const the admin/company.php row profid5 holds.
if (dolibarr_set_const($db, 'MAIN_INFO_PROFID5', $eori, 'chaine', 0, '', (int) $conf->entity) < 0) {
	fwrite(STDERR, "Cannot set MAIN_INFO_PROFID5: " . $db->lasterror() . "\n");
	exit(1);
}
echo 'Seed: MAIN_INFO_PROFID5 = ' . $eori . ' (entity ' . (int) $conf->entity . ")\n";

// Third party EORI of the card the smoke opens (societe/card.php?socid=1).
$resql = $db->query(
	"SELECT rowid FROM " . MAIN_DB_PREFIX . "societe WHERE rowid = 1 AND entity IN (0, " . (int) $conf->entity . ")"
);
if (!$resql) {
	fwrite(STDERR, "Cannot read third party 1: " . $db->lasterror() . "\n");
	exit(1);
}
$soc = $db->fetch_object($resql);
$db->free($resql);
if (!$soc) {
	fwrite(STDERR, "Third party 1 of the demo dump is missing: the societe/card.php smoke has no card to open.\n");
	exit(1);
}
$resql = $db->query(
	"UPDATE " . MAIN_DB_PREFIX . "societe SET idprof5 = '" . $db->escape($eori) . "' WHERE rowid = 1"
);
if (!$resql) {
	fwrite(STDERR, "Cannot set idprof5 of third party 1: " . $db->lasterror() . "\n");
	exit(1);
}
echo 'Seed: idprof5 of third party 1 = ' . $eori . "\n";
