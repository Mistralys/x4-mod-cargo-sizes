# Synthesis: Specialty Ship Selections - Rework 1

**Plan status:** COMPLETE (9/9 work packages, all pipeline stages PASS, no blockers, no failed pipelines).

### Outcome Summary

The rework addressed every actionable follow-up of the specialty ship selections synthesis. It renumbered the colliding error codes, unified the exit codes into one ExitCodes class, made the build exception path testable through an executeBuild seam, removed debug output and hardened the extractor, escaped dependency attributes in content.xml, added an ADDED parity category, corrected stale manifest documentation and closed the specialty test gaps. The exit gate passed with PARITY PASS against a freshly captured baseline, so the build output is unchanged; one documented shortcut is that the temporary-worktree test baseline was skipped because the suite had zero failures.

### Metrics

- Work packages: 9/9 COMPLETE; 9/9 with all active stages PASS; 0 missing stages; 0 FAIL pipelines; 0 blocking review issues; 0 security issues (WP-006 security audit PASS).
- Tests: suite grew from 184 (plan baseline) to 204 tests / 791 assertions at the final gate, 0 failures. Intermediate QA runs: 186, 196, 199.
- Static analysis (`composer analyze`): clean at every checkpoint.
- Build oracle: `composer build` succeeded; `composer build:parity -- --baseline=work/baseline-specialty-rework` reported PARITY PASS; no content.xml difference.
- ModuleConfig.xml: 11 steps / 60 plugins, step and plugin names identical to the reference.
- Static checks: no `DEBUG:` in `src/`; CargoSizeException codes 178001-178012 unique; report plan reserves 178013/178014.
- Test coverage percentage: not recorded by any pipeline.

### Strategic Recommendations

- Capture a parity baseline before any refactor (WP-001) and gate the plan with `build:parity`. It proved the 8 changes did not alter the build output. Repeat for future refactors.
- Reflection-based registry tests (CargoSizeExceptionTest) prevent error-code collisions inside code; cross-plan collisions in plan text are still only caught by review.
- Small seams (`executeBuild(\Closure)`, `resolveExitCode()`) make exit-path logic testable without game data while leaving `exit()` untested.
- A single source of truth (`ExitCodes`, plain class with typed consts) matches codebase conventions; the pending report command can reuse it.
- `ADDED` keeps parity strict but improves diagnostic precision; FOMOD folders and images count as ADDED because they land inside the existing FOMOD ZIP.
- `FileCollection` folder-name (`x1.5`) versus ID (`1_5`) schemes remain by design and are now documented.
- Knowledge-base insight `7c7a6f9c` needs updating for the ADDED category (a Knowledge Curator task per WP-007 notes).

### Code Insights

**Developer**
- WP-001: Build does not unpack ZIPs into `build/v*-for-v*/`; the reference ModuleConfig.xml was extracted from the FOMOD ZIP via `unzip -p`.
- WP-002: `assertIsInt` dropped in the range test because PHPStan flags it as always-true.
- WP-004: `init()` deliberately stays outside the `executeBuild()` seam so it remains unprotected as before.
- WP-007: Removed the now-unused `sorted()` test helper after the unexpected assertion was split.
- WP-008: Hand-edited the generated `docs/nexus-description.bbcode` alongside the `.tpl` (no standalone generator).
- WP-009: `buildConfig()` gained an optional `$skipMultipliers` parameter; alias-only test loads the alias target ship as well.

**QA**
- WP-001: Baseline folder has no CRC listing; time-based "no tests/ modified" check cannot be attributed strictly with parallel WPs.
- WP-002: Test does not cross-check the report plan's reserved codes.
- WP-003: No test pins literal values 0/1/2.
- WP-004: No test that a non-BaseException propagates out of `executeBuild()`.
- WP-005: Alias test asserts only the exception code, not the alias reason text.
- WP-006: Escaping test is ASCII-only; single-quote/non-ASCII labels uncovered (safe with ENT_COMPAT in double-quoted attributes).
- WP-007: No test for a diagnostics file present only on the build side (UNEXPECTED); building.md FOMOD claim not verified against a real parity run.
- WP-009: New tests verified by presence and passing suite, not mutation testing.

**Reviewer**
- WP-002: Reflection-based registry test noted as a gold nugget.
- WP-009: `$skipMultipliers` lacks a `@param` docblock entry.
- WP-003 to WP-007: Re-endorsed the optional QA test suggestions above.

**Documentation**
- WP-002: `constraints.md` test tree lists only three tests; consider pointing to `file-tree.md`.
- WP-004: Version history table has no row for `executeBuild()`.
- WP-005: `file-tree.md` omitted CargoConnectionResolutionTest (later added in WP-008).
- WP-006: Manifest does not describe content.xml escaping conventions (`escape()`, `ENT_XML1|ENT_COMPAT`).

### Deferred & Follow-Up Items

All items are low priority unless noted. No project-level comments existed in the ledger.

| Type | Source | Agent | Description |
|---|---|---|---|
| deferred | WP-003 | QA / Reviewer | Add a test pinning literal exit-code values 0/1/2. |
| deferred | WP-004 | QA / Reviewer | Add a test that a non-BaseException propagates out of `executeBuild()`. |
| deferred | WP-005 | QA / Reviewer | Assert the alias reason text in `testSpecialtyMacroThatIsAnAliasFailsTheBuild`. |
| deferred | WP-006 | QA / Reviewer | Add single-quote / non-ASCII DLC label case to `ContentXMLRendererTest`. |
| deferred | WP-007 | QA / Reviewer | Add a test for a build-only diagnostics file reported UNEXPECTED; verify the building.md FOMOD-as-ADDED claim on a real parity run. |
| deferred | WP-009 | Reviewer | Add `@param` docblock for `$skipMultipliers` in `SpecialtyFomodTest::buildConfig()`. |
| follow-up | WP-008 | QA / Reviewer / Documentation | Confirm `docs/nexus-description.bbcode` regenerates identically from the `.tpl` at the next full build. |
| follow-up | WP-002 | QA | Cross-plan error-code collisions with report plan text are only caught by review. |
| follow-up | WP-002 | Documentation | Slim `constraints.md` test tree by pointing to `file-tree.md`. |
| follow-up | WP-004 | Documentation | Optional version-history row for `executeBuild()`. |
| follow-up | WP-006 | Documentation | Document content.xml escaping conventions in `public-api.md`. |
| follow-up | WP-009 | QA | Temporary-worktree test baseline was skipped (accepted: zero failures, clean analyze). |
| follow-up | WP-007 | Planner | Update knowledge-base insight `7c7a6f9c` for the ADDED category. |
| out-of-scope | WP-007/WP-008 | Planner | Narrowing the `ModuleConfig.xml` allow-list in the parity comparator. |
| out-of-scope | WP-008 | Planner | Unifying FileCollection folder-name/ID schemes or moving it to the `Mistralys\X4\...` namespace (alters FOMOD output). |

### Next Steps

- Implement the pending static ship review report plan (`2026-11-22-static-ship-review-report`) using the reserved codes 178013/178014 (next free: 178015) and the shared `ExitCodes` class.
- Bundle the low-priority test-hardening items above into one small follow-up WP.
- At the next full build, verify `nexus-description.bbcode` regeneration and run a parity check against real data to confirm the ADDED wording in `building.md`.
- Consider narrowing the `ModuleConfig.xml` parity allow-list in a dedicated plan.
