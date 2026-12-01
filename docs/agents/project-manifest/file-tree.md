# Project File Tree

> **Version:** 1.9  
> **Last Updated:** December 1, 2026  
> **Purpose:** Complete directory structure for navigation and file location

---

## 📁 Root Directory Structure

```
x4-mod-cargo-sizes/
├── batch/                          # Windows batch scripts for game data extraction
├── build/                          # Built mod files (generated)
├── config/                         # Build configuration files
├── docs/                           # Documentation
│   └── agents/                     # AI agent documentation (this manifest)
├── output/                         # Build output (generated)
├── src/                            # Source code
│   ├── functions.php               # Global helper functions
│   └── Mods/                       # Mod namespace
│       └── CargoSizesMod/          # Main mod code
├── tests/                          # Unit tests (PHPUnit)
├── vendor/                         # Composer dependencies
├── .gitattributes                  # Line ending policy (text=auto; generated reference pinned to LF)
├── changelog-builder.md            # Changelog building guide
├── changelog.md                    # Version history
├── composer.json                   # Composer configuration
├── dev-config.dist.php             # Development config template
├── dev-config.php                  # Development config (local, gitignored)
├── LICENSE                         # MIT License
├── mod-version.txt                 # Current mod version
└── README.md                       # Project documentation
```

---

## 📦 Source Code Structure (src/)

### Root Level
```
src/
├── functions.php                   # Global helper functions (dec(), calcIncrease(), etc.)
└── Mods/
    └── CargoSizesMod/              # Main namespace root
```

### Main Mod Directory (src/Mods/CargoSizesMod/)

```
CargoSizesMod/
├── Build/                          # Build system
│   ├── Plugins/                    # Build plugin system
│   │   ├── Plugin/                 # Concrete plugin implementations
│   │   │   └── BBCodeReferencePlugin.php
│   │   ├── BasePlugin.php          # Abstract plugin base
│   │   ├── PluginInterface.php     # Plugin contract
│   │   └── PluginLoader.php        # Plugin discovery/execution
│   ├── SpecialtyStorageValidator.php # Specialty storage exclusivity and alias ownership validation
│   ├── BaselineCapture.php         # Snapshots the build output as a parity baseline
│   ├── BaselineCommand.php         # Logic of the build:baseline / build:parity commands
│   ├── BaselineCommandResult.php   # Exit code and output lines of a command
│   ├── BaselineOptions.php         # --baseline / --force option parser
│   ├── BuildConfig.php             # Build configuration loader
│   ├── ExitCodes.php               # Shared exit codes: OK 0, FAILED 1, ERROR 2
│   ├── BuildParityComparator.php   # CRC-based comparison of a build against a baseline
│   ├── BuildParityResult.php       # Structured comparison result
│   ├── CargoSizeBuildTools.php     # Main build orchestrator (Composer entry point)
│   ├── CargoSizeExtractor.php      # Game data extractor
│   ├── Console.php                 # Terminal output helper
│   ├── ContentXMLRenderer.php      # content.xml generator
│   ├── ShipResult.php              # Processed ship data container
│   └── Translation.php             # Translation key manager
│
├── FOMOD/                          # FOMOD installer generation
│   ├── BaseFomodWriter.php         # Abstract FOMOD writer base (ZIP, info, content, images, specialty step)
│   ├── FileCollection.php          # Groups files by type/size/multiplier or specialty ship
│   ├── FomodIdentity.php           # Readonly per-FOMOD identity (paths, IDs, texts)
│   ├── FomodWriter.php             # Main FOMOD generator (extends BaseFomodWriter)
│   ├── SpecialtyFomodWriter.php    # Per-specialty-ship FOMOD generator (extends BaseFomodWriter)
│   └── StepPluginImage.php         # Installer image manager (category and specialty images)
│
├── Output/                         # Output file generation
│   ├── Physics/                    # Physics value adjustments
│   │   ├── AccelerationOverrideDef.php       # Acceleration-only XML override (thruster/acceleration)
│   │   ├── AdjustedAccelerationFactors.php   # Acceleration factor value object
│   │   └── PhysicsCalculator.php             # Mass ratio and physics calculations
│   │
│   ├── AdjustedValuesInterface.php # Adjustment contract
│   ├── AdjustedValuesTrait.php     # Shared adjustment behavior
│   ├── BaseOverrideFile.php        # Abstract override file base
│   ├── DiagnosticsLogger.php       # Build diagnostics and logging
│   ├── FlightMechanicsOverrideFile.php  # Flight mechanics override generator
│   ├── MassAdjustment.php          # Mass multiplier calculator
│   ├── OverrideDef.php             # Base XML override definition
│   ├── StorageOverrideFile.php     # Cargo storage override generator
│   └── TagOverrideDef.php          # Tag-based XML override definition
│
├── References/                     # Reference documentation generators
│   ├── BaseReferenceRenderer.php   # Abstract reference base
│   ├── BBCodeReference.php         # BBCode format (for forums)
│   ├── MarkdownReference.php       # Markdown format (for GitHub)
│   └── ReleaseNotesGenerator.php   # Auto-generates release notes from changelogs
│
├── XML/                            # XML file processing
│   ├── ShipXML/                    # Ship XML value objects
│   │   ├── AccelerationFactors.php # Acceleration data
│   │   ├── BaseJerkMovement.php    # Abstract jerk movement base
│   │   ├── Drag.php                # Drag values
│   │   ├── EmptyAccelerationFactors.php  # Null object pattern
│   │   ├── Inertia.php             # Inertia values (pitch, yaw, roll)
│   │   ├── Jerk.php                # Jerk movement data
│   │   ├── JerkBoost.php           # Boost mode jerk
│   │   ├── JerkForward.php         # Forward jerk
│   │   ├── JerkTravel.php          # Travel mode jerk
│   │   ├── SteeringCurve.php       # Steering curve collection
│   │   └── SteeringCurvePosition.php  # Single steering curve point
│   │
│   ├── BaseXMLFile.php             # Abstract XML file wrapper
│   ├── CargoXMLFile.php            # Storage module XML wrapper
│   └── ShipXMLFile.php             # Ship definition XML wrapper
│
├── CargoSizeException.php          # Custom exception class
├── ModInfo.php                     # Mod metadata (name, version, URLs)
├── ShipTypeConfig.php              # Shared ship type definitions and specialty ships (reads config/ship-types.json)
└── SpecialtyShip.php               # Value object for one specialty ship (id, label, exact macro)
```

---

## 📋 Configuration Files (config/)

```
config/
├── custom-builds/                  # Custom build configurations
│   └── irukandji.json              # Example custom build
├── build-config.json               # Main build configuration
├── ship-types.json                 # Shared ship type definitions, keyword and macro aliases and specialty ships
└── translations.json               # Translation overrides
```

---

## 📖 Documentation (docs/)

```
docs/
├── agents/                         # AI agent documentation
│   └── project-manifest/           # THIS MANIFEST
│       ├── README.md               # Entry point and navigation
│       ├── constraints.md          # Coding rules and constraints
│       ├── data-flows.md           # System data flows
│       ├── file-tree.md            # THIS FILE
│       ├── public-api.md           # Public API signatures
│       └── tech-stack.md           # Tech stack and patterns
│
├── cargo-size-reference.md         # Generated cargo size reference
├── nexus-description.bbcode        # Generated Nexus mod description
└── nexus-description.bbcode.tpl    # Template for Nexus description
```

---

## 🔨 Build Output (build/ - Generated)

```
build/
└── vX-X-X-for-vX-X/                # Version-specific builds
    ├── cargo-size-all-2x-vX.X.X-for-vX.X.zip
    ├── cargo-size-all-4x-vX.X.X-for-vX.X.zip
    ├── cargo-size-all-8x-vX.X.X-for-vX.X.zip
    ├── cargo-size-all-10x-vX.X.X-for-vX.X.zip
    └── cargo-size-fomod-vX.X.X-for-vX.X.zip
```

---

## 📂 Output Directory (output/ - Generated)

```
output/
└── vX.X/                           # Game version
    ├── aux/                        # Auxiliary ships
    │   ├── xs/                     # Size subdivisions
    │   │   ├── 2x/                 # Multiplier subdivisions
    │   │   │   ├── flight-mechanics/
    │   │   │   │   └── [ship_macro].xml
    │   │   │   └── storage/
    │   │   │       └── [ship_macro].xml
    │   │   ├── 4x/
    │   │   └── ...
    │   ├── s/
    │   ├── m/
    │   ├── l/
    │   └── xl/
    │
    ├── carrier/                    # Carrier ships (same structure as aux)
    ├── miner/                      # Mining ships (same structure as aux)
    ├── trans/                      # Transport ships (same structure as aux)
    │
    ├── content-all-2x.xml          # All-in-one content.xml for 2x
    ├── content-all-4x.xml          # All-in-one content.xml for 4x
    ├── content-all-8x.xml          # All-in-one content.xml for 8x
    ├── content-all-10x.xml         # All-in-one content.xml for 10x
    │
    └── fomod/                      # FOMOD installer files
        ├── fomod/
        │   └── ModuleConfig.xml
        ├── images/                 # Installer images
        │   ├── carrier-l-4x.jpg
        │   ├── miner-m-2x.jpg
        │   └── ...
        └── extensions/             # Extension folders (grouped by selection)
            ├── cargo-size-carrier-l-4x/
            │   ├── content.xml
            │   └── assets/
            └── ...
```

---

## 🧪 Batch Scripts (batch/)

```
batch/
├── unpack-all.bat                  # Unpack all game data
├── unpack-ego_dlc_boron.bat        # Unpack Boron DLC
├── unpack-ego_dlc_mini_01.bat      # Unpack Mini DLC 1
├── unpack-ego_dlc_mini_02.bat      # Unpack Mini DLC 2
├── unpack-ego_dlc_pirate.bat       # Unpack Pirate DLC
├── unpack-ego_dlc_split.bat        # Unpack Split DLC
├── unpack-ego_dlc_terran.bat       # Unpack Terran DLC
├── unpack-ego_dlc_timelines.bat    # Unpack Timelines DLC
└── unpack-vanilla.bat              # Unpack vanilla game data
```

---

## 🧪 Tests (tests/)

```
tests/
├── bootstrap.php                   # PHPUnit bootstrap
└── CargoSizesModTests/             # CLI test suite
    ├── AccelerationAdjustmentTest.php  # Tests for AdjustedAccelerationFactors scaling
    ├── AccelerationOverrideTest.php    # Tests for AccelerationOverrideDef XML output
    ├── AliasSkipMessageTest.php        # Pins the ASCII-only alias skip console message
    ├── BuildBaselineCommandTest.php    # Option parser, exit codes and baseline capture
    ├── BuildExitCodeTest.php           # Build result to process exit code mapping
    ├── BuildParityComparatorTest.php   # Comparator on synthetic zips
    ├── CargoConnectionResolutionTest.php # Cargo connection resolution of specialty ship macros
    ├── CargoSizeExceptionTest.php      # Error code registry: unique values, all >= 178001
    ├── ContentXMLRendererTest.php      # content.xml DLC dependency rendering and attribute escaping
    ├── ExampleShipSelectionTest.php    # Example ship selection
    ├── OverrideFileIDTest.php          # Override file ID handling
    ├── PhysicsCalculatorTest.php       # Tests for PhysicsCalculator mass ratio calculations
    ├── ShipTypeConfigTest.php          # Shared ship type config and its validation
    ├── ShipTypeResolutionTest.php      # Ship type resolution in the extractor
    ├── SpecialtyExtractionTest.php     # Specialty ship extraction
    ├── SpecialtyFomodTest.php          # Specialty FOMOD steps, collection IDs, numbering, escaping
    ├── SpecialtyFomodZipTest.php       # Structure of each specialty FOMOD ZIP (config, content, files, images, collisions)
    ├── SpecialtyPackagingTest.php      # Specialty ships absent from every ZIP, present in FOMOD collections (inspects written archives)
    └── SpecialtyStorageSafetyTest.php  # Specialty shared-storage validation

tests/files/ship-types/             # One fixture per ShipTypeConfig failure mode
├── empty-aliases.json              # Valid: no keyword aliases
├── empty-types.json                # Invalid: empty types section
├── missing-label.json              # Invalid: type without label
└── non-string-alias-target.json    # Invalid: alias target is not a string
    (plus extra-alias, invalid-alias-target, invalid-primary-keyword, malformed, no-macro-keywords)
    (plus specialty-*.json: valid, two-entry, empty and invalid specialtyShips configurations)
```

---

## 📦 Dependencies (vendor/ - Managed by Composer)

Key dependencies:
- **mistralys/x4-core** - X4 game data library
- **phpunit/phpunit** - Testing framework
- **phpstan/phpstan** - Static analysis

See [tech-stack.md](tech-stack.md) for complete dependency list.

---

## 🔍 Quick File Finder

### Need to...

**Add a new ship type?**
→ Edit `config/ship-types.json` (role types, keyword aliases, `macroAliases` and `specialtyShips`)
→ See `src/Mods/CargoSizesMod/ShipTypeConfig.php` (loader and validation) and `src/Mods/CargoSizesMod/SpecialtyShip.php` (named specialty ship)
→ Named ships: see `docs/building.md`

**Change cargo multipliers?**
→ Edit `config/build-config.json`

**Adjust flight mechanics calculations?**
→ Edit `config/build-config.json` (factors)
→ See `src/Mods/CargoSizesMod/Output/Physics/*.php` (implementation)

**Change build behavior?**
→ See `src/Mods/CargoSizesMod/Build/CargoSizeBuildTools.php`

**Add translation?**
→ See `src/Mods/CargoSizesMod/Build/Translation.php`
→ Edit `config/translations.json`

**Add build plugin?**
→ Create class in `src/Mods/CargoSizesMod/Build/Plugins/Plugin/`
→ Implement `PluginInterface`

**Change FOMOD installer?**
→ See `src/Mods/CargoSizesMod/FOMOD/FomodWriter.php`

**Change XML override generation?**
→ See `src/Mods/CargoSizesMod/Output/OverrideDef.php` (base)
→ See `src/Mods/CargoSizesMod/Output/*OverrideDef.php` (specific types)

**Read ship XML data?**
→ See `src/Mods/CargoSizesMod/XML/ShipXMLFile.php`
→ See `src/Mods/CargoSizesMod/XML/ShipXML/*.php` (value objects)

**Read cargo XML data?**
→ See `src/Mods/CargoSizesMod/XML/CargoXMLFile.php`

---

## 📊 File Count Summary

| Category | Count | Notes |
|----------|-------|-------|
| **Source Files** | 60 | All PHP files in src/ |
| **Mod Root** | 4 | `CargoSizeException`, `ModInfo`, `ShipTypeConfig`, `SpecialtyShip` (plus `src/functions.php`) |
| **Build System** | 15 | Main build orchestration (excluding plugins) |
| **XML Processing** | 14 | XML file wrappers and value objects |
| **Output Generation** | 12 | Override files, definitions and physics |
| **References** | 4 | Documentation generators |
| **FOMOD** | 6 | Installer generation |
| **Plugins** | 4 | Build plugin system |
| **Config Files** | 3 | JSON configuration (plus `config/custom-builds/`) |
| **Documentation** | 4 | Markdown docs in `docs/` (plus this manifest) |
| **Test Classes** | 19 | PHPUnit test classes in `tests/CargoSizesModTests/` |

**Total Source Classes:** 60 PHP files (9 tier-based/adjusted-values files removed in v4.0 refactoring)

---

## 🗂️ Namespace Organization

```
Mistralys\X4\                       # Global namespace
└── Mods\
    └── CargoSizesMod\              # Main mod namespace
        ├── Build\                  # Build system
        │   └── Plugins\            # Plugin system
        │       └── Plugin\         # Concrete plugins
        ├── FOMOD\                  # FOMOD generation
        ├── Output\                 # Output file generation
        │   └── Physics\            # Physics adjustments (acceleration only)
        ├── References\             # Reference generators
        └── XML\                    # XML processing
            └── ShipXML\            # Ship XML value objects
```

---

## 📝 Special Files

### Version Control
- `.gitignore` - Excludes vendor/, build/, output/, dev-config.php

### Configuration
- `dev-config.dist.php` - Template for local development config
- `dev-config.php` - Local config (path to extracted game data, output folder)

### Metadata
- `mod-version.txt` - Single source of truth for mod version
- `LICENSE` - MIT License
- `composer.json` - Composer configuration and autoloading

### Build Artifacts (Generated)
- `build/` - Final distributable mod files (.zip)
- `output/` - Intermediate build output (XML files)
- `docs/cargo-size-reference.md` - Generated documentation
- `docs/nexus-description.bbcode` - Generated mod page content

---

## Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.9 | Dec 1, 2026 | Added the FOMOD writer classes and `SpecialtyFomodZipTest.php`; updated the `SpecialtyPackagingTest.php` description and counts. |
| 1.8 | Dec 1, 2026 | Corrected the ship type quick finder, listed `CargoConnectionResolutionTest.php`, recounted the File Count Summary from the file tree. |
| 1.7 | Nov 30, 2026 | Added `SpecialtyStorageValidator.php`, its test and fixtures. |
| 1.6 | Nov 30, 2026 | Added `SpecialtyShip.php`, the specialty ship fixtures and `BuildExitCodeTest.php`. |
| 1.5 | Nov 22, 2026 | Added `.gitattributes`, the parity/baseline classes in `Build/`, the new test files and the ship type fixtures. |
| 1.4 | Nov 22, 2026 | Added `config/ship-types.json` and `ShipTypeConfig.php`. |
| 1.3 | Feb 19, 2026 | Added tests/ section; removed stale Jerk/ entries and obsolete Physics/ files (AdjustedDrag, AdjustedInertia, PhysicsOverrideDef); updated Output/ to reflect post-refactoring structure (DiagnosticsLogger, AdjustedValues* location, PhysicsCalculator); updated file count |
| 1.2 | Feb 19, 2026 | Added AccelerationOverrideDef; updated Physics/ |
| 1.0 | Feb 9, 2026 | Initial file tree documentation |
