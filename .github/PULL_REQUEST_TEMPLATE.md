<!--
Pull requests are the only contribution channel of this repository:
the issue tracker is disabled on purpose. A support request does
not belong here.

Reporting contract, every section: telegraphic, technical facts
only, no pleasantries. Reproduction first, code blocks, no
speculation on cause or intent. Strong recommendation, double
weight when an LLM drafts this description: cut everything that is
not needed to understand and verify the change.

A pull request that adds or changes code comes with a test or a
smoke marker that proves the change on the CI instance; the lint,
analyse and test workflows must be green. It keeps SPECIFICATION.md,
PLAN.md and TODO.md in sync with the change when it moves a
requirement.
-->

## What and why

One sentence. The defect or missing behavior, and the FR/NFR number
from docs/SPECIFICATION.md when the change implements one.

## Reproduction

Exact commands, exact versions, observed vs expected. Code blocks.

## Change

What changed. Permalinks to the exact lines of the base version
analyzed (commit SHA, line fragment), and the corresponding new lines
of this branch.

## Verification

How the change is covered and proven. Name the test that fails
without it, and the Dolibarr version used.

## Documentation

SPECIFICATION.md / PLAN.md / TODO.md / README.md updates, or "none"
when the change needs no documentation move.
