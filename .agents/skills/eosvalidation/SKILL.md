---
name: eosvalidation
description: Working conventions for eosvalidation (Dolibarr module
  validating EORI, REX, CD and AEO through the EU EOS open interface).
  Load before any work on this repository: specification location,
  action log, TODO.md and PLAN.md discipline, git through the
  repository hosting API connector, and sub-agent usage.
---

# Working conventions for eosvalidation

Load and follow this file before touching anything in this repository.

## Locations

- Specification (single source of truth): docs/SPECIFICATION.md.
  Never build a feature that is not in it; when the scope changes,
  update it in the same commit as the code, with the FR number in
  the commit message.
- Plan and phasing: PLAN.md, with a short "Done" paragraph appended
  under each item as it is delivered.
- Steps in progress only: TODO.md. Update after each completed step,
  not at the end of the session; purge once done: completed work
  lives in the git history and in the action log. Anything not yet
  actionable goes to PLAN.md "Later / on demand".
- CI: .github/workflows/ (lint.yml: php -l + pre-commit; analyse.yml:
  phpstan + phan against the Dolibarr 24.0 sources; test.yml: Dolibarr
  24.0.4 and 25.0.0-beta demo instances, one process per test file,
  page smoke through .ci/scripts/smoke-router.php). Analyser configs: phpstan.neon.dist,
  .phan/config.php, runtime stubs in .ci/dolibarr-runtime.php and
  .ci/phpstan-bootstrap.php.

## Pinned references

- Analysis against the Dolibarr `24.0` branch; test instances at the
  exact release `24.0.4` and at `25.0.0-beta` (branch head pinned per
  run), both built from the 24.0.0 demo dump (the 25 series migrates
  it with install/upgrade.php); PHP 8.3 in the CI, PHP 7.4 compatible
  syntax in the code; PHPUnit 9, one process per test file.
- EU EOS interface: the four WSDLs and their operations are pinned
  verbatim in docs/SPECIFICATION.md (Purpose and context); they were
  read from the live service, not from memory.

## Commit discipline

- Factual commit messages. Work recorded outside a developer clone
  lands through the repository hosting API connector
  (github_app.push_files: all files of a change in ONE commit), and
  the pushed content is verified byte for byte after every push: the
  blob SHA GitHub reports must equal the locally computed git blob
  hash of the file.
- Never leave completed work uncommitted "because it is only
  documentation": specification, plan, TODO and code all land in
  commits.
- Build and push in the same turn: when a change involves a build,
  run the build and push its output in the same turn as the change
  itself.

## Repo hygiene (.gitignore)

- Any file downloaded or generated for testing or CI is in
  .gitignore: the Dolibarr source tree (`dolibarr/`, archives), the
  tool phars (`phan.phar`, `phpstan.phar`, `phpunit.phar`), editor
  swap files. The check: `git status` stays clean after a full local
  test run.

## Action log

- One entry per session (date, actor, goal, actions, files and
  objects touched, decisions, open questions, next step) on the
  project wiki page ("Action-Log"), outside this repository.
  Append only: never rewrite or delete a past entry.

## Issues / work items

- The GitHub issue tracker is disabled on purpose (README,
  Contributing): no support requests, pull requests only. A problem
  or task not tracked in TODO.md or PLAN.md becomes a pull request
  or a line in PLAN.md "Later / on demand"; a security finding is
  fixed or tracked in TODO.md, never a code comment that silently
  documents a weakness.

## Sub-agents

- Bounded written objectives (files, sections, checks); each
  sub-agent follows these same conventions and the main agent
  consolidates, commits and writes the action log entry.

## Development constraints (quick reference)

- No Dolibarr core file modification: hooks and the `idprofurl` /
  `admincompany` hook contexts only.
- Every UI string in langs/fr_FR and langs/en_US, never hardcoded;
  help keys carry the `Help` marker and plain text only.
- Every module page gates on `$user->hasRight('eosvalidation',
  'read')` and every entry page loads main.inc.php through
  core/bootstrap.php, never its own resolution block.
- Every POST form carries the `token` hidden input (newToken()); GET
  action links follow the core token conventions.
- Service values are escaped exactly once; `trans()` output is not
  escaped a second time.
- Inputs are validated against the EOS patterns (SPECIFICATION
  NFR-4) before any SOAP call; at most 10 numbers per request.
- The sql/ statements stay idempotent (replay on activation).
- Sequential `%s` placeholders only in lang files.

## Definition of done

- The specification, plan and TODO exist and are committed; the
  pipeline is green end to end (lint, pre-commit, analysis, tests,
  page smoke) on every run; the work is committed and pushed, TODO
  purged, the action log entry appended; and follow-up work is in
  TODO.md, in PLAN.md, or in a pull request.
- The tests of the delivered change ran with the task: the new or
  changed behavior is covered by a test that fails without it.
- The security audit of the delivered surface ran with the task:
  what it exposes, who may reach it, who must not (verified as a
  failing forbidden case), inputs validated, outputs escaped, data
  isolated.
