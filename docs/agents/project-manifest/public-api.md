# Public API Reference

> **Version:** 1.16
> **Last Updated:** December 1, 2026
> **Purpose:** Complete public API signatures (NO implementations)

---

## 🎯 How to Use This Document

This document lists **ONLY** public method signatures, constants, and properties. It does **NOT** include implementation details. Use this to:

- Find method signatures without reading source code
- Understand class contracts
- Discover available public APIs
- Reference method parameters and return types

For implementation details, read the source files located in `src/Mods/CargoSizesMod/`.

---

## 📚 Table of Contents

- [Global Functions](#global-functions)
- [Core Classes](#core-classes)
- [Build System](#build-system)
- [XML Processing](#xml-processing)
- [Output Generation](#output-generation)
- [FOMOD Installer](#fomod-installer)
- [Reference Generators](#reference-generators)

---

## Global Functions

**Namespace:** `Mistralys\X4`  
**File:** [src/functions.php](../../../src/functions.php)

### Helper Functions

```php
function dec(float|int $value, int $decimals): string
```

```php
function dec1(float|int $value): string
```

```php
function dec2(float|int $value): string
```

```php
function dec3(float|int $value): string
```

```php
function calcIncrease(float $value, float $multiplier): float
```

```php
function calcDecrease(float $value, float $multiplier): float
```

---

## Core Classes

### ModInfo

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/ModInfo.php](../../../src/Mods/CargoSizesMod/ModInfo.php)

#### Constants

```php
const MOD_NAME = 'Extra Cargo Size for Ships';
const MOD_HOMEPAGE = 'https://github.com/Mistralys/x4-mod-cargo-sizes';
const MOD_NEXUSMODS = 'https://www.nexusmods.com/x4foundations/mods/1713';
const MOD_AUTHOR = 'AeonsOfTime';
const MOD_DESCRIPTION = 'Provides options to increase the cargo size of transports, miners, auxiliaries and carriers.';
```

#### Public Methods

```php
public static function getVersionFile(): FileInfo
```

```php
public static function getVersion(): string
```

---

### CargoSizeException

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/CargoSizeException.php](../../../src/Mods/CargoSizesMod/CargoSizeException.php)  
**Extends:** `X4Exception`

#### Constants

```php
const ERROR_UNHANDLED_SHIP_TYPE = 178001;
const ERROR_MISSING_XML_TAG = 178002;
const ERROR_UNRECOGNIZED_SHIP_SIZE = 178003;
const ERROR_MISSING_RELATIVE_PATH = 178004;
const ERROR_MISSING_CHANGELOG = 178005;
const ERROR_CHANGELOG_PARSE = 178006;
const ERROR_FILE_WRITE = 178007;
const ERROR_INVALID_CONFIG = 178008;
const ERROR_INVALID_CALCULATOR_PARAMS = 178009;
const ERROR_PARITY_SETUP = 178010; // Baseline or build output missing, unknown option, refused overwrite
const ERROR_SPECIALTY_SHIP_INCOMPLETE = 178011; // Configured specialty ship is present but unusable (no cargo connection/macro, its macro is an XML alias, or no ship label)
const ERROR_SPECIALTY_STORAGE_CONFLICT = 178012; // A present specialty ship's storage is missing, ambiguous or shared with another macro
```

Every `ERROR_*` value MUST be unique and at least 178001; `CargoSizeExceptionTest` enforces this. 178013 and 178014 are reserved by the pending static ship review report plan (`ERROR_REPORT_TEMPLATE`, `ERROR_REPORT_DATA`), so the next free code for other features is 178015.

---

### ShipTypeConfig

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/ShipTypeConfig.php](../../../src/Mods/CargoSizesMod/ShipTypeConfig.php)

Shared ship type definitions loaded from `config/ship-types.json`. Throws `CargoSizeException` (`ERROR_INVALID_CONFIG`) when the file is missing or invalid, including an empty `types` section.

```php
public const array SIZES = ['xs', 's', 'm', 'l', 'xl'];

public static function getInstance() : self;
public static function createFromFile(string $path) : self;
public static function resetInstance() : void;

// Canonical type: transport, mining, auxiliary, carrier (used by the GUI)
public function resolveType(string $macroName) : ?string;

// Internal macro keyword: trans, storage, miner, resupplier, carrier (used by the CLI)
public function resolveMacroKeyword(string $macroName) : ?string;

/** @return array{type:string,label:string}[] */
public function getTypes() : array;

/** @return string[] */
public function getTypeNames() : array;

/**
 * Ordered specialty ships from the `specialtyShips` section. Empty when the
 * section is empty or absent. Rejects (ERROR_INVALID_CONFIG) malformed entries,
 * duplicate IDs or macros, IDs equal to a type key or `aio`, and a non-list section.
 * @return SpecialtyShip[]
 */
public function getSpecialtyShips() : array;
```

---

### SpecialtyShip

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/SpecialtyShip.php](../../../src/Mods/CargoSizesMod/SpecialtyShip.php)

Immutable value object for one entry of `specialtyShips` in `config/ship-types.json`. The ID is explicit and never inferred from the label; the macro is matched exactly.

```php
public const string ID_PATTERN = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';
public const string MACRO_PATTERN = '/\A[a-z0-9]+(_[a-z0-9]+)*\z/';

/** @throws CargoSizeException (ERROR_INVALID_CONFIG) on an invalid ID, empty label or invalid macro */
public function __construct(string $id, string $label, string $macroName);

public function getID() : string;
public function getLabel() : string;
public function getMacroName() : string;
public function matchesMacro(string $macroName) : bool; // exact comparison
```

---

## Build System

### CargoSizeBuildTools

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/CargoSizeBuildTools.php](../../../src/Mods/CargoSizesMod/Build/CargoSizeBuildTools.php)

#### Public Methods

```php
public static function build(): void // exits with resolveExitCode() when the build failed
```

```php
// Maps a build result to a process exit code: `ExitCodes::OK` on success, `ExitCodes::FAILED` on failure
public static function resolveExitCode(bool $buildSucceeded): int
```

```php
// Runs the extraction closure; a BaseException is displayed via UserInterface::displayException() and yields false
public static function executeBuild(\Closure $extraction): bool
```

```php
// Composer script `build:parity`: compares the latest build against the baseline
public static function compareBaseline(?object $event = null): void
```

```php
// Composer script `build:baseline`: builds, then snapshots the result as the baseline
public static function captureBaseline(?object $event = null): void
```

```php
public static function getConfig(): BuildConfig
```

---

### ExitCodes

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/ExitCodes.php](../../../src/Mods/CargoSizesMod/Build/ExitCodes.php)

The single source for all Composer command exit codes. The literal values are part of the build contract and are pinned by `BuildExitCodeTest`.

```php
public const int OK = 0;      // The command succeeded
public const int FAILED = 1;  // The command ran, but the build or comparison failed
public const int ERROR = 2;   // The command could not run (for example invalid options)
```

---

### BuildParityComparator

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`
**File:** [src/Mods/CargoSizesMod/Build/BuildParityComparator.php](../../../src/Mods/CargoSizesMod/Build/BuildParityComparator.php)

Compares a baseline set of build zips against a fresh build by the CRC32 of every entry (see the Parity Check Flow in `data-flows.md`). Version strings and generated dates are normalised, line endings never are. Entries on the allow-list may differ in content but must still exist on both sides.

```php
public const string DEFAULT_BASELINE_DIR = 'work/baseline-ship-types';
public const string DEFAULT_BUILD_DIR = 'build';
public const string DIAGNOSTICS_FILE = 'physics-diagnostics.txt';
public const string BASELINE_ZIPS_FOLDER = 'zips';

/** Pattern (matched against the entry path in the zip) => justification */
public const array ALLOWED_CONTENT_DIFFERENCES = [...];

public function __construct(
    string $baselineDir = self::DEFAULT_BASELINE_DIR,
    string $buildDir = self::DEFAULT_BUILD_DIR,
    ?array $allowList = null
);

public static function hasBaseline(string $baselineDir) : bool;

/** @throws CargoSizeException (ERROR_PARITY_SETUP) when the baseline or build output is missing */
public function compare() : BuildParityResult;

/** Latest `v*-for-v*` folder under the build root. @throws CargoSizeException */
public static function findBuildZipFolder(string $buildDir) : string;
```

---

### BuildParityResult

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`
**File:** [src/Mods/CargoSizesMod/Build/BuildParityResult.php](../../../src/Mods/CargoSizesMod/Build/BuildParityResult.php)

Structured outcome of a comparison. Entry names have the form `<zip key>: <entry path>`.

```php
public function isParity() : bool;
public function getVerdict() : string;   // 'PARITY PASS' | 'PARITY FAIL: <n> differing, <m> missing, <a> added, <k> unexpected'
public function getDifferenceLines() : array;
public function getMatching() : array;
public function getDiffering() : array;
public function getMissing() : array;
public function getAdded() : array;        // entries only in the build, inside a baseline zip
public function getUnexpected() : array;  // whole zips or files only in the build
public function getAllowedDifferences() : array;
public function toArray() : array;
// plus addMatching(), addDiffering(), addMissing(), addAdded(), addUnexpected(), addAllowedDifference()
```

---

### BaselineOptions

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`
**File:** [src/Mods/CargoSizesMod/Build/BaselineOptions.php](../../../src/Mods/CargoSizesMod/Build/BaselineOptions.php)

Parser for the two options of `build:baseline` and `build:parity`.

```php
public const string OPTION_BASELINE = '--baseline';
public const string OPTION_FORCE = '--force';

/** @throws CargoSizeException (ERROR_PARITY_SETUP) on an unknown option */
public static function parse(array $arguments, bool $allowForce) : BaselineOptions;
public static function getValidOptions(bool $allowForce) : array;
public function getBaselineDir() : string;
public function isForce() : bool;
```

---

### BaselineCapture

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`
**File:** [src/Mods/CargoSizesMod/Build/BaselineCapture.php](../../../src/Mods/CargoSizesMod/Build/BaselineCapture.php)

Snapshots the current build output (`zips/*.zip`, `physics-diagnostics.txt`) into a baseline folder. Does not run the build. Refuses a non-empty folder without `$force`; only replaces what it writes.

```php
public function __construct(string $buildDir, string $baselineDir);

/** @throws CargoSizeException (ERROR_PARITY_SETUP) */
public function assertWritable(bool $force) : void;

/** @return string The baseline folder. @throws CargoSizeException (ERROR_PARITY_SETUP) */
public function capture(bool $force) : string;
```

---

### BaselineCommand / BaselineCommandResult

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`
**Files:** [BaselineCommand.php](../../../src/Mods/CargoSizesMod/Build/BaselineCommand.php), [BaselineCommandResult.php](../../../src/Mods/CargoSizesMod/Build/BaselineCommandResult.php)

Logic behind the Composer commands. Never prompts; the first output line is the verdict or error; exit codes are fixed and come from `ExitCodes` (0 `OK` pass, 1 `FAILED` differences, 2 `ERROR` usage or setup error).

```php
BaselineCommand::compare(array $arguments, ?string $buildDir = null) : BaselineCommandResult;
BaselineCommand::capture(array $arguments, callable $build, ?string $buildDir = null) : BaselineCommandResult;
BaselineCommand::getUsageLines() : array;

public function getExitCode() : int;
public function getLines() : array;
public function getVerdict() : string;
public function render() : string;
```

---

### BuildConfig

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Build`
**File:** [src/Mods/CargoSizesMod/Build/BuildConfig.php](../../../src/Mods/CargoSizesMod/Build/BuildConfig.php)

**Purpose:** Reads two settings from `config/build-config.json`: cargo multipliers and a single acceleration responsiveness knob. All tier-based flight-mechanics keys have been removed.

#### Constants

```php
public const string KEY_ACCELERATION_RESPONSIVENESS = 'accelerationResponsiveness';
public const string KEY_MULTIPLIERS = 'cargo-multipliers';
public const string KEY_FLIGHT_MECHANICS = 'flight-mechanics';
public const string KEY_EXAMPLE_SHIPS = 'example-ships';
```

#### Properties

```php
public private(set) array $multipliers = array(); // float[]
```

#### Public Methods

```php
public function __construct()
```

```php
public function getMultipliers(): array // Returns float[]
```

```php
public function getAccelerationResponsiveness(): float // Default 1.0, valid range 0.1–5.0
```

```php
/**
 * Returns the configured example ship label for the given type+size combination.
 * Returns '' if the key is absent from the 'example-ships' config.
 */
public function getExampleShip(string $shipType, string $shipSize): string
```

---

### CargoSizeExtractor

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/CargoSizeExtractor.php](../../../src/Mods/CargoSizesMod/Build/CargoSizeExtractor.php)

#### Constants

```php
public const string SHIP_TYPE_TRANSPORT = 'trans';
public const string SHIP_TYPE_STORAGE = 'storage';
public const string SHIP_TYPE_MINER = 'miner';
public const string SHIP_TYPE_AUXILIARY = 'resupplier';
public const string SHIP_TYPE_CARRIER = 'carrier';
public const string SHIP_TYPE_SPECIALTY = 'specialty'; // Ship type of specialty results; deliberately NOT a key of SHIP_TYPES
public const string SPECIALTY_TYPE_LABEL = 'Specialty ships'; // Type label returned for specialty results
public const string HOMEPAGE_URL = 'https://github.com/Mistralys/x4-mod-cargo-sizes';
public const string MOD_PREFIX = 'cargo-size';
public const string AUTHOR_NAME = 'AeonsOfTime';
public const string PROPS_FOLDER = 'assets/props/StorageModules/macros';
public const string SHIP_TYPES = array(...);
```

#### Public Methods

```php
public function setShipTypeConfig(ShipTypeConfig $config): self // overrides the global ship type config (tests, custom builds)
```

```php
public function __construct(FolderInfo $extractedDataFolder, FolderInfo $outputFolder, BuildConfig $buildConfig)
```

```php
public static function getTranslations(): TranslationDefs
```

```php
public function extract(array $multipliers): void
```

```php
public static function getShipTypesPretty(): array // Returns string[]
```

**Packaging:** Category ships are registered in their category and AIO ZIPs (`registerZipFile()`) and in the main FOMOD collections (`registerFomodFile()`). Specialty ships are registered only with `registerFomodFile()`; `writeFomodFiles()` then writes one `SpecialtyFomodWriter` per bucket of `FileCollection::getSpecialtyInstancesByID()`. There is no standalone specialty ZIP.

---

### Console

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/Console.php](../../../src/Mods/CargoSizesMod/Build/Console.php)

#### Public Methods

```php
public static function header(string $message, ...$args): void
```

```php
public static function line1(string $message, ...$args): void
```

```php
public static function line2(string $message, ...$args): void
```

```php
public static function line(string $message, ...$args): void
```

```php
public static function nl(): void
```

---

### ContentXMLRenderer

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/ContentXMLRenderer.php](../../../src/Mods/CargoSizesMod/Build/ContentXMLRenderer.php)

#### Public Methods

```php
public function __construct(
    string $modID, 
    Translation $name, 
    Translation $description, 
    DataFolders $dataFolders
)
```

```php
public function render(): string
```

#### Escaping

All dynamic attribute values (name, description, per-language texts, dependency id and name) go through a private `escape()`, which is `htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8')`. Attributes are double-quoted, so single quotes stay literal, and non-ASCII text is emitted as UTF-8 without entity encoding. Any new dynamic attribute MUST use `escape()` and double quotes.

---

### ShipResult

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/ShipResult.php](../../../src/Mods/CargoSizesMod/Build/ShipResult.php)

#### Public Methods

```php
public function __construct(
    string $shipLabel, 
    string $shipType, 
    ShipXMLFile $xmlFile, 
    CargoXMLFile $cargoXMLFile,
    ?SpecialtyShip $specialty = null
)
```

When `$specialty` is given, the ship type is forced to `CargoSizeExtractor::SHIP_TYPE_SPECIALTY`, regardless of the `$shipType` argument.

```php
public function getSpecialtyID(): ?string   // null for an ordinary category ship
public function isSpecialty(): bool
public function getSpecialty(): ?SpecialtyShip
```

**Specialty contract:** A specialty result is identified by `getSpecialtyID()`, never by a role. `getShipType()` returns `SHIP_TYPE_SPECIALTY`, which is intentionally NOT a key of `CargoSizeExtractor::SHIP_TYPES`, so specialties are not emitted by the category output loop. `getTypeLabel()` returns the specialty label instead of `Unknown`. Code that looks up `SHIP_TYPES[$result->getShipType()]` must check `isSpecialty()` first.

```php
public function getShipXMLFile(): ShipXMLFile
```

```php
public function getCargoXMLFile(): CargoXMLFile
```

```php
public function getDataFolder(): DataFolder
```

```php
public function getCargoFileName(): string
```

```php
public function getShipFileName(): string
```

```php
public function getCargoValue(): int
```

```php
public function getShipType(): string
```

```php
public function getCargoType(): string
```

```php
public function getSize(): string
```

```php
public function getShipLabel(): string
```

```php
public function getTypeLabel(): string
```

```php
public function calculateCargoValue(float|int $multiplier): int
```

---

### Translation

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod`  
**File:** [src/Mods/CargoSizesMod/Build/Translation.php](../../../src/Mods/CargoSizesMod/Build/Translation.php)

#### Constants

```php
public const string TYPE_DESCR_AIO = 'descr-aio';
public const string TYPE_DESCR_TRANSPORT = 'descr-transport';
public const string TYPE_DESCR_MINER = 'descr-miner';
public const string TYPE_NAME_AIO = 'name-aio';
public const string TYPE_NAME_TRANSPORT = 'name-transport';
public const string TYPE_NAME_MINER = 'name-miner';
public const string TYPE_NAME_AUXILIARY = 'name-auxiliary';
public const string TYPE_DESCR_AUXILIARY = 'descr-auxiliary';
public const string TYPE_NAME_CARRIER = 'name-carrier';
public const string TYPE_DESCR_CARRIER = 'descr-carrier';
public const string TYPE_NAME_FOMOD = 'name-fomod';
public const string TYPE_DESCR_FOMOD = 'descr-fomod';
```

#### Public Methods

```php
public function __construct(string $id, array $placeholders = array())
```

```php
public function getInvariant(): string
```

```php
public function getByLanguageID(int $id): string
```

---

### Build Plugin System

#### PluginInterface

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Build\Plugins`  
**File:** [src/Mods/CargoSizesMod/Build/Plugins/PluginInterface.php](../../../src/Mods/CargoSizesMod/Build/Plugins/PluginInterface.php)

Empty marker interface.

---

#### BasePlugin

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Build\Plugins`  
**File:** [src/Mods/CargoSizesMod/Build/Plugins/BasePlugin.php](../../../src/Mods/CargoSizesMod/Build/Plugins/BasePlugin.php)  
**Implements:** `PluginInterface`

Abstract base class with no public members.

---

#### PluginLoader

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Build\Plugins`  
**File:** [src/Mods/CargoSizesMod/Build/Plugins/PluginLoader.php](../../../src/Mods/CargoSizesMod/Build/Plugins/PluginLoader.php)

(Public API not extracted - internal class)

---

## XML Processing

### BaseXMLFile

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML`  
**File:** [src/Mods/CargoSizesMod/XML/BaseXMLFile.php](../../../src/Mods/CargoSizesMod/XML/BaseXMLFile.php)

#### Public Methods

```php
public function __construct(FileInfo $xmlFile, DataFolder $dataFolder)
```

```php
public function getRelativePath(): string
```

```php
public function getXML(): string
```

```php
public function getDataFolder(): DataFolder
```

```php
public function getFileName(): string
```

```php
public function xmlContains(string $needle): bool
```

```php
public function getMacroName(): string
```

```php
public function getAliasName(): ?string
```

```php
public function getFirstByTagName(string $tagName): ?DOMElement
```

```php
public function requireFirstByTagName(string $tagName): DOMElement
```

```php
public function getAllByName(string $name): array // Returns DOMElement[]
```

---

### SpecialtyStorageValidator

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Build`  
**File:** [src/Mods/CargoSizesMod/Build/SpecialtyStorageValidator.php](../../../src/Mods/CargoSizesMod/Build/SpecialtyStorageValidator.php)

Checks that each present specialty ship owns its storage exclusively. Pure data in, no output; run by `CargoSizeExtractor::extract()` before `writeFiles()`.

```php
/**
 * @param ShipXMLFile[] $ships All discovered ship macros, whatever their role
 * @param array<string,string|null> $storageAliases Storage macro name => alias target (or null)
 * @param SpecialtyShip[] $specialties
 */
public function __construct(array $ships, array $storageAliases, array $specialties)

/** @throws CargoSizeException ERROR_SPECIALTY_STORAGE_CONFLICT, listing every conflict */
public function validate(): void

/** @return array<int,array{alias:string,specialtyID:string,specialtyMacro:string}> Alias macros owned by a specialty */
public function getOwnedAliases(): array

/** @return string[] Missing/cyclic alias target warnings */
public function getWarnings(): array
```

`DiagnosticsLogger` gained `logOwnedAlias(string $aliasMacro, string $specialtyID, string $specialtyMacro)`, `addAliasWarning(string $warning)`, `getOwnedAliases()` and `getAliasWarnings()`; the report lists them in a "Specialty alias ownership" section.

---

### ShipXMLFile

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXMLFile.php](../../../src/Mods/CargoSizesMod/XML/ShipXMLFile.php)  
**Extends:** `BaseXMLFile`

#### Properties

```php
public private(set) ?string $size = null;
public private(set) ?AccelerationFactors $accelerationFactors = null;
public private(set) ?Drag $drag = null;
public private(set) ?Inertia $inertia = null;
public private(set) ?Jerk $jerk = null;
public private(set) ?SteeringCurve $steeringCurve = null;
```

#### Public Methods

```php
public function getSize(): string
```

```php
public function resolveShipLabel(): ?string
```

```php
public function getConnections(): array // Returns DOMElement[]
```

```php
public function getStorageMacroRefs(): array // Returns string[]: macro refs of all con_storage* connections, in document order
```

```php
public function getMass(): float
```

```php
public function getAccelerationFactors(): AccelerationFactors
```

```php
public function getDrag(): Drag
```

```php
public function getInertia(): Inertia
```

```php
public function getJerk(): Jerk
```

```php
public function getSteeringCurve(): SteeringCurve
```

---

### CargoXMLFile

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML`  
**File:** [src/Mods/CargoSizesMod/XML/CargoXMLFile.php](../../../src/Mods/CargoSizesMod/XML/CargoXMLFile.php)  
**Extends:** `BaseXMLFile`

#### Public Methods

```php
public function hasCargoValue(): bool
```

```php
public function isGenericStorage(): bool
```

```php
public function getCargoValue(): int
```

```php
public function getCargoType(): string
```

---

### Ship XML Value Objects

#### AccelerationFactors

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/AccelerationFactors.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/AccelerationFactors.php)

```php
public function __construct(
    float $forward, 
    float $reverse, 
    float $horizontal, 
    float $vertical
)
```

```php
public function getForward(): float
```

```php
public function getReverse(): float
```

```php
public function getHorizontal(): float
```

```php
public function getVertical(): float
```

---

#### EmptyAccelerationFactors

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/EmptyAccelerationFactors.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/EmptyAccelerationFactors.php)  
**Extends:** `AccelerationFactors`

```php
public function __construct()
```

---

#### Drag

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/Drag.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/Drag.php)

```php
public function __construct(
    float $forward, 
    float $reverse, 
    float $horizontal, 
    float $vertical, 
    float $pitch, 
    float $yaw, 
    float $roll
)
```

```php
public function getForward(): float
```

```php
public function formatForward(): string
```

```php
public function getReverse(): float
```

```php
public function getHorizontal(): float
```

```php
public function getVertical(): float
```

```php
public function getPitch(): float
```

```php
public function getYaw(): float
```

```php
public function getRoll(): float
```

---

#### Inertia

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/Inertia.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/Inertia.php)

```php
public function __construct(float $pitch, float $yaw, float $roll)
```

```php
public function getPitch(): float
```

```php
public function getYaw(): float
```

```php
public function getRoll(): float
```

---

#### Jerk

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/Jerk.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/Jerk.php)

```php
public function __construct(
    float $strafe, 
    float $angular, 
    JerkForward $forward, 
    JerkBoost $boost, 
    JerkTravel $travel
)
```

```php
public function getStrafe(): float
```

```php
public function getAngular(): float
```

```php
public function getForward(): JerkForward
```

```php
public function getBoost(): JerkBoost
```

```php
public function getTravel(): JerkTravel
```

---

#### BaseJerkMovement

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/BaseJerkMovement.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/BaseJerkMovement.php)

```php
public function __construct(float $acceleration, float $deceleration, float $ratio)
```

```php
public function getAcceleration(): float
```

```php
public function getDeceleration(): float
```

```php
public function getRatio(): float
```

```php
abstract public function getTagName(): string
```

---

#### JerkForward

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/JerkForward.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/JerkForward.php)  
**Extends:** `BaseJerkMovement`

```php
public function getTagName(): string
```

---

#### JerkTravel

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/JerkTravel.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/JerkTravel.php)  
**Extends:** `BaseJerkMovement`

```php
public function getTagName(): string
```

---

#### JerkBoost

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/JerkBoost.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/JerkBoost.php)

```php
public function __construct(float $acceleration, float $ratio)
```

```php
public function getAcceleration(): float
```

```php
public function getRatio(): float
```

---

#### SteeringCurve

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/SteeringCurve.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/SteeringCurve.php)

```php
public function addPosition(string $position, float $value): void
```

```php
public function getPositions(): array // Returns SteeringCurvePosition[]
```

---

#### SteeringCurvePosition

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML`  
**File:** [src/Mods/CargoSizesMod/XML/ShipXML/SteeringCurvePosition.php](../../../src/Mods/CargoSizesMod/XML/ShipXML/SteeringCurvePosition.php)

```php
public function __construct(string $position, float $value)
```

```php
public function getPosition(): string
```

```php
public function getValue(): float
```

---

## Output Generation

### BaseOverrideFile

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/BaseOverrideFile.php](../../../src/Mods/CargoSizesMod/Output/BaseOverrideFile.php)

#### Public Methods

```php
public function __construct(FolderInfo $baseFolder, int|float $multiplier, ShipResult $ship)
```

```php
public function getShipType(): string
```

```php
public function getShipSize(): string
```

```php
public function getName(): string
```

```php
public function getID(): string
```

```php
public function getMultiplier(): float|int
```

```php
public function getCargo(): int
```

```php
public function getAdjustedCargo(): int
```

```php
public function getSize(): string
```

```php
abstract public function getXMLFile(): BaseXMLFile
```

```php
public function getZipPath(string $rootRelative): string
```

```php
public function getShipName(): string
```

```php
public function getTypeLabel(): string
```

```php
public function render(): string
```

---

### StorageOverrideFile

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/StorageOverrideFile.php](../../../src/Mods/CargoSizesMod/Output/StorageOverrideFile.php)  
**Extends:** `BaseOverrideFile`

#### Public Methods

```php
public function getXMLFile(): BaseXMLFile
```

---

### FlightMechanicsOverrideFile

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/FlightMechanicsOverrideFile.php](../../../src/Mods/CargoSizesMod/Output/FlightMechanicsOverrideFile.php)  
**Extends:** `BaseOverrideFile`

**Purpose:** Generates the flight mechanics XML override for a ship, applying the acceleration-only approach: calculates mass ratio and responsiveness, creates `AdjustedAccelerationFactors`, and adds a single `AccelerationOverrideDef`.

#### Public Static Methods

```php
public static function setDiagnosticsLogger(DiagnosticsLogger $logger): void
```

```php
public static function clearDiagnosticsLogger(): void
```

#### Public Methods

```php
public function getName(): string
```

```php
public function getXMLFile(): BaseXMLFile
```

---

### DiagnosticsLogger

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/DiagnosticsLogger.php](../../../src/Mods/CargoSizesMod/Output/DiagnosticsLogger.php)

**Purpose:** Records per-ship physics calculations (mass ratio, acceleration scaling factor, responsiveness) and generates a human-readable diagnostics report. Used for transparency and debugging.

#### Public Methods

```php
public function __construct()
```

```php
public function getShipCount(): int
```

```php
public function logShip(
    ShipResult $ship,
    float $massRatio,
    float $accelerationScalingFactor,
    float $responsiveness
): void
```

```php
public function addWarning(string $shipID, string $warning): void
```

```php
public function getWarnings(): array // Returns array<string,string[]>
```

```php
public function getShipName(string $shipID): string
```

```php
public function generateReport(): string
```

```php
public function writeToFile(string $filePath): void
```

---

### MassAdjustment

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/MassAdjustment.php](../../../src/Mods/CargoSizesMod/Output/MassAdjustment.php)

#### Properties

```php
public private(set) float $mass;
public private(set) int $cargo;
public private(set) int $adjustedCargo;
```

#### Public Methods

```php
public function __construct(float $mass, int $cargo, int $adjustedCargo)
```

```php
public function getMass(): float
```

```php
public function getMassRatio(): float // Returns massRatio > 1.0 (physics-correct)
```

```php
public function getInverseMassRatio(): float // 1.0 / massRatio
```

```php
public function getMassRatioSquared(): float // massRatio²
```

```php
public function getMassIncrease(): float // adjustedFullMass - originalFullMass
```

```php
public function getMassIncreasePercent(): float // (massRatio - 1.0) * 100
```

```php
public function formatMassRatio(int $decimals = 2): string
```

```php
public function getOriginalFullLoadMass(): float
```

```php
public function getAdjustedFullLoadMass(): float
```

---

### OverrideDef

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/OverrideDef.php](../../../src/Mods/CargoSizesMod/Output/OverrideDef.php)  
**Implements:** `StringableInterface`

#### Public Methods

```php
public function __construct(string $macroName)
```

```php
public function setMacroPath(string $path): self
```

```php
public function setPath(string $path): self
```

```php
public function getPath(): string
```

```php
public function setString(string $value): self
```

```php
public function setInt(int $value): self
```

```php
public function setFloat(float $value, int $precision = 2): self
```

```php
public function setComment(string|StringableInterface $comment, ...$args): self
```

```php
public function render(): string
```

```php
public function __toString(): string
```

---

### TagOverrideDef

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output`  
**File:** [src/Mods/CargoSizesMod/Output/TagOverrideDef.php](../../../src/Mods/CargoSizesMod/Output/TagOverrideDef.php)  
**Extends:** `OverrideDef`

#### Public Methods

```php
public function __construct(string $macroName)
```

```php
public function enableAddMode(bool $enable): self
```

```php
public function getPath(): string
```

```php
public function setTagName(string $name): self
```

```php
public function getTagName(): string
```

```php
public function setAttribute(string $name, string $value): self
```

```php
public function addComment(string $comment, ...$args): self
```

```php
public function addComments(array $comments): self
```

---

### Adjusted Values System

#### AdjustedValuesInterface

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output\Physics`  
**File:** [src/Mods/CargoSizesMod/Output/Physics/AdjustedValuesInterface.php](../../../src/Mods/CargoSizesMod/Output/Physics/AdjustedValuesInterface.php)

```php
public function isIncrease(): bool
```

```php
public function getPrecision(): int
```

```php
public function getMultiplier(): float
```

```php
public function getComments(): array // Returns string[]
```

---

#### AdjustedValuesTrait

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output\Physics`  
**File:** [src/Mods/CargoSizesMod/Output/Physics/AdjustedValuesTrait.php](../../../src/Mods/CargoSizesMod/Output/Physics/AdjustedValuesTrait.php)

```php
public function getMultiplier(): float
```

```php
public function getComments(): array
```

---

### Physics Adjustments

#### PhysicsCalculator

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output\Physics`  
**File:** [src/Mods/CargoSizesMod/Output/Physics/PhysicsCalculator.php](../../../src/Mods/CargoSizesMod/Output/Physics/PhysicsCalculator.php)

**Purpose:** Central calculator for all physics-related mass ratios and derived values.

```php
public function __construct(
    float $baseMass,
    float $originalCargo,
    float $adjustedCargo,
    float $cargoMultiplier
)
```

##### Core Calculations

```php
public function getMassRatio(): float // adjustedFullMass / originalFullMass (>1.0)
```

```php
public function getCargoMultiplier(): float // User's chosen multiplier (2x, 4x, etc.)
```

```php
public function getBaseMass(): float // Ship mass without cargo
```

```php
public function getOriginalFullMass(): float // baseMass + originalCargo
```

```php
public function getAdjustedFullMass(): float // baseMass + adjustedCargo
```

```php
public function getMassIncrease(): float // adjustedFullMass - originalFullMass
```

```php
public function getMassIncreasePercent(): float // (massRatio - 1.0) * 100
```

##### Derived Calculations

```php
public function getInverseMassRatio(): float // 1.0 / massRatio (for jerk)
```

```php
public function getMassRatioSquared(): float // massRatio² (for squared drag mode)
```

##### Validation and Diagnostics

```php
public function getValidationWarnings(): array // Returns warning strings[] for extreme ratios
```

```php
public function formatMassRatio(int $decimals = 2): string // Formatted ratio (e.g., "2.45")
```

```php
public function getDebugInfo(): string // Human-readable debug string for logging
```

---

#### AdjustedAccelerationFactors

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output\Physics`  
**File:** [src/Mods/CargoSizesMod/Output/Physics/AdjustedAccelerationFactors.php](../../../src/Mods/CargoSizesMod/Output/Physics/AdjustedAccelerationFactors.php)  
**Extends:** `AccelerationFactors`  
**Implements:** `AdjustedValuesInterface`  
**Uses:** `AdjustedValuesTrait`

```php
public function __construct(AccelerationFactors $original, float $massMultiplier)
```

```php
public function isIncrease(): bool
```

```php
public function getPrecision(): int
```

---

#### AccelerationOverrideDef

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\Output\Physics`  
**File:** [src/Mods/CargoSizesMod/Output/Physics/AccelerationOverrideDef.php](../../../src/Mods/CargoSizesMod/Output/Physics/AccelerationOverrideDef.php)  
**Extends:** `TagOverrideDef`

**Purpose:** Targets only `properties/thruster/acceleration`; renders forward/reverse/horizontal/vertical axes with XML comments showing the combined scaling factor and original values. Replaces the broader `PhysicsOverrideDef` approach.

```php
public function __construct(string $macroName, AdjustedAccelerationFactors $accelerationFactors)
```

---

## FOMOD Installer

### FileCollection

**Namespace:** `Misc\Mods\CargoSizesMod\FOMOD` (differs from `FomodWriter` and `StepPluginImage`, which are in `Mistralys\X4\Mods\CargoSizesMod\FOMOD`)  
**File:** [src/Mods/CargoSizesMod/FOMOD/FileCollection.php](../../../src/Mods/CargoSizesMod/FOMOD/FileCollection.php)

#### Properties

```php
public private(set) string $shipType;
public private(set) string $shipSize;
public private(set) int|float $multiplier;
public private(set) string $id;
public private(set) ?SpecialtyShip $specialty; // null for category collections
private static ?BuildConfig $buildConfig = null;
```

#### ID and folder naming schemes

Two schemes coexist on purpose:

- **ID** (`getID()`, via the private `normalizeMultiplierForID()`): the decimal point becomes an underscore, e.g. `trans-l-1_5`, `specialty-{id}-l-1_5`. Used for FOMOD IDs and collection lookup.
- **Input folder name** (`getInputFolderName()`): the multiplier is kept as is, e.g. `trans_l_x1.5`, `specialty-{id}_x1.5`.

Both keep `1.5` and `15` from colliding. They stay separate because unifying them would rename FOMOD folders and change ZIP content (flagged by the parity check) with no functional gain; the folder scheme is documented by an inline comment in `getInputFolderName()`.

#### Public Methods

```php
public static function reset(): void // Resets all static state (instances + buildConfig)
```

```php
public static function setConfig(BuildConfig $config): void
```

```php
public static function getInstances(): array // Returns the category FileCollection[] (no specialty ships)
```

```php
public static function getSpecialtyInstances(): array // Returns the specialty FileCollection[], sorted by ship label
```

```php
public static function getSpecialtyInstancesByID(): array // Returns array<string,FileCollection[]>: specialty collections grouped by specialty ID, never an empty bucket
```

> `getOutputFolderName()` was removed: the install destination is now owned by the FOMOD writer (`BaseFomodWriter::getExtensionFolderName()`).

```php
public static function createSpecialty(SpecialtyShip $specialty, string $size, float|int $multiplier): self // IDs use "_" for the decimal point, so 1.5 and 15 never collide
```

```php
public function isSpecialty(): bool
```

```php
public function getSpecialtyID(): string // Empty for category collections
```

```php
public static function create(string $shipType, string $size, float|int $multiplier): self
```

```php
public static function getByPrettyShipType(string $shipType): array // Returns FileCollection[]
```

```php
public function getID(): string
```

```php
public function getStepLabel(): string
```

```php
public function getPluginLabel(): string
```

```php
public function getPluginDescription(): string // Now includes example ship with cargo values
```

```php
public function getInputFolderName(): string
```

```php
public function getShipType(): string
```

```php
public function getShipTypeLabel(): string
```

```php
public function getShipTypeNormalized(): string
```

```php
public function getShipSize(): string
```

```php
public function getMultiplier(): int|float
```

---

### BaseFomodWriter

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\FOMOD`  
**File:** [src/Mods/CargoSizesMod/FOMOD/BaseFomodWriter.php](../../../src/Mods/CargoSizesMod/FOMOD/BaseFomodWriter.php)

Abstract base of the FOMOD writers: owns the ZIP, images, info/content/ModuleConfig generation and the shared specialty install step. Subclasses implement two hooks.

#### Public Methods

```php
public function __construct(array $multipliers, DataFolders $dataFolders, FomodIdentity $identity)
```

```php
public function write(): void
```

```php
public function getIdentity(): FomodIdentity
```

```php
public function getExtensionFolderName(): string // The identity's extension folder; the install destination of all options
```

```php
public function getName(): Translation // Identity content name
```

```php
public function getDescription(): Translation // Identity content description
```

#### Abstract Hooks (protected)

```php
abstract protected function getCollectionsToWrite(): array // FileCollection[]
```

```php
abstract protected function generateConfigSteps(): string
```

---

### FomodIdentity

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\FOMOD`  
**File:** [src/Mods/CargoSizesMod/FOMOD/FomodIdentity.php](../../../src/Mods/CargoSizesMod/FOMOD/FomodIdentity.php)

Final readonly value object with the constant per-FOMOD values.

```php
public function __construct(
    public string $zipPath,
    public string $extensionFolderName,
    public string $contentID,
    public Translation $contentName,
    public Translation $contentDescription,
    public string $infoName,
    public string $infoDescription,
    public string $moduleName
)
```

---

### FomodWriter

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\FOMOD`  
**File:** [src/Mods/CargoSizesMod/FOMOD/FomodWriter.php](../../../src/Mods/CargoSizesMod/FOMOD/FomodWriter.php)

Extends `BaseFomodWriter`. Writes the main FOMOD (`cargo-size-fomod`) with all category and specialty steps. Public API unchanged.

#### Public Methods

```php
public function __construct(array $multipliers, FolderInfo $outputFolder, DataFolders $dataFolders)
```

`write()`, `getName()`, `getDescription()` and `getExtensionFolderName()` are inherited.

---

### SpecialtyFomodWriter

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\FOMOD`  
**File:** [src/Mods/CargoSizesMod/FOMOD/SpecialtyFomodWriter.php](../../../src/Mods/CargoSizesMod/FOMOD/SpecialtyFomodWriter.php)

Extends `BaseFomodWriter`. Writes the FOMOD ZIP of one specialty ship (`cargo-size-fomod-{id}-v{version}.zip`): a single `SelectExactlyOne` step (named after the ship, without an "(n/total)" counter) installing into the unversioned extension folder and content ID `cargo-size-specialty-{id}`. The collection list passed in is non-empty by construction (see `FileCollection::getSpecialtyInstancesByID()`).

#### Public Methods

```php
public function __construct(array $collections, array $multipliers, FolderInfo $outputFolder, DataFolders $dataFolders)
public static function getExtensionFolderFor(string $specialtyID): string
```

`write()`, `getIdentity()`, `getName()`, `getDescription()` and `getExtensionFolderName()` are inherited.

---

### StepPluginImage

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\FOMOD`  
**File:** [src/Mods/CargoSizesMod/FOMOD/StepPluginImage.php](../../../src/Mods/CargoSizesMod/FOMOD/StepPluginImage.php)

#### Public Methods

```php
public function __construct(string $shipType, string $shipSize, float|int|null $multiplier)
```

```php
// Specialty image: specialty-{id}.jpg or specialty-{id}-x{multiplier}.jpg
public static function forSpecialty(string $specialtyID, float|int|null $multiplier): self
```

```php
public function getImageFile(): FileInfo
```

```php
public function exists(): bool
```

```php
public function getFileName(): string
```

```php
public function render(): string
```

```php
public function getZIPPath(): string
```

---

## Reference Generators

### BaseReferenceRenderer

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\References`  
**File:** [src/Mods/CargoSizesMod/References/BaseReferenceRenderer.php](../../../src/Mods/CargoSizesMod/References/BaseReferenceRenderer.php)

#### Public Methods

```php
public function __construct(array $multipliers, array $results)
```

```php
abstract public function getFileName(): string
```

```php
public function write(): void
```

```php
public function generate(): string
```

---

### BBCodeReference

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\References`  
**File:** [src/Mods/CargoSizesMod/References/BBCodeReference.php](../../../src/Mods/CargoSizesMod/References/BBCodeReference.php)  
**Extends:** `BaseReferenceRenderer`

#### Public Methods

```php
public function getFileName(): string
```

---

### MarkdownReference

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\References`  
**File:** [src/Mods/CargoSizesMod/References/MarkdownReference.php](../../../src/Mods/CargoSizesMod/References/MarkdownReference.php)  
**Extends:** `BaseReferenceRenderer`

#### Public Methods

```php
public function getFileName(): string
```

---

### ReleaseNotesGenerator

**Namespace:** `Mistralys\X4\Mods\CargoSizesMod\References`  
**File:** [src/Mods/CargoSizesMod/References/ReleaseNotesGenerator.php](../../../src/Mods/CargoSizesMod/References/ReleaseNotesGenerator.php)

#### Purpose

Generates release notes from changelog files during the build process. Parses `changelog.md` and optionally `changelog-builder.md` to create a formatted release notes file.

#### Public Methods

```php
/**
 * @param FolderInfo $buildFolder
 * @param float[]|int[] $multipliers
 * @param ShipResult[] $shipResults
 * @param BuildConfig $buildConfig
 */
public function __construct(FolderInfo $buildFolder, array $multipliers, array $shipResults, BuildConfig $buildConfig)
```

```php
public function generate(): void
```

**Throws:**
- `CargoSizeException::ERROR_MISSING_CHANGELOG` - When changelog.md is not found
- `CargoSizeException::ERROR_CHANGELOG_PARSE` - When changelog parsing fails
- `CargoSizeException::ERROR_FILE_WRITE` - When file write operation fails

**Generated Output:**
- File: `build/release-notes-v{VERSION}.md`
- Format: Markdown with main changelog (H1), optional builder changelog (H2), and installation footer
- Content: Latest version changes from both changelogs

---

## Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.16 | Dec 1, 2026 | `CargoSizeExtractor` no longer builds standalone specialty ZIP keys and writes one `SpecialtyFomodWriter` ZIP per specialty (private `registerZipFile()`/`registerFomodFile()` replace the combined registration); removed the generic per-multiplier specialty name and description translation constants. |
| 1.15 | Dec 1, 2026 | Added `BaseFomodWriter` and `FomodIdentity`; `FomodWriter` now extends the base; removed `FileCollection::getOutputFolderName()`, added `FileCollection::getSpecialtyInstancesByID()`; added `Translation::TYPE_NAME_SPECIALTY_FOMOD`/`TYPE_DESCR_SPECIALTY_FOMOD`. Added `SpecialtyFomodWriter`. |
| 1.14 | Dec 1, 2026 | Documented the `ContentXMLRenderer` escaping convention and the `ExitCodes` class; corrected the namespaces of `CargoSizeExtractor`, `Console`, `ContentXMLRenderer`, `ShipResult` and `Translation`; recorded that `CargoSizeBuildTools::executeBuild()` was added on Dec 1, 2026 (specialty rework-1). |
| 1.13 | Dec 1, 2026 | Documented `SHIP_TYPE_SPECIALTY`, `SPECIALTY_TYPE_LABEL` and the `FileCollection` ID versus folder-name schemes. |
| 1.12 | Nov 30, 2026 | Added `SpecialtyStorageValidator`, `ShipXMLFile::getStorageMacroRefs()`, `DiagnosticsLogger` alias ownership methods and error 178012. |
| 1.11 | Nov 30, 2026 | Added `SpecialtyShip` and `ShipTypeConfig::getSpecialtyShips()`. |
| 1.10 | Nov 30, 2026 | Added `CargoSizeBuildTools::resolveExitCode()` and exit codes; `build()` exits nonzero on failure. |
| 1.9 | Nov 22, 2026 | Added `BuildParityComparator`, `BuildParityResult`, `BaselineOptions`, `BaselineCapture`, `BaselineCommand`, `BaselineCommandResult`; `CargoSizeBuildTools::compareBaseline()` and `captureBaseline()`; `CargoSizeException::ERROR_PARITY_SETUP`; `ShipTypeConfig` rejects an empty `types` section. |
| 1.8 | Nov 22, 2026 | Added `ShipTypeConfig` (shared ship type definitions and `SIZES` constant). |
| 1.7 | Jun 14, 2026 | Added `CLAYTRONICS_VOLUME` private constant (24 m³) to `ReleaseNotesGenerator`; extended `formatComparisonTable()` header and rows with a fifth "Claytronics" column (units that fit in adjusted cargo); changed `"trans-l"` example ship in `config/build-config.json` from "Shuyaku Sentinel" to "Shuyaku Vanguard". |
| 1.6 | Mar 1, 2026 | Deterministic example ship selection: added BuildConfig::KEY_EXAMPLE_SHIPS + getExampleShip(); added BuildConfig parameter to CargoSizeExtractor and ReleaseNotesGenerator constructors; added FileCollection::setConfig() and $buildConfig static property; extended FileCollection::reset() to clear $buildConfig; changed ReleaseNotesGenerator::formatComparisonTable() from private to protected. Added 9 PHPUnit unit tests (ExampleShipSelectionTest). |
| 1.5 | Mar 1, 2026 | Updated FileCollection::getPluginDescription() to include example ship cargo values; updated ReleaseNotesGenerator constructor to accept multipliers and ship results, added formatComparisonTable() for AIO comparison table in release notes. |
| 1.4 | Feb 19, 2026 | Removed ReductionTier, AdjustedDrag, AdjustedInertia, PhysicsOverrideDef, and Jerk Adjustments section (deleted in v4.0 refactoring); updated PhysicsCalculator constructor (removed useEffectiveRatioCap); updated PhysicsCalculator methods |
| 1.3 | Feb 19, 2026 | Added AccelerationOverrideDef and diagnostic DiagnosticsLogger with simplified acceleration-only approach |
| 1.2 | Feb 11, 2026 | Added ReleaseNotesGenerator class, three new CargoSizeException error constants (ERROR_MISSING_CHANGELOG, ERROR_CHANGELOG_PARSE, ERROR_FILE_WRITE). |
| 1.1 | Feb 10, 2026 | Updated for PHP 8.4: added asymmetric visibility, typed constants, and refactored iteration logic. |
| 1.0 | Feb 9, 2026 | Initial public API documentation |
