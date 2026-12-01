# Data Flows & Interactions

> **Version:** 2.1  
> **Last Updated:** December 1, 2026  
> **Purpose:** Describes how data flows through the system from input to output

---

## 🎯 Overview

This is a **build tool**, not a web application. Data flows in a **single direction** from source to output:

```
Game Data (XML) → Extract → Calculate → Generate → Package → Distribution (ZIP)
```

There are no bidirectional flows, no database queries, no user interactions during runtime. The build runs once and exits.

---

## 📊 High-Level Architecture

```
┌─────────────────────────────────────────────────────────────┐
│                     COMPOSER BUILD COMMAND                   │
│                composer build (entry point)                  │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│             CargoSizeBuildTools::build()                     │
│  • Loads BuildConfig                                         │
│  • Initializes CargoSizeExtractor                            │
│  • Orchestrates entire build process                         │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│                    BUILD PROCESS                             │
│  1. Extract ship data from game files                        │
│  2. Calculate physics adjustments                            │
│  3. Generate XML override files                              │
│  4. Generate FOMOD installer                                 │
│  5. Generate reference documentation                         │
│  6. Package into distributable ZIPs                          │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│                  OUTPUT ARTIFACTS                            │
│  • build/ - ZIP files for distribution                       │
│  • output/ - Intermediate XML files                          │
│  • docs/ - Generated documentation                           │
└─────────────────────────────────────────────────────────────┘
```

---

## 🔄 Complete Build Flow (Detailed)

### Step 1: Entry Point

```
composer build
    ↓
composer.json: "scripts" → "build"
    ↓
CargoSizeBuildTools::build() (static method)
```

**What happens:**
- Composer invokes the static `build()` method
- Build method initializes the entire build process

---

### Step 2: Configuration Loading

```
CargoSizeBuildTools::build()
    ↓
new BuildConfig()
    ↓
Read config/build-config.json
    ↓
Parse:
  • cargo-multipliers: [2, 4, 8, 10]
  • flight-mechanics:
      - accelerationResponsiveness: 1.0
```

**Outputs:**
- `BuildConfig` instance with multipliers and acceleration responsiveness
- Available globally via `CargoSizeBuildTools::getConfig()`

---

### Step 3: Extractor Initialization

```
CargoSizeBuildTools::build()
    ↓
new CargoSizeExtractor($extractedDataFolder, $outputFolder)
    ↓
Resolves paths:
  • Input: Extracted game data (from X4 Data Extractor)
  • Output: output/vX.X/ (build output directory)
```

**Key data:**
- `$extractedDataFolder` - Contains unpacked X4 XML files
- `$outputFolder` - Where mod files will be written

---

### Step 4: Ship Data Extraction

```
CargoSizeExtractor::extract($multipliers)
    ↓
For each SHIP_TYPE (transport, miner, auxiliary, carrier):
    ↓
    For each SHIP_SIZE (xs, s, m, l, xl):
        ↓
        Find ship XML files in:
          assets/units/size_<size>/macros/*.xml
        ↓
        For each ship XML file:
            ↓
            Parse ship XML → ShipXMLFile
            ↓
            SKIP if pure alias macro (alias= attribute present, no <physics> element)
              — game resolves alias inheritance; mod override on _a covers _b variant
            ↓
            Exact match against a configured specialty macro (`specialtyShips`)?
              Yes -> continue as a specialty ship (skips role resolution below;
                     missing cargo connection/macro -> error 178011)
              Not found anywhere in the data set -> warning, no result
            ↓
            Resolve via `ShipTypeConfig::resolveMacroKeyword()`
            (exact macro aliases -> keyword aliases -> standard keywords, from `config/ship-types.json`)
            Return null -> skip (unsupported type)
            ↓
            Find cargo definition in ship XML
            ↓
            Locate cargo XML file:
              assets/props/StorageModules/macros/<cargo_macro>.xml
            ↓
            Parse cargo XML → CargoXMLFile
            ↓
            Create ShipResult:
              • Ship metadata (label, type, size)
              • Specialty definition, if any (getSpecialtyID(); type = SHIP_TYPE_SPECIALTY)
              • ShipXMLFile (physics data)
              • CargoXMLFile (storage capacity)
        ↓
        After all ship macros are analyzed, BEFORE writeFiles():
        `SpecialtyStorageValidator` checks every present specialty ship
          • storage missing / several connections / shared with another ship
            macro or storage alias -> error 178012, nothing is written
          • alias macros resolving to the specialty macro are owned by it:
            reported (console + diagnostics), never emitted
          • missing or cyclic alias targets -> warning only
```

**Flow diagram:**

```
Ship XML (ship macro)
    ↓
Parse with ShipXMLFile
    ↓ Extract:
    • Mass
    • Drag
    • Inertia
    • Jerk
    • Acceleration Factors
    • Steering Curve
    ↓
Find <connection> tag with "connection.storage"
    ↓
Extract cargo macro reference
    ↓
Locate Cargo XML file
    ↓
Parse with CargoXMLFile
    ↓ Extract:
    • Cargo capacity (storage amount)
    • Cargo type (liquid, solid, container)
    ↓
Create ShipResult
```

**Output:** Array of `ShipResult` objects containing all ship data

---

### Step 5: Physics Calculations

For each `ShipResult` and each `multiplier`:

```
ShipResult
    ↓
Extract original values:
  • mass = ShipXMLFile::getMass()
  • cargo = CargoXMLFile::getCargoValue()
  • accelerationFactors = ShipXMLFile::getAccelerationFactors()
    ↓
Calculate adjusted cargo:
  adjustedCargo = cargo * multiplier
    ↓
Calculate mass ratio:
  new MassAdjustment(mass, cargo, adjustedCargo)
  originalFullMass = mass + cargo
  adjustedFullMass = mass + adjustedCargo
  massRatio = adjustedFullMass / originalFullMass (> 1.0)
    ↓
Calculate acceleration scaling:
  responsiveness = BuildConfig::getAccelerationResponsiveness()
  accelerationScalingFactor = massRatio * responsiveness
    ↓
Create AdjustedAccelerationFactors:
  newAccel = originalAccel * accelerationScalingFactor
  • Applied to: forward, reverse, horizontal, vertical
    ↓
Drag, inertia, and jerk are NOT modified.
```

**Key concept:** Only acceleration factors are adjusted, scaled exactly with mass ratio (modulated by `accelerationResponsiveness`). The original flight feel is preserved with the minimum required physics change.

---

### Step 6: Override File Generation

For each ship and multiplier, generate two XML override files:

#### Storage Override

```
new StorageOverrideFile($outputFolder, $multiplier, $shipResult)
    ↓
Create OverrideDef:
  • Macro: cargo_macro_name
  • Path: macros/cargo_macro_name
  • Value: adjustedCargo (integer)
  • Comment: "Adjusted: 37000 → 148000"
    ↓
Render to XML:
  <replace sel="..." value="148000">
    <!-- Adjusted: 37000 → 148000 -->
  </replace>
    ↓
Write to file:
  output/v7.6/trans/l/4x/storage/ship_macro.xml
```

#### Flight Mechanics Override

```
new FlightMechanicsOverrideFile($outputFolder, $multiplier, $shipResult)
    ↓
Calculate mass ratio:
  massRatio = (baseMass + adjustedCargo) / (baseMass + originalCargo)
    ↓
Calculate acceleration scaling:
  accelerationScalingFactor = massRatio × responsiveness
    ↓
Create AdjustedAccelerationFactors:
  • Original acceleration values × accelerationScalingFactor
  • Applied to: forward, reverse, horizontal, vertical
    ↓
Create AccelerationOverrideDef:
  • Macro: ship_macro_name
  • AdjustedAccelerationFactors
  • XML comments (ship size, mass ratio, scaling factor, original values)
    ↓
Render override to XML
    ↓
Write to file:
  output/v7.6/trans/l/4x/flight-mechanics/ship_macro.xml
```

**File organization:**

```
output/vX.X/
  <ship-type>/         # trans, miner, aux, carrier
    <size>/            # xs, s, m, l, xl
      <multiplier>/    # 2x, 4x, 8x, 10x
        storage/
          ship_macro_1.xml
          ship_macro_2.xml
          ...
        flight-mechanics/
          ship_macro_1.xml
          ship_macro_2.xml
          ...
```

---

### Step 7: Content.xml Generation

For each multiplier configuration:

```
ContentXMLRenderer
    ↓
Create content.xml metadata:
  • Mod ID: cargo-size-all-4x
  • Mod name: Translation (multi-language)
  • Mod description: Translation (multi-language)
  • Data folders: All DLC folders that have ship files
    ↓
Render XML:
  <?xml version="1.0" encoding="utf-8"?>
  <content>
    <id>cargo-size-all-4x</id>
    <name>{Translation}</name>
    <description>{Translation}</description>
    <author>AeonsOfTime</author>
    ...
  </content>
    ↓
Write to file:
  output/vX.X/content-all-4x.xml
```

**Purpose:** Tells X4 game about the mod's metadata and which folders to load.

---

### Step 8: FOMOD Installer Generation

```
FomodWriter::write()
    ↓
Group files by ship type and size:
  FileCollection::create('trans', 'l', 4)
    ↓
For each ship type (Transport, Miner, Auxiliary, Carrier):
    ↓
    Create installer step with options:
      • None (default)
      • XS ships
      • S ships
      • M ships
      • L ships
      • XL ships
      • All sizes
    ↓
    For each size option, create plugins for multipliers:
      • 2x cargo
      • 4x cargo
      • 8x cargo
      • 10x cargo
    ↓
    Each plugin description includes an example ship:
      FileCollection::getPluginDescription()
        → Filters StorageOverrideFile instances from collection
        → Deterministic selection (if BuildConfig::$buildConfig is set):
            Call getExampleShip($shipType, $shipSize)
            If non-empty label → search collection for matching StorageOverrideFile
            If match found → use it as the example
        → Fallback: array_rand() when config absent or ship not found in build data
        → Appends: "Example: {ship} cargo changes from {original} to {adjusted}."
    ↓
Generate ModuleConfig.xml with:
  • Installation steps (one per ship type)
  • Plugin options (size + multiplier combinations)
  • File patterns (which files to install for each selection)
  • Dependencies (conditional installation)
    ↓
Generate content.xml for each combination:
  extensions/cargo-size-trans-l-4x/content.xml
    ↓
Copy XML files to FOMOD structure:
  output/vX.X/fomod/extensions/cargo-size-trans-l-4x/
    ├── content.xml
    └── assets/
        ├── props/StorageModules/macros/
        └── units/size_l/macros/
    ↓
Generate installer images:
  StepPluginImage::render()
    ↓
Write to:
  output/vX.X/fomod/images/trans-l-4x.jpg
```

**Specialty steps:** after all type/size steps, `FomodWriter` adds one `SelectExactlyOne` step
per present specialty ship (`FileCollection::createSpecialty()` / `getSpecialtyInstances()`),
named after the ship. It offers a recommended no-file `Unchanged` option ("Do not change this
ship.") in the main FOMOD (`generateSpecialtyStep(..., withUnchangedOption: true)`; the ship's own
`SpecialtyFomodWriter` FOMOD passes `false` and offers the multiplier options only), plus one option per configured multiplier that installs only that ship's storage and
flight files from the folder `specialty-{id}_x{multiplier}`. The `(n/total)` counter covers
category and specialty steps together, and dynamic labels and descriptions are XML-escaped.
The installer therefore has one step per type-and-size, plus one step per specialty.

**Specialty FOMODs:** after the main FOMOD, one `SpecialtyFomodWriter` per present specialty
(`FileCollection::getSpecialtyInstancesByID()`) writes `cargo-size-fomod-{id}-v{version}.zip`:
a single `SelectExactlyOne` step (no counter) installing `specialty-{id}_x{N}` into the
unversioned extension folder `cargo-size-specialty-{id}`, with its own `content.xml`, `info.xml`
and `fomod/images/specialty-{id}*.jpg`.

**Result:** Complete FOMOD installer package that allows users to selectively install specific ship types and multipliers.

---

### Step 9: Reference Documentation Generation

```
Build Plugins System
    ↓
PluginLoader discovers plugins:
  • BBCodeReferencePlugin
    ↓
Execute each plugin:
    ↓
BBCodeReferencePlugin::run()
    ↓
Create BBCodeReference with ship results
    ↓
Generate reference table:

Ship Name | Type | Size | Original Cargo | 2x | 4x | 8x | 10x
----------|------|------|----------------|----|----|----|----|
Shuyaku   | Trans| L    | 37,000         | 74k| 148k| 296k| 370k
...
    ↓
Write to:
  docs/cargo-size-reference.md
  docs/nexus-description.bbcode
```

**Purpose:** Provides human-readable documentation of all cargo size changes.

---

### Step 9b: Release Notes Generation

```
CargoSizeExtractor::writeReleaseNotes()
    ↓
Create ReleaseNotesGenerator with build folder, multipliers, and ship results
    ↓
ReleaseNotesGenerator::generate()
    ↓
Parse changelog.md:
  • Read file from project root
  • Extract latest version with ChangelogParser
  • Get version number, label, and changes
    ↓
Parse changelog-builder.md (optional):
  • Check if file exists
  • If missing: Log warning, continue without builder section
  • If present: Parse latest version
    ↓
Format main changelog:
  # Release v{VERSION} - {LABEL}
  - Change 1
  - Change 2
    ↓
Format builder changelog (if present):
  ## Builder v{VERSION} - {LABEL}
  - Builder change 1
    ↓
Format comparison table:
  formatComparisonTable()
    → Filter ship results to transport ships (SHIP_TYPE_TRANSPORT, SHIP_TYPE_STORAGE)
    → Deterministic selection (iterates type×size combinations in order):
        For each of: trans-s, trans-m, trans-l, storage-s, storage-m, storage-l
          Call BuildConfig::getExampleShip($type, $size)
          If non-empty label → search transport ships for matching ShipResult
          If match found → use as example ship (break)
    → Fallback: array_rand() when config absent or ship not found in build data
    → Generate Markdown table with one row per multiplier:
      ## Cargo Multiplier Comparison
      | Variant | Example Ship | Vanilla Cargo | Adjusted Cargo |
      | AIO x2  | {ship}       | {cargo} m³    | {adjusted} m³  |
      | AIO x4  | {ship}       | {cargo} m³    | {adjusted} m³  |
      ...
    ↓
Format footer:
  ----
  Choose your ZIP file...
  AIO = All In One
  FOMOD = Installer to choose by ship type
    ↓
Write to:
  build/release-notes-v{VERSION}.md
    ↓
Console output:
  ✓ Release notes written to build/release-notes-v{VERSION}.md
```

**Purpose:** Automatically generates formatted release notes for distribution.

**Error Handling:**
- Missing `changelog.md`: Throws `CargoSizeException::ERROR_MISSING_CHANGELOG` (critical failure)
- Missing `changelog-builder.md`: Logs warning, continues without builder section
- Parse errors: Throws `CargoSizeException::ERROR_CHANGELOG_PARSE`
- File write errors: Throws `CargoSizeException::ERROR_FILE_WRITE`

---

### Step 10: ZIP Packaging

```
For each multiplier:
    ↓
Create ZIP file:
  build/vX-X-X-for-vX-X/cargo-size-all-4x-vX.X.X-for-vX.X.zip
    ↓
Add to ZIP:
  • content.xml (from output/vX.X/content-all-4x.xml)
  • extensions/
      └── cargo-size-all-4x/
          ├── content.xml
          └── assets/
              ├── props/StorageModules/macros/*.xml
              └── units/size_*/macros/*.xml
```

**Specialty ships have no standalone ZIP.** `writeZIPFiles()` never sees them: `writeShipFiles()`
receives no ZIP key for a specialty, so only `registerFomodFile()` runs (the ZIP route is
`registerZipFile()`, used by category ships only).

A specialty ship is written to FOMOD packages only: its own specialty collection feeds the main
FOMOD's specialty step and its own `cargo-size-fomod-{id}-v{version}.zip` (see "Specialty FOMODs"
in Step 8). It is never written to a category ZIP, a category FOMOD collection or an AIO ZIP, so choosing
"Unchanged" for it is independent of the category selections. The specialty FOMOD and the main FOMOD
install overlapping files for the same ship; the player guide warns against selecting both.

**FOMOD ZIP:**

```
Create FOMOD ZIP:
  build/vX-X-X-for-vX-X/cargo-size-fomod-vX.X.X-for-vX.X.zip
    ↓
Add to ZIP:
  • fomod/ModuleConfig.xml
  • fomod/images/*.jpg
  • content.xml (main)
  • extensions/ (all combinations)
      ├── cargo-size-trans-l-4x/
      ├── cargo-size-miner-m-2x/
      └── ...
```

---

## 🧪 Parity Check Flow

Used for refactors that must leave the mod output unchanged.

```
composer build:baseline [-- --baseline=<dir>] [--force]
  ├─ refuse a non-empty baseline folder without --force (before building)
  ├─ run the build (same as composer build)
  └─ copy build/v*-for-v*/*.zip      → <baseline>/zips/
     copy build/physics-diagnostics.txt → <baseline>/physics-diagnostics.txt

(change code)

composer build

composer build:parity [-- --baseline=<dir>]
  ├─ BuildParityComparator pairs baseline zips with build zips (version suffix ignored)
  ├─ compares entry sets, then CRC32 of every entry
  │    normalised: version strings, build/generated dates
  │    never normalised: line endings
  │    allow-list: content of random example ship entries may differ, presence may not
  │    entries only in the build: ADDED (inside a baseline zip) or UNEXPECTED (whole new zip); both fail parity
  └─ prints the verdict line, then the differing entries
     exit 0 = parity, 1 = differences, 2 = usage or setup error
```

The default baseline folder is `work/baseline-ship-types` (gitignored). A build rewrites the tracked file `docs/cargo-size-reference.md`; that change is expected.

---

## 🔍 Key Data Transformations

### 1. XML → Value Objects

```
XML File
    ↓ (read with ext-dom)
DOMDocument
    ↓ (parse with ShipXMLFile or CargoXMLFile)
Value Objects:
  • Drag (7 float values)
  • Inertia (3 float values)
  • Jerk (complex nested structure)
  • AccelerationFactors (4 float values)
```

**Purpose:** Provides type-safe, OOP access to XML data.

---

### 2. Original → Adjusted Values (Acceleration)

```
AccelerationFactors (original from ShipXMLFile)
    ↓ + accelerationScalingFactor (massRatio × responsiveness)
AdjustedAccelerationFactors (extends AccelerationFactors, implements AdjustedValuesInterface)
    ↓ Includes:
    • New calculated values (forward, reverse, h, v)
    • Multiplier used
    • Whether it's an increase or decrease
    • Precision for rendering
    • Comments explaining the adjustment
```

**Purpose:** Encapsulates both the adjusted acceleration values AND metadata about the adjustment. Only acceleration is modified for flight mechanics; drag, inertia, and jerk retain their original values.

---

### 3. Adjusted Values → XML Overrides

```
AdjustedAccelerationFactors
    ↓
AccelerationOverrideDef
    ↓ Includes:
    • XPath selector (properties/thruster/acceleration)
    • Adjusted forward, reverse, horizontal, vertical values
    • XML comments
    ↓
Render to XML string:
<replace sel="...[@id='ship_macro']/properties/thruster" ...>
  <!-- Acceleration scaling: massRatio=3.95, responsiveness=1.0, factor=3.95 -->
  <!-- Ship size: L -->
</replace>
```

**Purpose:** Generates well-documented XML that X4 game engine can process.

---

## 📦 Data Dependencies

### Input Dependencies

```
1. Extracted Game Data (XML files)
   ↓ Provided by X4 Data Extractor
   
2. build-config.json
   ↓ Defines multipliers and factors
   
3. translations.json
   ↓ Translation overrides
   
4. X4 Core library
   ↓ Provides:
   • TranslationDefs (multi-language support)
   • DataFolders (DLC structure)
   • File utilities
```

### Output Dependencies

```
1. X4 Game Engine
   ↓ Consumes:
   • content.xml (mod metadata)
   • XML override files (diff files)
   
2. FOMOD-compatible Mod Managers
   ↓ Consumes:
   • ModuleConfig.xml (installer definition)
   
3. End Users
   ↓ Consumes:
   • ZIP files (manual installation)
   • Reference documentation (information)
```

---

## 🔄 Translation Flow

```
Translation Key (e.g., "name-transport")
    ↓
new Translation(Translation::TYPE_NAME_TRANSPORT, ['multiplier' => 4])
    ↓
Look up in TranslationDefs (from X4 Core)
    ↓
Load from config/translations.json overrides
    ↓
Substitute placeholders:
  "Cargo size x{multiplier} for transports" → "Cargo size x4 for transports"
    ↓
Get by language:
  • English (ID 44): "Cargo size x4 for transports"
  • German (ID 49): "Frachtgröße x4 für Transporter"
  • French (ID 33): "Taille cargo x4 pour transporteurs"
  • etc.
    ↓
Embed in content.xml:
<name>
  <en>Cargo size x4 for transports</en>
  <de>Frachtgröße x4 für Transporter</de>
  <fr>Taille cargo x4 pour transporteurs</fr>
  ...
</name>
```

**Supported Languages:** 7 (English, German, French, Spanish, Italian, Russian, Korean)

---

## 🚫 What This System Does NOT Do

### No Runtime State
- No long-running processes
- No daemon or server
- Runs once and exits

### No Bidirectional Communication
- Build output is never read back
- No feedback loop from game to build tool

### No Database
- All data from XML files
- No persistent storage layer
- No queries or transactions

### No User Interface
- Command-line only (via Composer)
- Console output for progress
- No GUI, no web interface

### No Network Calls
- All data is local
- No API requests
- No remote resources

### No Async Operations
- All file I/O is synchronous
- Sequential processing
- Blocking operations

---

## 🧮 Physics Calculation Flow

### Overview

The physics calculation system uses an **acceleration-only approach** to adjust ship flight mechanics when cargo increases. Only acceleration factors are modified; drag, inertia, and jerk are left at their original game values, preserving the original flight feel while compensating for mass increase.

### Complete Physics Flow

```
┌─────────────────────────────────────────────────────────────┐
│                  EXTRACT SHIP DATA                           │
│  • Mass (base ship mass without cargo)                       │
│  • Acceleration factors (forward, reverse, h, v)            │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│                 EXTRACT CARGO DATA                           │
│  • Original cargo capacity                                   │
│  • Adjusted cargo capacity (multiplied)                      │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│              CALCULATE MASS RATIO                            │
│    • originalFullMass = baseMass + originalCargo             │
│    • adjustedFullMass = baseMass + adjustedCargo             │
│    • massRatio = adjustedFullMass / originalFullMass (> 1.0) │
│                                                              │
│  Example: Shuyaku Vanguard with 4x cargo:                    │
│    baseMass=650, original=37,000, adjusted=148,000           │
│    massRatio = (650+148,000) / (650+37,000) = 3.95x          │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│           CALCULATE ACCELERATION SCALING                     │
│    accelerationScalingFactor = massRatio × responsiveness    │
│                                                              │
│  responsiveness from build-config.json (default: 1.0)        │
│  At 1.0: scales exactly with mass ratio (proportional)       │
│                                                              │
│  Create AdjustedAccelerationFactors:                         │
│    newAccel = originalAccel × accelerationScalingFactor      │
│    Applied to: forward, reverse, horizontal, vertical        │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│              GENERATE XML OVERRIDES                          │
│  FlightMechanicsOverrideFile creates:                        │
│    • Single AccelerationOverrideDef per ship                 │
│    • Targets properties/thruster/acceleration                │
│    • XML comments: ship size, mass ratio, scaling factor     │
│    • Drag, inertia, and jerk are NOT modified                │
└────────────────────────┬────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────┐
│                 LOG DIAGNOSTICS                              │
│  DiagnosticsLogger records per ship:                         │
│    • Ship name, size, type                                   │
│    • massRatio                                               │
│    • accelerationScalingFactor                               │
│    • responsiveness                                          │
│    • Warnings for extreme mass ratios (> 5.0 or > 10.0)     │
│                                                              │
│  Output: build/physics-diagnostics.txt                       │
└─────────────────────────────────────────────────────────────┘
```

### Physics Formulas Reference

```
Mass Ratio:
  massRatio = (baseMass + adjustedCargo) / (baseMass + originalCargo)
  Always > 1.0 when cargo increases

Acceleration-Only Scaling:
  accelerationScalingFactor = massRatio × responsiveness
  newAccel = originalAccel × accelerationScalingFactor
  Maintains AccelFactor/Mass ratio (physics-correct)
  Drag, inertia, and jerk are NOT modified.
```

### Configuration Impact on Physics

The single tunable parameter controlling flight mechanics is `accelerationResponsiveness` in `build-config.json`:

```json
"flight-mechanics": {
  "accelerationResponsiveness": 1.0
}
```

Impact:
1. `BuildConfig::getAccelerationResponsiveness()` returns the configured value
2. `FlightMechanicsOverrideFile` applies it: `accelerationScalingFactor = massRatio × responsiveness`
3. Higher values = more responsive acceleration (above proportional baseline)
4. Lower values = less responsive acceleration (below proportional baseline)
5. At `1.0` (default): acceleration scales exactly with mass ratio, preserving vanilla handling feel

*See [physics-tuning-guide.md](../../physics-tuning-guide.md) for detailed configuration tuning.*

---

## ⚙️ Build Configuration Impact

Changes to `build-config.json` affect the entire flow:

### Change: Add Multiplier (e.g., 16x)

```
build-config.json:
  "cargo-multipliers": [2, 4, 8, 10, 16]  ← Add 16
    ↓
BuildConfig::getMultipliers() returns [2, 4, 8, 10, 16]
    ↓
CargoSizeExtractor generates 16x variants for all ships
    ↓
Output files created:
  • output/vX.X/<type>/<size>/16x/...
  • build/.../cargo-size-all-16x-vX.X.X-for-vX.X.zip
    ↓
FOMOD installer includes 16x options
```

### Change: Adjust Acceleration Responsiveness

```
build-config.json:
  "accelerationResponsiveness": 1.2  ← Change from 1.0
    ↓
BuildConfig::getAccelerationResponsiveness() returns 1.2
    ↓
FlightMechanicsOverrideFile uses new value:
  accelerationScalingFactor = massRatio * 1.2  ← 20% more responsive
  newAccel = originalAccel * accelerationScalingFactor
    ↓
All flight mechanics files regenerated with new acceleration values
```

---

## 🎯 Critical Path Analysis

**Longest dependency chain:**

```
1. Extract Game Files (X4 Data Extractor) ← EXTERNAL
   ↓ 
2. composer build
   ↓
3. Load BuildConfig
   ↓
4. Initialize CargoSizeExtractor
   ↓
5. For each ship type/size/multiplier:
   ↓
   a. Parse ship XML
   ↓
   b. Parse cargo XML
   ↓
   c. Calculate physics adjustments
   ↓
   d. Generate storage override
   ↓
   e. Generate flight mechanics override
   ↓
6. Generate FOMOD installer
   ↓
7. Generate reference docs
   ↓
8. Package ZIPs
   ↓
9. COMPLETE
```

**Bottleneck:** Ship XML parsing (I/O intensive, hundreds of files)

---

## Version History

| Version | Date | Changes |
|---------|------|---------|
| 2.0 | Dec 1, 2026 | Step 4 role resolution checks exact macro aliases before keyword aliases. |
| 2.1 | Dec 1, 2026 | Step 10: specialty ships no longer have standalone ZIPs; routing via `registerZipFile()`/`registerFomodFile()`. |
| 1.9 | Dec 1, 2026 | Reordered this history; documented the unified build exit codes and the testable build exception path. |
| 1.8 | Nov 30, 2026 | Documented specialty storage exclusivity validation before `writeFiles()` |
| 1.7 | Nov 30, 2026 | Step 4 documents specialty ship matching before role resolution |
| 1.6 | Nov 22, 2026 | Step 4 ship type resolution delegates to `ShipTypeConfig::resolveMacroKeyword()`; added Parity Check Flow (`build:baseline`, `build:parity`) |
| 1.5 | Jun 12, 2026 | Document alias macro skip and scavenger/terraformer type alias intercept in Step 4 |
| 1.3 | Feb 19, 2026 | Replace tier-based physics flow with acceleration-only approach (WP-003) |
| 1.0 | Feb 9, 2026 | Initial data flows documentation |
