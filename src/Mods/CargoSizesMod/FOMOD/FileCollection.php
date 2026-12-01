<?php

declare(strict_types=1);

namespace Misc\Mods\CargoSizesMod\FOMOD;

use AppUtils\ZIPHelper;
use Mistralys\X4\Mods\CargoSizesMod\BaseOverrideFile;
use Mistralys\X4\Mods\CargoSizesMod\Build\BuildConfig;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\Console;
use Mistralys\X4\Mods\CargoSizesMod\SpecialtyShip;
use Mistralys\X4\Mods\CargoSizesMod\StorageOverrideFile;

class FileCollection
{
    public private(set) string $shipType;
    public private(set) string $shipSize;
    public private(set) int|float $multiplier;
    public private(set) string $id;

    /**
     * The specialty ship this collection belongs to, or `null`
     * for the role-based category collections.
     */
    public private(set) ?SpecialtyShip $specialty;

    private function __construct(string $id, string $shipType, string $shipSize, int|float $multiplier, ?SpecialtyShip $specialty = null)
    {
        $this->specialty = $specialty;
        $this->id = $id;
        $this->shipType = $shipType;
        $this->shipSize = $shipSize;
        $this->multiplier = $multiplier;
    }

    public static function reset() : void
    {
        self::$instances = array();
        self::$buildConfig = null;
    }

    public static function setConfig(BuildConfig $config): void
    {
        self::$buildConfig = $config;
    }

    /**
     * Gets the role-based category collections (no specialty ships),
     * sorted by step label.
     *
     * @return FileCollection[]
     */
    public static function getInstances(): array
    {
        return self::sortedInstances(false);
    }

    /**
     * Gets the specialty ship collections, sorted by ship label.
     *
     * @return FileCollection[]
     */
    public static function getSpecialtyInstances() : array
    {
        return self::sortedInstances(true);
    }

    /**
     * Groups the specialty collections by specialty ship.
     *
     * @return array<string,FileCollection[]> Collections by specialty ID, in
     *         the order of {@see self::getSpecialtyInstances()}. Never contains empty buckets.
     */
    public static function getSpecialtyInstancesByID() : array
    {
        $groups = array();

        foreach(self::getSpecialtyInstances() as $collection) {
            $groups[$collection->getSpecialtyID()][] = $collection;
        }

        return $groups;
    }

    /**
     * @param bool $specialty Whether to return the specialty or the category collections.
     * @return FileCollection[]
     */
    private static function sortedInstances(bool $specialty) : array
    {
        $instances = array_filter(
            self::$instances,
            static fn(FileCollection $instance) : bool => $instance->isSpecialty() === $specialty
        );

        uasort($instances, static function(FileCollection $a, FileCollection $b) : int {
            $result = strnatcasecmp($a->getStepLabel(), $b->getStepLabel());

            // Specialty labels are free text: fall back to the ID so
            // that the order is deterministic.
            if($result === 0 && $a->isSpecialty()) {
                $result = strcmp($a->getSpecialtyID(), $b->getSpecialtyID());
            }

            return $result;
        });

        return array_values($instances);
    }

    /**
     * @var array<string,FileCollection>
     */
    private static array $instances = array();

    private static ?BuildConfig $buildConfig = null;

    public static function create(string $shipType, string $size, float|int $multiplier) : self
    {
        $id = sprintf(
            '%s-%s-%s',
            $shipType,
            $size,
            self::normalizeMultiplierForID($multiplier)
        );

        if(!isset(self::$instances[$id])) {
            self::$instances[$id] = new self($id, $shipType, $size, $multiplier);
        }

        return self::$instances[$id];
    }

    /**
     * Creates (or returns) the collection of a single specialty ship
     * for a multiplier. Specialty collections are independent of the
     * category collections: they never share files with them.
     */
    public static function createSpecialty(SpecialtyShip $specialty, string $size, float|int $multiplier) : self
    {
        $id = sprintf(
            'specialty-%s-%s-%s',
            $specialty->getID(),
            $size,
            self::normalizeMultiplierForID($multiplier)
        );

        if(!isset(self::$instances[$id])) {
            self::$instances[$id] = new self($id, CargoSizeExtractor::SHIP_TYPE_SPECIALTY, $size, $multiplier, $specialty);
        }

        return self::$instances[$id];
    }

    /**
     * Converts a multiplier into an ID-safe string in which the
     * decimal point is kept as a separator, so that `1.5` and `15`
     * can never produce the same ID.
     */
    private static function normalizeMultiplierForID(int|float $multiplier) : string
    {
        return str_replace('.', '_', (string)$multiplier);
    }

    /**
     * @param string $shipType
     * @return FileCollection[]
     */
    public static function getByPrettyShipType(string $shipType) : array
    {
        $result = array();

        $result = array_filter(
            self::getInstances(),
            fn(FileCollection $instance) => $instance->getShipTypeNormalized() === $shipType
        );

        return $result;
    }

    public function getID() : string
    {
        return $this->id;
    }

    public function isSpecialty() : bool
    {
        return $this->specialty !== null;
    }

    public function getSpecialtyID() : string
    {
        return $this->specialty?->getID() ?? '';
    }

    public function getStepLabel() : string
    {
        if($this->specialty !== null) {
            return $this->specialty->getLabel();
        }

        return sprintf(
            '%s (%s)',
            CargoSizeExtractor::getTypeLabel($this->getShipType()),
            strtoupper($this->getShipSize())
        );
    }

    public function getPluginLabel() : string
    {
        return 'Increase cargo by x'.$this->getMultiplier();
    }

    public function getPluginDescription() : string
    {
        if($this->specialty !== null) {
            $description = sprintf(
                'Increases the cargo size of the %1$s by x%2$s.',
                $this->specialty->getLabel(),
                $this->getMultiplier()
            );
        } else {
            $description = sprintf(
                'Increases the cargo size for %1$s-sized %2$s by x%3$s.',
                strtoupper($this->getShipSize()),
                $this->getShipTypeLabel(),
                $this->getMultiplier()
            );
        }

        $example = $this->getExampleShipDescription();
        if ($example !== '') {
            $description .= "\n\n" . $example;
        }

        return $description;
    }

    /**
     * Returns a description line with an example ship's cargo change for this collection.
     * Picks a random StorageOverrideFile from the collection to use as the example.
     *
     * @return string Example text, or empty string if no suitable file found
     */
    private function getExampleShipDescription(): string
    {
        $storageFiles = array_filter(
            $this->files,
            static fn(BaseOverrideFile $file): bool => $file instanceof StorageOverrideFile && $file->getShipName() !== ''
        );

        // The "Unchanged" plugin option for each FOMOD step contains no StorageOverrideFile
        // entries — it is a no-op that does not modify any game files. This means the
        // empty($storageFiles) guard naturally produces an empty string for those options.
        // This invariant must be preserved: if an "Unchanged" option were ever to gain
        // StorageOverrideFile entries, it would incorrectly show example ship text in the
        // FOMOD installer description.
        if (empty($storageFiles)) {
            return '';
        }

        $storageFiles = array_values($storageFiles);

        // Prefer the deterministically configured ship if available.
        $example = null;
        // Specialty collections hold one named ship and have no configured example.
        if (self::$buildConfig !== null && $this->specialty === null) {
            $label = self::$buildConfig->getExampleShip($this->shipType, $this->shipSize);
            if ($label !== '') {
                foreach ($storageFiles as $file) {
                    if ($file->getShipName() === $label) {
                        $example = $file;
                        break;
                    }
                }
            }
        }

        // Fall back to random selection when not configured or ship not found in build data.
        if ($example === null) {
            $example = $storageFiles[array_rand($storageFiles)];
        }

        return sprintf(
            'Example: %s cargo changes from %s m³ to %s m³.',
            $example->getShipName(),
            number_format($example->getCargo(), 0, '.', ','),
            number_format($example->getAdjustedCargo(), 0, '.', ',')
        );
    }

    public function getInputFolderName() : string
    {
        // The dot of fractional multipliers is kept, so `x1.5` and `x15`
        // never share a folder. The "specialty-" prefix cannot collide
        // with a category folder, which starts with a normalized type.
        if($this->specialty !== null) {
            return sprintf(
                'specialty-%s_x%s',
                $this->specialty->getID(),
                $this->getMultiplier()
            );
        }

        return sprintf(
            '%s_%s_x%s',
            CargoSizeExtractor::normalizeShipType($this->getShipType()),
            $this->getShipSize(),
            $this->getMultiplier()
        );
    }

    public function getShipType(): string
    {
        return $this->shipType;
    }

    public function getShipTypeLabel() : string
    {
        return CargoSizeExtractor::getTypeLabel($this->getShipType());
    }

    public function getShipTypeNormalized() : string
    {
        return CargoSizeExtractor::normalizeShipType($this->getShipType());
    }

    public function getShipSize(): string
    {
        return $this->shipSize;
    }

    public function getMultiplier(): int|float
    {
        return $this->multiplier;
    }

    /**
     * @var BaseOverrideFile[]
     */
    private array $files = array();

    public function addFile(BaseOverrideFile $macroFile) : self
    {
        $this->files[] = $macroFile;
        return $this;
    }

    public function writeFiles(ZIPHelper $zip) : void
    {
        $relativeName = $this->getInputFolderName();

        foreach($this->files as $file) {
            $path = $file->getZipPath($relativeName);
            Console::line2('Writing file [%s].', $path);
            $zip->addString($file->render(), $path);
        }
    }
}
