# TODO

Steps in progress only. Purge once done: completed work lives in the
git history and in the action log.

- [ ] Reserve the module id 523700 on the Dolibarr wiki page
      "List of modules id"; if taken, pick a free number, update the
      descriptor and PLAN.md in the same commit.
- [ ] Repository settings (GitHub UI, the API connector cannot write
      them): add the topics `dolibarr`, `dolibarr-module`, `eori`,
      `rex`, `aeo`, `eu-customs`; disable the Issues feature
      (contributions: pull requests only).
- [ ] Phase 1 (PLAN.md): verify the EORI run against the live EOS
      interface (third party link, own company link, check page,
      history). The remaining test gaps are closed: client service
      calls, page gates/forbidden case and lang keys are pinned by the
      PHPUnit suite.
- [ ] When Dolibarr publishes the first 25 tag (beta, alpha or
      stable): switch the 25 matrix entry of test.yml from the
      `develop` ref to that tag, keep its target/dump versions in
      line, and re-check the static analysis ref of analyse.yml.
