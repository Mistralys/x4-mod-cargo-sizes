# Plan

## Plan Audit Cycles
- Audits: none — Plan Auditor v1.14.0
- Architectural Reviews: none — Plan Architect Reviewer v2.6.0

## Prior Project Context

The ledger prioritizes adapting to evolving game data and community maintainability. No relevant stored insights were returned by targeted searches.

## Summary

Add configuration-driven, individually selectable specialty ships, starting with Hyperion. Give each a separate FOMOD step and per-multiplier standalone ZIP while preserving ordinary category selections. Specialty ownership takes precedence over category membership, and builds reject shared-storage situations that would make independent selection unsafe.

## Architectural Context

`src/Mods/CargoSizesMod/ShipTypeConfig.php` loads the broad roles in `config/ship-types.json`. `src/Mods/CargoSizesMod/Build/CargoSizeExtractor.php` discovers ship and cargo macros, creates `ShipResult` objects and registers storage and flight overrides in category, all-in-one (AIO), and FOMOD outputs. `src/Mods/CargoSizesMod/FOMOD/FileCollection.php` groups those overrides and `src/Mods/CargoSizesMod/FOMOD/FomodWriter.php` emits the installer. Storage overrides target a shared cargo macro, whereas flight overrides target an individual ship macro.

## Approach / Architecture

Add a `specialtyShips` section to the existing shared JSON, with an ordered entry for stable ID `hyperion`, display label `Hyperion`, and exact macro `ship_par_l_expeditionary_01_a_macro`. A specialty is an explicit macro identity, not a new broad ship type or keyword. Extend the existing loader and pass specialty identity separately through `ShipResult`; preserve existing category classification for non-specialties.

For each present specialty, check all discovered ship macros, including unsupported roles and resolved alias inheritance, before generating any output. Its effective storage macro must be exclusive to that configured ship; if a different ship macro can inherit or reference that storage, fail with both identities and the shared storage named. XML alias macros that resolve (transitively) to the specialty's own macro are not conflicts: the game applies the specialty's overrides to them by inheritance, so they are owned by the specialty, reported in the console and diagnostics, and never emitted separately. This conservative rule deliberately does not attempt per-ship storage cloning or silently alter unrelated ships. Specialty IDs live in their own namespace: output keys, ZIP names and FOMOD folders are prefixed `specialty-`, so a specialty ID can never collide with a role key or `aio`. A configured ship absent from an installed data set produces a clear warning and no step or ZIP; a present ship with missing, invalid, ambiguous, or shared storage is an error.

Specialty selection wins over a broad-role match: the specialty is excluded from all category FOMOD folders and category ZIPs, appears in its own FOMOD step and standalone ZIPs, and appears exactly once in each AIO ZIP. Thus `Unchanged` means unchanged even when a category multiplier is selected. Each specialty multiplier uses the existing storage and acceleration renderers. Users must not combine overlapping independently installed AIO, category or specialty packages; the installer itself is conflict-free.

## Rationale

Explicit macro IDs avoid broadening every expeditionary ship and can support further named ships by configuration. Extending existing grouping is justified by its current FOMOD and ZIP consumers; no plugin framework or new dependency is needed. Exclusive storage validation keeps the meaning of individual selection honest, including for ships not currently supported by a category.

## Considered Alternatives

| Decision | Chosen Shape | Alternatives Considered | Trade-Off Summary |
|----------|--------------|-------------------------|-------------------|
| Ship identification | Exact configured macro, separate from role | Add expeditionary category; match display label | An exact stable macro targets Hyperion without implicitly modifying other ships; labels may be localized or duplicated. |
| Overlap | Specialty owns the ship; category excludes it | Category and specialty both write; conditional FOMOD flags | Exclusive ownership makes Unchanged truly independent and avoids order-dependent file collisions; overlapping specialty ships now require their own explicit selection. |
| Shared storage | Detect and reject | Patch shared storage anyway; clone storage and repoint the ship | Rejection prevents accidental effects and conflicts; cloning introduces a larger game-specific XML mechanism not needed for the verified Hyperion snapshot. |
| AIO | Include each specialty once at the AIO multiplier | Exclude specialties from AIO | AIO retains its all-supported-ships meaning while standalone and installer choices remain independent. |
| Alias of a specialty macro | Owned by the specialty, not a conflict | Reject as shared storage; configure the alias as its own entry | Aliases are skipped by the extractor and inherit the specialty's overrides anyway, so rejecting them would leave maintainers with no way to resolve the failure. |
| Specialty config shape | Typed `SpecialtyShip` value object plus a separate storage validator class | Associative arrays; validation inline in `CargoSizeExtractor` | Entries will gain behaviour (ownership, keys, labels) and validation needs fixture-driven tests without running a full extraction; the extractor is already large. |
| Installer visuals | Specialty images follow the existing `docs/fomod/` convention under specialty-prefixed names; the run seeds them with copies of an existing L-size image as placeholders, and the user supplies real screenshots later; a missing image is skipped, never an error | Optional imagery with no placeholders; generate or invent new artwork | Placeholders let the installer be developed and verified end to end with images registered, while the filename contract makes the later swap a pure file replacement with no code change. |

## Pattern Alignment

- Follow the shared role config in `config/ship-types.json` and `src/Mods/CargoSizesMod/ShipTypeConfig.php`; specialty IDs are a separate section, not role keywords.
- Follow `ShipResult`, `StorageOverrideFile` and `FlightMechanicsOverrideFile` in `src/Mods/CargoSizesMod/Build/` and `src/Mods/CargoSizesMod/Output/` for calculations and XML rendering.
- Extend the existing collection and writer in `src/Mods/CargoSizesMod/FOMOD/`; retain the actual `Misc\\Mods\\CargoSizesMod\\FOMOD` collection namespace rather than performing an unrelated namespace migration. Correct its manifest entry.
- Keep pure XML aliases un-emitted as required by `docs/agents/project-manifest/constraints.md`; resolve their effective ownership for conflict detection.

## Structural Improvements

| Structure | Observation | Decision | Reason |
|-----------|-------------|----------|--------|
| `src/Mods/CargoSizesMod/ShipTypeConfig.php` and `config/ship-types.json` | Role-only config cannot identify a specialty. | Promoted to step 2 | Validated exact identities reuse the existing source of truth. |
| `src/Mods/CargoSizesMod/Build/ShipResult.php` | Type alone conflates role with ownership. | Promoted to step 2 | A distinct specialty identity prevents category leakage. |
| `src/Mods/CargoSizesMod/Build/CargoSizeExtractor.php` | Role filtering and registration couple all three output formats. | Promoted to steps 2–3 | Route by owner once and check storage before output. |
| `src/Mods/CargoSizesMod/FOMOD/FileCollection.php` and `src/Mods/CargoSizesMod/FOMOD/FomodWriter.php` | Grouping and step templates assume type/size. | Promoted to step 4 | Extend them minimally for per-ship ownership and valid optional images. |
| `src/Mods/CargoSizesMod/Output/BaseOverrideFile.php` and `src/Mods/CargoSizesMod/Output/FlightMechanicsOverrideFile.php` | Existing local changes distinguish storage and flight identities. | Rejected | Preserve the current worktree changes; reuse them rather than refactor unrelated identity logic. |
| `src/Mods/CargoSizesMod/FOMOD/FileCollection.php` (`create()`) | The collection ID strips dots from the multiplier, so `1.5` and `15` yield the same ID. | Promoted to step 4 | Fractional multipliers are an acceptance criterion; the ID is reshaped while the existing source folder names (which keep the dot) stay unchanged. |
| `src/Mods/CargoSizesMod/Build/CargoSizeBuildTools.php` | CLI currently ignores a caught build failure; `exit()` cannot be asserted in PHPUnit. | Promoted to step 3 | New unsafe-storage errors must be observable as failed builds, via a small testable exit-code seam. |
| `src/Mods/CargoSizesMod/Build/CargoSizeExtractor.php` (`SHIP_TYPES`, `getTypeLabel()`, `normalizeShipType()`), `src/Mods/CargoSizesMod/Output/DiagnosticsLogger.php`, `src/Mods/CargoSizesMod/References/ReleaseNotesGenerator.php` | These consume `getShipType()`; unknown types throw or print `Unknown`, and the release-notes footer describes only AIO and FOMOD. | Promoted to step 3 | A specialty result must never reach a role-only lookup; the footer must mention specialty ZIPs. |
| `src/Mods/CargoSizesMod/Build/ContentXMLRenderer.php` and `src/Mods/CargoSizesMod/Build/Translation.php` | Standalone metadata requires translation objects. | Promoted to step 3 | Reuse the current renderer with generic specialty translation templates and English fallback. |
| `src/Mods/CargoSizesMod/References/` | References group results using the role label. | Promoted to step 3 | Give specialty results an intelligible group without falsely labeling their role. |

## Detailed Steps

1. **Capture a baseline independently of implementation.** Create an isolated copy of the current working tree (including uncommitted changes, `vendor/` and the gitignored `dev-config.php`, excluding `build/`) at `%TEMP%\x4-mod-cargo-sizes-isolated`, which is outside every repository and is never cleaned by a build. In that copy, run `composer build:baseline -- --baseline=work/specialty-ship-baseline` (see `AGENTS.md`, "Output-parity check for refactors"), which builds against the extracted data configured in `dev-config.php` and snapshots the ZIPs and `physics-diagnostics.txt`. Also record `git status --short` and `git diff` of the original tree to a file next to the baseline. Never run this destructive build in the shared original working tree: it deletes the versioned `build/` folder and regenerates the tracked `docs/cargo-size-reference.md`. This step has no dependencies and precedes all implementation; only step 5 consumes the snapshot. If the extracted data (including the Hyperion Pack under `ego_dlc_mini_01`) is unavailable, report the missing prerequisite rather than claiming the baseline or end-to-end checks passed.
2. Extend `config/ship-types.json` and `ShipTypeConfig` with ordered `specialtyShips` entries, each loaded into a new typed `SpecialtyShip` value object (new file `src/Mods/CargoSizesMod/SpecialtyShip.php`) holding a unique nonempty safe ID, a nonempty label and a unique exact macro name. Keep the existing `types` and `keywordAliases` APIs and GUI role results (`gui/backend/src/Services/ShipDataService.php` uses `resolveType()`) unchanged. Validate malformed entries, duplicate IDs, duplicate macro ownership and IDs that equal a role key or `aio` with `CargoSizeException`; do not infer IDs from labels. Add Hyperion only. During ship discovery match exact specialty identity before broad-role rejection and carry it on `ShipResult` through an explicit contract: `getSpecialtyID(): ?string` plus `isSpecialty()`, with `getShipType()`/`getTypeLabel()` returning a defined specialty value rather than a role key, so no role-only lookup ever sees a specialty. Retain alias skipping for emission. Put the storage ownership check in a new class `src/Mods/CargoSizesMod/Build/SpecialtyStorageValidator.php`, invoked from `CargoSizeExtractor::extract()` after `analyzeShipMacros()` and before `writeFiles()`. It examines every discovered ship macro, including unsupported roles, across all of its `con_storage*` connections (not only the first one that `resolveCargoConnection()` returns), follows alias chains, and treats a storage macro that aliases the specialty's storage as shared. A conflict is a different ship macro whose effective storage is the specialty's. Aliases that resolve to the specialty macro itself are owned by it. An alias chain whose target is missing or cyclic cannot inherit the specialty's storage; warn with the macro name and do not fail. For a configured macro that is present, fail clearly on missing, ambiguous (several storage connections) or shared storage; warn and omit one that is absent from the data set.
3. Route each generated override to exactly one category or specialty owner, plus AIO once. Create one standalone specialty ZIP for every configured multiplier, keyed `specialty-{id}-{multiplier}x`, with a root mod directory, `_readme.txt`, valid `content.xml`, and the two existing game-relative storage/flight override paths. Use generic specialty name/description templates in `config/translations.json` through `Translation` and `ContentXMLRenderer`, with the existing English fallback and optional DLC dependencies. Give specialty results a clear heading in `MarkdownReference` and `BBCodeReference` (grouped through `getResultsCategorized()`), and extend the `ReleaseNotesGenerator` footer to describe the specialty ZIPs; audit `DiagnosticsLogger` and `BaseOverrideFile` for role-only assumptions. Make `CargoSizeBuildTools::build()` exit nonzero on a failed build through a small testable exit-code method instead of ignoring `runBuild()`'s result; `captureBaseline()` keeps its behavior. Because validation runs before `writeFiles()`, a validation failure leaves the previous `build/` output untouched. Preserve existing dirty changes in the override files and tests.
4. Extend `FileCollection` with a distinct specialty-ID/multiplier grouping, an ID scheme that cannot collide for fractional multipliers (the current dot stripping maps `1.5` and `15` to one ID) and collision-free source folder naming; existing category folder names remain unchanged. In `FomodWriter`, build the full list of category and specialty steps first so the displayed `(n/total)` counts both, then append one `SelectExactlyOne` step per present configured specialty, labeled with its ship name, containing recommended `Unchanged` with no files (its description reads "Do not change this ship.", not the category wording) and exactly one option per configured multiplier. Each option installs only that ship's storage and flight paths into the existing FOMOD destination. Keep existing type/size steps and their labels/options for non-specialty ships. Extend `StepPluginImage` (and its callers in `FomodWriter`) with a specialty variant whose file names are `specialty-{id}.jpg` for `Unchanged` and `specialty-{id}-x{multiplier}.jpg` per option, read from `docs/fomod/` and shipped as `fomod/images/...` like the existing images; existing category file names are unchanged. Seed placeholders by copying an existing L-size image from `docs/fomod/` (for example `l-carrier.jpg` and `l-carrier-x2.jpg`) to every `specialty-hyperion` name for `Unchanged` and each configured multiplier (x2, x4, x6, x8, x10), so every Hyperion option has an image during development. Make `FomodWriter::writeImages()` skip any registered image whose file does not exist, so a missing specialty image never breaks the build and a new specialty ship works without images. Escape dynamic XML labels and descriptions correctly.
5. Add the focused tests below, run them and static analysis in the original tree, then sync the changed sources (`src/`, `config/`, `tests/`, `docs/` sources) into the isolated copy from step 1 without touching its `work/` folder and exercise a full build with Hyperion Pack data there. Run `composer build:parity -- --baseline=work/specialty-ship-baseline` in the copy and interpret it: every ordinary category ZIP must be identical to the baseline; the only `DIFFERS` entries allowed are the AIO ZIPs (Hyperion added) and the FOMOD ZIP; `UNEXPECTED` entries may only be the new specialty ZIPs and specialty FOMOD folders. Inspect ZIP entries and generated installer XML directly: the existing parity comparator allow-lists `ModuleConfig.xml`, so a parity pass alone is insufficient. Report intentional AIO additions and specialty entries separately. This step depends on step 1.
6. Update the documentation listed below. Copy the regenerated tracked `docs/cargo-size-reference.md` from the isolated build back into the original tree. Add the changelog entries under the existing `v3.2.1 - WIP; UNRELEASED` heading of `changelog.md` (appending to its uncommitted line) and under the latest WIP heading of `changelog-builder.md`, or a new `WIP; UNRELEASED` heading there if the latest version is released. Update affected manifest dates and record the actual FOMOD and collection namespace behavior. Do not publish, tag, or commit.

## Dependencies

- Step 1 precedes all implementation, including step 2, and is consumed only by step 5.
- Step 2 precedes steps 3 and 4; steps 3 and 4 precede step 5; steps 2–5 precede step 6.
- The full build requires the extracted X4 data configured in `dev-config.php` (verified present under `x4-data-extractor/extracted-data`, including the Hyperion Pack in `ego_dlc_mini_01`) and the existing PHP/Composer dependencies.

## Required Components

- Existing `config/ship-types.json`, `config/translations.json`, `config/build-config.json`.
- Existing `src/Mods/CargoSizesMod/ShipTypeConfig.php`, `src/Mods/CargoSizesMod/Build/CargoSizeExtractor.php`, `src/Mods/CargoSizesMod/Build/ShipResult.php`, `src/Mods/CargoSizesMod/Build/CargoSizeBuildTools.php`, `src/Mods/CargoSizesMod/Build/ContentXMLRenderer.php`, `src/Mods/CargoSizesMod/Build/Translation.php`.
- Existing `src/Mods/CargoSizesMod/FOMOD/FileCollection.php`, `src/Mods/CargoSizesMod/FOMOD/FomodWriter.php`, `src/Mods/CargoSizesMod/FOMOD/StepPluginImage.php`, `src/Mods/CargoSizesMod/Output/StorageOverrideFile.php`, `src/Mods/CargoSizesMod/Output/FlightMechanicsOverrideFile.php`, `src/Mods/CargoSizesMod/Output/BaseOverrideFile.php`, `src/Mods/CargoSizesMod/Output/DiagnosticsLogger.php`.
- Existing `src/Mods/CargoSizesMod/References/MarkdownReference.php`, `src/Mods/CargoSizesMod/References/BBCodeReference.php`, `src/Mods/CargoSizesMod/References/ReleaseNotesGenerator.php`.
- New `src/Mods/CargoSizesMod/SpecialtyShip.php` (typed config entry; current consumers are the loader, extractor and FOMOD writer; growth is further named ships) and new `src/Mods/CargoSizesMod/Build/SpecialtyStorageValidator.php` (storage ownership check, separately testable from a full extraction).
- New placeholder images `docs/fomod/specialty-hyperion.jpg` and `docs/fomod/specialty-hyperion-x{2,4,6,8,10}.jpg`, copied from existing `docs/fomod/` L-size images; the user replaces them later (Human Action 1).
- New focused PHPUnit tests under `tests/CargoSizesModTests/` and new fixture files under `tests/files/` as described below.

## Assumptions

- The observed X4 Core data snapshot identifies Hyperion's macro and 7,000 m³ cargo; the build derives its actual value from the installed extracted data rather than hardcoding it.
- Specialty identity is one exact non-alias ship macro per entry. Supporting several variants requires separate entries unless their independence can be guaranteed.
- Existing local uncommitted changes are part of the baseline and must not be overwritten.

## Constraints

- PHP 8.4+, synchronous offline build, existing exception hierarchy, configured multipliers, existing physics calculation and project line-ending rules.
- No extra runtime dependency, no category keyword expansion, no sibling repository modification.
- Storage shared by distinct ship macros is not supported as an independent specialty; fail before output with actionable diagnostics.

## Out of Scope

- Ship-specific storage cloning, in-game per-instance configuration, other specialty ships, GUI redesign and automatically combining independently installed ZIPs.
- Changing the flight model or releasing the mod.

## Human Actions

| # | Action | When | Why an agent cannot do it |
|---|--------|------|---------------------------|
| 1 | Capture dedicated Hyperion screenshots and replace the placeholder files `docs/fomod/specialty-hyperion.jpg` and `docs/fomod/specialty-hyperion-x{multiplier}.jpg` (x2, x4, x6, x8, x10) with them, keeping the file names. | After the run | Only the user can take in-game screenshots; the run has to ship copied placeholders until then. |
| 2 | Publish the prepared release artifacts and release notes if desired. | After the run | Release publication is reserved to the user. Do not release before action 1 is done, or the installer shows placeholder images for Hyperion. |

## Acceptance Criteria

- AC-01: Hyperion's exact macro is individually recognized from configuration, even though its expeditionary keyword is not a broad supported role; no other expeditionary macro is included by that configuration.
- AC-02: When Hyperion data is present, its FOMOD step is separate, named for Hyperion, has exactly one no-file `Unchanged` option and one option for every configured multiplier, including fractional multipliers. Each option references an image under `fomod/images/` that is present in the FOMOD ZIP (placeholder copies until replaced), and an option whose image file is absent is rendered without one and does not fail the build.
- AC-03: Every specialty multiplier installs exactly the corresponding storage capacity and acceleration overrides. With the verified 7,000 m³ data, x2 is 14,000 and x4 is 28,000; other values use the existing ceiling and physics calculation.
- AC-04: If a specialty also matches a broad role, selecting any category option together with specialty `Unchanged` leaves that specialty unchanged; choosing a specialty multiplier installs no duplicate or conflicting destination paths. Other category ships and their choices retain their existing behavior.
- AC-05: Every present specialty has a separate installable standalone ZIP per configured multiplier with metadata and only its own storage and flight overrides. Each AIO ZIP contains that specialty exactly once at its own multiplier.
- AC-06: Additional exact specialty entries produce independent steps and ZIPs without adding code per ship. Invalid, duplicate or role-colliding entries (including an ID equal to a role key or `aio`) fail visibly; absent ship data is warned and omitted. Fractional multipliers such as `1.5` and `15` never share a collection ID.
- AC-07: If a different ship, including an otherwise unsupported ship, a ship with several storage connections, or an alias of another macro, shares or inherits specialty storage, the build fails nonzero before deleting or producing output and identifies the ship and storage conflict. An alias of the specialty macro itself is owned by the specialty and does not fail the build.
- AC-08: Existing non-specialty category outputs remain equivalent to the captured baseline: `composer build:parity` against it shows every category ZIP identical, with differences limited to the AIO ZIPs, the FOMOD ZIP and new specialty entries, plus nondeterministic example text.
- AC-09: Player and maintainer documentation explains selection, AIO/standalone behavior, installation conflicts and how to add a specialty; manifest documentation matches the implemented APIs and flow.

## Testing Strategy

Use focused synthetic XML and packaging fixtures for independent deterministic coverage, then run a full build against real extracted Hyperion data in an isolated copy. Inspect parsed XML and ZIP contents, not just filenames or the parity comparator's success status. Compare against the step 1 baseline using normalized entry content while explicitly inspecting FOMOD selections.

## Test Plan

- Extend `tests/CargoSizesModTests/ShipTypeConfigTest.php` and add new `tests/files/` specialty configuration fixtures: exact matching, two entries, invalid IDs/labels/macros, duplicates, IDs colliding with a role key or `aio`, empty/absent section and unchanged broad-role results — AC-01, AC-06.
- Add `tests/CargoSizesModTests/SpecialtyExtractionTest.php` (extending `ShipTypeResolutionTest.php` only for pure resolution cases): Hyperion exact match, unrelated expeditionary exclusion, absent-DLC warning, present missing cargo error, specialty that also matches a role, `ShipResult` specialty contract (no role-only lookup throws or prints `Unknown`) and alias skip — AC-01, AC-04, AC-06.
- New `tests/CargoSizesModTests/SpecialtyStorageSafetyTest.php`: exercise `SpecialtyStorageValidator` with synthetic distinct ships, unsupported role, shared macro, a second `con_storage*` connection, transitive alias of another macro, alias of the specialty itself (owned, no failure), storage macro aliasing the specialty storage, missing/cyclic alias target (warning only), ambiguous specialty storage, and unique-storage success; assert via an extractor run on a fixture folder that failure precedes any output mutation — AC-07.
- New `tests/CargoSizesModTests/BuildExitCodeTest.php`: the testable exit-code method of `CargoSizeBuildTools` maps a failed build to a nonzero code and a successful build to zero — AC-07.
- New `tests/CargoSizesModTests/SpecialtyFomodTest.php`: parse generated FOMOD XML for two specialty ships, all configured integer/fractional choices, no-op Unchanged with ship-specific description, correct `(n/total)` numbering across category and specialty steps, `FileCollection` IDs for `1.5` versus `15`, `StepPluginImage` specialty file names, every Hyperion option's image present as a seeded placeholder in `docs/fomod/` and in the ZIP's `fomod/images/`, a missing specialty image omitted from both the XML and the ZIP without error, and XML-safe labels; simulate category/specialty combinations by resolving source folders to destination paths — AC-02, AC-04, AC-06, AC-08.
- New `tests/CargoSizesModTests/SpecialtyPackagingTest.php`: inspect actual generated archives for independent roots, valid content metadata, distinct `specialty-` ZIP paths and IDs, x2/x4 7,000-capacity results, fractional ceiling, acceleration output, one AIO occurrence and no category duplicate; check the release-notes footer and reference headings mention specialties — AC-03, AC-04, AC-05.
- In isolated full-build verification, run `composer build:parity` against step 1's baseline (category ZIPs identical; differences only in AIO, FOMOD and new specialty entries), parse category step choices, inspect all generated specialty and AIO ZIPs, and confirm the generated references and documentation describe the same behavior — AC-01 through AC-09.
- Run `composer test` and `composer analyze`; retain and run existing `tests/CargoSizesModTests/OverrideFileIDTest.php` — AC-03, AC-04, AC-08.

## Documentation Updates

- `README.md` and `docs/player-guide.md` — specialty choices, Unchanged, standalone/AIO installation and overlapping ZIP warning, and that AIO now also changes Hyperion.
- `docs/building.md` — specialty image naming (`specialty-{id}[-x{multiplier}].jpg` in `docs/fomod/`), that missing images are skipped, exact specialty config, absent DLC behavior, storage exclusivity validation, alias ownership rule and example extension procedure.
- `docs/nexus-description.bbcode.tpl` — player-facing specialty and package guidance; regenerate `docs/nexus-description.bbcode` (gitignored) and the tracked `docs/cargo-size-reference.md` with the isolated build and copy the latter back.
- `changelog.md` (under the existing `v3.2.1` WIP heading) and `changelog-builder.md` — user-facing feature and builder changes without publishing a release.
- `docs/agents/project-manifest/constraints.md`, `tech-stack.md`, `public-api.md`, `file-tree.md`, and `data-flows.md` — new config contract, `SpecialtyShip` and `SpecialtyStorageValidator`, selection/ownership flow, changed API and tests, actual collection namespace and accurate FOMOD step structure; update dates.

## Risks & Mitigations

| Risk | Mitigation |
|------|------------|
| **Storage shared outside supported categories** | Scan all effective discovered ship references across every storage connection, including alias chains, and reject ambiguous or shared ownership before cleanup/output. |
| **A future alias of the specialty breaks the build or silently widens its effect** | Aliases of the specialty macro are owned by it, reported in console and diagnostics, and covered by a test; aliases of other macros stay errors. |
| **AIO users now receive Hyperion changes unannounced** | Document it in the changelog, player guide and release notes footer as an intentional AIO addition. |
| **Category overlap changes prior behavior for a newly configured specialty** | Explicit specialty precedence and tests for every combination; document selecting that ship separately. |
| **Build destroys local outputs or overwrites dirty files** | Capture and verify only in an isolated working copy; preserve original uncommitted edits. |
| **Build comparison hides installer changes** | Directly parse and simulate FOMOD choices; do not rely on its allow-listed XML parity result. |
| **Hyperion data absent or changes in future updates** | Warn on absence; read actual macro values at build time and fail on unsafe or broken present data. |
| **Placeholder Hyperion screenshots reach a release** | The seeded copies are documented as placeholders in `docs/building.md`, and Human Action 1 precedes release in Human Action 2; the filename contract makes the replacement a file swap only. |
| **Independently installed ZIPs can overlap** | Give them distinct IDs, keep each internally conflict-free, and document not installing overlapping distributions together. |

## Recommended Workflow
- **Workflow:** ledger
- **Rationale:** Configuration, extraction, packaging, FOMOD, safety validation and documentation span multiple modules and require independent verification.
