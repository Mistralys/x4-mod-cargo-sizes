# Building the Mod

The mod is designed to be built directly from the game's data files,
to make sure it is always up to date with the latest game version.

## Requirements

1. PHP 8.4 or higher.
2. [Composer](https://getcomposer.org/).
3. The game's data files, unpacked with the [X4 Data Extractor][].

## Unpacking game data files

The mod requires the game's data files to be unpacked using the
[X4 Data Extractor][] tool. The tool acts as a library to access the
extracted information. This includes the DLC metadata necessary to
generate the correct mod file structure.

Please refer to the tool's instructions to unpack the game data files.

## Building the mod

1. Clone this repository.
2. Copy `dev-config.dist.php` to `dev-config.php`.
3. Edit the file to set the correct paths.
4. Run `composer install` to install the dependencies.
5. Run `composer build` to build the mod.

## Automatic release notes generation

The build process automatically generates release notes from the project changelogs:

- **Main Changelog:** `changelog.md` - Contains mod version changes
- **Builder Changelog:** `changelog-builder.md` - Contains build system changes

During each build, a `release-notes-v{VERSION}.md` file is generated in the `build/` directory containing:

- Release heading with version and title from the main changelog
- All changes from the latest mod version
- Builder section with build system changes (if builder changelog exists)
- **Cargo Multiplier Comparison** table - a randomly selected transport ship shown across all supported multipliers (e.g., 2x through 10x), with vanilla and adjusted cargo values side-by-side
- Installation instructions footer (AIO vs FOMOD)

The generated file is ready for use in GitHub Releases and mod platform updates.

## Customizing build settings

All configuration settings for the build process are located
in the `config/build-config.json` file.

### Cargo size multipliers

Multipliers can be added and removed from the `cargo-multipliers`
list. During the build process, the mod will automatically generate
all the listed multipliers.

> NOTE: Multiplier values can be floats, so you can choose to
> use a multiplier of `1.5` for example.

### Keyword aliases and macro aliases

Ships are assigned to a ship type (`transport`, `mining`...) by the
underscore-separated parts of their ship macro name. Two sections in
`config/ship-types.json` send ships to a type when their macro does not
contain one of the type's own keywords:

| Section | Matches | Example |
|---|---|---|
| `keywordAliases` | A single macro name part, for every ship that has it. | `"tugboat": "transport"` |
| `macroAliases` | The complete, exact ship macro name, for that ship only. | `"ship_arg_m_bomber_02_a_macro": "transport"` |

Use a keyword alias when the part is unique to the ships you want. Use a
macro alias when it is not: the Minotaur Raider's macro only shares the part
`bomber` with the combat gunboats, so it is listed by its full macro name.
Macro aliases are checked first, then keyword aliases, then the type keywords.
A macro alias key must be a valid macro name (lowercase letters, digits,
underscores) and its target must be a defined ship type; anything else is
rejected with a `CargoSizeException` that names the config file.

A specialty ship takes precedence over every alias, as it is matched by its
exact macro before role resolution.

### Specialty ships

Individual ships can be made selectable on their own, independent of the
role-based ship types, in the `specialtyShips` list of `config/ship-types.json`.
Each entry has three required fields:

| Field | Description |
|---|---|
| `id` | Unique, stable identifier: lowercase letters, digits and single hyphens (e.g. `hyperion`). Never inferred from the label. It must not equal a ship type key (`transport`, `mining`...) or `aio`. |
| `label` | Non-empty display name. |
| `macro` | Exact ship macro name (lowercase letters, digits, underscores). Matched exactly, so other ships of the same family are not affected. Must be unique across entries. |

The list is ordered; entries are exposed in that order through
`ShipTypeConfig::getSpecialtyShips()`. An empty or absent `specialtyShips`
section is valid and simply yields no specialty ships. Any malformed entry,
duplicate ID or macro, or reserved ID is rejected with a `CargoSizeException`
that names the config file.

A specialty whose macro is not present in the extracted game data (for
example, when the required DLC is not installed) is not an error at the
configuration level; the loader only validates the configuration.

**Adding a specialty ship:**

1. Find the exact macro name in the extracted game data. Check first that
   the ship has its own storage macro (see below).
2. Append an entry with a new unique `id`, a `label` and the `macro` to `specialtyShips`.
3. Run `composer test` to confirm the configuration still loads.

> Classes are autoloaded through a Composer classmap. After adding a new class
> file such as `SpecialtyShip.php` (or after pulling a change that adds one),
> run `composer dumpautoload`; otherwise the class is not found and tests fail.

### Specialty storage exclusivity

A storage override changes the shared storage macro for every ship that
references it. A specialty ship that is present in the game data is therefore
only built when it owns its storage exclusively. Before any output is written
(so the previous `build/` output stays intact on failure), the build checks
every ship macro, including roles that no category supports, and fails with
`CargoSizeException` 178012 when:

- the specialty has no `con_storage*` connection, or several (ambiguous);
- another ship macro, including through a second `con_storage*` connection,
  references the same storage;
- a transitive alias, or a storage macro aliasing the specialty storage,
  resolves to it.

The error names both ship identities and the shared storage. To resolve it,
the other ship must stop sharing the storage in the game data; cloning or
patching shared storage is deliberately not supported.

**Alias ownership rule:** a ship macro whose alias chain resolves to the
specialty macro is owned by the specialty. It is not an error, it inherits the
overrides in the game, and it is never emitted separately. These aliases are
listed in the console output and in `physics-diagnostics.txt`. A missing or
cyclic alias target only produces a warning naming the macro.

### Flight model settings

Because the amount of cargo a ship carries in its hold affects how
it flies, the mod will automatically adjust the flight model to
compensate for the increased cargo size.

## How It Works - Acceleration Scaling

### The Core Problem

When cargo capacity increases, the ship mass increases. Heavier ships accelerate more slowly - they feel like freight trains. The mod compensates for this by scaling the ship's acceleration factors proportionally to the mass increase.

### Configuration

The `flight-mechanics` section in `config/build-config.json` has a single tuning parameter:

```json
"flight-mechanics": {
  "accelerationResponsiveness": 1.0
}
```

### What Gets Adjusted

1. **Mass** - Directly increased by the added cargo weight
2. **Acceleration factors** - Scaled to maintain the original `AccelFactor/Mass` ratio

### Physics Formula

```
accelerationScalingFactor = massRatio × accelerationResponsiveness
newAccel = originalAccel × accelerationScalingFactor
```

- `massRatio` - how many times heavier the ship became (e.g. `2.0` for 2x cargo)
- `accelerationResponsiveness` - tuning multiplier (default `1.0` = vanilla feel)
- `1.0` = ship accelerates at the same rate as vanilla despite the extra mass
- Values below `1.0` make ships feel heavier; above `1.0` make them feel snappier

### Tuning Your Experience

See the [Physics Tuning Guide](physics-tuning-guide.md) for:

- Detailed parameter explanations
- Common tuning scenarios (too sluggish, AI flight issues, etc.)
- Testing workflow
- Value ranges

## Physics Tuning GUI

An interactive web-based GUI is available for tuning the physics
parameters in real time, using ships and engines from the extracted
game data. Tuned values can be saved to `config/build-config.json`.

```bash
# Install GUI dependencies (from project root)
composer gui:install

# Run the development server (Linux/Mac)
composer gui:start

# Or on Windows
composer gui:start-win
```

See the [GUI README](../gui/README.md) for setup, usage and troubleshooting.

## Checking that a refactor does not change the build output

Refactors that must not change the mod output can be verified with `composer build:baseline` (before the change) and `composer build:parity` (after a `composer build`). The workflow is documented for agents in [AGENTS.md](../AGENTS.md) under "Output-parity check for refactors".

Against a baseline taken **after** the specialty FOMOD installers, a refactor must report `PARITY PASS`. Against the previous baseline with standalone specialty ZIPs, the result is expected to fail with `PARITY FAIL: 0 differing, 10 missing, 0 added, 2 unexpected`. Against the pre-specialty baseline (`work/baseline-ship-types`), the result is expected to fail as well. The categories below were observed in a real run, and each entry says what causes it.

Caused by the specialty ships:

- `UNEXPECTED`: the specialty FOMOD ZIPs (`cargo-size-fomod-hyperion-v3.3.0.zip`, `cargo-size-fomod-astrid-v3.3.0.zip`). They are whole ZIPs that do not exist in an older baseline.
- `MISSING` (against the baseline with standalone specialty ZIPs only): the ten `cargo-size-specialty-{id}-{N}x_v3.3.0.zip` ZIPs, which are no longer written by design.
- `ADDED`: new entries inside ZIPs the baseline already has. The comparator reports entries that exist only in the new build this way, and these additions are intentional:
  - In the FOMOD ZIP: the `specialty-hyperion_x*` folders (with `extensions/ego_dlc_mini_01/...` macro entries) and the `fomod/images/specialty-hyperion*.jpg` files.
- `MISSING`: none expected. Anything reported here is a regression.

Not caused by the specialty ships (other v3.3.0 changes and newer game data):

- `DIFFERS`: files whose content changed, in most category ZIPs, the AIO ZIPs and the FOMOD ZIP (for example the shared-storage physics fix on small miners and transporters), plus `physics-diagnostics.txt`. Do not expect ordinary category ZIPs to be unlisted when the baseline predates v3.3.0.
- `ADDED`: macros for ships that are new in the game data, such as the Xenon miner (`ship_xen_m_miner_01_a_macro.xml`) and the Split carrier (`ship_spl_xl_carrier_01_a_macro.xml`).

Entries that are identical are not listed. `fomod/ModuleConfig.xml` is allow-listed because of random examples, so it is never reported as `DIFFERS`. Inspect the generated installer XML and ZIP entries directly as well.

[X4 Data Extractor]: https://github.com/Mistralys/x4-data-extractor

### Specialty ships in the FOMOD installer

Every specialty ship present in the game data gets its own install step
in the FOMOD, after the role-based type and size steps. The step is named
after the ship and offers an exclusive choice between a recommended
`Unchanged` option (installs no files) and one option per configured
multiplier, which installs only that ship's storage and flight files. The
`(n/total)` step counter covers the category and specialty steps together.

Specialty ships have no standalone ZIP per multiplier; the installers below are their only separate package. Each specialty ship additionally gets its own small FOMOD ZIP,
`cargo-size-fomod-{id}-v{version}.zip`, written to the normal build folder
by `SpecialtyFomodWriter`. It has a single step with an exclusive choice
between the multiplier options only: there is no `Unchanged` option, because
not installing the FOMOD already leaves the ship unchanged. It installs into its own extension folder
`cargo-size-specialty-{id}`. The extension folder and the content ID in its
`content.xml` carry no version, so a newer release replaces the older one in
place. A new `specialtyShips` entry yields its own installer without code changes.

Because a specialty ship is owned exclusively by its own step, choosing
`Unchanged` is independent of the category selections, and no combination of
selections writes the same file twice.

#### Specialty step images

Each option of a specialty step can show an installer image. Images live in
`docs/fomod/` next to the category images and are shipped as
`fomod/images/...` in both the main FOMOD and the ship's own FOMOD:

- `specialty-{id}.jpg` for the `Unchanged` option (main FOMOD only)
- `specialty-{id}-x{multiplier}.jpg` for each multiplier option, for example
  `specialty-hyperion-x4.jpg`

Images are optional. An option whose image file does not exist is rendered
without an image tag and the file is left out of the ZIP, so a new specialty
ship works without any artwork. The category image names
(`{size}-{type}[-x{multiplier}].jpg`) are unchanged.

**Placeholder status:** the Hyperion images are currently placeholders copied
from the L-size carrier images (`l-carrier*.jpg`). To use real screenshots,
replace the files in `docs/fomod/` under the same names; no code change is needed.

---

*Last updated: December 1, 2026*
