<?php
/**
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod;

use AppUtils\FileHelper;
use AppUtils\FileHelper\FileInfo;
use AppUtils\FileHelper\FolderInfo;
use AppUtils\ZIPHelper;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\Database\Translations\Languages;
use Mistralys\X4\Database\Translations\TranslationDefs;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\ExtractedData\X4GameInfo;
use Mistralys\X4\Game\X4Game;
use Mistralys\X4\Mods\CargoSizesMod\Build\BuildConfig;
use Mistralys\X4\Mods\CargoSizesMod\Build\SpecialtyStorageValidator;
use Mistralys\X4\Mods\CargoSizesMod\FOMOD\FomodWriter;
use Mistralys\X4\Mods\CargoSizesMod\FOMOD\SpecialtyFomodWriter;
use Mistralys\X4\Mods\CargoSizesMod\Output\DiagnosticsLogger;
use Mistralys\X4\Mods\CargoSizesMod\Output\FlightMechanicsOverrideFile;
use Mistralys\X4\Mods\CargoSizesMod\References\BBCodeReference;
use Mistralys\X4\Mods\CargoSizesMod\References\MarkdownReference;
use Mistralys\X4\Mods\CargoSizesMod\References\ReleaseNotesGenerator;
use Mistralys\X4\Mods\CargoSizesMod\XML\CargoXMLFile;
use const Mistralys\X4\X4_GAME_FOLDER;

/**
 * Goes through the extracted X4 units folder and extracts the cargo sizes
 * for ships, both transport and miner types. It then generates XML files
 * to override the cargo sizes for each ship type and size combination,
 * using the specified multipliers.
 *
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */
class CargoSizeExtractor
{
    public const string SHIP_TYPE_TRANSPORT = 'trans';
    public const string SHIP_TYPE_STORAGE = 'storage';
    public const string SHIP_TYPE_MINER = 'miner';
    public const string SHIP_TYPE_AUXILIARY = 'resupplier';
    public const string SHIP_TYPE_CARRIER = 'carrier';

    /**
     * Ship type value carried by specialty ships. It is deliberately not
     * a key of {@see self::SHIP_TYPES}: a specialty is identified by
     * {@see ShipResult::getSpecialtyID()}, never by a role.
     */
    public const string SHIP_TYPE_SPECIALTY = 'specialty';
    public const string SPECIALTY_TYPE_LABEL = 'Specialty ships';

    public const string HOMEPAGE_URL = 'https://github.com/Mistralys/x4-mod-cargo-sizes';
    public const string MOD_PREFIX = 'cargo-size';
    public const string AUTHOR_NAME = 'AeonsOfTime';
    public const string PROPS_FOLDER = 'assets/props/StorageModules/macros';
    const string UNITS_FOLDER = 'assets/units/size_%s/macros';
    const string FILE_PROP_FOLDER_RELATIVE = 'folderRelative';

    /**
     * Table of ship types with the JSON key names for
     * translating the ship names and descriptions.
     *
     * @var array<string,array{name:string,description:string}>
     */
    public const SHIP_TYPES = array(
        self::SHIP_TYPE_TRANSPORT => array(
            'label' => 'Transport ships',
            'name' => Translation::TYPE_NAME_TRANSPORT,
            'description' => Translation::TYPE_DESCR_TRANSPORT
        ),
        self::SHIP_TYPE_STORAGE => array(
            'label' => 'Transport ships',
            'name' => Translation::TYPE_NAME_TRANSPORT,
            'description' => Translation::TYPE_DESCR_TRANSPORT
        ),
        self::SHIP_TYPE_MINER => array(
            'label' => 'Mining ships',
            'name' => Translation::TYPE_NAME_MINER,
            'description' => Translation::TYPE_DESCR_MINER
        ),
        self::SHIP_TYPE_AUXILIARY => array(
            'label' => 'Auxiliaries',
            'name' => Translation::TYPE_NAME_AUXILIARY,
            'description' => Translation::TYPE_DESCR_AUXILIARY
        ),
        self::SHIP_TYPE_CARRIER => array(
            'label' => 'Carriers',
            'name' => Translation::TYPE_NAME_CARRIER,
            'description' => Translation::TYPE_DESCR_CARRIER
        )
    );

    /**
     * @var ShipResult[]
     */
    private array $results = array();

    /**
     * @var array<int,int|float>
     */
    private array $multipliers = array(2);
    private FolderInfo $outputFolder;
    private string $gameVersion;

    /**
     * @var array<string,Translation>
     */
    private array $keyDescriptions = array();

    /**
     * @var array<string,Translation>
     */
    private array $keyNames = array();

    private DataFolders $dataFolders;

    private ?DiagnosticsLogger $diagnosticsLogger = null;

    private BuildConfig $buildConfig;

    private ?ShipTypeConfig $shipTypeConfig = null;

    public function __construct(FolderInfo $extractedDataFolder, FolderInfo $outputFolder, BuildConfig $buildConfig)
    {
        $this->outputFolder = $outputFolder;
        $this->buildConfig = $buildConfig;
        $this->gameVersion = X4Game::create(X4_GAME_FOLDER)->getVersion();

        // Use X4GameInfo from x4-data-extractor package (vendored version)
        // The game-info.json in the data-extractor's data folder contains the dataFolders structure
        $gameInfo = X4GameInfo::create()->setExtractedDataFolder($extractedDataFolder);
        $this->dataFolders = $gameInfo->getFolderCollection();
    }

    private static ?TranslationDefs $translations = null;

    public static function getTranslations() : TranslationDefs
    {
        if(isset(self::$translations)) {
            return self::$translations;
        }

        self::$translations = new TranslationDefs(Languages::LANGUAGE_ENGLISH);

        return self::$translations;
    }

    /**
     * @param array<int,int|float> $multipliers
     * @return void
     */
    public function extract(array $multipliers) : void
    {
        $this->multipliers = $multipliers;

        FileCollection::reset();
        FileCollection::setConfig($this->buildConfig);

        // Create diagnostics logger for physics calculations
        $this->diagnosticsLogger = new DiagnosticsLogger();

        $this->analyzeCargoMacros();
        $this->analyzeShipMacros();

        // Must run before writeFiles(), which deletes the previous build.
        $this->validateSpecialtyStorage();
        $this->writeFiles();
        Console::nl();
        
        // Write diagnostics report to build folder
        Console::header('Writing diagnostics report');
        Console::line1('Total ships logged to diagnostics: %d', $this->diagnosticsLogger->getShipCount());
        $diagnosticsPath = $this->outputFolder->getPath() . '/physics-diagnostics.txt';
        $this->diagnosticsLogger->writeToFile($diagnosticsPath);
        Console::line1('Diagnostics written to: [%s]', $diagnosticsPath);
        
        // Display warnings summary
        $warnings = $this->diagnosticsLogger->getWarnings();
        if (!empty($warnings)) {
            Console::line1('Physics warnings generated: %d (see physics-diagnostics.txt for details)', count($warnings));
        }

        // Clear logger
        $this->diagnosticsLogger = null;
    }

    /**
     * @return string[]
     */
    public static function getShipTypesPretty() : array
    {
        $result = array();

        foreach(self::SHIP_TYPES as $type => $data) {
            $pretty = self::normalizeShipType($type);
            if(!in_array($pretty, $result)) {
                $result[] = $pretty;
            }
        }

        return $result;
    }

    /**
     * @var array<string,array<string,BaseOverrideFile>>
     */
    private array $zips = array();

    private function writeFiles() : void
    {
        $baseFolder = FolderInfo::factory(sprintf(
            '%s/v%s-for-v%s',
            $this->outputFolder,
            str_replace('.', '-', ModInfo::getVersion()),
            str_replace('.', '-', $this->gameVersion)
        ));

        Console::header('Writing mod files');
        Console::line1('Output folder: [%s]', $baseFolder->getName());

        FileHelper::deleteTree($baseFolder);

        $baseFolder->create();

        foreach($this->multipliers as $multiplier) {
            $this->writeFilesForMultiplier($baseFolder, $multiplier);
        }

        $this->writeZIPFiles($baseFolder);
        $this->writeFomodFiles($baseFolder);
        $this->writeReferenceFiles();
        $this->cleanUp($baseFolder);
    }

    private function writeFomodFiles(FolderInfo $baseFolder) : void
    {
        (new FomodWriter(
            $this->multipliers,
            $baseFolder,
            $this->dataFolders
        ))->write();

        // One small installer per specialty ship, each with its own extension folder.
        foreach(FileCollection::getSpecialtyInstancesByID() as $collections)
        {
            (new SpecialtyFomodWriter(
                $collections,
                $this->multipliers,
                $baseFolder,
                $this->dataFolders
            ))->write();
        }
    }

    private function cleanUp(FolderInfo $baseFolder) : void
    {
        foreach($baseFolder->getSubFolders() as $folder) {
            FileHelper::deleteTree($folder);
        }
    }

    private function writeReferenceFiles() : void
    {
        Console::header('Writing reference files');

        $this->writeNexusBBCodeReference();
        $this->writeMarkdownReference();
        $this->writeReleaseNotes();
    }

    private function writeMarkdownReference() : void
    {
        Console::line1('Writing Markdown reference file.');

        (new MarkdownReference($this->multipliers, $this->getResultsCategorized()))->write();
    }

    private function writeNexusBBCodeReference() : void
    {
        Console::line1('Writing Nexus BBCode reference file.');

        FileInfo::factory(__DIR__.'/../../../../docs/nexus-description.bbcode')
            ->putContents(str_replace(
                '{{CARGO_SIZES_REFERENCE}}',
                (new BBCodeReference($this->multipliers, $this->getResultsCategorized()))->generate(),
                FileInfo::factory(__DIR__.'/../../../../docs/nexus-description.bbcode.tpl')->getContents()
            ));
    }

    private function writeReleaseNotes(): void
    {
        Console::header('Writing release notes');

        $generator = new ReleaseNotesGenerator(
            $this->outputFolder,
            $this->multipliers,
            $this->results,
            $this->buildConfig
        );
        $generator->generate();

        Console::line1('Release notes generated successfully.');
    }

    private function getResultsCategorized() : array
    {
        $categorized = array();

        foreach($this->results as $result)
        {
            if($result->isSpecialty()) {
                // Named ships, not a role: one shared section, regardless of size.
                $type = self::SPECIALTY_TYPE_LABEL;
            } else {
                $type = $result->getTypeLabel().' '.strtoupper($result->getSize());
            }

            if(!isset($categorized[$type])) {
                $categorized[$type] = array();
            }

            $categorized[$type][] = $result;
        }

        uksort($categorized, 'strnatcasecmp');

        return $categorized;
    }

    private string $multiplierKey = '';

    private function writeFilesForMultiplier(FolderInfo $baseFolder, int|float $multiplier) : void
    {
        Console::line1('Processing multiplier x%s', $multiplier);

        $this->multiplierKey = sprintf('aio-%sx', $multiplier);

        $this->keyDescriptions[$this->multiplierKey] = new Translation(Translation::TYPE_DESCR_AIO, array($multiplier));
        $this->keyNames[$this->multiplierKey] = new Translation(Translation::TYPE_NAME_AIO, array($multiplier));

        foreach ($this->results as $result)
        {
            // Specialty ships are owned by their own FOMOD installer only,
            // never by a category or AIO ZIP, so that "Unchanged" stays unchanged.
            if($result->isSpecialty()) {
                $this->writeFilesForSpecialty($baseFolder, $multiplier, $result);
                continue;
            }

            foreach(array_keys(self::SHIP_TYPES) as $shipType)
            {
                if($result->getShipType() !== $shipType) {
                    continue;
                }

                $this->writeFilesForShipType(
                    $baseFolder,
                    $multiplier,
                    $shipType,
                    $result
                );
            }
        }

        Console::line1('Done.');
        Console::nl();
    }

    private function writeFilesForSpecialty(FolderInfo $baseFolder, int|float $multiplier, ShipResult $result) : void
    {
        if($result->getSpecialty() === null) {
            return;
        }

        // No ZIP key: specialty ships are only packaged by their own FOMOD installer.
        $this->writeShipFiles(null, $baseFolder, $multiplier, $result);
    }

    private function getShipTypeDescription(string $shipType, $multiplier) : Translation
    {
        return $this->getShipTypeTranslation($shipType, 'description', $multiplier);
    }

    private function getShipTypeTranslation(string $shipType, string $textType, $multiplier) : Translation
    {
        $key = self::SHIP_TYPES[$shipType][$textType] ?? null;

        if($key !== null) {
            return new Translation($key, array($multiplier));
        }

        throw new CargoSizeException(
            sprintf(
                'No translation ID found for ship type [%s] and text key [%s]. '.PHP_EOL.
                'Known ship types are: '.PHP_EOL.
                '- %s',
                $shipType,
                $textType,
                implode(PHP_EOL.'- ', array_keys(self::SHIP_TYPES))
            ),
            '',
            CargoSizeException::ERROR_UNHANDLED_SHIP_TYPE
        );
    }

    private function getShipTypeName(string $shipType, $multiplier) : Translation
    {
        return $this->getShipTypeTranslation($shipType, 'name', $multiplier);
    }

    private function writeFilesForShipType(
        FolderInfo $baseFolder,
        int|float $multiplier,
        string $shipType,
        ShipResult $result
    ) : void
    {
        $typeKey = sprintf(
            '%s-%sx',
            self::normalizeShipType($shipType),
            $multiplier
        );

        $this->keyDescriptions[$typeKey] = $this->getShipTypeDescription($shipType, $multiplier);
        $this->keyNames[$typeKey] = $this->getShipTypeName($shipType, $multiplier);

        if(!isset($this->zips[$typeKey])) {
            $this->zips[$typeKey] = array();
        }

        foreach (ShipTypeConfig::SIZES as $size)
        {
            if ($result->getSize() !== $size) {
                continue;
            }

            $this->writeShipFiles(
                $typeKey,
                $baseFolder,
                $multiplier,
                $result
            );
        }
    }

    private function writeShipFiles(
        ?string $typeKey,
        FolderInfo $baseFolder,
        int|float $multiplier,
        ShipResult $result
    ) : void
    {
        $this->registerFiles(
            $typeKey,
            $multiplier,
            new StorageOverrideFile(
                $baseFolder,
                $multiplier,
                $result
            )
        );

        $flightFile = new FlightMechanicsOverrideFile(
            $baseFolder,
            $multiplier,
            $result
        );
        if ($this->diagnosticsLogger !== null) {
            $flightFile->setDiagnosticsLogger($this->diagnosticsLogger);
        }
        $this->registerFiles($typeKey, $multiplier, $flightFile);
    }

    /**
     * @param string|null $typeKey ZIP key of the category package; null for specialty ships, which have no ZIP.
     */
    private function registerFiles(?string $typeKey, int|float $multiplier, BaseOverrideFile $file) : void
    {
        if($typeKey !== null) {
            $this->registerZipFile($typeKey, $file);
        }

        $this->registerFomodFile($multiplier, $file);
    }

    /**
     * Registers a file in its category ZIP and the AIO ZIP (keyed by ID, so exactly once).
     */
    private function registerZipFile(string $typeKey, BaseOverrideFile $file) : void
    {
        $this->zips[$typeKey][$file->getID()] = $file;
        $this->zips[$this->multiplierKey][$file->getID()] = $file;
    }

    /**
     * Registers a file in its FOMOD collection: a specialty ship's own
     * collection, or the category collection of the main FOMOD.
     */
    private function registerFomodFile(int|float $multiplier, BaseOverrideFile $file) : void
    {
        $specialty = $file->getSpecialty();

        if($specialty !== null) {
            FileCollection::createSpecialty($specialty, $file->getShipSize(), $multiplier)->addFile($file);
        } else {
            FileCollection::create($file->getShipType(), $file->getShipSize(), $multiplier)->addFile($file);
        }
    }

    private function writeZIPFiles(FolderInfo $baseFolder) : void
    {
        Console::header('Writing ZIP files');

        Console::line1('Found %s zip files to write.', count($this->zips));

        foreach($this->zips as $key => $files)
        {
            $rootName = self::MOD_PREFIX.'-'.$key;

            $path = sprintf(
                '%s/%s_v%s.zip',
                $baseFolder,
                $rootName,
                ModInfo::getVersion()
            );

            FileInfo::factory($path)->getFolder()->create();

            $zipFile = new ZIPHelper($path);

            Console::line1("Creating ZIP file [%s].", $key);

            $zipFile->addString($this->renderReadme(), $rootName.'/_readme.txt');
            $zipFile->addString($this->renderContentXML($key), $rootName.'/content.xml');

            foreach($files as $file)
            {
                if(empty($file->getShipName())) {
                    Console::line2('SKIP | No ship name for [%s].', $file->getName());
                    continue;
                }

                $zipFile->addString(
                    $file->render(),
                    $file->getZipPath($rootName)
                );
            }

            $zipFile->save();
        }

        Console::line1('Done.');
        Console::nl();
    }

    private function renderReadme() : string
    {
        $text = <<<TXT
**Dynamically generated ZIP file.**

Mod version: %s
Game version: %s
Generated on: %s

For more details, please refer to the mod homepage at:
%s
TXT;

        return sprintf(
            $text,
            ModInfo::getVersion(),
            $this->gameVersion,
            date('Y-m-d H:i:s'),
            CargoSizeExtractor::HOMEPAGE_URL
        );
    }

    public static function normalizeShipType(string $shipType) : string
    {
        if($shipType === self::SHIP_TYPE_TRANSPORT) {
            return 'transport';
        } else if($shipType === self::SHIP_TYPE_STORAGE) {
            return 'transport';
        } else if($shipType === self::SHIP_TYPE_MINER) {
            return 'miner';
        } else if ($shipType === self::SHIP_TYPE_AUXILIARY) {
            return 'auxiliary';
        }

        // Specialty ships and unknown values are passed through unchanged
        return $shipType;
    }

    /**
     * Overrides the ship type configuration, which defaults to the
     * global instance. Mainly intended for tests and custom builds.
     */
    public function setShipTypeConfig(ShipTypeConfig $config) : self
    {
        $this->shipTypeConfig = $config;
        return $this;
    }

    private function getShipTypeConfig() : ShipTypeConfig
    {
        return $this->shipTypeConfig ?? ShipTypeConfig::getInstance();
    }

    private function findSpecialty(string $macroName) : ?SpecialtyShip
    {
        foreach($this->getShipTypeConfig()->getSpecialtyShips() as $specialty) {
            if($specialty->matchesMacro($macroName)) {
                return $specialty;
            }
        }

        return null;
    }

    private function resolveShipType(string $macroName) : ?string
    {
        return $this->getShipTypeConfig()->resolveMacroKeyword($macroName);
    }

    private function analyzeShipMacros() : void
    {
        Console::header('Analyze ship macros');

        foreach ($this->getShipMacros() as $shipMacro) {
            $this->analyzeShipMacro($shipMacro);
        }

        $this->checkSpecialtyShips();

        Console::line1('Done, found %s ship macros.', count($this->results));
        Console::nl();
    }

    /**
     * Verifies that every present specialty ship owns its storage
     * exclusively, and reports the aliases it owns and any broken
     * alias targets to the console and the diagnostics.
     *
     * @throws CargoSizeException
     */
    private function validateSpecialtyStorage() : void
    {
        Console::header('Validate specialty storage');

        $validator = new SpecialtyStorageValidator(
            $this->getShipMacros(),
            $this->storageAliases,
            $this->getShipTypeConfig()->getSpecialtyShips()
        );

        try {
            $validator->validate();
        } finally {
            foreach($validator->getOwnedAliases() as $owned) {
                Console::line2(
                    'Alias macro [%s] is owned by specialty ship [%s] - not emitted separately.',
                    $owned['alias'],
                    $owned['specialtyID']
                );
                $this->diagnosticsLogger?->logOwnedAlias($owned['alias'], $owned['specialtyID'], $owned['specialtyMacro']);
            }

            foreach($validator->getWarnings() as $warning) {
                Console::line2('WARNING | %s', $warning);
                $this->diagnosticsLogger?->addAliasWarning($warning);
            }
        }

        Console::line1('Done.');
        Console::nl();
    }

    /**
     * Verifies that every configured specialty ship produced a result.
     * A ship that is absent from the data set only triggers a warning
     * (no step, no ZIP); a ship that is present but unusable is an error.
     *
     * @throws CargoSizeException
     */
    private function checkSpecialtyShips() : void
    {
        $found = array();
        foreach($this->results as $result) {
            if($result->isSpecialty()) {
                $found[(string)$result->getSpecialtyID()] = true;
            }
        }

        foreach($this->getShipTypeConfig()->getSpecialtyShips() as $specialty)
        {
            if(isset($found[$specialty->getID()])) {
                continue;
            }

            $present = false;
            foreach($this->getShipMacros() as $macro) {
                if($specialty->matchesMacro($macro->getMacroName())) {
                    $present = true;
                    break;
                }
            }

            if(!$present) {
                Console::line2(
                    'WARNING | Specialty ship [%s] (macro [%s]) not found in the data set - skipping.',
                    $specialty->getID(),
                    $specialty->getMacroName()
                );
                continue;
            }

            throw $this->createSpecialtyError(
                $specialty,
                'its macro is an XML alias and has no data of its own'
            );
        }
    }

    private function createSpecialtyError(SpecialtyShip $specialty, string $reason) : CargoSizeException
    {
        return new CargoSizeException(
            sprintf(
                'Specialty ship [%s] (macro [%s]) is present but unusable: %s.',
                $specialty->getID(),
                $specialty->getMacroName(),
                $reason
            ),
            '',
            CargoSizeException::ERROR_SPECIALTY_SHIP_INCOMPLETE
        );
    }

    private function addMessage(string $message, ...$args) : void
    {
        Console::line2('SKIP | '.$message, ...$args);
    }

    private function analyzeShipMacro(ShipXMLFile $shipXMLFile) : void
    {
        $macroName = $shipXMLFile->getMacroName();

        // Pure alias macros (alias= attribute present) have no <physics> element of
        // their own; they inherit everything from the referenced macro. The game's
        // alias resolution will apply the referenced macro's mod overrides to them
        // automatically, so we don't need to generate separate override files.
        if($shipXMLFile->getAliasName() !== null) {
            $this->addMessage('Alias macro - skipping [%s]', $macroName);
            return;
        }

        // Specialties are matched by exact macro before the broad role
        // lookup, so that their keyword never needs to be a supported role.
        $specialty = $this->findSpecialty($macroName);

        if($specialty !== null) {
            $shipType = self::SHIP_TYPE_SPECIALTY;
        } else {
            $shipType = $this->resolveShipType($macroName);
            if($shipType === null) {
                $this->addMessage('Unsupported ship type in [%s]', $macroName);
                return;
            }
        }

        $cargoMacroID = $this->resolveCargoConnection($shipXMLFile);
        if ($cargoMacroID === null) {
            if($specialty !== null) {
                throw $this->createSpecialtyError($specialty, 'no cargo connection found');
            }

            $this->addMessage('No cargo connection found in [%s].', $macroName);
            return;
        }

        if(!isset($this->cargoMacros[$cargoMacroID])) {
            if($specialty !== null) {
                throw $this->createSpecialtyError(
                    $specialty,
                    sprintf('expected cargo macro [%s] does not exist', $cargoMacroID)
                );
            }

            $this->addMessage('No cargo macro found in [%s]. Expected macro [%s] but it does not exist.', $macroName, $cargoMacroID);
            return;
        }

        $cargoXMLFile = $this->cargoMacros[$cargoMacroID];

        $label = $this->resolveShipLabel($shipXMLFile);
        if(empty($label)) {
            if($specialty !== null) {
                throw $this->createSpecialtyError($specialty, 'no ship label found');
            }

            $this->addMessage('No ship label found for [%s].', $macroName);
            return;
        }

        Console::line2('Found ship [%s].', $label);

        $this->results[] = new ShipResult(
            $label,
            $shipType,
            $shipXMLFile,
            $cargoXMLFile,
            $specialty
        );
    }

    public function resolveCargoConnection(ShipXMLFile $xml) : ?string
    {
        return $xml->getStorageMacroRefs()[0] ?? null;
    }

    private function resolveShipLabel(ShipXMLFile $xml) : string
    {
        $macroName = $xml->getMacroName();

        $name = $xml->resolveShipLabel();
        if ($name !== null) {
            return $name;
        }

        // No translation ID found: This can happen when the macro is an alias for
        // another macro, e.g. "ship_xen_m_corvette_01_b_macro" is an alias for "ship_xen_m_corvette_01_a_macro".
        // In this case, we have to load the original macro to get the name.

        $aliasName = $xml->getAliasName();
        if ($aliasName !== null) {
            foreach ($this->getShipMacros() as $macro) {
                if ($macro->getMacroName() === $aliasName) {
                    return $this->resolveShipLabel($macro);
                }
            }
        }

        Console::line2('WARNING | No ship name translation ID found for [%s].', $macroName);

        return $macroName;
    }

    /**
     * @var ShipXMLFile[]|null
     */
    private ?array $shipMacros = null;

    /**
     * @return ShipXMLFile[]
     */
    private function getShipMacros() : array
    {
        if(isset($this->shipMacros)) {
            return $this->shipMacros;
        }

        $this->shipMacros = array();

        foreach(ShipTypeConfig::SIZES as $shipSize) {
            foreach($this->dataFolders->getAll() as $dataFolder) {
                foreach ($this->getXMLFiles($dataFolder->getPath()->getPath() . '/' . sprintf(self::UNITS_FOLDER, $shipSize)) as $file) {
                    if (str_starts_with($file->getBaseName(), 'ship_')) {
                       $this->shipMacros[] = new ShipXMLFile($file, $dataFolder);
                    }
                }
            }
        }

        return $this->shipMacros;
    }

    /**
     * @var array<string,CargoXMLFile>
     */
    private array $cargoMacros = array();

    /**
     * Analyzes the cargo macros in the game folder and stores them,
     * for each adding the relative folder path that will be used
     * for the output XML files in the ZIP archives (as accessible
     * via {@see CargoXMLFile::getRelativePath()}).
     */
    private function analyzeCargoMacros() : void
    {
        Console::header('Analyze cargo macros');

        foreach($this->dataFolders->getAll() as $dataFolder)
        {
            Console::line1('Analyzing data folder [%s]...', $dataFolder->getLabel());

            $files = array();

            foreach ($this->getXMLFiles($dataFolder->getPath()->getPath() . '/' . self::PROPS_FOLDER) as $file) {
                $files[] = $file->setRuntimeProperty(self::FILE_PROP_FOLDER_RELATIVE, self::PROPS_FOLDER);
            }

            foreach (ShipTypeConfig::SIZES as $shipSize) {
                $relative = sprintf(self::UNITS_FOLDER, $shipSize);
                foreach ($this->getXMLFiles($dataFolder->getPath()->getPath() . '/' . $relative) as $file) {
                    $files[] = $file->setRuntimeProperty(self::FILE_PROP_FOLDER_RELATIVE, $relative);
                }
            }

            Console::line1('Found %s XML files to analyze.', count($files));

            foreach ($files as $file) {
                $this->analyzeCargoMacro($file, $dataFolder);
            }
        }

        Console::line1('Done, found %s cargo macros.', count($this->cargoMacros));
        Console::nl();
    }


    /**
     * Every storage macro found, with its alias target (or null).
     * Unlike {@see self::$cargoMacros} this includes alias macros and
     * macros without cargo, as they matter for storage exclusivity.
     *
     * @var array<string,string|null>
     */
    private array $storageAliases = array();

    private function analyzeCargoMacro(FileInfo $file, DataFolder $dataFolder) : void
    {
        if(!str_starts_with($file->getBaseName(), 'storage_')) {
            return;
        }

        $macro = new CargoXMLFile($file, $dataFolder);
        $macroName = $macro->getMacroName();

        $this->storageAliases[$macroName] = $macro->getAliasName();

        if(!$macro->isGenericStorage()) {
            Console::line2('SKIP | Not a cargo macro in [%s]', $macroName);
            return;
        }

        if(!$macro->hasCargoValue()) {
            Console::line2('SKIP | No cargo value in [%s].', $macroName);
            return;
        }

        $this->cargoMacros[$macroName] = $macro;
    }

    /**
     * @param FolderInfo|string $folder
     * @return FileInfo[]
     */
    private function getXMLFiles(FolderInfo|string $folder) : array
    {
        $info = FolderInfo::factory($folder);

        if(!$info->exists()) {
            return array();
        }

        return $info
            ->createFileFinder()
            ->includeExtension('xml')
            ->getFiles()
            ->typeANY();
    }

    /**
     * Renders the content for the `content.xml` file that is
     * used by X4 to display information on the mod in the
     * "Extensions" UI.
     *
     * @param string $key
     * @return string
     */
    private function renderContentXML(string $key) : string
    {
        return (new ContentXMLRenderer(
            self::MOD_PREFIX .'-'.$key,
            $this->keyNames[$key],
            $this->keyDescriptions[$key],
            $this->dataFolders
        ))->render();
    }

    public static function getTypeLabel(string $shipType) : string
    {
        if(isset(self::SHIP_TYPES[$shipType])) {
            return self::SHIP_TYPES[$shipType]['label'];
        }

        if($shipType === self::SHIP_TYPE_SPECIALTY) {
            return self::SPECIALTY_TYPE_LABEL;
        }

        foreach(array_keys(self::SHIP_TYPES) as $rawType) {
            $pretty = self::normalizeShipType($rawType);
            if($pretty === $shipType) {
                return self::getTypeLabel($rawType);
            }
        }

        throw new CargoSizeException(
            sprintf('Unknown label for ship type [%s].', $shipType),
            '',
            CargoSizeException::ERROR_UNHANDLED_SHIP_TYPE
        );
    }
}
