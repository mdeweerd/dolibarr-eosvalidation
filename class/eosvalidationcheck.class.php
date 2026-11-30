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
 * \file    class/eosvalidationcheck.class.php
 * \ingroup eosvalidation
 * \brief   One row of the check history (SPECIFICATION.md, FR-8):
 *          every run logs one row per checked number, entity bound.
 */

/**
 * A check history row, and its persistence in llx_eosvalidation_check.
 */
class EosValidationCheck
{
	/** @var DoliDB Database handler */
	public $db;

	/** @var string Error message of the last failure, '' when none */
	public $error = '';

	/** @var int Rowid */
	public $id;

	/** @var int Entity of the row */
	public $entity;

	/** @var int|null Third party id, null for an own company check */
	public $fk_soc;

	/** @var int 1 when the check ran on the own company */
	public $owncompany;

	/** @var string Check type: eori, rex, cd, aeo */
	public $check_type;

	/** @var string Checked number (or AEO holder name) */
	public $number;

	/** @var int Status code returned by the service */
	public $status;

	/** @var string Status description returned by the service */
	public $status_descr;

	/** @var string Raw normalized response, JSON */
	public $result;

	/** @var int User who ran the check */
	public $fk_user;

	/** @var int Creation timestamp */
	public $datec;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Insert the row (FR-8). The entity comes from the running
	 * instance, never from the caller, so a row cannot cross
	 * entities (NFR-7).
	 *
	 * @param  User   $user      User who runs the check
	 * @param  int    $fk_soc    Third party id, 0 for the own company
	 * @param  int    $owncompany 1 when the check ran on the own company
	 * @param  string $type      Check type: eori, rex, cd, aeo
	 * @param  string $number    Checked number
	 * @param  int    $status    Status code of the service
	 * @param  string $statusDescr Status description of the service
	 * @param  string $resultJson Raw normalized response, JSON
	 * @return int               Rowid of the created row, -1 on error
	 */
	public function createFromRun($user, $fk_soc, $owncompany, $type, $number, $status, $statusDescr, $resultJson)
	{
		global $conf;

		$error = 0;
		$now = dol_now();

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."eosvalidation_check"
			." (entity, fk_soc, owncompany, check_type, number, status, status_descr, result, fk_user, datec)"
			." VALUES (".(int) $conf->entity
			.", ".($owncompany ? "NULL" : ((int) $fk_soc > 0 ? (int) $fk_soc : "NULL"))
			.", ".(int) ($owncompany ? 1 : 0)
			.", '".$this->db->escape($type)."'"
			.", '".$this->db->escape($number)."'"
			.", ".(int) $status
			.", '".$this->db->escape((string) $statusDescr)."'"
			.", ".($resultJson !== null && $resultJson !== '' ? "'".$this->db->escape((string) $resultJson)."'" : "NULL")
			.", ".(is_object($user) && !empty($user->id) ? (int) $user->id : "NULL")
			.", '".$this->db->idate($now)."')";

		$this->db->begin();
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			$error++;
		}
		if ($error) {
			$this->db->rollback();
			return -1;
		}

		$this->db->commit();
		$this->id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'eosvalidation_check');

		return $this->id;
	}

	/**
	 * List the checks of a third party (FR-6), entity bound, newest
	 * first.
	 *
	 * @param  int    $fk_soc     Third party id
	 * @param  int    $owncompany 1 to list the own company checks instead
	 * @param  int    $limit      Maximum rows to return
	 * @return array<int, array{rowid: int, check_type: string, number: string, status: int, status_descr: string, fk_user: int, datec: int|string}>|int Rows, newest first, or -1 on error
	 */
	public function listForTarget($fk_soc, $owncompany = 0, $limit = 20)
	{
		global $conf;

		$sql = "SELECT c.rowid, c.check_type, c.number, c.status, c.status_descr, c.fk_user, c.datec"
			." FROM ".MAIN_DB_PREFIX."eosvalidation_check AS c"
			." WHERE c.entity = ".(int) $conf->entity
			." AND ".($owncompany ? "c.owncompany = 1" : "c.fk_soc = ".((int) $fk_soc > 0 ? (int) $fk_soc : 0))
			." ORDER BY c.datec DESC, c.rowid DESC"
			." LIMIT ".max(1, (int) $limit);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = array(
				'rowid' => (int) $obj->rowid,
				'check_type' => (string) $obj->check_type,
				'number' => (string) $obj->number,
				'status' => (int) $obj->status,
				'status_descr' => (string) $obj->status_descr,
				'fk_user' => (int) $obj->fk_user,
				'datec' => $this->db->jdate($obj->datec),
			);
		}
		$this->db->free($resql);

		return $rows;
	}
}
