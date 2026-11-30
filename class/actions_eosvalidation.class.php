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
 * \file    class/actions_eosvalidation.class.php
 * \ingroup eosvalidation
 * \brief   Hooks of the module: the check link next to the EORI entry
 *          of the third party card (FR-5, hook context idprofurl) and
 *          of the own company page (FR-7, hook context admincompany,
 *          through addHtmlHeader). No core file is modified (NFR-1).
 */

/**
 * Hook actions of the module.
 */
class Actionseosvalidation
{
	/** @var DoliDB Database handler */
	public $db;

	/** @var string Output of the hook, collected by the core */
	public $resprints;

	/** @var array<int, string> Errors */
	public $errors = array();

	/** @var string Error string */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * The check link shown next to the EORI entry of a third party
	 * (FR-5). Helper shared by the two hooks.
	 *
	 * @param  string $url    URL of the check page
	 * @return string         The link HTML with its help bubble (NFR-8)
	 */
	private function checkLink($url)
	{
		global $langs;

		$langs->load('eosvalidation@eosvalidation');
		$url = dol_escape_htmltag($url);
		// NFR-8: help bubble on the link, hover and touch.
		$link = '<a class="eosvalidation-check" href="'.$url.'">'.dol_escape_htmltag($langs->transnoentities('EosValidationCheckOnEOS')).'</a>';

		return $link . ' ' . img_picto($langs->transnoentities('EosValidationHelpCheckEori'), 'help', 'class="pictohelp"');
	}

	/**
	 * Answer the idprofurl hook of the third party card (FR-5).
	 *
	 * The core calls Societe::id_prof_url() per professional id row of
	 * the third party card (societe/card.php), which runs the
	 * getIdProfUrl hook on the 'idprofurl' context and returns
	 * $hookmanager->resPrint when a hook answered. Returning nothing
	 * (0) for every other slot keeps the core behaviour of those
	 * slots untouched (their country registry links).
	 *
	 * @param  array<string, mixed> $parameters Parameters: idprof (1-10), company (Societe)
	 * @param  Societe  $object     The third party
	 * @param  string   $action     Current action
	 * @return int                   1 to answer, 0 to let the core answer
	 */
	public function getIdProfUrl($parameters, &$object, &$action)
	{
		global $user;

		$idprof = isset($parameters['idprof']) && is_numeric($parameters['idprof']) ? (int) $parameters['idprof'] : 0;
		if ($idprof <= 0 || !is_object($object) || empty($object->id)) {
			return 0; // Not a third party row: keep the core behaviour
		}
		// Only the configured EORI slot is ours (FR-9 const, default 5).
		$slot = max(1, (int) getDolGlobalString('EOSVALIDATION_EORI_IDPROF', '5'));
		if ($idprof !== $slot) {
			return 0;
		}
		if (!$user->hasRight('eosvalidation', 'read')) {
			return 0; // No link without the module right (NFR-2)
		}

		$key = 'idprof' . $slot;
		$eori = isset($object->$key) ? trim((string) $object->$key) : '';
		if ($eori === '') {
			return 0; // Nothing to check
		}

		$this->resprints = $this->checkLink(DOL_URL_ROOT.'/custom/eosvalidation/check.php?socid='.((int) $object->id));

		return 1; // Answered: the core prints our link instead of its own
	}

	/**
	 * Inject the check link next to the EORI input of the own company
	 * page (FR-7): Setup - Company/Foundation (admin/company.php),
	 * the row of the configured slot (input id profid<slot>, default
	 * profid5, value stored in MAIN_INFO_PROFID<slot>).
	 *
	 * The page has no printable hook near its field rows, so the link
	 * is appended client side by a small jQuery block printed during
	 * the addHtmlHeader hook: llxHeader() executes that hook at the
	 * end of the <head> of every page, after the core jQuery include
	 * (verified in the 24.0 core, main.inc.php). The page still works
	 * with or without JavaScript: the link is an addition, never a
	 * dependency.
	 *
	 * @param  array<string, mixed> $parameters Parameters of the hook call
	 * @return int                0
	 */
	public function addHtmlHeader($parameters)
	{
		global $user;

		// Only the own company setup page (its contexts are
		// admincompany and globaladmin, verified in the 24.0 core).
		$context = isset($parameters['context']) ? $parameters['context'] : null;
		if (!is_string($context) || strpos($context, 'admincompany') === false) {
			return 0;
		}
		// No link without the module right on an admin page (NFR-2).
		if (!$user->admin || !$user->hasRight('eosvalidation', 'read')) {
			return 0;
		}

		$slot = eosvalidation_eori_idprof_slot();
		$link = $this->checkLink(DOL_URL_ROOT.'/custom/eosvalidation/check.php?mode=owncompany');

		// json_encode produces a JS string literal from the HTML
		// (quotes and entities included), so the block stays valid
		// whatever the translations contain. The nonce keeps the
		// block valid under the core Content Security Policy.
		// phpcs:ignore
		$this->resprints = "\n".'<script type="text/javascript" nonce="'.getNonce().'">'."\n"
			."jQuery(document).ready(function() {\n"
			."\tvar where = jQuery(\"#profid".$slot."\");\n"
			."\tif (where.length > 0) { where.after(".json_encode(' '.$link)."); }\n"
			."});\n"
			."</script>\n";

		return 0;
	}
}
