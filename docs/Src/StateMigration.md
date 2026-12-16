# Frontend State migration

The public entry point remains `State`. The [State guide](State.md#frontend-state) covers migration, examples and exception handling. The [offline report](StatePerformance.html) includes all medians, skip reasons, listener counts, GC metrics and a CSV export.

## Implementation

- `src/Front/Library/State.ts` owns the accessor modes, public store facade, named registrations, individual disposers, selector cursors and payload delivery. The cursor advances before a callback, preserving synchronous nested notification order.
- `stateStore.ts` owns a single Vanilla store. It publishes immutable roots, clones only changed ancestors and uses a batch-local weak set to reuse private copies. Application code never receives the internal store.
- `stateValues.ts` resolves own paths, isolates incoming and outgoing data and implements reference-first comparison.
- `Crazypage.registerEvents` passes the payload and equality options through while preserving the original page lifetime. The router's app template registers an empty event list after initialization. The existing generator renders that template.
- Global event types and both frontend entry points expose framework types. The only new runtime package is `zustand`. The Node 20 development declarations were refreshed for the TypeScript compiler used by the linked projects.

## Validation on 16 December 2026

| Target | Verified locally |
|---|---|
| CrazyPHP | Clean npm installation without React, strict TypeScript, 549 frontend tests, 428 PHP tests passed and 12 skipped, default Docker project creation test with 31 assertions |
| CrazyDemo | Project TypeScript, webpack development and production |
| Rodeo Toolkit 2 | Project TypeScript, webpack development and production, six page integration tests, headless Chrome fixtures |
| Rodeo Toolkit | Project TypeScript, webpack development and production after providing optional UI peers locally |
| SmallCreative Toolkit | Project TypeScript, webpack development and production, nine timelog tests |
| Generated Vite app | Production build of an isolated copy using the linked framework and its generated build script |

The browser check used real framework code and mocked HTTP responses for a direct visit, 30 same-page SPA transitions, a different route and a stale update after disposal. The page registry finished empty. Additional browser checks exercised Task Split, Delivery Quotas, Crew Chart, Planning, Timelog and Timelog Summary. The Planning view-switch check used a spreadsheet stub. Separate browser suites exercised formulas and spreadsheet loading. No authenticated production session or deployment was used.

Two test assertions in the library now use the compatible own-property call for the older TypeScript library targets. Use each application's own TypeScript compiler. Passing the newer toolkit compiler to the original Rodeo configuration encounters its existing `node10` deprecation. Webpack reported asset-size advisories and the original Rodeo project also reported Sass warnings.

The original Rodeo webpack configuration resolves optional UI dependencies relative to the linked framework. A fresh linked environment without those peers can reproduce missing-module errors. For that development setup only, the local verification used the following command at the framework root.

```sh
npm install --no-save --ignore-scripts @maskito/core@^5.4.0 @maskito/kit@^5.4.0 quill@^2.0.3 tippy.js@^6.3.7 sweetalert2@^11.26.25 kspreadsheet@^2.7.0 prismjs@^1.30.0
```

The seeded public API replay checks 900 operations, 1,327 callbacks, listener identity and the order and values of all callback arguments. All 2,227 parsed entries matched. The test normalizes only the `_page` registry's key order for hashing. Enumeration followed separate page-store creation in the previous version and now follows property insertion. Do not rely on serialized object key order.

## Performance

The local run used Node 24.22.1 on Apple Silicon. Times are medians after a warm-up. These figures measure framework operations in Node. Browser rendering and request costs are excluded.

| One million rows | Previous, ms | Current, ms |
|---|---:|---:|
| Populate empty page | 665.31 | 58.54 |
| Nested scalar read | 662.24 | 0.000473 |
| Full page read | 651.33 | 57.58 |
| Replace one row | 2,064.26 | 1.55 |
| Single matching page subscriber | 3,330.50 | 308.77 |

With the new opt-in APIs, a matching selected scalar subscriber took 0.0225 ms and 10,000 edits in a batch took 9.02 ms at this size. These cases have different delivery semantics. The isolated browser entry rose from 2,246 to 2,741 gzip bytes. Peak process RSS for this fixture was 948 MiB and 548 MiB respectively. The run includes different sets of available cases and the RSS high-water mark cannot be attributed to an individual operation.

The dashboard covers 336 rows including eight bundle records. Of 64 skipped cells, 32 have no previous API and 32 exceeded the copy budgets. Full-page delivery is capped at two million estimated payload records per trial. Sequential loops are capped at two million estimated copies previously or 200 million array slots currently. All four row counts and all five audience sizes are included.

## Reproduce

Use the same Node installation and machine for both builds. The local pre-migration checkpoint is `backup/state-before-zustand`. For a checkout without that local reference, supply an equivalent pre-migration checkout with its original dependencies. Keep both checkouts separate. Use the runner from the new branch for both.

```sh
# Run from the migrated framework checkout
npm install --ignore-scripts
npm test

# Prepare an isolated prior checkout
results="$(mktemp -d)"
git worktree add --detach "$results/previous" backup/state-before-zustand
npm install --prefix "$results/previous" --ignore-scripts

# Run each size in a new process
for size in 1000 10000 100000 1000000; do
    node --expose-gc --max-old-space-size=4896 --import tsx tests/Front/Bench/stateMatrix.cjs "$results/previous" "$size" > "$results/before-$size.jsonl"
    node --expose-gc --max-old-space-size=4896 --import tsx tests/Front/Bench/stateMatrix.cjs . "$size" > "$results/after-$size.jsonl"
done

# Create an offline report with medians and a downloadable CSV
node tests/Front/Bench/stateReport.cjs "$results" "$results/StatePerformance.html"
```

The JSONL files retain the three timed trials per case. The runner asserts callback counts and synchronous nested order. Node's explicit collection is outside the timings. Very short reads and unchanged writes are amortized over a loop. The samples measure different operation counts at large sizes to bound run time. Use the per-trial counts in the dashboard when interpreting very small timings. For a quick check with unrelated data on another page, run `node --import tsx tests/Front/Bench/state.ts`.
