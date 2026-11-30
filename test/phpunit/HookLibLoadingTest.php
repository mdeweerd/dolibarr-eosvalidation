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
 * \file    test/phpunit/HookLibLoadingTest.php
 * \brief   Pins the hook runtime context: the hook class runs inside
 *          core pages (llxHeader, Societe::id_prof_url) where no module
 *          page has loaded lib/eosvalidation.lib.php, so the class
 *          itself must load the lib before calling its functions.
 *          Without that include, addHtmlHeader fatals with "Call to
 *          undefined function eosvalidation_eori_idprof_slot()" on
 *          every admincompany page (admin/company.php) - the failure
 *          this test exists to keep out, pinned statically so it fails
 *          without a web instance.
 */

use PHPUnit\Framework\TestCase;

class HookLibLoadingTest extends TestCase
{
	/** Module root, two levels up from this file. */
	private function moduleRoot(): string
	{
		return dirname(__DIR__, 2);
	}

	public function testHookClassLoadsTheLib(): void
	{
		$code = (string) file_get_contents($this->moduleRoot().'/class/actions_eosvalidation.class.php');
		self::assertMatchesRegularExpression(
			'/(dol_include_once|include_once|require_once)\s*\(?.*eosvalidation\.lib\.php/',
			$code,
			'actions_eosvalidation.class.php must load lib/eosvalidation.lib.php itself: in the hook context no module page has loaded it'
		);
	}

	public function testLibIsLoadedBeforeAnyLibFunctionCall(): void
	{
		$code = (string) file_get_contents($this->moduleRoot().'/class/actions_eosvalidation.class.php');
		// Comments may name the functions (a comment is not a call):
		// strip them before locating the include and the calls.
		$code = (string) preg_replace('/\/\*.*?\*\//s', '', $code);
		$code = (string) preg_replace('/\/\/[^\n]*/', '', $code);
		$loadPos = strpos($code, 'eosvalidation.lib.php');
		self::assertNotFalse($loadPos, 'the hook class never loads eosvalidation.lib.php');
		// Every helper of the lib the hook class calls must be defined
		// by the time the hook runs: the include has to precede the
		// calls, not trail them.
		foreach (array('eosvalidation_eori_idprof_slot', 'eosvalidation_thirdparty_eori', 'eosvalidation_owncompany_eori', 'eosvalidation_check_types') as $func) {
			$callPos = strpos($code, $func.'(');
			if ($callPos !== false) {
				self::assertTrue(
					$loadPos < $callPos,
					"the lib include must precede the call to $func() in actions_eosvalidation.class.php"
				);
			}
		}
	}

	public function testCheckLinkOpensInPageDialog(): void
	{
		// FR-5/FR-7: the check link opens the check page in an in-page
		// modal dialog (jQuery UI dialog + iframe, the core dialog
		// mechanism) requesting dol_openinpopup=1 so the page renders
		// without menus; newpopup() stays only as fallback. The real
		// href stays, so without JavaScript the page still opens in the
		// current tab.
		$code = (string) file_get_contents($this->moduleRoot().'/class/actions_eosvalidation.class.php');
		self::assertStringContainsString('eosvalidation-dialog', $code, 'the check link must build an in-page dialog');
		self::assertMatchesRegularExpression('/\.dialog\(\{/', $code, 'the check link must open a jQuery UI dialog');
		self::assertStringContainsString('dol_openinpopup=1', $code, 'the dialog must load the check page with dol_openinpopup=1 (no menus)');
		self::assertMatchesRegularExpression(
			'/<a class="eosvalidation-check" href="\'/',
			$code,
			'the check link must keep a real href (the no-JavaScript fallback), not href="#"'
		);
	}

	public function testAdminCompanySelectorIsValidJavaScript(): void
	{
		// Regression: the admincompany selector was emitted as
		// jQuery(\"#profid5\") - a backslash outside a JS string literal
		// is a syntax error, so the whole document.ready handler died
		// silently and no link appeared on admin/company.php (the
		// thirdpartycard selector was correct, which is why the card
		// edit page worked). Run the hook with stubbed core symbols and
		// assert the emitted JS.
		$root = $this->moduleRoot();
		if (!defined('DOL_URL_ROOT')) {
			define('DOL_URL_ROOT', '');
		}
		if (!function_exists('eosvalidation_test_stub_getDolGlobalString')) {
			eval('
				function eosvalidation_test_stub_getDolGlobalString($k, $d = "") { return $d; }
				function eosvalidation_test_stub_getNonce() { return "nonce"; }
				function eosvalidation_test_stub_escape_htmltag($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
				function eosvalidation_test_stub_escape_js($s) { return addslashes((string) $s); }
				function eosvalidation_test_stub_img_picto($alt, $picto, $more = "") { return ""; }
				function eosvalidation_test_stub_GETPOST($k, $c = "") { return isset($GLOBALS["__eos_test_get"][$k]) ? $GLOBALS["__eos_test_get"][$k] : ""; }
				function eosvalidation_test_stub_GETPOSTINT($k) { return (int) eosvalidation_test_stub_GETPOST($k); }
				function eosvalidation_test_stub_dol_include_once($path) { include_once ' . var_export($root, true) . ' . substr($path, strlen("/eosvalidation")); }
			');
		}
		foreach (array(
			'getDolGlobalString' => 'eosvalidation_test_stub_getDolGlobalString',
			'getNonce' => 'eosvalidation_test_stub_getNonce',
			'dol_escape_htmltag' => 'eosvalidation_test_stub_escape_htmltag',
			'dol_escape_js' => 'eosvalidation_test_stub_escape_js',
			'img_picto' => 'eosvalidation_test_stub_img_picto',
			'GETPOST' => 'eosvalidation_test_stub_GETPOST',
			'GETPOSTINT' => 'eosvalidation_test_stub_GETPOSTINT',
			'dol_include_once' => 'eosvalidation_test_stub_dol_include_once',
		) as $real => $stub) {
			if (!function_exists($real) && function_exists($stub)) {
				eval('function '.$real.'(...$args) { return '.$stub.'(...$args); }');
			}
		}

		$oldUser = isset($GLOBALS['user']) ? $GLOBALS['user'] : null;
		$oldLangs = isset($GLOBALS['langs']) ? $GLOBALS['langs'] : null;
		$GLOBALS['user'] = new class {
			public $admin = true;
			public function hasRight($m, $r) { return true; }
		};
		$GLOBALS['langs'] = new class {
			public function load($f) {}
			public function transnoentities($k) { return $k; }
		};
		$GLOBALS['__eos_test_get'] = array('action' => '', 'socid' => '0');

		require_once $root.'/class/actions_eosvalidation.class.php';
		$actions = new Actionseosvalidation(null);
		$actions->addHtmlHeader(array('context' => 'admincompany,globaladmin'));
		$out = (string) $actions->resprints;

		$GLOBALS['user'] = $oldUser;
		$GLOBALS['langs'] = $oldLangs;
		unset($GLOBALS['__eos_test_get']);

		self::assertMatchesRegularExpression(
			'/jQuery\("#profid\d+"\)/',
			$out,
			'the admincompany selector must be valid JS: jQuery("#profid5"), no backslash outside a string'
		);
		self::assertStringNotContainsString('jQuery(\\"', $out, 'the emitted selector must not contain an escaped quote outside a JS string');
	}

	public function testEveryHookContextPageIsSmoked(): void
	{
		// The core pages the module hooks into (descriptor
		// module_parts: idprofurl on societe/card.php view, thirdpartycard
		// on the card edit, admincompany on admin/company.php) must be in
		// the page smoke, with the marker of the injected link, so a fatal
		// or a silent hook on one of them fails the pipeline.
		$smoke = (string) file_get_contents($this->moduleRoot().'/.ci/scripts/smoke-pages.sh');
		foreach (array('/societe/card.php?socid=1', '/societe/card.php?socid=1&action=edit', '/admin/company.php') as $page) {
			self::assertStringContainsString($page, $smoke, "$page is not in the page smoke");
		}
		self::assertStringContainsString('eosvalidation-check', $smoke, 'the page smoke expects no injected link marker');
	}

	public function testDescriptorRegistersEveryHookContextUsed(): void
	{
		// The addHtmlHeader injection on the card edit page only runs if
		// the thirdpartycard context is registered: a context dropped
		// from module_parts silently disables the edit mode link.
		$code = (string) file_get_contents($this->moduleRoot().'/core/modules/modEosvalidation.class.php');
		foreach (array('idprofurl', 'admincompany', 'thirdpartycard') as $context) {
			self::assertStringContainsString("'".$context."'", $code, "hook context $context is not registered in the descriptor");
		}
	}

	public function testCheckTypeLabelsSpellOutTheAbbreviations(): void
	{
		// The type selector must recall the meaning of each abbreviation
		// in the option label itself (CD is not Change Directory), not
		// only in the help bubble.
		foreach (array('fr_FR', 'en_US') as $lang) {
			$file = (string) file_get_contents($this->moduleRoot().'/langs/'.$lang.'/eosvalidation.lang');
			foreach (array(
				'EosValidationTypeEori' => 'Economic Operators Registration and Identification',
				'EosValidationTypeRex' => 'Registered Exporter',
				'EosValidationTypeCd' => 'Certificate of Delivery',
				'EosValidationTypeAeo' => 'Authorized Economic Operator',
			) as $key => $meaning) {
				self::assertMatchesRegularExpression(
					'/^'.$key.'=.*'.preg_quote($meaning, '/').'/m',
					$file,
					"$lang $key does not spell out $meaning"
				);
			}
		}
	}
}
