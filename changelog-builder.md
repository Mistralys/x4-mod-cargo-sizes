# Cargo Sizes Mod - Builder Changelog

This changelog only tracks changes to the mod's build tools,
not the mod content itself.

## v1.5.0 - **WIP; UNRELEASED**
- Build: Specialty ships are routed to a standalone ZIP per multiplier (`specialty-{id}-{multiplier}x`) and once into each AIO ZIP, never into category ZIPs or FOMOD category folders.
- Build: Added generic specialty name and description translations.
- Build: The cargo size references list specialty ships under their own heading, and the release notes describe the specialty ZIPs.
- Build: Names and descriptions are now XML-escaped in `content.xml`, and so are the ID and label of the DLC dependencies.
- Build: Exit codes of all build commands are unified in the new `ExitCodes` class (values unchanged: 0, 1, 2); `CargoSizeBuildTools::EXIT_*` and `BaselineCommandResult::EXIT_*` were removed.
- Build: Removed a leftover `DEBUG:` line from the build output.
- Build: A specialty ship without a label now fails the build with its own "no ship label found" reason instead of the misleading XML-alias reason.
- Build: A `con_storage` connection without a `macro` child is skipped when resolving the cargo macro instead of crashing.
- Build: The parity check reports entries added to an existing ZIP as `ADDED` instead of `UNEXPECTED`; whole new ZIPs stay `UNEXPECTED`. Both still fail parity, and the verdict reads `PARITY FAIL: <n> differing, <m> missing, <a> added, <k> unexpected`.
- Build: The build exception handling moved into `CargoSizeBuildTools::executeBuild()`, so the failure path (error displayed, nonzero exit code) is covered by tests.

## v1.4.0 - Flight Model
- Core: Comprehensive physics calculation overhaul.
- Core: Player-piloted ships can now engage travel mode again.

## v1.3.0 - Fomod installer
- Build: Updated the Fomod installer to add images for each option.
- Build: Improved the Fomod installer's wording somewhat.

## v1.2.0 - Flight Model
- Build: Now generating flight model settings for all ships.

## v1.1.0 - Fomod installer
- Build: Added a Fomod wizard generator.
- Build: Added a content.xml renderer class.
- Docs: Added BBCode reference generation.
- Docs: Added Nexus description generator.
- Core: Added the ModInfo utility class.

## v1.0.3 - Extraction revamp
- Build: Rewrote the extraction script to be more robust.
- Build: Now correctly detecting storage int the new `props` assets folder.

## v1.0.2 - Reference generation
- Build: Improved the structure of the cargo size reference.

## v1.0.1 - Reference generation
- Build: Now generating the reference of cargo sizes automatically.
- Dependencies: Updated X4 Core to [v0.0.9](https://github.com/Mistralys/x4-core/releases/tag/0.0.9).

## v1.0.0 for X4 v7.6 - Initial Release
- Initial release.
