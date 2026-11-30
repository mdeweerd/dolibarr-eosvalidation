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
 * \file    lib/eosvalidation.lib.php
 * \ingroup eosvalidation
 * \brief   Shared helpers of the module pages (FR-9, FR-1..FR-4).
 */

/**
 * The configured professional id slot that holds the EORI number
 * (FR-9, const EOSVALIDATION_EORI_IDPROF, default 5, range 1-10).
 *
 * @return int  Slot number, 1 to 10
 */
function eosvalidation_eori_idprof_slot()
{
	return max(1, min(10, (int) getDolGlobalString('EOSVALIDATION_EORI_IDPROF', '5')));
}

/**
 * The EORI number of a third party, read from the configured slot.
 *
 * @param  Societe $object Third party
 * @return string          Upper case trimmed number, '' if empty
 */
function eosvalidation_thirdparty_eori($object)
{
	if (!is_object($object) || empty($object->id)) {
		return '';
	}
	$key = 'idprof' . eosvalidation_eori_idprof_slot();
	$value = isset($object->$key) ? trim((string) $object->$key) : '';

	return dol_strtoupper($value);
}

/**
 * The EORI number of the own company, read from the configured const
 * of the Setup - Company/Foundation page (FR-7).
 *
 * @return string Upper case trimmed number, '' if empty
 */
function eosvalidation_owncompany_eori()
{
	$slot = eosvalidation_eori_idprof_slot();
	// Slots 1 to 4 hold the local registry ids of the country
	// settings, slots 5 to 10 the MAIN_INFO_PROFID<slot> consts.
	$const = 'MAIN_INFO_PROFID' . $slot;
	if ($slot <= 4) {
		// Fallback of the default mapping, the French setup.
		$const = array('MAIN_INFO_SIREN', 'MAIN_INFO_SIRET', 'MAIN_INFO_APE', 'MAIN_INFO_RCS')[$slot - 1];
	}

	return dol_strtoupper(trim((string) getDolGlobalString($const)));
}

/**
 * Sorted list of the check types the module runs (FR-1..FR-4).
 *
 * @return array<string, string> Key translated label
 */
function eosvalidation_check_types()
{
	global $langs;

	$langs->load('eosvalidation@eosvalidation');

	return array(
		'eori' => $langs->transnoentities('EosValidationTypeEori'),
		'rex' => $langs->transnoentities('EosValidationTypeRex'),
		'cd' => $langs->transnoentities('EosValidationTypeCd'),
		'aeo' => $langs->transnoentities('EosValidationTypeAeo'),
	);
}
