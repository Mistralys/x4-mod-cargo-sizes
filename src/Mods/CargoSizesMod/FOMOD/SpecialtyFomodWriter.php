<?php

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod\FOMOD;

use AppUtils\FileHelper\FolderInfo;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\ModInfo;
use Mistralys\X4\Mods\CargoSizesMod\Translation;

/**
 * Writes the FOMOD installer of a single specialty ship: one install
 * step with an exclusive choice between one option per multiplier
 * (no "Unchanged" option: not installing it leaves the ship as is), installing into the ship's own
 * `cargo-size-specialty-{id}` extension folder.
 *
 * The extension folder and content ID are deliberately unversioned, so
 * that a newer installer replaces the previous one in place.
 *
 * **Invariant:** The list of file collections is non-empty by construction.
 * All collections belong to the same specialty ship; the grouping in
 * {@see FileCollection::getSpecialtyInstancesByID()} never yields an
 * empty bucket, and callers must pass such a bucket as is.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage FOMOD
 */
class SpecialtyFomodWriter extends BaseFomodWriter
{
    /**
     * @var FileCollection[]
     */
    private array $collections;

    /**
     * @param FileCollection[] $collections The collections of one specialty ship (non-empty).
     * @param array<int,int|float> $multipliers
     */
    public function __construct(array $collections, array $multipliers, FolderInfo $outputFolder, DataFolders $dataFolders)
    {
        $this->collections = array_values($collections);

        $specialtyID = $this->collections[0]->getSpecialtyID();
        $label = $this->collections[0]->getStepLabel();
        $extensionFolder = self::getExtensionFolderFor($specialtyID);
        $name = new Translation(Translation::TYPE_NAME_SPECIALTY_FOMOD, array($label));
        $description = new Translation(Translation::TYPE_DESCR_SPECIALTY_FOMOD, array($label));

        parent::__construct(
            $multipliers,
            $dataFolders,
            new FomodIdentity(
                sprintf('%s/cargo-size-fomod-%s-v%s.zip', $outputFolder, $specialtyID, ModInfo::getVersion()),
                $extensionFolder,
                $extensionFolder,
                $name,
                $description,
                // The info and module texts are inserted into XML templates unescaped.
                self::escape($name->getInvariant()),
                self::escape($description->getInvariant()),
                self::escape($name->getInvariant())
            )
        );
    }

    /**
     * Gets the name of the extension folder (and content ID) of a specialty ship.
     */
    public static function getExtensionFolderFor(string $specialtyID) : string
    {
        return CargoSizeExtractor::MOD_PREFIX.'-specialty-'.$specialtyID;
    }

    protected function getCollectionsToWrite() : array
    {
        return $this->collections;
    }

    protected function generateConfigSteps() : string
    {
        // A single step needs no "(n/total)" counter.
        return $this->generateSpecialtyStep(1, 1, $this->collections, '', false);
    }
}
