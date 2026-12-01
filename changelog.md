# Cargo Sizes Mod - Changelog

## v3.3.0 for X4 v9.0 - Specialty Ships

**Specialty ships (Hyperion and Astrid) now come as separate small FOMOD installers, and as steps in the main installer.**
They are no longer part of the category or all-in-one ZIPs, so they only change when you install
them on purpose. The Teuta, Manticore and Minotaur Raider now count as transport ships. Carriers
that were missing their flight physics in some ZIPs are fixed.

- Ships: Added Hyperion and Astrid as specialty ships, each with its own FOMOD installer.
- Ships: If you installed an earlier standalone specialty ZIP (`cargo-size-specialty-{id}-{N}x`), uninstall it first.
- Ships: The Teuta, Manticore and Minotaur Raider are now included in the transport ships category.
- Ships: Fixed Split carrier and Split, Pirate and Terran builders getting a cargo size of 0.
- Core: Fixed Split and Argon carriers missing flight physics in standalone and all-in-one ZIPs.
- FOMOD: Added an installer step per specialty ship with an "Unchanged" option and each multiplier in the main installer. The individual ship installers offer the multipliers only.
- GUI: Storage ships are now listed under the Transport type, matching the build output.
- Core: Ship types and aliases now live in a shared config, with overrides for single ships.
- Core: A specialty ship missing from the game data now logs a warning.
- Core: Fixed garbled dash in a console message on Windows.
- Dependencies: Updated X4 Core to [v1.4.1](https://github.com/Mistralys/x4-core/releases/tag/1.4.1).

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
