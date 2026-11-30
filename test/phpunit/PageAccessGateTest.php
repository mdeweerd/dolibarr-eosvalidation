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
 * \file    test/phpunit/PageAccessGateTest.php
 * \brief   The forbidden case and the token conventions of the module
 *          pages (NFR-2, NFR-6), pinned statically so a refactor that
 *          drops the gate fails the suite without a web instance:
 *          every entry page must call accessforbidden() behind a right
 *          check, and every POST form must carry the token hidden input.
 */

use PHPUnit\Framework\TestCase;

class PageAccessGateTest extends TestCase
{
	/** Module root, two levels up from this file. */
	private function moduleRoot(): string
	{
		return dirname(__DIR__, 2);
	}

	/** Web entry points of the module: root pages and admin pages. */
	private function pageFiles(): array
	{
		$root = $this->moduleRoot();
		$files = glob($root.'/*.php') ?: [];
		foreach (glob($root.'/admin/*.php') ?: [] as $admin) {
			$files[] = $admin;
		}
		return $files;
	}

	public function testEveryPageIsAGatedForbiddenZone(): void
	{
		// NFR-2: without the right the page is a forbidden zone, never
		// a silent 200. The gate must be a module right or the admin
		// flag (admin pages), followed by accessforbidden().
		foreach ($this->pageFiles() as $page) {
			$code = (string) file_get_contents($page);
			$name = basename($page);
			self::assertStringContainsString('accessforbidden', $code, "$name never answers forbidden");
			$hasRightGate = strpos($code, "hasRight('eosvalidation', 'read')") !== false;
			$hasAdminGate = strpos($code, '$user->admin') !== false;
			self::assertTrue($hasRightGate || $hasAdminGate, "$name gates on neither the module right nor the admin flag");
			// The gate must run before any HTML is printed.
			$gatePos = $hasRightGate ? strpos($code, "hasRight('eosvalidation', 'read')") : strpos($code, '$user->admin');
			$printPos = strpos($code, 'llxHeader');
			self::assertTrue($printPos === false || $gatePos < $printPos, "$name prints the page before its access gate");
		}
	}

	public function testEveryPostFormCarriesTheToken(): void
	{
		// NFR-6: every POST form carries name="token" with newToken().
		foreach ($this->pageFiles() as $page) {
			$code = (string) file_get_contents($page);
			$name = basename($page);
			$offset = 0;
			while (($pos = strpos($code, 'method="POST"', $offset)) !== false) {
				$formStart = strrpos(substr($code, 0, $pos), '<form');
				$formEnd = strpos($code, '</form>', $pos);
				$form = substr($code, $formStart, ($formEnd === false ? strlen($code) : $formEnd - $formStart));
				self::assertStringContainsString('name="token"', $form, "$name has a POST form without the token hidden input");
				self::assertStringContainsString('newToken()', $form, "$name has a POST form whose token is not newToken()");
				$offset = $pos + 1;
			}
		}
	}

	public function testCheckPageValidatesInputBeforeAnySoapCall(): void
	{
		// NFR-4: the local format validators must run before the
		// matching SOAP call, so a syntactically wrong number never
		// reaches the interface.
		$code = (string) file_get_contents($this->moduleRoot().'/check.php');
		$pairs = array(
			'isValidEoriNumber' => '->validateEori(',
			'isValidRexNumber' => '->validateRex(',
			'isValidCdNumber' => '->validateCd(',
			'isValidIssuingCountry' => '->retrieveAeo(',
		);
		foreach ($pairs as $validator => $soapCall) {
			$validatorPos = strpos($code, $validator.'(');
			$soapPos = strpos($code, $soapCall);
			self::assertTrue($validatorPos !== false, "check.php never calls $validator");
			self::assertTrue($soapPos !== false, "check.php never issues $soapCall");
			self::assertTrue($validatorPos < $soapPos, "check.php must call $validator before $soapCall");
		}
	}
}
