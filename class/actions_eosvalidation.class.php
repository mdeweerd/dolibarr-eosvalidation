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
	 * The link opens the check page in an in-page modal dialog (jQuery
	 * UI dialog, the core dialog mechanism), not in a browser window:
	 * the dialog holds an iframe of the check page requested with
	 * dol_openinpopup=1, the core parameter that makes llxHeader render
	 * the page without the top and left menus. If jQuery UI is absent,
	 * the onclick falls back to newpopup() (the window.open wrapper of
	 * core/js/lib_head.js.php). The real href stays, so without
	 * JavaScript the link still opens the page in the current tab.
	 *
	 * @param  string $url    URL of the check page
	 * @return string         The link HTML with its help bubble (NFR-8)
	 */
	private function checkLink($url)
	{
		global $langs;

		$langs->load('eosvalidation@eosvalidation');
		$label = $langs->transnoentities('EosValidationCheckOnEOS');
		// The dialog variant of the page: no menus (core parameter).
		$url .= (strpos($url, '?') === false ? '?' : '&') . 'dol_openinpopup=1';
		// dol_escape_js keeps the strings valid inside the JS; the
		// onclick attribute itself is HTML-escaped as a whole.
		$jsurl = dol_escape_js($url);
		$jstitle = dol_escape_js($label);
		$onclick = 'if (jQuery.ui && jQuery.ui.dialog) {'
			.'jQuery(\'<div class="eosvalidation-dialog"><iframe src="'.$jsurl.'" style="width:100%;height:100%;border:0"></iframe></div>\')'
			.'.dialog({title:\''.$jstitle.'\', width:900, height:650, modal:true});'
			.'} else { newpopup(\''.$jsurl.'\',\''.$jstitle.'\',900,650); } return false;';
		// NFR-8: help bubble on the link, hover and touch.
		$link = '<a class="eosvalidation-check" href="'.dol_escape_htmltag($url).'" onclick="'.dol_escape_htmltag($onclick).'">'.dol_escape_htmltag($label).'</a>';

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
	 * Inject the check link next to the EORI input of two pages:
	 * - the own company page (FR-7): Setup - Company/Foundation
	 *   (admin/company.php), the row of the configured slot (input id
	 *   profid<slot>, default profid5, value stored in
	 *   MAIN_INFO_PROFID<slot>);
	 * - the third party card in edit mode (FR-5): societe/card.php with
	 *   action=edit, the input of the configured slot (name
	 *   idprof<slot>), the way the core shows its VAT check link next
	 *   to the tva_intra input of the same form.
	 *
	 * Those pages have no printable hook near their field rows, so the
	 * link is appended client side by a small jQuery block printed
	 * during the addHtmlHeader hook: llxHeader() executes that hook at
	 * the end of the <head> of every page, after the core jQuery
	 * include (verified in the 24.0 core, main.inc.php). The pages
	 * still work with or without JavaScript: the link is an addition,
	 * never a dependency.
	 *
	 * @param  array<string, mixed> $parameters Parameters of the hook call
	 * @return int                0
	 */
	public function addHtmlHeader($parameters)
	{
		global $user;

		// The hook runs inside llxHeader(), where no module page has
		// loaded the lib yet: load it here, or the call to
		// eosvalidation_eori_idprof_slot() below is a fatal "undefined
		// function" on the hooked pages.
		dol_include_once('/eosvalidation/lib/eosvalidation.lib.php');

		$context = isset($parameters['context']) ? $parameters['context'] : null;
		if (!is_string($context)) {
			return 0;
		}
		// The own company setup page (its contexts are admincompany and
		// globaladmin, verified in the 24.0 core) ...
		$onAdminCompany = strpos($context, 'admincompany') !== false;
		// ... and the third party card in edit mode (context
		// thirdpartycard, action=edit on an existing third party).
		$onThirdpartyEdit = strpos($context, 'thirdpartycard') !== false
			&& GETPOST('action', 'aZ09') === 'edit'
			&& GETPOSTINT('socid') > 0;
		if (!$onAdminCompany && !$onThirdpartyEdit) {
			return 0;
		}
		// No link without the module right (NFR-2); the own company
		// setup page is for admins only.
		if (!$user->hasRight('eosvalidation', 'read')) {
			return 0;
		}
		if ($onAdminCompany && !$user->admin) {
			return 0;
		}

		$slot = eosvalidation_eori_idprof_slot();
		if ($onAdminCompany) {
			$link = $this->checkLink(DOL_URL_ROOT.'/custom/eosvalidation/check.php?mode=owncompany');
			// Single quoted PHP, double quotes literal: the emitted JS
			// must be jQuery("#profid5"), not jQuery(\"#profid5\") -
			// a backslash outside a JS string is a syntax error and
			// the whole ready handler would die silently.
			$selectorJs = 'jQuery("#profid'.$slot.'")';
		} else {
			$link = $this->checkLink(DOL_URL_ROOT.'/custom/eosvalidation/check.php?socid='.GETPOSTINT('socid'));
			// The input of the slot in the edit form, by name: the id
			// attribute of the core field is not pinned.
			$selectorJs = 'jQuery(\'input[name="idprof'.$slot.'"]\')';
		}

		// json_encode produces a JS string literal from the HTML
		// (quotes and entities included), so the block stays valid
		// whatever the translations contain. The nonce keeps the
		// block valid under the core Content Security Policy.
		// phpcs:ignore
		$this->resprints = "\n".'<script type="text/javascript" nonce="'.getNonce().'">'."\n"
			."jQuery(document).ready(function() {\n"
			."\tvar where = ".$selectorJs.";\n"
			."\tif (where.length > 0) { where.after(".json_encode(' '.$link)."); }\n"
			."});\n"
			."</script>\n";

		return 0;
	}
}
