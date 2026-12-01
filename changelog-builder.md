# Cargo Sizes Mod - Builder Changelog

This changelog only tracks changes to the mod's build tools,
not the mod content itself.

## v1.5.0 - Specialty Ships

**The build now produces one small FOMOD installer per specialty ship.**
They stay out of the category ZIPs, all-in-one ZIPs and installer category folders. The cargo
size references and release notes now cover them, and a few build crashes and misleading
errors are fixed.

- Build: Specialty ships now build into their own FOMOD ZIP (`cargo-size-fomod-{id}`) and the main FOMOD, and no other ZIP or folder.
- Build: Standalone specialty ZIPs per multiplier are no longer written.
- Build: The cargo size references list specialty ships under their own heading.
- Build: The release notes describe the specialty FOMODs.
- Build: Added specialty FOMOD name and description translations.
- Build: Names, descriptions and DLC dependency details are now XML-escaped in the mod content.
- Build: Fixed a crash on storage connections without a macro; they are now skipped.
- Build: A specialty ship without a label now fails with a clear "no ship label found" reason.
- Build: The parity check reports entries added to an existing ZIP as ADDED; it still fails parity.
- Build: Removed a leftover debug line from the build output.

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
