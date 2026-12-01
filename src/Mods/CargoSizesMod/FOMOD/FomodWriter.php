<?php

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod\FOMOD;

use AppUtils\FileHelper\FolderInfo;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\Console;
use Mistralys\X4\Mods\CargoSizesMod\ModInfo;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\Translation;

/**
 * Writes the main FOMOD installer: all ship categories plus
 * all specialty ships, installing into the `cargo-size-fomod`
 * extension folder.
 */
class FomodWriter extends BaseFomodWriter
{
    public const string EXTENSION_FOLDER_NAME = 'cargo-size-fomod';

    /**
     * @param array<int,int|float> $multipliers
     */
    public function __construct(array $multipliers, FolderInfo $outputFolder, DataFolders $dataFolders)
    {
        $version = ModInfo::getVersion();

        parent::__construct(
            $multipliers,
            $dataFolders,
            new FomodIdentity(
                sprintf('%s/cargo-size-fomod-v%s.zip', $outputFolder, $version),
                self::EXTENSION_FOLDER_NAME,
                sprintf('cargo-size-fomod-v%s', $version),
                new Translation(Translation::TYPE_NAME_FOMOD),
                new Translation(Translation::TYPE_DESCR_FOMOD),
                ModInfo::MOD_NAME,
                ModInfo::MOD_DESCRIPTION,
                ModInfo::MOD_NAME
            )
        );
    }

    protected function getCollectionsToWrite() : array
    {
        return array_merge(FileCollection::getInstances(), FileCollection::getSpecialtyInstances());
    }

    protected function generateConfigSteps() : string
    {
        // All steps are collected first, so that the "(n/total)" counter
        // covers the category and the specialty steps together.
        $steps = array();

        foreach(CargoSizeExtractor::getShipTypesPretty() as $shipType)
        {
            $ships = FileCollection::getByPrettyShipType($shipType);

            foreach (ShipTypeConfig::SIZES as $shipSize)
            {
                $sizeShips = array_filter($ships, static function(FileCollection $collection) use ($shipSize) : bool {
                    return $collection->getShipSize() === $shipSize;
                });

                if(empty($sizeShips)) {
                    continue;
                }

                $steps[] = function(int $stepNumber, int $totalSteps) use ($shipType, $shipSize, $sizeShips) : string {
                    return $this->generateConfigStep(
                        $stepNumber,
                        $totalSteps,
                        CargoSizeExtractor::getTypeLabel($shipType).' ('.strtoupper($shipSize).')',
                        $sizeShips,
                        $shipType,
                        $shipSize
                    );
                };
            }
        }

        foreach(FileCollection::getSpecialtyInstancesByID() as $specialtyCollections)
        {
            $steps[] = function(int $stepNumber, int $totalSteps) use ($specialtyCollections) : string {
                return $this->generateSpecialtyStep(
                    $stepNumber,
                    $totalSteps,
                    $specialtyCollections,
                    sprintf(' (%s/%s)', $stepNumber, $totalSteps),
                    true
                );
            };
        }

        $totalSteps = count($steps);
        $stepXML = array();
        $stepNumber = 1;
        foreach($steps as $renderStep) {
            $stepXML[] = $renderStep($stepNumber, $totalSteps);
            $stepNumber++;
        }

        return implode(PHP_EOL, $stepXML);
    }

    private const CONFIG_STEP_TEMPLATE = <<<'XML'
        <installStep name="%1$s %2$s (%3$s/%4$s)">
            <optionalFileGroups>
                <group name="Cargo increase for %2$s-sized %1$s" type="SelectExactlyOne">
                    <plugins order="Explicit">
%5$s
                    </plugins>
                </group>
            </optionalFileGroups>
        </installStep>

XML;

    /**
     * @param int $stepNumber
     * @param int $totalSteps
     * @param string $label
     * @param FileCollection[] $ships
     * @return string
     */
    private function generateConfigStep(int $stepNumber, int $totalSteps, string $label, array $ships, string $shipType, string $shipSize) : string
    {
        Console::line2('Install step [%s] %s/%s', $label, $stepNumber, $totalSteps);

        return sprintf(
            self::CONFIG_STEP_TEMPLATE,
            self::escape(CargoSizeExtractor::getTypeLabel($shipType)),
            strtoupper($shipSize),
            $stepNumber,
            $totalSteps,
            $this->generateConfigPlugins($ships, $shipType, $shipSize)
        );
    }

    private function registerPluginImage(string $shipType, string $shipSize, float|int|null $multiplier) : StepPluginImage
    {
        $image = new StepPluginImage($shipType, $shipSize, $multiplier);
        $this->images[] = $image;
        return $image;
    }

    /**
     * @param FileCollection[] $fileCollections
     * @return string
     */
    private function generateConfigPlugins(array $fileCollections, string $shipType, string $shipSize) : string
    {
        $plugins = array();

        // Add the default plugin for unchanged ships.
        $plugins[] = sprintf(
            self::CONFIG_PLUGIN_DEFAULT_TEMPLATE,
            $this->registerPluginImage($shipType, $shipSize, null)->render()
        );

        foreach($this->multipliers as $multiplier) {
            foreach($fileCollections as $fileCollection) {
                if($fileCollection->getMultiplier() !== $multiplier) {
                    continue;
                }

                $plugins[] = $this->generateConfigPlugin(
                    $fileCollection,
                    $this->registerPluginImage($shipType, $shipSize, $multiplier)
                );
            }
        }

        return implode(PHP_EOL, $plugins);
    }

    private function generateConfigPlugin(FileCollection $collection, StepPluginImage $image) : string
    {
        return sprintf(
            self::PLUGIN_TEMPLATE,
            self::escape($collection->getPluginLabel()),
            self::escape($collection->getPluginDescription()),
            self::escape($collection->getInputFolderName()),
            self::escape($this->getExtensionFolderName()),
            $image->render()
        );
    }

    private const CONFIG_PLUGIN_DEFAULT_TEMPLATE = <<<'XML'
                        <plugin name="Unchanged">
                            <description>Do not change this ship category.</description>
                            %1$s
                            <typeDescriptor><type name="Recommended" /></typeDescriptor>
                        </plugin>

XML;
}
