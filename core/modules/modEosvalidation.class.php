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
 * \file    core/modules/modEosvalidation.class.php
 * \ingroup eosvalidation
 * \brief   Description and activation file for the module
 *          eosvalidation: validates EORI, REX and CD numbers and
 *          retrieves AEO authorisations through the EU EOS open
 *          interface (SPECIFICATION.md, FR list).
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Module descriptor.
 */
class modEosvalidation extends DolibarrModules
{
	/**
	 * Constructor. Defines names, constants, directories, boxes, hooks
	 * and permissions.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;

		$this->db = $db;
		// Unique module id. External modules use ids >= 100000; this
		// one is 523700 and must be reserved on the Dolibarr wiki page
		// "List of modules id" (PLAN.md, Phase 0).
		$this->numero = 523700;
		$this->rights_class = 'eosvalidation';
		$this->family = "technic";
		$this->module_position = '500';
		// 'Eosvalidation' so the conf key is MAIN_MODULE_EOSVALIDATION
		// and isModEnabled('eosvalidation') reads it.
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "Validate EORI, REX and CD numbers and retrieve AEO authorisations through the EU EOS open interface";
		$this->descriptionlong = "Adds a check link next to the EORI number of a third party and of the own company, runs the validation against the European Commission EOS SOAP services (EORI, REX, CD, AEO) and keeps the history of the checks run.";
		$this->editor_name = 'MDW';
		$this->editor_url = 'https://github.com/mdeweerd';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
		$this->picto = 'globe';

		$this->config_page_url = array("config.php@eosvalidation");

		$this->langfiles = array("eosvalidation@eosvalidation");

		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		// The idprofurl hook context and the MAIN_INFO_PROFID5..10 rows
		// of admin/company.php are the surfaces the module hooks into;
		// the CI proves the module against the 24.0 series only.
		$this->need_dolibarr_version = array(24, 0);
		$this->phpmin = array(7, 4);
		$this->need_javascript_ajax = 0;

		$this->dirs = array();

		// Constants added at activation (guarded inserts, idempotent
		// replay on every re-activation).
		$this->const = array(
			// FR-9: professional id slot holding the EORI number of a
			// third party (societe card idprofN) and of the own company
			// (MAIN_INFO_PROFIDN of admin/company.php). FR uses 5.
			0 => array('EOSVALIDATION_EORI_IDPROF', 'chaine', '5', 'Professional id slot (1-10) holding the EORI number', 0),
			// NFR-9: SOAP timeout of the EU EOS validation services.
			1 => array('EOSVALIDATION_SOAP_TIMEOUT', 'chaine', '10', 'SOAP timeout of the EU EOS validation services, in seconds', 0),
		);

		// Hooks the module registers for. Every context used:
		// - idprofurl: FR-5, the core Societe::id_prof_url() calls the
		//   getIdProfUrl hook per professional id row (card view mode).
		// - admincompany: FR-7, the own company setup page
		//   (admin/company.php) for the check link injection.
		// - thirdpartycard: FR-5 in edit mode, societe/card.php
		//   action=edit, for the check link injection next to the EORI
		//   input (the idprofurl hook only runs in view mode).
		$this->module_parts = array(
			'hooks' => array('idprofurl', 'admincompany', 'thirdpartycard'),
		);

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		$this->rights = array();
		$r = 0;

		// FR-1..FR-9 are gated by this single right: runs and reads
		// checks. Lives in $user->rights->eosvalidation->read, tested
		// with hasRight('eosvalidation', 'read').
		$this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
		$this->rights[$r][1] = 'Run EU EOS validations (EORI, REX, CD, AEO)';
		$this->rights[$r][4] = 'read';
		$r++;

		// Third party tab (FR-6): opens the check page of the third
		// party, gated by the module right. The module directory name
		// is fixed ("eosvalidation", as in rights_class and langfiles):
		// deriving it from the real path of this file breaks when the
		// module is deployed through a symlink whose name differs from
		// the repository directory.
		$this->tabs = array();
		$r = 0;
		$this->tabs[$r] = array(
			'data' => 'thirdparty:+eosvalidation:EOSValidation:eosvalidation@eosvalidation:$user->hasRight("eosvalidation", "read"):/eosvalidation/check.php?socid=__ID__',
			'entity' => 0,
		);
	}

	/**
	 * Activation: create the module table (idempotent statements only,
	 * replayed at every activation), then replay the activation data
	 * of the descriptor.
	 *
	 * @param  string $options Options when enabling module
	 * @return int             1 if OK, 0 on failure
	 */
	public function init($options = '')
	{
		// Create the table of the module at activation. The statements
		// are idempotent: an off/on cycle replays them harmlessly
		// (SPECIFICATION FR-8 acceptance).
		$result = $this->_load_tables('/custom/eosvalidation/sql/');
		if ($result < 0) {
			return -1; // Do not activate the module when a SQL statement failed
		}

		// Dolibarr never refreshes an existing tab row of llx_const:
		// insert_tabs() tolerates a duplicate row and delete_tabs()
		// removes only the rows of the current entity, so the tab
		// declared with 'entity' => 0 keeps the condition of the
		// version that was first activated forever. The module owns
		// its tab constants: it drops them before _init() replays
		// insert_tabs(), so every activation writes the condition of
		// the current descriptor.
		$err = 0;
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."const"
			." WHERE name LIKE '".$this->db->escape($this->const_name)."_TABS%'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			$err++;
		}

		return $this->_init(array(), $options) + $err;
	}

	/**
	 * Deactivation: nothing to remove beyond what _remove() handles
	 * (the activation data). The history table is kept on purpose: the
	 * log outlives the off/on cycles.
	 *
	 * @param  string $options Options when disabling module
	 * @return int             1 if OK, 0 on failure
	 */
	public function remove($options = '')
	{
		$sql = array();

		return $this->_remove($sql, $options);
	}
}
