-- Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <https://www.gnu.org/licenses/>.

-- Table of the check history (SPECIFICATION.md, FR-8): one row per
-- checked number and per run.
--
-- The file is replayed by DolibarrModules::_load_tables() on every
-- module activation, so every statement must be idempotent
-- (setup-new-project skill reference, dolibarr-module.md).

CREATE TABLE IF NOT EXISTS llx_eosvalidation_check (
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_soc integer NULL,
	owncompany smallint DEFAULT 0 NOT NULL,
	check_type varchar(10) NOT NULL,
	number varchar(512) NOT NULL,
	status integer NOT NULL,
	status_descr varchar(255),
	result text NULL,
	fk_user integer NULL,
	datec datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
