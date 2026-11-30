# Plan

Phase 0 is the ground this repository stands on; each later phase
closes with its test pass and its security pass (SPECIFICATION.md,
NFR list), and a short "Done" paragraph appended under its items.

## Phase 0 - Environment, scaffolding, CI (this commit)

- Repository bootstrap: README, LICENSE (GPL-3.0-or-later),
  docs/SPECIFICATION.md, this PLAN.md, TODO.md, project skill at
  .agents/skill/eosvalidation/SKILL.md, .gitignore/.gitattributes/
  .editorconfig, .pre-commit-config.yaml.
- Module skeleton: descriptor modEosvalidation (numero 523700),
  centralised main.inc.php loading through core/bootstrap.php, empty
  hook class, client class, lib, admin pages, lang files fr_FR/en_US,
  sql table (idempotent), check.php page skeleton.
- CI: lint.yml (php -l through an explicit file list, pre-commit),
  analyse.yml (phpstan + phan, Dolibarr 24.0 sources from cache),
  test.yml (MariaDB service, module deployed as a real copy, activation
  and rights grant, one process per PHPUnit file, page smoke through
  the router) over a Dolibarr matrix: the latest 24.0 tag (demo dump
  retagged with install/step5.php) and the 25 series (branch head
  pinned per run, 24.0.0 demo dump migrated with install/upgrade.php
  then step5.php, first 25 tag as soon as it is published).
- Acceptance: the pipeline is green end to end on the initial commit;
  the module activates on the demo instance and every module page
  opens with its marker.
- Reserve the module id 523700 on the Dolibarr wiki page
  "List of modules id" (external modules: >= 100000; pick a free slot
  and adjust the descriptor + this plan in the same commit if the
  number is taken).

Done: initial commit "Initial module structure, specification, plan
and CI" holds the full scaffolding, the EORI run path (client, check
page, history table, setup page) and both hook links. Left to Phase 1:
verification against the live interface, the forbidden case test and
the remaining test coverage. The test matrix was extended afterwards
to the 25 series (branch head, 25.0.0-beta, demo dump migrated with
install/upgrade.php) on top of the 24.0.4 tag.

## Phase 1 - EORI live on the third party and the own company

- FR-1 (EORI run, result display), FR-5 (check link + help bubble on
  the third party card through the idprofurl hook), FR-6 (third party
  tab, history), FR-7 (own company link through the admincompany
  context, addHtmlHeader injection), FR-8 (history log writes), FR-9
  (setup page values).
- Tests: client result normalization against recorded response
  structures; check page on the demo instance (a third party with an
  EORI in slot 5); page smoke markers updated; activation replay
  (off/on) proven by a test.
- Security pass: who may reach the pages (right check), forbidden
  case asserted, inputs validated (NFR-4), outputs escaped (NFR-5),
  entity binding of the history rows (NFR-7).

## Phase 2 - REX, CD, AEO

- FR-2, FR-3, FR-4: the check page gains the type selector; the
  client methods and their normalizations land with their tests and
  their smoke markers.

Done: check.php carries the type selector (id `eosvalidation_check_type`)
and one run form per type (REX with optional EORI/TIN, CD with
optional EORI, AEO by holder name, issuing country and authorisation
types), every input validated locally against the EOS patterns before
any SOAP call (NFR-4), every run logged in the history table (FR-8)
and the result displayed with its published fields. The client
service calls are pinned by tests over a fake service (request slicing
to 10, optional arguments, WSDL per service) and the page gates, token
conventions and validator-before-call ordering by
PageAccessGateTest; the smoke suite now expects the selector and form
markers on check.php. The lang keys of the new UI are pinned in
EosValidationLangTest for en_US, fr_FR and the en_IN fallback.

## Phase 3 - Polish and publication

- Blocking option study (never default on), retention question of the
  log table, DoliStore packaging rules (English description, zip with
  the module directory at the root), module page on the Dolibarr wiki.

## Later / on demand

- REST API exposure of a check; batch page over third parties; UK
  HMRC EORI checks; other EU customs services.
