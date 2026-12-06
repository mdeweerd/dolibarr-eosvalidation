# TODO

Steps in progress only. Purge once done: completed work lives in the
git history and in the action log.

- [ ] Reserve the module id 523700 on the Dolibarr wiki page
      "List of modules id"; if taken, pick a free number, update the
      descriptor and PLAN.md in the same commit.
- [ ] Repository settings: done. Issues, Projects, Wiki and
      Discussions disabled and topics set on
      mdeweerd/dolibarr-eosvalidation via `gh api` (the app connector
      cannot write settings): topics are `cd`, `customs`, `dolibarr`,
      `dolibarr-module`, `eori`, `eos`, `eu`, `reo`, `soap`
      (`rex`/`aeo`/`eu-customs` are not GitHub topic names).
      No per-repo "Agents" toggle exists in the REST/GraphQL
      API, so that one stays a GitHub UI action.
- [ ] Phase 1 (PLAN.md): verify the EORI run against the live EOS
      interface (third party link, own company link, check page,
      history). The remaining test gaps are closed: client service
      calls, page gates/forbidden case and lang keys are pinned by the
      PHPUnit suite.
- [ ] When Dolibarr publishes the first 25 tag (beta, alpha or
      stable): switch the 25 matrix entry of test.yml from the
      `develop` ref to that tag, keep its target/dump versions in
      line, and re-check the static analysis ref of analyse.yml.
- [ ] Phan plugins of ultimateimmo loaded (.phan/plugins/
      ParamMatchRegexPlugin.php and SqlInjectionPlugin.php, copies of
      the Dolibarr core plugins, plus the matching plugin config keys
      and the module name in the name regex): watch the analyse
      workflow on this commit and fix in the code every new finding
      the two plugins raise (the committed baseline stays empty on
      purpose); purge this entry once the workflow is green.
