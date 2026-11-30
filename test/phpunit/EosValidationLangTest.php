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
 * \file    test/phpunit/EosValidationLangTest.php
 * \brief   The module ships only en_US and fr_FR lang files: a user on
 *          another English variant (en_IN, en_GB, ...) must still get
 *          translated strings, through the core fallback chain
 *          xx_YY -> xx_XX -> en_US of Translate::load(). The keys the
 *          check page, the setup page and the hook links are built from
 *          are pinned here: a raw key surfacing on a page means the
 *          domain was not loaded or the key is missing.
 *
 *          Bootstraps against the htdocs of the CI instance
 *          (DOLIBARR_HTDOCS, see .github/workflows/test.yml).
 */

use PHPUnit\Framework\TestCase;

$htdocs = getenv('DOLIBARR_HTDOCS');
if ($htdocs && is_file($htdocs.'/master.inc.php')) {
	require_once $htdocs.'/master.inc.php';
}

class EosValidationLangTest extends TestCase
{
	public static function setUpBeforeClass(): void
	{
		if (empty($GLOBALS['langs']) || !is_object($GLOBALS['langs'])) {
			self::fail('DOLIBARR_HTDOCS must point at the htdocs of a Dolibarr instance (see .github/workflows/test.yml)');
		}
	}

	/** Keys the check page, the setup page and the hook links use. */
	private function moduleKeys(): array
	{
		return array(
			'EOSValidation',
			'EosValidationDesc',
			'EosValidationDescLong',
			'EosValidationCheckOnEOS',
			'EosValidationHelpCheckEori',
			'EosValidationRunCheck',
			'EosValidationLastResult',
			'EosValidationHistory',
			'EosValidationNoHistory',
			'EosValidationNumber',
			'EosValidationStatus',
			'EosValidationStatusOk',
			'EosValidationStatusKo',
			'EosValidationEoriSlot',
			'EosValidationNoEori',
			'EosValidationErrorInvalidFormat',
			'EosValidationErrorEmptyAnswer',
			'EosValidationErrorInvalidRex',
			'EosValidationErrorInvalidCd',
			'EosValidationErrorInvalidEoriLoose',
			'EosValidationErrorInvalidTin',
			'EosValidationErrorInvalidAeoHolder',
			'EosValidationErrorInvalidAeoCountry',
			'EosValidationErrorNoAeoType',
			'EosValidationCheckType',
			'EosValidationChangeType',
			'EosValidationRexNumber',
			'EosValidationCdNumber',
			'EosValidationOptionalEori',
			'EosValidationOptionalTin',
			'EosValidationAeoHolderName',
			'EosValidationAeoIssuingCountry',
			'EosValidationAeoTypes',
			'EosValidationAeoEmptyList',
			'EosValidationAeoResultCount',
			'EosValidationFieldErrorReason',
			'EosValidationFieldEoriNumber',
			'EosValidationFieldTinNumber',
			'EosValidationFieldSubtype',
			'EosValidationFieldCustomsOffice',
			'EosValidationFieldHolderName',
			'EosValidationFieldAuthorisationHolderName',
			'EosValidationFieldIssuingCountry',
			'EosValidationFieldCompetentCustomsAuthority',
			'EosValidationFieldAuthorisationType',
			'EosValidationFieldEffectiveDate',
			'EosValidationTypeEori',
			'EosValidationTypeRex',
			'EosValidationTypeCd',
			'EosValidationTypeAeo',
			'EosValidationConfigEoriSlot',
			'EosValidationConfigEoriSlotHelp',
			'EosValidationConfigTimeout',
			'EosValidationConfigTimeoutHelp',
			'EosValidationAboutInterface',
		);
	}

	public function testEnUsTranslatesTheModuleKeys(): void
	{
		global $langs;

		$langs->setDefaultLang('en_US');
		$langs->loadLangs(array('eosvalidation@eosvalidation'));
		foreach ($this->moduleKeys() as $key) {
			self::assertNotSame($key, $langs->trans($key), "en_US does not translate $key");
		}
	}

	public function testFrFrTranslatesTheModuleKeys(): void
	{
		global $langs;

		$langs->setDefaultLang('fr_FR');
		$langs->loadLangs(array('eosvalidation@eosvalidation'));
		foreach ($this->moduleKeys() as $key) {
			self::assertNotSame($key, $langs->trans($key), "fr_FR does not translate $key");
		}
	}

	public function testEnInFallsBackToEnUsForTheModuleKeys(): void
	{
		global $langs;

		// The module ships no en_IN lang file: the core fallback chain
		// (xx_YY -> xx_XX -> en_US) must resolve the keys from en_US.
		$langs->setDefaultLang('en_IN');
		$langs->loadLangs(array('eosvalidation@eosvalidation'));
		foreach ($this->moduleKeys() as $key) {
			self::assertNotSame($key, $langs->trans($key), "en_IN shows the raw key $key: the fallback to en_US is broken");
		}
	}

	public function testHelpKeysArePlainText(): void
	{
		global $langs;

		// The help bubble and the button labels go through
		// transnoentities(): the translations must carry no HTML
		// entities to begin with, or the bubble shows them literally.
		$langs->setDefaultLang('fr_FR');
		$langs->loadLangs(array('eosvalidation@eosvalidation'));
		foreach (array('EosValidationHelpCheckEori', 'EosValidationCheckOnEOS', 'EosValidationConfigEoriSlotHelp') as $key) {
			self::assertStringNotContainsString('&', $langs->transnoentities($key), "fr_FR $key carries HTML entities");
		}
	}
}
