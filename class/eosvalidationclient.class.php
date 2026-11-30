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
 * \file    class/eosvalidationclient.class.php
 * \ingroup eosvalidation
 * \brief   Client of the EU EOS validation open interface: EORI, REX,
 *          CD validation and AEO retrieval (SPECIFICATION.md,
 *          Purpose and context, operations and types read from the
 *          live WSDLs and XSDs of
 *          https://ec.europa.eu/taxation_customs/dds2/eos/).
 */

/**
 * Client of the four EU EOS SOAP services.
 *
 * Every request keeps the documented service limits: at most 10
 * numbers per request (NFR-3) and one request at a time per user
 * action. The normalizers are pure static methods so the tests can
 * replay recorded response structures without any network.
 */
class EosValidationClient
{
	/** @var string WSDL and endpoint of the EORI validation service */
	const WSDL_EORI = 'https://ec.europa.eu/taxation_customs/dds2/eos/validation/services/validation?wsdl';

	/** @var string WSDL and endpoint of the REX validation service */
	const WSDL_REX = 'https://ec.europa.eu/taxation_customs/dds2/eos/validation/services/rex-validation?wsdl';

	/** @var string WSDL and endpoint of the CD validation service */
	const WSDL_CD = 'https://ec.europa.eu/taxation_customs/dds2/eos/validation/services/cd-validation?wsdl';

	/** @var string WSDL and endpoint of the AEO retrieval service */
	const WSDL_AEO = 'https://ec.europa.eu/taxation_customs/dds2/eos/validation/services/aeo-retrieve?wsdl';

	/** @var int Maximum numbers per request, as documented by the service */
	const MAX_NUMBERS_PER_REQUEST = 10;

	/** @var string[] Allowed AEO authorisation types (XSD enumeration) */
	const AEO_TYPES = array('AEOC', 'AEOF', 'AEOS');

	/** @var int SOAP connection timeout, seconds (NFR-9, configurable constant) */
	private $timeout = 10;

	/**
	 * @param int $timeout SOAP connection timeout in seconds
	 */
	public function __construct($timeout = 10)
	{
		$this->timeout = max(1, (int) $timeout);
	}

	/**
	 * Input patterns of the service (SPECIFICATION.md, NFR-4). Every
	 * number is checked before any request is built.
	 */

	/**
	 * EORINumber XSD type: 3 to 17 chars, pattern [A-Z]{2} + Basic
	 * Latin (printable ASCII here).
	 *
	 * @param  string $number EORI number
	 * @return bool
	 */
	public static function isValidEoriNumber($number)
	{
		$number = trim((string) $number);
		return (bool) preg_match('/^[A-Z]{2}[!-~]{1,15}$/', $number);
	}

	/**
	 * RexNumberType XSD type: max 35, pattern [A-Z][A-Z]REX[0-9A-Z]+.
	 *
	 * @param  string $number REX number
	 * @return bool
	 */
	public static function isValidRexNumber($number)
	{
		$number = trim((string) $number);
		return (bool) preg_match('/^[A-Z]{2}REX[0-9A-Z]{1,29}$/', $number) && dol_strlen($number) <= 35;
	}

	/**
	 * EoriNumberType XSD type of the REX and CD services: max 17.
	 * The newline check runs on the raw input: trim() would remove a
	 * trailing newline and let a multi line value through.
	 *
	 * @param  string $number EORI number
	 * @return bool
	 */
	public static function isValidEoriNumberLoose($number)
	{
		$raw = (string) $number;
		$number = trim($raw);
		return $number !== '' && dol_strlen($number) <= 17
			&& strpos($raw, "\n") === false && strpos($raw, "\r") === false;
	}

	/**
	 * TinNumberType XSD type of the REX service: max 19, single line.
	 *
	 * @param  string $number TIN number
	 * @return bool
	 */
	public static function isValidTinNumber($number)
	{
		$raw = (string) $number;
		$number = trim($raw);
		return $number !== '' && dol_strlen($number) <= 19
			&& strpos($raw, "\n") === false && strpos($raw, "\r") === false;
	}

	/**
	 * CdNumberType XSD type: 1 to 35 chars, single line.
	 *
	 * @param  string $number CD number
	 * @return bool
	 */
	public static function isValidCdNumber($number)
	{
		$raw = (string) $number;
		$number = trim($raw);
		return $number !== '' && dol_strlen($number) <= 35
			&& strpos($raw, "\n") === false && strpos($raw, "\r") === false;
	}

	/**
	 * IssuingCountryNumberTypeRequest XSD type: 2 uppercase letters.
	 *
	 * @param  string $country Issuing country code
	 * @return bool
	 */
	public static function isValidIssuingCountry($country)
	{
		return (bool) preg_match('/^[A-Z]{2}$/', (string) $country);
	}

	/**
	 * Service calls. Each slices its input to the documented limit and
	 * normalizes the answer through the pure methods below.
	 */

	/**
	 * Run validateEORI on a list of EORI numbers (FR-1).
	 *
	 * @param  string[] $numbers EORI numbers
	 * @return array    Normalized result (see normalizeEoriResponse)
	 * @throws SoapFault When the service is unreachable or answers an error
	 */
	public function validateEori($numbers)
	{
		$numbers = array_slice(array_values($numbers), 0, self::MAX_NUMBERS_PER_REQUEST);
		$response = $this->getService(self::WSDL_EORI)->validateEORI(array('eori' => $numbers));

		return self::normalizeEoriResponse($response);
	}

	/**
	 * Run validateREX on a list of REX numbers, optionally completed
	 * by EORI or TIN numbers (FR-2).
	 *
	 * @param  string[] $rex   REX numbers
	 * @param  string[] $eori  Optional EORI numbers
	 * @param  string[] $tin   Optional TIN numbers
	 * @return array    Normalized result (see normalizeRexResponse)
	 * @throws SoapFault When the service is unreachable or answers an error
	 */
	public function validateRex($rex, $eori = array(), $tin = array())
	{
		$args = array('rex' => array_slice(array_values($rex), 0, self::MAX_NUMBERS_PER_REQUEST));
		if (!empty($eori)) {
			$args['eori'] = array_slice(array_values($eori), 0, self::MAX_NUMBERS_PER_REQUEST);
		}
		if (!empty($tin)) {
			$args['tin'] = array_slice(array_values($tin), 0, self::MAX_NUMBERS_PER_REQUEST);
		}
		$response = $this->getService(self::WSDL_REX)->validateREX($args);

		return self::normalizeRexResponse($response);
	}

	/**
	 * Run validateCD on a list of CD numbers, optionally completed by
	 * EORI numbers (FR-3).
	 *
	 * @param  string[] $cd    CD numbers
	 * @param  string[] $eori  Optional EORI numbers
	 * @return array    Normalized result (see normalizeCdResponse)
	 * @throws SoapFault When the service is unreachable or answers an error
	 */
	public function validateCd($cd, $eori = array())
	{
		$args = array('cd' => array_slice(array_values($cd), 0, self::MAX_NUMBERS_PER_REQUEST));
		if (!empty($eori)) {
			$args['eori'] = array_slice(array_values($eori), 0, self::MAX_NUMBERS_PER_REQUEST);
		}
		$response = $this->getService(self::WSDL_CD)->validateCD($args);

		return self::normalizeCdResponse($response);
	}

	/**
	 * Run retrieveAEO on a list of request criteria (FR-4). Each
	 * criterion: authorisationHolderName (max 512), issuingCountry
	 * (2 uppercase letters), authorisationType (1 to 3 values among
	 * AEOC, AEOF, AEOS).
	 *
	 * @param  array[]  $requests List of criterion arrays
	 * @return array    Normalized result (see normalizeAeoResponse)
	 * @throws SoapFault When the service is unreachable or answers an error
	 */
	public function retrieveAeo($requests)
	{
		$requests = array_slice(array_values($requests), 0, self::MAX_NUMBERS_PER_REQUEST);
		$response = $this->getService(self::WSDL_AEO)->retrieveAEO(array('aeoRequestType' => $requests));

		return self::normalizeAeoResponse($response);
	}

	/**
	 * Build the SOAP client of a service. Isolated so a test can
	 * override it.
	 *
	 * @param  string    $wsdl WSDL URL of the service
	 * @return SoapClient
	 */
	protected function getService($wsdl)
	{
		return new SoapClient(
			$wsdl,
			array(
				'connection_timeout' => $this->timeout,
				'cache_wsdl' => WSDL_CACHE_BOTH,
				'features' => SOAP_SINGLE_ELEMENT_ARRAYS,
				'exceptions' => true,
				'trace' => false,
			)
		);
	}

	/**
	 * Normalizers. Pure static methods over the stdClass trees
	 * SoapClient builds; the tests replay recorded structures.
	 */

	/**
	 * Normalize a validateEORI response.
	 *
	 * @param  mixed $response stdClass of the SOAP answer
	 * @return array  array('requestDate' => string, 'errorDescription' => string,
	 *                       'results' => array of array('number', 'status', 'statusDescr',
	 *                       'errorReason', 'name', 'street', 'postalCode', 'city',
	 *                       'country', 'valid'))
	 */
	public static function normalizeEoriResponse($response)
	{
		$return = is_object($response) && isset($response->return) ? $response->return : null;
		$results = array();
		if (is_object($return) && isset($return->result) && is_array($return->result)) {
			foreach ($return->result as $item) {
				$results[] = array(
					'number' => isset($item->eori) ? (string) $item->eori : '',
					'status' => isset($item->status) ? (int) $item->status : -1,
					'statusDescr' => isset($item->statusDescr) ? (string) $item->statusDescr : '',
					'errorReason' => isset($item->errorReason) ? (string) $item->errorReason : '',
					'name' => isset($item->name) ? (string) $item->name : '',
					'street' => isset($item->street) ? (string) $item->street : '',
					'postalCode' => isset($item->postalCode) ? (string) $item->postalCode : '',
					'city' => isset($item->city) ? (string) $item->city : '',
					'country' => isset($item->country) ? (string) $item->country : '',
					'valid' => isset($item->status) && (int) $item->status === 0,
				);
			}
		}

		return array(
			'requestDate' => is_object($return) && isset($return->requestDate) ? (string) $return->requestDate : '',
			'errorDescription' => is_object($return) && isset($return->errorDescription) ? (string) $return->errorDescription : '',
			'results' => $results,
		);
	}

	/**
	 * Normalize a validateREX response. The element names carry a dot
	 * (rex.number, eori.number, tin.number, valid.from...): they are
	 * read as literal property names.
	 *
	 * @param  mixed $response stdClass of the SOAP answer
	 * @return array  array('requestDate', 'errorDescription', 'results' => array of
	 *                       array('number', 'status', 'statusDescr', 'errorReason',
	 *                       'eoriNumber', 'tinNumber', 'valid'))
	 */
	public static function normalizeRexResponse($response)
	{
		$return = is_object($response) && isset($response->return) ? $response->return : null;
		$results = array();
		if (is_object($return) && isset($return->result) && is_array($return->result)) {
			foreach ($return->result as $item) {
				$results[] = array(
					'number' => isset($item->{'rex.number'}) ? (string) $item->{'rex.number'} : '',
					'status' => isset($item->status) ? (int) $item->status : -1,
					'statusDescr' => isset($item->statusDescr) ? (string) $item->statusDescr : '',
					'errorReason' => isset($item->errorReason) ? (string) $item->errorReason : '',
					'eoriNumber' => isset($item->{'eori.number'}) ? (string) $item->{'eori.number'} : '',
					'tinNumber' => isset($item->{'tin.number'}) ? (string) $item->{'tin.number'} : '',
					'valid' => isset($item->status) && (int) $item->status === 0,
				);
			}
		}

		return array(
			'requestDate' => is_object($return) && isset($return->requestDate) ? (string) $return->requestDate : '',
			'errorDescription' => is_object($return) && isset($return->errorDescription) ? (string) $return->errorDescription : '',
			'results' => $results,
		);
	}

	/**
	 * Normalize a validateCD response.
	 *
	 * @param  mixed $response stdClass of the SOAP answer
	 * @return array  array('requestDate', 'errorDescription', 'results' => array of
	 *                       array('number', 'status', 'statusDescr', 'errorReason',
	 *                       'eoriNumber', 'subtype', 'customsOffice', 'holderName', 'valid'))
	 */
	public static function normalizeCdResponse($response)
	{
		$return = is_object($response) && isset($response->return) ? $response->return : null;
		$results = array();
		if (is_object($return) && isset($return->result) && is_array($return->result)) {
			foreach ($return->result as $item) {
				$results[] = array(
					'number' => isset($item->{'cd.number'}) ? (string) $item->{'cd.number'} : '',
					'status' => isset($item->status) ? (int) $item->status : -1,
					'statusDescr' => isset($item->statusDescr) ? (string) $item->statusDescr : '',
					'errorReason' => isset($item->errorReason) ? (string) $item->errorReason : '',
					'eoriNumber' => isset($item->{'eori.number'}) ? (string) $item->{'eori.number'} : '',
					'subtype' => isset($item->{'cd.subtype'}) ? (string) $item->{'cd.subtype'} : '',
					'customsOffice' => isset($item->{'customs.office'}) ? (string) $item->{'customs.office'} : '',
					'holderName' => isset($item->holder, $item->holder->name) ? (string) $item->holder->name : '',
					'valid' => isset($item->status) && (int) $item->status === 0,
				);
			}
		}

		return array(
			'requestDate' => is_object($return) && isset($return->requestDate) ? (string) $return->requestDate : '',
			'errorDescription' => is_object($return) && isset($return->errorDescription) ? (string) $return->errorDescription : '',
			'results' => $results,
		);
	}

	/**
	 * Normalize a retrieveAEO response.
	 *
	 * @param  mixed $response stdClass of the SOAP answer
	 * @return array  array('requestDate', 'errorDescription', 'results' => array of
	 *                       array('authorisationHolderName', 'issuingCountry',
	 *                       'competentCustomsAuthority', 'authorisationType',
	 *                       'effectiveDate'))
	 */
	public static function normalizeAeoResponse($response)
	{
		$return = is_object($response) && isset($response->return) ? $response->return : null;
		$results = array();
		if (is_object($return) && isset($return->result) && is_array($return->result)) {
			foreach ($return->result as $item) {
				$results[] = array(
					'authorisationHolderName' => isset($item->authorisationHolderName) ? (string) $item->authorisationHolderName : '',
					'issuingCountry' => isset($item->issuingCountry) ? (string) $item->issuingCountry : '',
					'competentCustomsAuthority' => isset($item->competentCustomsAuthority) ? (string) $item->competentCustomsAuthority : '',
					'authorisationType' => isset($item->authorisationType) ? (string) $item->authorisationType : '',
					'effectiveDate' => isset($item->effectiveDate) ? (string) $item->effectiveDate : '',
				);
			}
		}

		return array(
			'requestDate' => is_object($return) && isset($return->requestDate) ? (string) $return->requestDate : '',
			'errorDescription' => is_object($return) && isset($return->errorDescription) ? (string) $return->errorDescription : '',
			'results' => $results,
		);
	}
}
