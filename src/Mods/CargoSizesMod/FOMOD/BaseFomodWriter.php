<?php

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod\FOMOD;

use AppUtils\ZIPHelper;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\Console;
use Mistralys\X4\Mods\CargoSizesMod\ContentXMLRenderer;
use Mistralys\X4\Mods\CargoSizesMod\ModInfo;
use Mistralys\X4\Mods\CargoSizesMod\Translation;

/**
 * Base class for the FOMOD installer writers. Handles the archive
 * skeleton, the info and content files, images and the shared
 * specialty ship install step. Subclasses decide which file
 * collections are packaged and which install steps are generated.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage FOMOD
 */
abstract class BaseFomodWriter
{
    protected ZIPHelper $zip;

    /**
     * @var float[]|int[]
     */
    protected array $multipliers;
    protected DataFolders $dataFolders;
    protected FomodIdentity $identity;

    /**
     * @var StepPluginImage[]
     */
    protected array $images = array();

    /**
     * @param array<int,int|float> $multipliers
     */
    public function __construct(array $multipliers, DataFolders $dataFolders, FomodIdentity $identity)
    {
        $this->multipliers = $multipliers;
        $this->dataFolders = $dataFolders;
        $this->identity = $identity;
    }

    /**
     * @return FileCollection[] The file collections to add to the archive.
     */
    abstract protected function getCollectionsToWrite() : array;

    /**
     * @return string The `<installStep>` XML of all install steps.
     */
    abstract protected function generateConfigSteps() : string;

    public function getIdentity() : FomodIdentity
    {
        return $this->identity;
    }

    public function getExtensionFolderName() : string
    {
        return $this->identity->extensionFolderName;
    }

    public function getName() : Translation
    {
        return $this->identity->contentName;
    }

    public function getDescription() : Translation
    {
        return $this->identity->contentDescription;
    }

    public function write() : void
    {
        Console::header('Create FOMOD archive');

        $this->zip = new ZIPHelper($this->identity->zipPath);

        $this->writeInfoFile();
        $this->writeContentXML();
        $this->writeModuleConfig();
        $this->writeFiles();
        $this->writeImages();

        $this->zip->save();

        Console::line1('DONE.');
        Console::nl();
    }

    protected function writeFiles() : void
    {
        Console::line1('Writing mod files...');

        foreach($this->getCollectionsToWrite() as $collection) {
            $collection->writeFiles($this->zip);
        }
    }

    protected function writeInfoFile() : void
    {
        Console::line1('Writing info.xml');

        $this->zip->addString($this->generateInfoXML(), 'fomod/info.xml');
    }

    private const INFO_XML_TEMPLATE = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<fomod>
    <Name>%1$s</Name>
    <Author>%2$s</Author>
    <Version MachineVersion="%3$s">%3$s</Version>
    <Website>%4$s</Website>
    <Description>%5$s</Description>
</fomod>

XML;

    protected function generateInfoXML() : string
    {
        return sprintf(
            self::INFO_XML_TEMPLATE,
            $this->identity->infoName,
            ModInfo::MOD_AUTHOR,
            ModInfo::getVersion(),
            ModInfo::MOD_HOMEPAGE,
            $this->identity->infoDescription
        );
    }

    protected function writeContentXML() : void
    {
        Console::line1('Writing content.xml');

        $this->zip->addString(
            $this->generateContentXML(),
            $this->getExtensionFolderName().'/content.xml'
        );
    }

    protected function generateContentXML() : string
    {
        return (new ContentXMLRenderer(
            $this->identity->contentID,
            $this->getName(),
            $this->getDescription(),
            $this->dataFolders
        ))->render();
    }

    protected function writeModuleConfig() : void
    {
        Console::line1('Writing ModuleConfig.xml');

        $this->zip->addString($this->generateConfigXML(), 'fomod/ModuleConfig.xml');
    }

    protected function writeImages() : void
    {
        foreach($this->images as $image)
        {
            // Images are optional: a missing file is skipped, never an error.
            if(!$image->exists()) {
                continue;
            }

            $this->zip->addFile($image->getImageFile()->getPath(), $image->getZIPPath());
        }
    }

    private const CONFIG_XML_TEMPLATE = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="http://qconsulting.ca/fo3/ModConfig5.0.xsd">
    <moduleName>%1$s</moduleName>

    <requiredInstallFiles>
        <file source="%3$s/content.xml"/>
    </requiredInstallFiles>

    <installSteps order="Explicit">

%2$s

    </installSteps>
</config>

XML;

    protected function generateConfigXML() : string
    {
        return sprintf(
            self::CONFIG_XML_TEMPLATE,
            $this->identity->moduleName,
            $this->generateConfigSteps(),
            $this->getExtensionFolderName()
        );
    }

    /**
     * Escapes dynamic text for use in XML text and double-quoted attributes.
     */
    protected static function escape(string $text) : string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function registerSpecialtyImage(string $specialtyID, float|int|null $multiplier) : StepPluginImage
    {
        $image = StepPluginImage::forSpecialty($specialtyID, $multiplier);
        $this->images[] = $image;
        return $image;
    }

    /**
     * Template of a selectable option that installs a folder of
     * files into the extension folder. Arguments: label, description,
     * source folder, destination folder, image tag.
     */
    protected const string PLUGIN_TEMPLATE = <<<'XML'
                        <plugin name="%1$s">
                            <description>%2$s</description>
                            %5$s
                            <files>
                                <folder source="%3$s" destination="%4$s"/>
                            </files>
                            <typeDescriptor><type name="Optional" /></typeDescriptor>
                        </plugin>

XML;

    private const SPECIALTY_STEP_TEMPLATE = <<<'XML'
        <installStep name="%1$s%2$s">
            <optionalFileGroups>
                <group name="Cargo increase for %1$s" type="SelectExactlyOne">
                    <plugins order="Explicit">
%3$s
                    </plugins>
                </group>
            </optionalFileGroups>
        </installStep>

XML;

    private const SPECIALTY_PLUGIN_DEFAULT_TEMPLATE = <<<'XML'
                        <plugin name="Unchanged">
                            <description>Do not change this ship.</description>
                            %1$s
                            <typeDescriptor><type name="Recommended" /></typeDescriptor>
                        </plugin>

XML;

    /**
     * Renders the install step of a single specialty ship: an exclusive
     * choice between one option per multiplier, optionally preceded by
     * an "Unchanged" option (no files).
     *
     * The "Unchanged" option only makes sense in an installer that bundles
     * several ships (the main FOMOD). A specialty ship's own installer has
     * no use for it: not installing it leaves the ship unchanged.
     *
     * @param FileCollection[] $collections The collections of one specialty ship.
     * @param string $stepNameSuffix Appended to the ship label in the step name, e.g. " (2/3)".
     * @param bool $withUnchangedOption Whether to offer the "Unchanged" option.
     */
    protected function generateSpecialtyStep(int $stepNumber, int $totalSteps, array $collections, string $stepNameSuffix, bool $withUnchangedOption) : string
    {
        $label = $collections[0]->getStepLabel();

        Console::line2('Install step [%s] %s/%s', $label, $stepNumber, $totalSteps);

        $specialtyID = $collections[0]->getSpecialtyID();

        $plugins = array();

        if($withUnchangedOption) {
            $plugins[] = sprintf(
                self::SPECIALTY_PLUGIN_DEFAULT_TEMPLATE,
                $this->registerSpecialtyImage($specialtyID, null)->render()
            );
        }

        foreach($this->multipliers as $multiplier) {
            foreach($collections as $collection) {
                if($collection->getMultiplier() !== $multiplier) {
                    continue;
                }

                $plugins[] = sprintf(
                    self::PLUGIN_TEMPLATE,
                    self::escape($collection->getPluginLabel()),
                    self::escape($collection->getPluginDescription()),
                    self::escape($collection->getInputFolderName()),
                    self::escape($this->getExtensionFolderName()),
                    $this->registerSpecialtyImage($specialtyID, $multiplier)->render()
                );
            }
        }

        // The group name uses the plain label; only the step name carries the suffix.
        return sprintf(
            self::SPECIALTY_STEP_TEMPLATE,
            self::escape($label),
            self::escape($stepNameSuffix),
            implode(PHP_EOL, $plugins)
        );
    }
}
