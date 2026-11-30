# dolibarr-eosvalidation

Dolibarr module that validates customs identifiers through the
[European Commission EOS open interface](https://ec.europa.eu/taxation_customs/dds2/eos/news/newstar.jsp):

- EORI number validation (operation `validateEORI`),
- REX number validation (operation `validateREX`),
- CD (Certificate of Delivery) validation (operation `validateCD`),
- AEO authorisation retrieval (operation `retrieveAEO`).

Keywords: dolibarr, dolibarr-module, eori, rex, aeo, cd, customs, EU, EOS, SOAP.

## What it does

- Adds a check link, with a help bubble, next to the EORI entry of a third
  party card (the professional id rows of `societe/card.php`), through the
  core `idprofurl` hook context: no core file is modified.
- Adds a check link, with a help bubble, next to the EORI entry of the
  own company page (Home - Setup - Company/Foundation, the `ProfId5`
  row of `admin/company.php`), through the core `admincompany` hook
  context: no core file is modified.
- Adds an EOS tab on the third party card: the check page runs the
  validation against the EU EOS SOAP service, shows the answer
  (status, status description, registered name and address when the
  operator consented to publication) and keeps a per third party
  history of the checks run.
- One permission gates the checks: `eosvalidation`, `read`
  (`$user->hasRight('eosvalidation', 'read')`).

The service limits documented on the EU page are enforced client side:
at most 10 numbers per request, and the module performs one request at
a time (the interactive use of this module stays far below the 100
requests per second limit).

## Requirements

- Dolibarr 24.x or 25.x.
- PHP with the SoapClient extension enabled and outgoing HTTPS access
  to `ec.europa.eu`.

## Installation

Download or clone this repository; the repository root IS the module
directory `eosvalidation`:

1. Copy the `eosvalidation` directory into `htdocs/custom/` of your
   Dolibarr instance.
2. Home - Setup - Modules: activate `EOS Validation`
   (`modEosvalidation`).
3. Grant the module permission to the user groups that run checks.

## Configuration

Home - Setup - Modules - EOS Validation - Configuration icon:

- `EOSVALIDATION_EORI_IDPROF`: professional id slot holding the EORI
  number (default 5; France uses `ProfId5` on both the third party card
  and the own company page).
- `EOSVALIDATION_SOAP_TIMEOUT`: SOAP timeout in seconds (default 10).

## Contributing

Pull requests only. The issue tracker is disabled: no support
requests, no feature requests, no bug reports through issues. A bug is
reported as a pull request with a failing test or a fix; anything else
is read in the code and in `docs/SPECIFICATION.md`.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
