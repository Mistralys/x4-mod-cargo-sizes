# Synthesis: Specialty Ship Selections

### Outcome Summary

Added configuration-driven specialty ships, starting with the Hyperion, that can be selected individually in the FOMOD installer and downloaded as standalone ZIPs per multiplier. Specialties take precedence over categories, each ship is routed to exactly one owner plus the AIO ZIP, and builds now reject specialty ships that share cargo storage with another ship and exit nonzero on failure. All 8 work packages passed every pipeline stage; the end-to-end isolated build showed ordinary category ZIPs identical to the baseline, and the Hyperion images are placeholders until real screenshots are supplied.

### Metrics

- Work packages: 8 of 8 COMPLETE, all pipeline stages PASS (0 missing stages).
- Tests (final, WP-008 QA): 184 passed, 0 failed, 704 assertions. Growth across WPs: 136, 146, 161, 170, 179, 184.
- Static analysis: `composer analyze` clean at the end. Three PHPStan errors introduced by earlier WPs were fixed in WP-008 (setShipTypeConfig() seam, MockObject intersection type).
- Code review: 0 Blocking and 0 Fix-Forward findings across all WPs.
- Parity against WP-001 baseline (26 v3.2.1 ZIPs): all ordinary category ZIPs identical. `physics-diagnostics.txt` differs (Hyperion entry added). AIO ZIPs gained Hyperion entries (reported UNEXPECTED by the comparator, not DIFFERS). New: 5 specialty ZIPs, `specialty-hyperion_x*` FOMOD folders and 6 specialty images.
- Version: WIP raised to 3.3.0 (`mod-version.txt`, `changelog.md`); builder changelog WIP v1.5.0. Nothing published or tagged.
- Caveat: the final QA stage did not re-run the isolated full build or the parity command. It relied on the Developer's reported results and the inspected artifacts.

### Strategic Recommendations

- Specialty ownership is explicit and exclusive: exact macro identity in `config/ship-types.json`, carried on `ShipResult` via `getSpecialtyID()` and the `SHIP_TYPE_SPECIALTY` type, which is deliberately absent from `SHIP_TYPES`. This keeps specialties out of every role-only lookup. Further named ships need only a config entry.
- Storage exclusivity is enforced by the plain-data `SpecialtyStorageValidator` before `writeFiles()` deletes `build/`, so a conflict never destroys previous output. Aliases resolving to the specialty macro are owned by it.
- Gold nugget (reviewer, WP-007): `FomodWriter::generateConfigSteps` collects deferred step closures and renders them once the total is known, giving correct `(n/total)` counts across category and specialty steps without a second pass. It is reusable for any multi-source step generation.
- `CargoSizeBuildTools::resolveExitCode()` provides a testable seam for process exit codes, since `exit()` cannot be asserted in PHPUnit.
- Parity alone is insufficient: the comparator allow-lists `fomod/ModuleConfig.xml`, so installer XML must be inspected directly (now documented in `docs/building.md`).
- Run `composer dumpautoload` after adding classes (classmap autoloading); a fresh checkout's tests fail without it.

### Code Insights

**Developer**
- WP-003: fixed a missing sprintf argument in the "No cargo macro found" message; a leftover `DEBUG: writeFiles() completed successfully` line remains in `extract()`.
- WP-004: `resolveCargoConnection()` could reuse `ShipXMLFile::getStorageMacroRefs()`.
- WP-005/WP-008: two exit-code constant families (`CargoSizeBuildTools::EXIT_*` and `BaselineCommandResult::EXIT_*`) could be unified.
- WP-006: `ContentXMLRenderer` now escapes name and description; DataFolder labels in dependency elements are still unescaped.
- WP-007: `FileCollection` folder names keep the dot (`x1.5`) while IDs use an underscore (`1_5`), and its namespace (`Misc\...`) differs from `FomodWriter`'s; both retained by scope.
- WP-008: `BuildParityComparator` reports entries added to AIO ZIPs as UNEXPECTED; an ADDED category is suggested.

**QA**
- Coverage gaps: empty-label specialty is reported with a misleading "XML alias" reason (WP-003); no test for two specialties sharing storage or an alias-only specialty (WP-004); the `runBuild()` exception path and `exit()` are untested (WP-005); rendered Markdown/BBCode references and DLC dependency elements are not asserted directly (WP-006); no test for duplicate specialty IDs or a specialty with no files for a multiplier (WP-007).

**Reviewer**
- All WPs PASS. Maintainability notes are the ones listed above (empty-label reason, DEBUG line, dual folder/ID schemes, early return in `registerOverrideFile`).

**Documentation**
- Stale or inconsistent: `file-tree.md` File Count Summary and the "Add a new ship type?" quick-finder entry (WP-002); `data-flows.md` version history out of order, `constraints.md` lacks `SHIP_TYPE_SPECIALTY` in naming examples, `public-api.md` omits `SHIP_TYPE_SPECIALTY`/`SPECIALTY_TYPE_LABEL` (WP-003); `docs/building.md` carries no date line (WP-004).

### Deferred & Follow-Up Items

| Source | Agent | Type | Item | Priority |
|---|---|---|---|---|
| WP-001 / project | Developer | follow-up | WP-001 implementation declared no `files_modified` (traceability warning). | low |
| WP-003 | QA / Reviewer | deferred | Empty-label specialty yields a misleading "XML alias" reason; add dedicated reason and test. | low |
| WP-003 | Developer / Reviewer | deferred | Remove leftover `DEBUG: writeFiles() completed successfully` line in `CargoSizeExtractor::extract()`. | low |
| WP-003 | Documentation | deferred | Tidy `data-flows.md` version order, `constraints.md` naming examples, and document `SHIP_TYPE_SPECIALTY`/`SPECIALTY_TYPE_LABEL` in `public-api.md`. | low |
| WP-002 | Documentation | deferred | Refresh `file-tree.md` File Count Summary and "Add a new ship type?" quick-finder entry. | low |
| WP-004 | QA / Reviewer | deferred | Add tests for two specialties sharing storage and for an alias-only specialty. | low |
| WP-004 | Documentation | follow-up | Error code 178012 (`ERROR_SPECIALTY_STORAGE_CONFLICT`) collides with the reservation for `ERROR_REPORT_DATA` in plan 2026-11-22-static-ship-review-report; renumber if that plan is implemented. Add a last-updated line to `docs/building.md`. | medium |
| WP-005 | QA | deferred | Cover the `runBuild()` exception path and `exit()` call. | low |
| WP-005 / WP-008 | Developer / Reviewer | deferred | Unify the two exit-code constant families. | low |
| WP-004 | Developer | deferred | Reuse `ShipXMLFile::getStorageMacroRefs()` in `resolveCargoConnection()`. | low |
| WP-006 | QA | deferred | Assert rendered Markdown/BBCode specialty references and DLC dependency elements in specialty `content.xml`. | low |
| WP-006 | Developer | deferred | Escape DataFolder labels in `ContentXMLRenderer` dependency elements. | low |
| WP-007 | QA | deferred | Tests for duplicate specialty IDs and a specialty with no files for a multiplier. | low |
| WP-007 | Reviewer / Documentation | deferred | Unify or document the folder-name (`x1.5`) versus ID (`1_5`) schemes and the `FileCollection` namespace mismatch in `public-api.md`. | low |
| WP-008 | Developer | deferred | Add an ADDED category to `BuildParityComparator` for entries added to existing ZIPs. | low |
| WP-008 | Developer | out-of-scope (Human Action) | Replace the Hyperion placeholder images (copies of `l-carrier` images) with real screenshots, as a pure file replacement. | medium |
| WP-006 | Release Engineer | out-of-scope (Human Action) | Tag and publish 3.3.0; users must not combine an AIO ZIP with a specialty ZIP (both change the Hyperion). | medium |
| WP-006 | Release Engineer | follow-up | Release notes and docs should be rechecked for the FOMOD specialty step now that WP-007 landed (documentation stage verified it). | low |

### Next Steps

- Human: replace the placeholder Hyperion screenshots in `docs/fomod/`, then review, tag and publish 3.3.0.
- Planner: seed a small cleanup plan from the low-priority items above (DEBUG line, empty-label reason, test gaps, manifest doc tidying, exit-code constant unification, parity ADDED category).
- Resolve the 178012 error code collision before implementing the static ship review report plan.
- Further specialty ships can now be added through `config/ship-types.json` only; the documented procedure is in `docs/building.md`.
