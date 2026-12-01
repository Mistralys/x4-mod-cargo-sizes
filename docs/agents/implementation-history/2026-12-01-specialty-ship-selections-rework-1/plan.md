
# Plan

## Plan Audit Cycles
- Audits: none — Plan Auditor v1.14.0
- Architectural Reviews: none — Plan Architect Reviewer v2.6.0

## Prior Project Context
This is the rework of `2026-11-30-specialty-ship-selections` (all 8 work packages COMPLETE, 184 tests, `composer analyze` clean). Its synthesis lists low-priority follow-ups, two medium follow-ups (the error code collision and the placeholder images) and one caveat: the final QA stage did not re-run the isolated full build or the parity command.

Relevant repository insights: `2ed5c07a-da56-4883-b006-d88fe912bc12` (specialty architecture, unchanged by this plan), `7c7a6f9c-0cde-46bf-96b5-705ed37c4e62` (parity does not verify FOMOD XML; no ADDED category; `composer dumpautoload`), `83391728-27f6-429e-8164-5f00a95f77f7` (error code collision).

Strategy alignment: the repository's mid-term vision is keeping the codebase and tooling healthy, and its long-term vision is community maintainability. Consolidating duplicated conventions, closing test gaps and correcting the manifest serve both.

New finding while planning: the report plan `2026-11-22-static-ship-review-report` reserves **both** `178011` (`ERROR_REPORT_TEMPLATE`) and `178012` (`ERROR_REPORT_DATA`); the synthesis only names 178012. Both collide with `ERROR_SPECIALTY_SHIP_INCOMPLETE` and `ERROR_SPECIALTY_STORAGE_CONFLICT`.

## Knowledge Base Reconciliation

| Insight ID | Title | What the plan overtakes | Executed by |
|------------|-------|-------------------------|-------------|
| 7c7a6f9c-0cde-46bf-96b5-705ed37c4e62 | Build parity passing does not verify FOMOD installer XML; inspect ModuleConfig.xml directly | The claim that entries added to existing AIO ZIPs are reported as `UNEXPECTED` because the comparator has no ADDED category. After step 7 they are reported as `ADDED` (still failing parity); the ModuleConfig.xml and `composer dumpautoload` claims remain valid. | Ledger Knowledge Curator v1.4.2 (Targeted Reconciliation) |
| 83391728-27f6-429e-8164-5f00a95f77f7 | Error code 178012 collision with planned ERROR_REPORT_DATA | The collision is resolved by renumbering the report plan to 178013/178014 (step 2); the insight also misses that 178011 collided too. The specialty codes 178011/178012 stay as shipped. | Ledger Knowledge Curator v1.4.2 (Targeted Reconciliation) |

## Summary
Rework of the specialty ship selections project (`docs/agents/plans/2026-11-30-specialty-ship-selections/synthesis.md`). This plan addresses every actionable item of that synthesis: it resolves the error code collision with the pending report plan, removes the leftover debug output, gives an unlabeled specialty its own failure reason, reuses `ShipXMLFile::getStorageMacroRefs()`, unifies the two exit-code constant families, makes the build exception path testable, escapes the dependency elements of `content.xml`, adds an ADDED category to the parity comparator, closes the listed test gaps, and corrects the stale manifest documentation. Because the original QA stage never re-ran the isolated build and parity, the plan captures a fresh baseline first and proves at the end that the build output is unchanged.

## Architectural Context
- Build entry points live in `src/Mods/CargoSizesMod/Build/CargoSizeBuildTools.php` (`build()`, `compareBaseline()`, `captureBaseline()`, private `runBuild()` and `finish()`); `resolveExitCode(bool)` is the existing seam for the exit code. `Build/BaselineCommand.php` and `Build/BaselineCommandResult.php` implement the parity commands; the result class carries `EXIT_OK/DIFFERENCES/ERROR`.
- `Build/CargoSizeExtractor.php` orchestrates extraction: `analyzeShipMacro()` → `checkSpecialtyShips()` → `validateSpecialtyStorage()` (before `writeFiles()`, which deletes `build/`).
- `Build/BuildParityComparator.php` and `Build/BuildParityResult.php` form the CRC-based oracle for refactors; the tracked verdict text is asserted in tests and documented in `AGENTS.md`, `public-api.md`, `data-flows.md` and `docs/building.md`.
- `Build/ContentXMLRenderer.php` renders the X4 `content.xml`; `FOMOD/FileCollection.php` and `FOMOD/FomodWriter.php` render FOMOD steps.
- `CargoSizeException.php` is the single registry of error codes (178001–178012).
- Several `Build/` classes declare the root namespace `Mistralys\X4\Mods\CargoSizesMod` even though they live in `Build/`; classmap autoloading in `composer.json` tolerates this.
- Project manifest in `docs/agents/project-manifest/` is the documentation source of truth (`AGENTS.md` maintenance table).

## Approach / Architecture
Group the synthesis items into five tracks, ordered so that the parity oracle is captured before any code changes:

1. **Oracle** — capture a baseline of the current (post-specialty) build into a dedicated, gitignored folder.
2. **Conventions** — resolve the error code collision in the pending report plan; replace the two exit-code constant families by one new `ExitCodes` class (values 0/1/2 unchanged); give `CargoSizeBuildTools` a testable `executeBuild(Closure)` seam.
3. **Extractor and renderer hardening** — remove the debug line, add the dedicated empty-label reason, reuse `getStorageMacroRefs()`, flatten `registerOverrideFile()`, escape dependency attributes in `ContentXMLRenderer`.
4. **Oracle improvement** — add an `ADDED` bucket to `BuildParityResult`/`BuildParityComparator` that still fails parity.
5. **Tests and documentation** — close the QA coverage gaps and correct the manifest, `building.md`, `AGENTS.md` and the builder changelog.

Finally re-run tests, static analysis, the isolated build, the parity comparison and a direct inspection of the generated `ModuleConfig.xml`.

## Rationale
- Renumbering the **report plan** rather than the shipped codes: 3.3.0 is unreleased, but `changelog.md` already names 178011 for users and the report plan is only text. Two number edits in an unimplemented plan are the cheapest correct fix. A uniqueness test on `CargoSizeException` then prevents the same collision inside the code.
- A single `ExitCodes` class (not an enum) because the codebase uses typed class constants and has no enums; the constants are consumed as plain `int` by `exit()` and `getExitCode()`. Current consumers: `CargoSizeBuildTools`, `BaselineCommand`, `BaselineCommandResult`, tests. Growth: the build tooling already has three composer commands and will gain the report command of the pending plan.
- `executeBuild(Closure)` is the smallest seam that makes the exception path testable without game data; `exit()` itself stays untested (see Considered Alternatives).
- `ADDED` keeps failing parity: the oracle exists to reveal unplanned output changes, so an unplanned added entry must still fail. The bucket improves the report's precision (an added entry in an existing ZIP is not the same as a whole new ZIP), not its strictness.
- Escaping dependency attributes fixes the last unescaped dynamic values in `content.xml` and is within the blast radius of the specialty rework that introduced escaping for names.

## Considered Alternatives

| Decision | Chosen Shape | Alternatives Considered | Trade-Off Summary |
|----------|--------------|-------------------------|-------------------|
| Resolve the 178011/178012 collision | Renumber the reserved codes in the pending report plan to 178013/178014 | Renumber the shipped specialty codes; leave it to the report plan's author | The specialty codes are already in code, tests and `changelog.md`; the report plan is unimplemented text. Leaving it open recreates the problem at implementation time. |
| Exit-code unification | New `ExitCodes` class with `OK = 0`, `FAILED = 1`, `ERROR = 2`; remove both old families | PHP backed enum; make one old family reference the other; keep both and document | An enum is a new pattern for this codebase and needs `->value` at every `exit()`. Cross-referencing leaves two names for one concept. A shared class constant set matches `SpecialtyShip`/`CargoSizeException` style. |
| Testing the build exception path | Extract `executeBuild(Closure): bool`, test with throwing/succeeding closures | Subprocess test of `composer build`; leave untested | A subprocess needs real game data. The closure seam is the smallest change and mirrors the existing `resolveExitCode()` seam. |
| `exit()` coverage | Leave the two `exit()` lines untested | Inject a terminate callback; subprocess test | The callback would add an injectable parameter used only by tests; the lines are trivial and fed by the tested seams. |
| ADDED category strictness | `ADDED` fails parity like `UNEXPECTED` | `ADDED` non-failing; allowed-additions pattern list | Non-failing hides unplanned additions from the refactor oracle. An allow-list of additions has no current consumer (speculative, not added). |
| `FileCollection` folder-name (`x1.5`) vs ID (`1_5`) schemes and namespace | Keep both, document the reason in `public-api.md` | Unify the schemes; move the class to `Mistralys\X4\...` | Unifying changes FOMOD folder names and ZIP content, which the parity oracle would flag, with no functional gain. A namespace move is cosmetic and outside this plan's blast radius. |
| `resolveCargoConnection()` | Delegate to `ShipXMLFile::getStorageMacroRefs()` and keep the method public | Remove the method and inline `getStorageMacroRefs()` | Tests mock `resolveCargoConnection`; keeping the method preserves the seam. |

## Pattern Alignment
- Follows the `CargoSizeException` constant registry (`src/Mods/CargoSizesMod/CargoSizeException.php`) and the typed `public const int` style of `Build/CargoSizeBuildTools.php`.
- Follows the `createSpecialtyError()` failure pattern in `Build/CargoSizeExtractor.php` for the empty-label case.
- Follows `ContentXMLRenderer::escape()` for the dependency attributes.
- Follows the existing result-bucket pattern in `Build/BuildParityResult.php` (`add*()`, `get*()`, `getDifferenceLines()`, `toArray()`).
- New `ExitCodes` class: placed in `src/Mods/CargoSizesMod/Build/ExitCodes.php` with the root namespace `Mistralys\X4\Mods\CargoSizesMod`, following its neighbours `CargoSizeBuildTools`, `BaselineCommand` and `BaselineCommandResult` (a departure from folder-matching namespaces, but consistent with where the consumers live; `BuildParityComparator` does the same).
- Departure: none otherwise.

## Structural Improvements

| Structure | Observation | Decision | Reason |
|-----------|-------------|----------|--------|
| `Build/CargoSizeBuildTools.php`, `Build/BaselineCommandResult.php` | Two constant families for one exit-code convention | Promoted to step 3 | Within the touched files; single source for the pending report command too. |
| `Build/CargoSizeBuildTools.php::runBuild()` | Not testable (real folders, `init()`) | Promoted to step 4 | The exception path is a documented QA gap. |
| `Build/CargoSizeExtractor.php::resolveCargoConnection()` | Duplicates `getStorageMacroRefs()`; null dereference on a macro-less connection | Promoted to step 5 | Same file as the empty-label change; removes the unsafe variant. |
| `Build/CargoSizeExtractor.php::registerOverrideFile()` | Early `return` separating mutually exclusive branches | Promoted to step 5 | One-line readability fix inside a method already audited by the specialty work. |
| `Build/ContentXMLRenderer.php::renderDependencies()` | Unescaped id/label attributes | Promoted to step 6 | Completes the escaping started by the specialty plan. |
| `Build/BuildParityResult.php`, `BuildParityComparator.php` | Added entries in existing ZIPs share the `UNEXPECTED` bucket with whole new ZIPs | Promoted to step 7 | Documented noise whenever a ship is added. |
| `FOMOD/FileCollection.php` | Folder-name vs ID schemes and `Misc\...` namespace | Rejected (documented in step 9) | Changing either alters FOMOD output or is cosmetic outside the blast radius; the schemes are intentional (inline comment in `getInputFolderName()`). |
| `Build/BuildParityComparator.php::ALLOWED_CONTENT_DIFFERENCES` (coarse allow-list of `fomod/ModuleConfig.xml`) | Parity cannot see installer XML | Rejected | Narrowing needs deterministic example ships; mitigated by the direct inspection step 10 and `docs/building.md`. Outside this plan's scope. |

## Detailed Steps

1. **Capture the parity baseline (no dependencies; do this before any other step).** Run `composer build:baseline -- --baseline=work/baseline-specialty-rework` from the repository root. The folder `work/` is gitignored and not touched by `composer build`; do not reuse or `--force` the existing `work/baseline-ship-types` (the pre-specialty v3.2.1 baseline). Confirm the folder contains `zips/*.zip` and `physics-diagnostics.txt` including the five specialty ZIPs. The build rewrites `docs/cargo-size-reference.md`; that change is expected. Also copy the generated `build/v*-for-v*/` folder's unpacked `fomod/ModuleConfig.xml` of one AIO/FOMOD ZIP to `work/baseline-specialty-rework/ModuleConfig.reference.xml` for the manual structural comparison in step 10 (the comparator allow-lists this entry).

2. **Resolve the error code collision (depends on: none).** In `docs/agents/plans/2026-11-22-static-ship-review-report/plan.md` change `ERROR_REPORT_TEMPLATE = 178011` to `178013` and `ERROR_REPORT_DATA = 178012` to `178014` (lines 153, 156, 288 and any other occurrence of those two numbers; search the folder for `178011` and `178012`). Add a sentence to the report plan's manifest note that 178011/178012 are used by the specialty feature. Add `tests/CargoSizesModTests/CargoSizeExceptionTest.php` (new) asserting that all `ERROR_*` constants of `CargoSizeException` have unique integer values in the range 178001 and up.

3. **Unify exit-code constants (depends on: 1).** Create `src/Mods/CargoSizesMod/Build/ExitCodes.php` (new) in namespace `Mistralys\X4\Mods\CargoSizesMod` with `public const int OK = 0;` (success / parity / baseline captured), `FAILED = 1;` (build failed or parity differences), `ERROR = 2;` (usage or setup error), each documented. Remove `CargoSizeBuildTools::EXIT_OK/EXIT_BUILD_FAILED` and `BaselineCommandResult::EXIT_OK/EXIT_DIFFERENCES/EXIT_ERROR`; replace every use in `CargoSizeBuildTools.php`, `BaselineCommand.php` (L55, L95, L121) and in the tests `tests/CargoSizesModTests/BuildBaselineCommandTest.php` and `tests/CargoSizesModTests/BuildExitCodeTest.php`. Run `composer dumpautoload`. The numeric values and documented exit-code behaviour must not change.

4. **Make the build exception path testable (depends on: 3).** In `Build/CargoSizeBuildTools.php` extract the try/catch of `runBuild()` into `public static function executeBuild(\Closure $extraction) : bool` (catches `BaseException`, calls `UserInterface::displayException()`, returns false); `runBuild()` calls `init()` and passes a closure that builds the extractor and calls `extract()`. Leave `build()` and the `exit()` calls as they are. Extend `tests/CargoSizesModTests/BuildExitCodeTest.php`: a closure that throws a `CargoSizeException` yields false and `resolveExitCode()` maps it to `ExitCodes::FAILED` (output buffered, assert the error is displayed); a closure that returns normally yields true and `ExitCodes::OK`.

5. **Harden the extractor (depends on: 1).** In `Build/CargoSizeExtractor.php`:
   a. Remove `Console::line1('DEBUG: writeFiles() completed successfully');` and one of the two surrounding `Console::nl()` calls in `extract()`.
   b. In `analyzeShipMacro()`, when the label is empty and `$specialty !== null`, throw `createSpecialtyError($specialty, 'no ship label found')` before the existing skip message; ordinary ships keep the skip. Leave the XML-alias reason in `checkSpecialtyShips()` for real alias cases.
   c. Reimplement `resolveCargoConnection()` as `return $xml->getStorageMacroRefs()[0] ?? null;` (keep it `public` and non-final: tests mock it).
   d. Rewrite the specialty branch of `registerOverrideFile()` as an if/else instead of an early return.
   Tests: extend `tests/CargoSizesModTests/SpecialtyExtractionTest.php` with a present specialty whose label resolves to empty (expects `ERROR_SPECIALTY_SHIP_INCOMPLETE` and a message containing "no ship label", not "XML alias"; the existing alias test `testSpecialtyMacroThatIsAnAliasFailsTheBuild` keeps asserting the alias reason). Add `tests/CargoSizesModTests/CargoConnectionResolutionTest.php` (new): first storage ref returned; ship without a storage connection returns null; a `con_storage` connection without a `macro` child does not raise and is skipped.

6. **Escape dependency attributes (depends on: 1).** In `Build/ContentXMLRenderer.php::renderDependencies()` apply `self::escape()` to the folder ID and label. Add `tests/CargoSizesModTests/ContentXMLRendererTest.php` (new) using a `DataFolders` fixture like `SpecialtyFomodTest::createDataFolders()`: extension folders with `&`, `<` and `"` in the label render well-formed XML with escaped attributes; non-extension folders are skipped. Extend `tests/CargoSizesModTests/SpecialtyPackagingTest.php` to assert that a specialty `content.xml` contains the expected DLC `<dependency>` elements and that the rendered Markdown and BBCode references contain the specialty heading and ship row (not only the heading).

7. **Add the ADDED parity category (depends on: 1).** In `Build/BuildParityResult.php` add an `added` bucket with `addAdded()`, `getAdded()`, an `ADDED ` line in `getDifferenceLines()` (between MISSING and UNEXPECTED), an `added` key in `toArray()`, `isParity()` false when non-empty, and the verdict `PARITY FAIL: %d differing, %d missing, %d added, %d unexpected`. In `Build/BuildParityComparator.php::compareZip()` report entries present only in the build ZIP via `addAdded()`; whole ZIPs and the diagnostics file that exist on the build side only stay `UNEXPECTED`. Update `tests/CargoSizesModTests/BuildParityComparatorTest.php` (L65, L79, L205 and a new test: an entry added to an existing ZIP is `ADDED`, a new ZIP is `UNEXPECTED`, both fail parity) and `tests/CargoSizesModTests/BuildBaselineCommandTest.php` (L95 verdict string).

8. **Close the remaining test gaps (depends on: 5).**
   - `tests/CargoSizesModTests/SpecialtyStorageSafetyTest.php`: two specialties that share storage fail with an error naming both IDs (use the existing `ship_par_l_expeditionary_01_*` fixtures or add a macro fixture under `tests/files/specialty-storage/`); a specialty whose macro is an alias-only macro produces no storage error and no exception from the validator (the extractor rejects it separately).
   - `tests/CargoSizesModTests/SpecialtyFomodTest.php`: `FileCollection::createSpecialty()` returns the same instance for the same specialty ID, size and multiplier; a specialty with no files for one multiplier produces no option for that multiplier (and no empty step when it has no files at all). If the current behaviour is wrong rather than merely untested, fix it in `FOMOD/FomodWriter.php` and record it in the changelog.
   - `tests/CargoSizesModTests/ShipTypeConfigTest.php`: verify that duplicate specialty IDs are rejected with `ERROR_INVALID_CONFIG` using `tests/files/ship-types/specialty-duplicate-id.json`; add the assertion only if it is missing.

9. **Update documentation (depends on: 3, 5, 6, 7).**
   - `docs/agents/project-manifest/file-tree.md`: fix the quick-finder "Add a new ship type?" entry (edit `config/ship-types.json`; named ships per `docs/building.md`; `ShipTypeConfig`/`SpecialtyShip`), add `Build/ExitCodes.php` and the new test files, and recount the File Count Summary from the actual file tree.
   - `docs/agents/project-manifest/data-flows.md`: reorder the Version History descending with unique version numbers; update the Parity Check Flow for the ADDED bucket; add a version row.
   - `docs/agents/project-manifest/constraints.md`: add `SHIP_TYPE_SPECIALTY` to the constant naming examples with the note that it is deliberately absent from `SHIP_TYPES`.
   - `docs/agents/project-manifest/public-api.md`: document `SHIP_TYPE_SPECIALTY` and `SPECIALTY_TYPE_LABEL`; replace the two exit-code blocks (L194–195, L323–325) with `ExitCodes`; document `CargoSizeBuildTools::executeBuild()`, the `BuildParityResult` ADDED API and the new verdict; document the `FileCollection` folder-name (`x1.5`) versus ID (`1_5`) schemes and why both stay; add a Version History row; set "Last Updated".
   - `docs/building.md`: add a last-updated line; replace the `UNEXPECTED` wording for AIO additions (L191–192) with `ADDED`.
   - `AGENTS.md` (parity section, L555–585): new verdict text and exit-code table sourced from `ExitCodes`; Version History row.
   - `changelog-builder.md` (WIP v1.5.0): entries for the ADDED parity category, the unified exit codes and the build exception seam, the dependency escaping, the removed debug output and the specialty empty-label error. `changelog.md` needs no change unless step 8 fixes a user-visible FOMOD behaviour.
   - Release-note recheck: verify that `changelog.md`, `docs/player-guide.md`, `docs/nexus-description.bbcode.tpl` and `README.md` describe the FOMOD specialty step; correct them if they do not (run the generator that produces `docs/nexus-description.bbcode` if the project documents one).

10. **Verify (depends on: 1–9).** Run `composer dumpautoload`, `composer test`, `composer analyze`; then `composer build` and `composer build:parity -- --baseline=work/baseline-specialty-rework`. Expect `PARITY PASS`, with at most `content.xml` differences that are attributable to newly escaped DLC dependency labels (list and justify them in the synthesis). Then inspect the generated `fomod/ModuleConfig.xml` directly against `work/baseline-specialty-rework/ModuleConfig.reference.xml` (step counts, specialty steps, option grouping; example-ship text may differ), because the comparator allow-lists it. Finally confirm `DEBUG:` no longer occurs in `src/` and that no duplicate numbers exist between `CargoSizeException` and the report plan's reserved codes.

## Dependencies
- Step 1 has no dependencies and precedes every step that mutates source or documentation that feeds the build; steps 3–9 depend on it for ordering, and step 10 consumes its output.
- Step 3 → 4 (the seam test uses `ExitCodes`); steps 5 and 8 share `SpecialtyExtractionTest.php`/fixtures; step 9 depends on the code steps; step 10 depends on all.
- Game data extracted at `X4_EXTRACTED_CAT_FILES_FOLDER` (configured in `dev-config.php`) is required for steps 1 and 10; it is already present in this workspace.

## Required Components
- New: `src/Mods/CargoSizesMod/Build/ExitCodes.php`
- New tests: `tests/CargoSizesModTests/CargoSizeExceptionTest.php`, `tests/CargoSizesModTests/CargoConnectionResolutionTest.php`, `tests/CargoSizesModTests/ContentXMLRendererTest.php`
- Modified source: `Build/CargoSizeBuildTools.php`, `Build/BaselineCommand.php`, `Build/BaselineCommandResult.php`, `Build/CargoSizeExtractor.php`, `Build/ContentXMLRenderer.php`, `Build/BuildParityComparator.php`, `Build/BuildParityResult.php` (and `FOMOD/FomodWriter.php` only if step 8 finds a defect)
- Modified tests: `BuildBaselineCommandTest.php`, `BuildExitCodeTest.php`, `BuildParityComparatorTest.php`, `SpecialtyExtractionTest.php`, `SpecialtyPackagingTest.php`, `SpecialtyStorageSafetyTest.php`, `SpecialtyFomodTest.php`, `ShipTypeConfigTest.php`
- Modified docs: `docs/agents/plans/2026-11-22-static-ship-review-report/plan.md`, the manifest files, `docs/building.md`, `AGENTS.md`, `changelog-builder.md`
- Snapshot location: `work/baseline-specialty-rework/` (gitignored, outside the build output folder that `composer build` wipes).

## Assumptions
- `work/` is gitignored and survives `composer build` (as does the existing `work/baseline-ship-types`).
- The extracted game data used by the specialty plan is still present and unchanged, so a fresh baseline and a later build are comparable.
- 3.3.0 stays unreleased during this rework, so no shipped error code or constant name is a compatibility concern.
- The report plan `2026-11-22-static-ship-review-report` has not been implemented.

## Constraints
- `composer build` output (ZIP contents) must not change, except for the escaping of dependency labels if any label contains an XML special character.
- Exit code numbers (0/1/2), verdict semantics and the `resolveCargoConnection()` public signature stay stable.
- Strict types, PHP 8.4, no databases, synchronous file I/O (`docs/agents/project-manifest/constraints.md`).
- After adding a class run `composer dumpautoload` (classmap autoloading).

## Out of Scope
- Replacing the Hyperion placeholder images and releasing 3.3.0 (Human Actions below).
- Unifying the `FileCollection` folder-name/ID schemes or moving its namespace (see Structural Improvements).
- Narrowing the `fomod/ModuleConfig.xml` allow-list or making example ship selection deterministic.
- Testing the two literal `exit()` calls in `CargoSizeBuildTools`.
- Implementing the static ship review report plan.
- Process traceability warning "WP-001 implementation declared no `files_modified`": it concerns a closed ledger record, not the code.

## Human Actions

| # | Action | When | Why an agent cannot do it |
|---|--------|------|---------------------------|
| 1 | Provide real Hyperion screenshots and replace the placeholder images in `docs/fomod/` (pure file replacement, same file names). | After the run | The screenshots come from the game and are supplied by the project owner. |
| 2 | Review, tag and publish 3.3.0 (users must not combine an AIO ZIP with a specialty ZIP; already stated in `changelog.md`). | After the run | Publishing and tagging belong to the owner, not to agents. |

## Acceptance Criteria

- AC-01: The report plan `2026-11-22-static-ship-review-report` reserves 178013 and 178014; no error code value is duplicated in `CargoSizeException` or between it and that plan.
- AC-02: `extract()` no longer prints the `DEBUG:` line (no `DEBUG:` string in `src/`).
- AC-03: A present specialty whose label is empty fails the build with `ERROR_SPECIALTY_SHIP_INCOMPLETE` and a "no ship label" reason, not the XML-alias reason.
- AC-04: `resolveCargoConnection()` delegates to `ShipXMLFile::getStorageMacroRefs()` and no longer fails on a storage connection without a `macro` child.
- AC-05: One `ExitCodes` class is the only source of exit-code constants; the old constants are removed; the numeric behaviour of `build`, `build:baseline` and `build:parity` is unchanged.
- AC-06: The build exception path is covered: a throwing extraction yields a failed result, a nonzero exit code and displayed error; a clean extraction yields success.
- AC-07: `content.xml` dependency attributes are XML-escaped; DLC dependency elements and the rendered Markdown/BBCode specialty references are asserted directly.
- AC-08: Entries added to an existing ZIP are reported as `ADDED`, whole new ZIPs stay `UNEXPECTED`, and both fail parity; verdict, lines and `toArray()` reflect the new bucket.
- AC-09: Tests exist for two specialties sharing storage, an alias-only specialty, duplicate specialty IDs, repeated `createSpecialty()` calls and a specialty without files for a multiplier.
- AC-10: The manifest, `building.md`, `AGENTS.md` and the builder changelog are accurate and consistent with the changes (file counts, quick finder, version history order, constants, folder-versus-ID schemes, ADDED category, exit codes).
- AC-11: `composer test` and `composer analyze` pass; a fresh `composer build` compares as `PARITY PASS` against `work/baseline-specialty-rework` (any `content.xml` difference is explained by label escaping), and the generated `fomod/ModuleConfig.xml` was inspected directly against the saved reference.

## Testing Strategy
PHPUnit unit tests for every changed code path, extending the existing specialty test classes and adding three small new classes. The end-to-end proof is the parity oracle (baseline captured in step 1, compared in step 10) complemented by direct inspection of `ModuleConfig.xml`, since the comparator allow-lists it. PHPStan (`composer analyze`) must stay clean, including the new `Closure` seam and `ExitCodes` usages.

## Test Plan

- `tests/CargoSizesModTests/CargoSizeExceptionTest.php` (new) — all `ERROR_*` values unique and ≥ 178001 — AC-01
- Verification command in step 10: `DEBUG:` not found in `src/` — AC-02
- `tests/CargoSizesModTests/SpecialtyExtractionTest.php` — present specialty with empty label fails with `ERROR_SPECIALTY_SHIP_INCOMPLETE` and a "no ship label" reason; alias reason test unchanged — AC-03
- `tests/CargoSizesModTests/CargoConnectionResolutionTest.php` (new) — first storage ref returned; none → null; macro-less `con_storage` connection skipped without error — AC-04
- `tests/CargoSizesModTests/BuildBaselineCommandTest.php` and `BuildExitCodeTest.php` — exit codes asserted through `ExitCodes::OK/FAILED/ERROR` with unchanged numeric values 0/1/2 — AC-05
- `tests/CargoSizesModTests/BuildExitCodeTest.php` — `executeBuild()` with a throwing closure returns false, displays the error, maps to `ExitCodes::FAILED`; with a normal closure returns true and maps to `ExitCodes::OK` — AC-06
- `tests/CargoSizesModTests/ContentXMLRendererTest.php` (new) — escaped dependency id/label with `&`, `<`, `"`; non-extension folders skipped; output well-formed — AC-07
- `tests/CargoSizesModTests/SpecialtyPackagingTest.php` — specialty `content.xml` DLC dependency elements; Markdown and BBCode references list the specialty ship — AC-07
- `tests/CargoSizesModTests/BuildParityComparatorTest.php` — entry added to an existing ZIP → `ADDED`; new ZIP → `UNEXPECTED`; verdict text and `toArray()` shape; both fail parity — AC-08
- `tests/CargoSizesModTests/BuildBaselineCommandTest.php` — new verdict string `PARITY FAIL: … added …` — AC-08
- `tests/CargoSizesModTests/SpecialtyStorageSafetyTest.php` — two specialties sharing storage fail naming both IDs; alias-only specialty produces no validator error — AC-09
- `tests/CargoSizesModTests/SpecialtyFomodTest.php` — `createSpecialty()` returns the same instance for the same specialty/size/multiplier; specialty without files for a multiplier yields no option (no step if it has no files at all) — AC-09
- `tests/CargoSizesModTests/ShipTypeConfigTest.php` — duplicate specialty IDs rejected with `ERROR_INVALID_CONFIG` (add only if missing) — AC-09
- Step 10 verification: `composer test`, `composer analyze`, `composer build`, `composer build:parity -- --baseline=work/baseline-specialty-rework`, manual `ModuleConfig.xml` comparison — AC-10, AC-11

## Documentation Updates
- `docs/agents/project-manifest/file-tree.md` — quick finder, new files, File Count Summary, Last Updated
- `docs/agents/project-manifest/data-flows.md` — Version History order and rows, Parity Check Flow (ADDED), Last Updated
- `docs/agents/project-manifest/constraints.md` — `SHIP_TYPE_SPECIALTY` naming example, Last Updated
- `docs/agents/project-manifest/public-api.md` — `SHIP_TYPE_SPECIALTY`, `SPECIALTY_TYPE_LABEL`, `ExitCodes`, `executeBuild()`, `BuildParityResult` ADDED API and verdict, `FileCollection` folder-versus-ID schemes, Version History, Last Updated
- `docs/building.md` — last-updated line; AIO additions reported as `ADDED`
- `AGENTS.md` — parity verdict text, exit-code table, Version History row
- `changelog-builder.md` — WIP v1.5.0 entries
- `docs/agents/plans/2026-11-22-static-ship-review-report/plan.md` — reserved error codes 178013/178014
- `changelog.md`, `docs/player-guide.md`, `docs/nexus-description.bbcode.tpl`, `README.md` — verify the FOMOD specialty step wording; edit only if it is missing or wrong
- Knowledge base: see Knowledge Base Reconciliation

## Deferred Items

| # | Deferred Item | Origin | Reason Deferred | Notes |
|---|---------------|--------|-----------------|-------|
| 1 | Test the literal `exit()` calls in `CargoSizeBuildTools::build()`/`finish()` | Synthesis, WP-005 QA deferred item ("`runBuild()` exception path and `exit()`") | The exception path is covered through the new seam; the `exit()` lines cannot be asserted in-process and an injectable callback would exist only for tests. | Reconsider if the entry points gain logic. |
| 2 | Unify the `FileCollection` folder-name and ID schemes; move its namespace | Synthesis, WP-007 Reviewer/Documentation | Changes FOMOD output (flagged by parity) or is cosmetic; documented instead (step 9). | Reconsider with a FOMOD restructuring. |
| 3 | Allowed-additions list for the parity comparator | Derived from the ADDED category item | No current consumer; speculative. | Reconsider if additions become routine in refactor plans. |
| 4 | WP-001 `files_modified` traceability warning | Synthesis, deferred table | Closed ledger record; no code or doc change possible. | None. |

## Risks & Mitigations
| Risk | Mitigation |
|------|------------|
| **Removing the old exit-code constants breaks a caller not found by grep (for example Composer scripts or the GUI).** | Grep showed uses only in `src/`, tests and docs; `gui/backend/src` has none. `composer analyze` and the full test run in step 10 will fail on a leftover reference. |
| **`resolveCargoConnection()` now skips a `macro`-less connection and may return a later one, changing a ship's cargo mapping.** | Previously this case raised a fatal null dereference, so no valid build depends on it; the parity comparison in step 10 verifies the real data. |
| **Escaping changes `content.xml` bytes if a DLC label contains `&`, `<` or `"`, causing a parity difference.** | Expected and explained in the acceptance criterion; any `content.xml` difference must be attributed to a specific escaped label in the synthesis. |
| **New verdict string breaks scripts that parse `PARITY FAIL: …`.** | The string is only consumed by tests and documentation in this repository; both are updated together (steps 7 and 9). |
| **Baseline cannot be captured later because a refactor step already changed the output.** | Step 1 is dependency-free and precedes all code steps; the snapshot lives in a gitignored `work/` folder that `composer build` does not clean. |
| **Renumbering inside the report plan conflicts with an audit that is in progress on it.** | Only two numbers and one manifest note change; the plan's audit counters stay as they are. |

## Recommended Workflow
- **Workflow:** ledger
- **Rationale:** The work spans build tooling, parity oracle, renderer, tests and six documentation artifacts with a before/after oracle, which benefits from the formal QA, review and documentation stages.
