# TODO

Steps in progress only. Purge once done: completed work lives in the
git history and in the action log.

- [ ] Verify the first CI pipeline run on the initial commit and fix
      what it reports (the local sandbox had no PHP: the syntax check
      of record is the lint job).
- [ ] Reserve the module id 523700 on the Dolibarr wiki page
      "List of modules id"; if taken, pick a free number, update the
      descriptor and PLAN.md in the same commit.
- [ ] Repository settings (GitHub UI, the API connector cannot write
      them): add the topics `dolibarr`, `dolibarr-module`, `eori`,
      `rex`, `aeo`, `eu-customs`; disable the Issues feature
      (contributions: pull requests only).
- [ ] Phase 1 (PLAN.md): verify the EORI run against the live EOS
      interface (third party link, own company link, check page,
      history), close the remaining test gaps.
