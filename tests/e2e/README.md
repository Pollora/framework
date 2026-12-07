# Browser tests

Playwright tests run against a real Pollora site (see `playwright.config.ts` for the variables:
`E2E_HOME_URL`, `WP_BASE_URL`, `E2E_WP_CLI`, `E2E_BROWSERS`). CI builds the site with DDEV; the
`e2e` job of `.github/workflows/ci.yml` is the reference run.

## Performance gates

Two rules of the quality harness are enforced here.

### PERF-01: a query budget per type of page

`specs/query-budget.spec.ts` asks seven pages (home, post, page, archive, 404, search, REST) for
their own cost and fails when one runs more SQL queries than `budgets.json` allows, in WordPress
(`$wpdb->num_queries`) or in Laravel (`QueryExecuted`). The margin is zero: counts are deterministic.
Fewer queries than the budget passes; lower the budget with the update mode so the gain is kept.

**How the numbers are read.** The framework answers a request carrying `X-Pollora-Diagnostics: 1`
with a report (`wordpress_queries`, `laravel_queries`, `boot_ms`, `elapsed_ms`): a response header
on REST, a trailing `<!-- pollora:diagnostics {...} -->` comment on an HTML page. It does so only
when `WP_DEBUG` is on **and** the request sends that header (`Pollora\Foundation\Support\RequestDiagnostics`);
a production site registers nothing. It does not depend on the debug bar.

**References.** `budgets.json` holds the counts of the CI site (a fresh install plus the fixtures of
this suite); another site has other counts. A page whose budget is `null` is measured and reported,
never failed. Every run writes `test-results/budgets.measured.json`, which CI uploads as the
`e2e-budgets-measured-*` artifact.

```sh
npm run budgets:update       # measures, then writes the counts into budgets.json
```

Run it against the CI-like site, or take `budgets.measured.json` from a green CI run, and commit.
The pages are `/?p=1`, `/?page_id=2` and `/?cat=1`: the content WordPress creates on install.

### PERF-07: boot, cold discovery and thumbnail, every night

`specs/perf-metrics.spec.ts` (skipped unless `E2E_PERF=1`) writes `perf-metrics.json`: `boot_ms`
(warm, to `wp_loaded`), `cold_boot_ms` (first request after `discovery:clear`) and `thumbnail_ms`
(every size of one 2400x1600 JPEG), each the median of several runs.

Shared runners differ widely on these timings (one commit, run again, measured 36 ms of boot and
then 68 ms), so the nightly job never compares one night with another. It measures this framework and the
previous release turn by turn on the same runner (`bin/perf-paired.sh`, five pairs, only `vendor/`
is exchanged), and `bin/perf-compare.ts` fails when the median change of the pairs passes +10 %.
`bin/perf-reference.ts` chooses the release: the highest stable tag whose shipped code differs from
the code under test.

A night that cannot tell fails too, as `INCONCLUSIVE`: pairs whose two measures ran at speeds more
than 10 % apart are set aside and three must remain, and the changes of the others must agree within
20 points.

A slowdown stays red until the next release, which is then compared with the slower one and passes
without a fix. To accept a slowdown sooner, set the repository variable `PERF07_REFERENCE` to the
tag to compare with.

What this does not see: a slowdown that comes from WordPress, Laravel or the skeleton (both sides
have it), and several releases that each lose less than 10 %. The pairs of every night are kept in
the `perf07-metrics` artifact.

```sh
E2E_PERF=1 npx playwright test perf-metrics    # one measure
# On a disposable site laid out as in CI (it rewrites vendor/):
bash packages/framework/tests/e2e/bin/perf-paired.sh v13.45.3 /tmp/perf07 perf-metrics
node packages/framework/tests/e2e/bin/perf-compare.ts /tmp/perf07
```

### Unit tests

The comparison rules are in `support/perf.ts` and tested without a site or a browser:

```sh
npm run test:unit
```
