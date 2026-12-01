
## Synthesis

### Completion Status
- Date: 2026-12-01
- Status: COMPLETE
- Completed by: Standalone Developer Agent
- Research brief: used
- Archived in Ledger: 2026-12-01

### Outcome Summary

The deferred and follow-up items from specialty rework-1 were closed with test hardening, a real-data verification run and manifest corrections. No file under `src/` changed, and the build still reports `PARITY PASS` against `work/baseline-specialty-rework`.

### Implementation Summary
- Pinned the literal `ExitCodes` values and the non-`BaseException` propagation contract of `executeBuild()` in `BuildExitCodeTest`.
- Asserted the alias reason text in `SpecialtyExtractionTest`.
- Added `content.xml` escaping tests for single quote, non-ASCII text and name/description attributes, via a parameterised render helper.
- Added both one-sided diagnostics tests (UNEXPECTED, MISSING) with exact verdict strings to `BuildParityComparatorTest`.
- Documented `$skipMultipliers` in `SpecialtyFomodTest::buildConfig()`.
- Snapshotted the hand-edited `docs/nexus-description.bbcode` before building. After `composer build` the regenerated file was byte-identical, so no `.tpl` change was needed.
- Recorded the exploratory parity run against `work/baseline-ship-types` in `work/rework-2-snapshot/`.

### Documentation Updates
- `docs/building.md`: parity section rewritten per observed category, separating specialty-caused from other v3.3.0 differences.
- `public-api.md` (1.14): escaping convention, `ExitCodes` section, five namespace corrections, history row.
- `constraints.md` (1.12): Error Code Registry (178013/178014 reserved, next free 178015), test tree replaced by a pointer to `file-tree.md`.
- `AGENTS.md` (1.6): mapping-table row for allocating or reserving an error code.
- No changelog entry: nothing is user-facing.

### Verification Summary
- Tests run: `composer test` (full PHPUnit suite); `composer build`; `composer build:parity` against both baselines.
- Static analysis run: `composer analyze` (PHPStan level 5).
- Result: PASS. Tests green, analysis clean, parity vs `baseline-specialty-rework` is PARITY PASS. The pre-specialty baseline fails as expected.

### Code Insights

#### Implementation Decisions
- [LOW] (decision) tests/CargoSizesModTests/ContentXMLRendererTest.php: Split the render helper into `createDataFolders`/`renderXML`/`render` so raw XML is testable next to the DOM round-trip, with one render path and a defaulted label.

#### Follow-Up Items
- [MEDIUM] (debt) docs/building.md: The old claim that ordinary category ZIPs are unlisted was wrong against the pre-specialty baseline; many entries DIFFER from other v3.3.0 changes. That comparison is noisy; consider a baseline convention that isolates specialty effects.
- [LOW] (debt) AGENTS.md: The header version was out of step with the history table; now aligned at 1.6.
- [LOW] (improvement) public-api.md: `ExitCodes` meanings live in both the code docblocks and the manifest; link or keep in sync.

### Additional Comments
- Knowledge Base Reconciliation: the real run matches insight `7c7a6f9c` (specialty ZIPs UNEXPECTED, FOMOD and AIO entries ADDED), though it also shows DIFFERS and non-specialty ADDED entries from other v3.3.0 changes. Insights `98333fa1`, `6aa57ab8` and `83391728` are overtaken as listed in the plan.
- Evidence is in `work/rework-2-snapshot/` (gitignored).
