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
 * \file    test/phpunit/EosValidationClientTest.php
 * \brief   Pure tests of the EOS client (class/eosvalidationclient.class.php):
 *          the XSD input validators and the four response normalizers,
 *          replayed over recorded stdClass structures. No network: the
 *          service limits (MAX_NUMBERS_PER_REQUEST, AEO_TYPES) and the
 *          field names (the dotted names of the REX and CD answers come
 *          from the live WSDLs) are pinned here, so a change of the
 *          interface or of the client is caught before any call.
 *
 *          Bootstraps against the htdocs of the CI instance the way
 *          test/phpunit/LangFallbackTest.php of the reference project
 *          does (DOLIBARR_HTDOCS).
 */

use PHPUnit\Framework\TestCase;

$htdocs = getenv('DOLIBARR_HTDOCS');
if ($htdocs && is_file($htdocs.'/master.inc.php')) {
	require_once $htdocs.'/master.inc.php';
}
require_once dirname(__DIR__, 2).'/class/eosvalidationclient.class.php';

class EosValidationClientTest extends TestCase
{
	public static function setUpBeforeClass(): void
	{
		if (!class_exists('EosValidationClient')) {
			self::fail('EosValidationClient is not loadable (class/eosvalidationclient.class.php)');
		}
	}

	public function testServiceLimits(): void
	{
		self::assertSame(10, EosValidationClient::MAX_NUMBERS_PER_REQUEST);
		self::assertSame(array('AEOC', 'AEOF', 'AEOS'), EosValidationClient::AEO_TYPES);
	}

	public function testIsValidEoriNumber(): void
	{
		self::assertTrue(EosValidationClient::isValidEoriNumber('FR0123456789'));
		self::assertTrue(EosValidationClient::isValidEoriNumber('DE1234567890ABCDE'));
		self::assertTrue(EosValidationClient::isValidEoriNumber('  FR0123456789  '), 'the validator trims');
		self::assertFalse(EosValidationClient::isValidEoriNumber(''), 'empty');
		self::assertFalse(EosValidationClient::isValidEoriNumber('FR'), 'too short');
		self::assertFalse(EosValidationClient::isValidEoriNumber('fr0123456789'), 'lower case prefix');
		self::assertFalse(EosValidationClient::isValidEoriNumber('1234567890123456'), 'no country prefix');
		self::assertFalse(EosValidationClient::isValidEoriNumber('FR01234567890123456'), '17 chars after the prefix: over the XSD total');
	}

	public function testIsValidRexNumber(): void
	{
		self::assertTrue(EosValidationClient::isValidRexNumber('FRREX123456789'));
		self::assertFalse(EosValidationClient::isValidRexNumber('frREX123456789'), 'lower case');
		self::assertFalse(EosValidationClient::isValidRexNumber('FR123456789'), 'no REX marker');
		self::assertFalse(EosValidationClient::isValidRexNumber('FRREX'.str_repeat('A', 40)), 'over the 35 char XSD max');
	}

	public function testIsValidLooseNumbers(): void
	{
		self::assertTrue(EosValidationClient::isValidEoriNumberLoose('FR0123456789'));
		self::assertFalse(EosValidationClient::isValidEoriNumberLoose('FR01234567890123456'), 'over the 17 char max');
		self::assertFalse(EosValidationClient::isValidEoriNumberLoose("FR0123\n"), 'multi line');
		self::assertTrue(EosValidationClient::isValidTinNumber('1234567890123456789'));
		self::assertFalse(EosValidationClient::isValidTinNumber('12345678901234567890'), 'over the 19 char max');
		self::assertTrue(EosValidationClient::isValidCdNumber('CD-2026-0001'));
		self::assertFalse(EosValidationClient::isValidCdNumber(''), 'empty');
		self::assertTrue(EosValidationClient::isValidIssuingCountry('FR'));
		self::assertFalse(EosValidationClient::isValidIssuingCountry('FRA'), 'not 2 letters');
		self::assertFalse(EosValidationClient::isValidIssuingCountry('fr'), 'lower case');
	}

	/** A stdClass shaped like the SoapClient tree of a valid answer. */
	private function eoriFixture(): stdClass
	{
		$item = (object) array(
			'eori' => 'FR0123456789',
			'status' => '0',
			'statusDescr' => 'Valid',
			'name' => 'ACME SARL',
			'street' => '1 RUE DE TEST',
			'postalCode' => '75000',
			'city' => 'PARIS',
			'country' => 'FR',
		);
		$return = (object) array(
			'requestDate' => '2026-11-30T10:00:00',
			'result' => array($item),
		);
		return (object) array('return' => $return);
	}

	public function testNormalizeEoriResponseValid(): void
	{
		$normalized = EosValidationClient::normalizeEoriResponse($this->eoriFixture());
		self::assertSame('2026-11-30T10:00:00', $normalized['requestDate']);
		self::assertSame('', $normalized['errorDescription']);
		self::assertCount(1, $normalized['results']);
		$first = $normalized['results'][0];
		self::assertSame('FR0123456789', $first['number']);
		self::assertSame(0, $first['status']);
		self::assertTrue($first['valid']);
		self::assertSame('ACME SARL', $first['name']);
		self::assertSame('75000', $first['postalCode']);
		self::assertSame('', $first['errorReason']);
	}

	public function testNormalizeEoriResponseInvalid(): void
	{
		$item = (object) array(
			'eori' => 'FR0000000000',
			'status' => '1',
			'statusDescr' => 'Not valid',
			'errorReason' => 'EORI not known',
		);
		$normalized = EosValidationClient::normalizeEoriResponse(
			(object) array('return' => (object) array('result' => array($item)))
		);
		self::assertFalse($normalized['results'][0]['valid']);
		self::assertSame(1, $normalized['results'][0]['status']);
		self::assertSame('EORI not known', $normalized['results'][0]['errorReason']);
	}

	public function testNormalizeEoriResponseEmptyAnswer(): void
	{
		// No result element at all: the normalizer answers an empty
		// result list, never a fatal.
		$normalized = EosValidationClient::normalizeEoriResponse(null);
		self::assertSame(array(), $normalized['results']);
		self::assertSame('', $normalized['requestDate']);
	}

	public function testNormalizeRexResponseDottedNames(): void
	{
		$item = (object) array(
			'rex.number' => 'FRREX123456789',
			'status' => '0',
			'statusDescr' => 'Valid',
			'eori.number' => 'FR0123456789',
			'tin.number' => '1234567890123',
		);
		$normalized = EosValidationClient::normalizeRexResponse(
			(object) array('return' => (object) array('result' => array($item)))
		);
		self::assertSame('FRREX123456789', $normalized['results'][0]['number']);
		self::assertSame('FR0123456789', $normalized['results'][0]['eoriNumber']);
		self::assertSame('1234567890123', $normalized['results'][0]['tinNumber']);
		self::assertTrue($normalized['results'][0]['valid']);
	}

	public function testNormalizeCdResponseDottedNames(): void
	{
		$item = (object) array(
			'cd.number' => 'CD-2026-0001',
			'cd.subtype' => 'CUSTODY',
			'status' => '0',
			'statusDescr' => 'Valid',
			'customs.office' => 'FR0001',
			'holder' => (object) array('name' => 'ACME SARL'),
		);
		$normalized = EosValidationClient::normalizeCdResponse(
			(object) array('return' => (object) array('result' => array($item)))
		);
		self::assertSame('CD-2026-0001', $normalized['results'][0]['number']);
		self::assertSame('CUSTODY', $normalized['results'][0]['subtype']);
		self::assertSame('FR0001', $normalized['results'][0]['customsOffice']);
		self::assertSame('ACME SARL', $normalized['results'][0]['holderName']);
	}

	public function testNormalizeAeoResponse(): void
	{
		$item = (object) array(
			'authorisationHolderName' => 'ACME SARL',
			'issuingCountry' => 'FR',
			'competentCustomsAuthority' => 'DIR NORD',
			'authorisationType' => 'AEOC',
			'effectiveDate' => '2025-01-01',
		);
		$normalized = EosValidationClient::normalizeAeoResponse(
			(object) array('return' => (object) array('result' => array($item)))
		);
		self::assertSame('ACME SARL', $normalized['results'][0]['authorisationHolderName']);
		self::assertSame('FR', $normalized['results'][0]['issuingCountry']);
		self::assertSame('AEOC', $normalized['results'][0]['authorisationType']);
		self::assertSame('2025-01-01', $normalized['results'][0]['effectiveDate']);
	}
}
