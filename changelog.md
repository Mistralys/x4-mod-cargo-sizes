# Cargo Sizes Mod - Changelog

## v3.3.0 - **WIP; UNRELEASED**
- Ships: Added a standalone ZIP per multiplier for each specialty ship (Hyperion), e.g. `cargo-size-specialty-hyperion-4x`. Specialty ships are no longer part of the category ZIPs, so they only change when their own ZIP (or an AIO ZIP) is installed.
- FOMOD: Each specialty ship (Hyperion) now has its own installer step with an "Unchanged" option and one option per multiplier. The step counter includes these steps.
- Ships: The AIO ZIPs now also change the Hyperion. Do not combine an AIO ZIP with a specialty ZIP, as both change the same ship.
- Core: Added a `specialtyShips` section to `config/ship-types.json` (Hyperion), loaded as `SpecialtyShip` objects with strict validation.
- Core: Specialty ships are now discovered by exact macro and carried on `ShipResult` (`getSpecialtyID()`, `isSpecialty()`). A configured ship missing from the data set logs a warning; a present but unusable one raises error 178011.
- Ships: Added the Astrid as a specialty ship with its own ZIP per multiplier and installer step.
- Ships: The Teuta, Manticore and Minotaur Raider are now part of the transport ships (all sizes and ZIPs that include them); they were previously unchanged.
- Core: Added a `macroAliases` section to `config/ship-types.json` to send a single ship, by its exact macro name, to a ship type. Checked before the keyword aliases.
- Core: Ship types and keyword aliases are now defined in the shared `config/ship-types.json`; sizes are a shared constant.
- GUI: Storage ships are now listed under the Transport type, matching the build output.
- Core: Fixed garbled dash in the alias macro console message on Windows.
- Core: Fixed ships sharing a storage macro (e.g. the Split and Argon carriers) missing their flight physics file in the standalone and all-in-one ZIPs.

## v3.2.0 for X4 v9.0 - New Ships
- Ships: Added Xenon H to miner output group.
- Ships: Added Barbarossa to transport output group.
- Core: Pure alias macros (no `<physics>` element) are now skipped during extraction.

## v3.1.0 for X4 v9.0 - Data Update
- Dependencies: Updated X4 Core to [v1.4.0](https://github.com/Mistralys/x4-core/releases/tag/1.4.0).

## v3.0.0 for X4 v8.0 - Physics Fix
- FOMOD: Added example cargo sizes.
- Core: Fixed physics calculations preventing player-piloted ships from using travel drive.
- Core: Physics calculations now focus solely on the acceleration profile of ships.
- Core: Ships will now stick much more closely to their original handling.
- Core: Upgraded project to target PHP 8.4.
- Core: Added release note generation.
- Docs: Added agentic coding support.
- Docs: Auto-generating example cargo sizes release note table.

## v2.1.1 for X4 v7.6 - Fomod installer improvements
- Fomod: Added images for each ship type and cargo size multiplier.

## v2.1.0 for X4 v7.6 - Flight models
- Core: Now adjusting the flight models of ships to match their cargo sizes.
- Core: Added x6 and x8 cargo sizes.

## v2.0.0 for X4 v7.6 - Fomod installer
- Fomod: Added the Fomod installer to mix sizes and types.

## v1.1.0 for X4 v7.6 - Missing ships fix
- Ships: Fixed missing ships like the Boa, Raleigh and more.
- XML: Added the ship name to the generated XML.
- Documentation: Much simpler cargo values reference.
- Dependencies: Updated X4 Core to [v0.0.10](https://github.com/Mistralys/x4-core/releases/tag/0.0.10).

## v1.0.1 for X4 v7.6 - Added ship types
- Ship types: Added auxiliaries and carriers.

## v1.0.0 for X4 v7.6 - Initial Release
- Initial release.
