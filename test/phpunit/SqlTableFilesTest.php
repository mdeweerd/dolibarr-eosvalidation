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
 * \file    test/phpunit/SqlTableFilesTest.php
 * \brief   DolibarrModules::_load_tables() runs only the sql files whose
 *          name starts with "llx_" (substr($file, 0, 4) == 'llx_'), then
 *          replays them on every activation. A file named otherwise is
 *          silently skipped: the module activates, but its table never
 *          exists and every page touching it logs SQL errors. This pins
 *          the convention so the table is really created at activation.
 */

use PHPUnit\Framework\TestCase;

class SqlTableFilesTest extends TestCase
{
	/** Module root, two levels up from this file. */
	private function moduleRoot(): string
	{
		return dirname(__DIR__, 2);
	}

	public function testEverySqlFileStartsWithTheLlxUnderscorePrefix(): void
	{
		$files = glob($this->moduleRoot().'/sql/*.sql') ?: [];
		self::assertNotEmpty($files, 'no sql file found: the activation would create no table');
		foreach ($files as $file) {
			self::assertStringStartsWith(
				'llx_',
				basename($file),
				basename($file).' is skipped by DolibarrModules::_load_tables() (it requires the llx_ prefix): rename it so the table is created at activation'
			);
		}
	}

	public function testTableStatementsAreIdempotent(): void
	{
		// The sql files are replayed on every activation (off/on cycle),
		// so every CREATE TABLE must be guarded.
		foreach (glob($this->moduleRoot().'/sql/*.sql') ?: [] as $file) {
			$code = (string) file_get_contents($file);
			if (preg_match_all('/CREATE TABLE/i', $code, $m)) {
				self::assertMatchesRegularExpression(
					'/CREATE TABLE IF NOT EXISTS/i',
					$code,
					basename($file).' must create its table with CREATE TABLE IF NOT EXISTS (the file is replayed at every activation)'
				);
			}
		}
	}
}
