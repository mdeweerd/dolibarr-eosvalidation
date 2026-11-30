# Specification: eosvalidation (Dolibarr module)

Single source of truth. Nothing is built that is not written here;
when the scope changes, this file changes in the same commit as the
code, with the FR number in the commit message.

## Purpose and context

Dolibarr stores the EORI number of a third party and of the own
company (France: professional id slot 5, `ProfId5`) but never verifies
it against the European Commission. The EU publishes an open, free,
authentication-free SOAP interface on its EOS platform
(https://ec.europa.eu/taxation_customs/dds2/eos/news/newstar.jsp)
offering four services:

- EORI validation: WSDL `…/eos/validation/services/validation?wsdl`,
  target namespace `http://eori.ws.eos.dds.s/`, operation
  `validateEORI`, request: 0..n `eori` elements (type `EORINumber`:
  3-17 chars, pattern `[A-Z]{2}\p{IsBasicLatin}+`); response
  `eoriValidationResult` = `requestDate`, optional `errorDescription`,
  0..n `result` of `eoriResponse` = `eori`, `status` (int),
  `statusDescr`, optional `errorReason`, `name`, `address`, `street`,
  `postalCode`, `city`, `country`.
- REX validation: WSDL `…/rex-validation?wsdl`, namespace
  `http://rex.ws.eos.dds.s/`, operation `validateREX`, request: 0..n
  `rex` (pattern `[A-Z][A-Z]REX[0-9A-Z]+`, max 35), optional `eori`
  (max 17) and `tin` (max 19); response `rexResponse` with
  `rex.number`, `status`, `statusDescr`, optional `errorReason`,
  `eori.number`, `tin.number`, holder addresses, applicability and
  validity periods.
- CD validation: WSDL `…/cd-validation?wsdl`, namespace
  `http://cd.ws.eos.dds.s/`, operation `validateCD`, request: 0..n
  `cd` (1-35 chars), optional `eori`; response `cdResponse` with
  `status`, `statusDescr`, `cd.number`, optional `errorReason`,
  `eori.number`, `cd.subtype`, customs authority, customs office,
  holder, validity list.
- AEO retrieval: WSDL `…/aeo-retrieve?wsdl`, namespace
  `http://aeo.ws.eos.dds.s/`, operation `retrieveAEO`, request: 0..n
  `aeoRequestType` = optional `authorisationHolderName` (max 512),
  optional `issuingCountry` (`[A-Z]{2}`), 1..3 `authorisationType`
  (enumeration `AEOC`, `AEOF`, `AEOS`); response `AEORetrieveResult` =
  `requestDate`, optional `errorDescription`, 0..n `aeoResponse` =
  `authorisationHolderName`, `issuingCountry`,
  `competentCustomsAuthority`, `authorisationType`, `effectiveDate`.

Documented service limits: maximum 10 numbers per request, maximum
100 requests per second per source. Technical questions go to
TAXUD-eCUSTOMS.

The module wraps those four services and surfaces them in the Dolibarr
UI where the identifiers live.

## Hard constraints

- Target platform: Dolibarr 24.x and 25.x (the CI instances run the
  latest 24.0 tag and the 25 series: today its branch head,
  25.0.0-beta, the 24.0.0 demo dump migrated with install/upgrade.php,
  and the first 25 tag as soon as it is published).
- Deployment: external module under `htdocs/custom/eosvalidation`;
  the repository root IS the module directory.
- No Dolibarr core file modification: hooks and the `idprofurl` /
  `admincompany` hook contexts only.
- French UI first (`fr_FR`), English second (`en_US`); every UI
  string in the lang files, never hardcoded; help strings carry the
  `Help` marker in their key and plain text only.
- PHP 7.4 compatible syntax (no typed properties, no constructor
  promotion).

## Roles

- Sales/accounting user holding `eosvalidation` `read`: runs and reads
  checks.
- Admin: configures the module (id slot mapping, timeout), on the
  module setup page only.
- Anyone without the right: sees neither the links nor the pages
  (pages are a forbidden zone).

## Functional requirements

FR-1 EORI validation. The user runs a validation of one EORI number
against `validateEORI`. The UI shows: the number, the EOS `status`
code, `statusDescr`, `errorReason` when present, and `name`, `street`,
`postalCode`, `city`, `country` when the service publishes them.
Acceptance: a known valid EORI shows status 0/valid with its identity
block when published; a syntactically wrong number is refused locally
before any request; a service error shows a message, never a PHP
error.

FR-2 REX validation. Same flow on `validateREX`, by REX number
(optionally completed by EORI or TIN). Acceptance: same as FR-1 with
the REX response fields.

FR-3 CD validation. Same flow on `validateCD`, by CD number
(optionally completed by EORI). Acceptance: same as FR-1 with the CD
response fields.

FR-4 AEO retrieval. The user retrieves AEO authorisations by holder
name and issuing country (authorisation types AEOC/AEOF/AEOS). The UI
lists the returned authorisations. Acceptance: a retrieval by country
returns the list; an empty list states it, an error shows a message.

FR-5 Check link next to the EORI entry of a third party. On the third
party card (societe/card.php), next to the value of the EORI
professional id, a link labelled "Check on EU EOS" with a help bubble
(textwithpicto style, hover and touch) opens the check page of that
third party. Implementation: hook context `idprofurl`, method
`getIdProfUrl` (the core calls `Societe::id_prof_url()` per
professional id row and prints the returned HTML next to the value
when `id_prof_check() > 0`, which holds for slot 5 in every country).
On the card edit page (societe/card.php?action=edit) the same link is
injected next to the EORI input (`idprof<slot>`) through the
`thirdpartycard` hook context and `addHtmlHeader`, the way the core
shows its VAT check link next to the `tva_intra` input of the same
form (the `idprofurl` hook only runs in view mode).
The link opens the check page in an in-page modal dialog (jQuery UI
`dialog` + iframe, the core dialog mechanism), not in a browser
window; the dialog loads the page with `dol_openinpopup=1`, the core
parameter that suppresses the top and left menus. `newpopup()` stays
as fallback when jQuery UI is absent, and the real href stays so the
page still opens without JavaScript. The link appears only when the id slot is the
configured EORI slot, the third party has a non-empty value there, and
the user holds the module right. Acceptance: the row of the EORI slot
holds the link with its help picto on the demo data (slot 5 filled),
in view mode and in edit mode; the rows of the other slots keep their
core behaviour (the hook returns nothing for them).

FR-6 Third party tab. A tab "EOS" on the third party card opens the
check page of that third party: run of FR-1 on the third party EORI,
result display, and the history of the checks already run for that
third party. Acceptance: the tab is gated by the module right; the
page shows the result after a run and the history rows with their
dates.

FR-7 Check link next to the EORI entry of the own company. On the own
company page (admin/company.php, Setup - Company/Foundation), next to
the `ProfId5` input (id `profid5`), a link with a help bubble opens
the check page of the own company (EORI read from
`MAIN_INFO_PROFID5`). Implementation: hook context `admincompany`,
`addHtmlHeader` method (llXHeader runs it at the end of `<head>`,
after the core jQuery include), injecting a small jQuery append after
the input of the configured slot. Like FR-5, the link opens the check
page in an in-page modal dialog (`dol_openinpopup=1`). Acceptance: the link sits next to
the input, opens the own company check page in a popup, and the page
shows the stored `MAIN_INFO_PROFID5` value.

FR-8 Check history. Every run logs one row per checked number: entity,
third party (or own company flag), check type, number, status,
statusDescr, the raw response (JSON), the running user, creation
date. The history is readable on the check page (FR-6) and the last
check of a third party is visible there. Acceptance: a run adds its
row; the row is entity bound; the activation SQL replays idempotently
(off/on cycle).

FR-9 Module setup page. An admin page configures the EORI id slot
(1-10, default 5) and the SOAP timeout (seconds, default 10), with
in-UI help (textwithpicto) on both. Acceptance: values persist;
wrong values are refused.

## Non-functional requirements

NFR-1 No core modification. Verified by CI: the module never writes
outside `htdocs/custom/eosvalidation`.

NFR-2 Access control. Every module page checks
`$user->hasRight('eosvalidation', 'read')` and answers forbidden
otherwise; the smoke suite asserts the marker of an allowed view,
never 200 alone (a forbidden zone answers 200 with an error body).

NFR-3 Service limits. At most 10 numbers per SOAP request (client
side slice) and one request at a time per user action.

NFR-4 Inputs validated before any request: EORI
`^[A-Z]{2}[!-~]{1,15}$` (Basic Latin printable), REX
`^[A-Z]{2}REX[0-9A-Z]{1,31}$`, CD `^.{1,35}$` single line, AEO types
in {AEOC, AEOF, AEOS}, issuing country `^[A-Z]{2}$`.

NFR-5 Output escaping: every service value printed in HTML passes
`dol_escape_htmltag` exactly once; `trans()` output is printed without
a second escape.

NFR-6 CSRF/token conventions: every POST form carries
`name="token"` with `newToken()`; GET action links follow the core
token conventions.

NFR-7 Data minimization: the log stores the check result only
(status, descriptions, raw response of the validation); no third party
record is modified by a check.

NFR-8 In-UI help: every injected link and every setup entry carries a
help bubble (textwithpicto / 'helpclickable' variant on touch).

NFR-9 Rate and timeout handling: SOAP errors (timeout, unreachable)
surface as a translatable message; the page stays usable; the timeout
is the configured constant.

## Data model

Table `llx_eosvalidation_check` (idempotent `CREATE TABLE IF NOT
EXISTS`): `rowid` PK, `entity`, `fk_soc` (nullable: own company rows
carry `owncompany` = 1), `owncompany`, `check_type` ('eori', 'rex',
'cd', 'aeo'), `number` varchar(512), `status` int, `status_descr`
varchar(255), `result` text (JSON), `fk_user`, `datec`, `tms`.

Configuration through module constants (llb_const via the descriptor
and the setup page): `EOSVALIDATION_EORI_IDPROF` (default 5),
`EOSVALIDATION_SOAP_TIMEOUT` (default 10).

## Acceptance criteria summary

The CI pipeline proves: syntax lint, pre-commit, phpstan and phan
clean with empty baselines, PHPUnit files green against real Dolibarr demo
instances (the latest 24.0 tag and the 25 series), page smoke over
every module page with markers, and the activation replay (off/on
cycle) in the test suite.

## Out of scope

- VIES VAT number validation (Dolibarr core already checks it).
- Blocking a document validation on a missing or invalid EORI (an
  option studied in PLAN.md Phase 3, not promised).
- UK EORI checks (HMRC service): EU numbers only.
- Batch/mass checks of all third parties at once (a later batch page
  may come; not promised).
- Any REST API exposure of the checks.
- Any storage of the checks outside the module table.
