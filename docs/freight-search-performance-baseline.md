# Freight search and performance baseline

Phase 1 of the Numan Freight search, performance and SEO roadmap.

## Run the baseline

Run against an isolated testing database only (RefreshDatabase creates or resets
test schema; never point it at a production or shared database).

```sh
php artisan test --group=freight-performance
```

The normal PHP feature-test CI also runs this benchmark. Look for
`FREIGHT_BASELINE` in its job output. Each JSON line contains the scenario,
database driver, SQL query count, cumulative SQL milliseconds, PHP test-request
milliseconds and uncompressed response bytes. Only aggregate metrics are emitted;
SQL, bindings, credentials and response bodies are never printed.

The feature test uses synthetic data: 24 visible loads with routes, plus one
hidden, one draft and one expired load. It warms each scenario once before
measuring a second request. External HTTP is faked. No production records are
created, no real external services are contacted, and no production code is
changed by this phase.

| Scenario | Expected results |
| --- | --- |
| Latest | 24 total, 12 on page |
| Origin filter | 16 total, 12 on page |
| Multi-term route search | 16 total, 12 on page |
| Distance ascending | 24 total, nearest first |
| Second page | 24 total, 12 on page |
| No match | 0 |
| Local location search | 1 directory match |

The benchmark also checks that the discovery page does not expose owner identity
or route geometry and that local lookup makes no outbound HTTP calls.

## Comparing subsequent changes

- Use identical fixtures, database engine, PHP version and cache configuration.
- Record the commit SHA and baseline lines before and after every optimization.
- Compare query count and response bytes directly. Repeat runs to estimate
  latency distributions; a single warm sample is not a p95.
- Use an isolated MySQL 8.0 test database and repeat with larger synthetic
  datasets before choosing composite indexes or replacing search logic.
- Inspect EXPLAIN ANALYZE for the actual filtered and sorted queries on a
  representative database. Avoid speculative indexes.
- Measure real HTTP TTFB, LCP, INP and CLS separately in a deployed environment.
  The PHP feature test cannot measure browser/network performance.
- Keep authorization, hidden/expired filtering, distance ordering, pagination
  and contact privacy regression checks intact.

## Roadmap

1. Capture baseline measurements and repeat on representative MySQL data.
2. Location autocomplete request cancellation, local lookup ranking and cache,
   rate limiting, explicit external lookup/provider compliance.
3. Slim discovery SQL selections and listing resource; optimize search and
   distance sort using query plans.
4. Normalize filter inputs and preserve consistent state/partial reloads.
5. Reduce frontend assets and unnecessary shared props.
6. Technical SEO: indexable public pages only, sitemap, canonical metadata and
   SSR verification. Keep authenticated freight URLs and data protected.
7. Public freight content strategy and keyword mapping.
8. Production acceptance and regression monitoring.

No speed improvement is claimed until measured; timing samples are diagnostic,
not machine-dependent CI pass/fail limits.

## Phase 1 CI checkpoint

Commit `038b90c`, GitHub Actions PHP 8.4, SQLite, 24 synthetic visible loads.
One warm sample per scenario; response size is uncompressed.

| Scenario | Queries | SQL ms | Request ms | Bytes |
| --- | ---: | ---: | ---: | ---: |
| latest | 15 | 0.97 | 31.15 | 25978 |
| origin_filter | 16 | 0.97 | 30.84 | 26035 |
| multi_term_search | 15 | 1.45 | 32.10 | 26078 |
| distance_sort | 15 | 1.01 | 31.07 | 26090 |
| second_page | 15 | 0.89 | 30.66 | 26012 |
| no_match | 6 | 0.55 | 12.70 | 11375 |
| location_local | 3 | 0.24 | 4.09 | 188 |

Phase 2 starts with local-only autocomplete, request cancellation, immediate
clearing of outdated results and exact/prefix ranking. External search remains
an explicit action in the shared picker where external results are supported;
discovery filters remain local-only. Provider-wide throttling and caching,
alias coverage, and the server-side external-provider policy are follow-up
work within Phase 2, not claimed complete by this change.

## Phase 2B — external lookup guardrails

The server defaults to local-only search. Explicit external lookup uses a configurable
NOMINATIM_SEARCH_URL, a shared atomic cache admission gate (two seconds), and a
24-hour successful-response cache. Provider failures are not cached. An empty URL
disables external search. Production must use a shared atomic cache across all workers;
public Nominatim usage also requires attribution, a valid contact identity and policy
review before activation. Local directory caching and aliases remain follow-up work.

## Phase 3A — discovery projection

Use a dedicated compact resource and explicit SQL selections for the browse board. Avoid loading consignor profiles, route geometry and detail-only cargo/site fields. Search still matches the full underlying columns, and the detail page keeps its original resource. Add stable ID tie-breaking for pagination. Compare the warm synthetic metrics against Phase 1 after CI; no production speed claim is made. Local directory cache and aliases remain an outstanding Phase 2 follow-up.

## Phase 2C — local directory cache and aliases

Cache nonempty local search results for 120 seconds, scoped to the exact term and
search type. Model saves and deletes invalidate the shared cache generation after
commit; in-flight responses cannot repopulate the new generation. Direct bulk SQL
updates bypass model events, so invalidate the generation explicitly after such
imports or wait for the bounded TTL. Cache failures fall back to the local query.

Common alternate Ethiopian city spellings resolve to existing active directory
IDs in the appropriate region, retaining the original type and freight filters.
No new location records are generated by aliases and no external request is needed.
Production cache backend behavior and representative measurements still require
verification; the SQLite array-cache regression is not a live latency benchmark.
