<?php
/**
 * Tests the structure of the FOMOD installer ZIP written for each
 * specialty ship: file name, single exclusive install step, own
 * extension folder, content, info and image files, and the absence
 * of path collisions with the main FOMOD and the AIO ZIPs.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper\FolderInfo;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\FOMOD\FomodWriter;
use Mistralys\X4\Mods\CargoSizesMod\FOMOD\SpecialtyFomodWriter;
use Mistralys\X4\Mods\CargoSizesMod\ModInfo;
use Mistralys\X4\Mods\CargoSizesMod\ShipResult;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\SpecialtyShip;
use Mistralys\X4\Mods\CargoSizesMod\XML\CargoXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML\EmptyAccelerationFactors;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ZipArchive;

#[AllowMockObjectsWithoutExpectations]
class SpecialtyFomodZipTest extends TestCase
{
    private const string HYPERION_SHIP_PATH = 'assets/units/size_l/macros/ship_par_l_expeditionary_01_a_macro.xml';
    private const string HYPERION_CARGO_PATH = 'assets/units/size_l/macros/storage_par_l_expeditionary_01_a_macro.xml';
    private const string TRANSPORT_SHIP_PATH = 'assets/units/size_l/macros/ship_arg_l_trans_container_01_a_macro.xml';
    private const string TRANSPORT_CARGO_PATH = 'assets/units/size_l/macros/storage_arg_l_trans_container_01_a_macro.xml';

    private string $tempFolder;

    protected function setUp(): void
    {
        $this->tempFolder = $this->normalizePath(sys_get_temp_dir()).'/specialty-fomod-zip-'.uniqid();
        mkdir($this->tempFolder, 0777, true);

        FileCollection::reset();
    }

    protected function tearDown(): void
    {
        FileCollection::reset();

        $this->deleteTree($this->tempFolder);
    }

    public function testWritesOneFomodZipPerSpecialtyWithExpectedName(): void
    {
        $zips = $this->build(array(2, 4), array($this->createHyperion(), $this->createNomad()));

        $version = ModInfo::getVersion();

        $this->assertSame(array('hyperion', 'nomad'), array_keys($zips));
        $this->assertSame($this->outputFolder().'/cargo-size-fomod-hyperion-v'.$version.'.zip', $this->normalizePath($zips['hyperion']));
        $this->assertSame($this->outputFolder().'/cargo-size-fomod-nomad-v'.$version.'.zip', $this->normalizePath($zips['nomad']));
        $this->assertFileExists($zips['hyperion']);
        $this->assertFileExists($zips['nomad']);

        // The specialty of the fixture that has no ship in the build gets no ZIP.
        $this->assertCount(2, (array)glob($this->outputFolder().'/cargo-size-fomod-*.zip'));
        $this->assertFileDoesNotExist($this->outputFolder().'/cargo-size-fomod-astrid-v'.$version.'.zip');
    }

    public function testModuleConfigHasOneSelectExactlyOneStep(): void
    {
        $zips = $this->build(array(2, 4, 1.5), array($this->createHyperion()));

        $dom = $this->loadXML($this->readEntry($zips['hyperion'], 'fomod/ModuleConfig.xml'));

        $steps = $dom->getElementsByTagName('installStep');
        $this->assertSame(1, $steps->length);

        $step = $steps->item(0);
        $this->assertInstanceOf(DOMElement::class, $step);
        $this->assertSame('Hyperion', $step->getAttribute('name'), 'The step name must carry no (n/total) counter.');

        $groups = $step->getElementsByTagName('group');
        $this->assertSame(1, $groups->length);
        $this->assertSame('SelectExactlyOne', $groups->item(0)->getAttribute('type'));
        $this->assertSame('Cargo increase for Hyperion', $groups->item(0)->getAttribute('name'));

        $plugins = $this->getPlugins($step);
        $this->assertSame(
            array('Increase cargo by x2', 'Increase cargo by x4', 'Increase cargo by x1.5'),
            array_map(static fn(DOMElement $p): string => $p->getAttribute('name'), $plugins),
            'The own installer of a ship must not offer an "Unchanged" option.'
        );

        foreach($plugins as $plugin) {
            $this->assertSame(1, $plugin->getElementsByTagName('files')->length);
            $this->assertSame('Optional', $plugin->getElementsByTagName('type')->item(0)->getAttribute('name'));
            $this->assertStringContainsString('Hyperion', $plugin->getElementsByTagName('description')->item(0)->textContent);
        }
    }

    public function testOptionsInstallIntoOwnExtensionFolder(): void
    {
        $zips = $this->build(array(2, 4, 1.5), array($this->createHyperion()));

        $dom = $this->loadXML($this->readEntry($zips['hyperion'], 'fomod/ModuleConfig.xml'));

        $required = (new DOMXPath($dom))->query('//requiredInstallFiles/file');
        $this->assertSame(1, $required->length);
        $this->assertInstanceOf(DOMElement::class, $required->item(0));
        $this->assertSame('cargo-size-specialty-hyperion/content.xml', $required->item(0)->getAttribute('source'));

        $folders = $dom->getElementsByTagName('folder');
        $this->assertSame(3, $folders->length);

        $sources = array();
        foreach($folders as $folder) {
            $sources[] = $folder->getAttribute('source');
            $this->assertSame('cargo-size-specialty-hyperion', $folder->getAttribute('destination'));
        }

        $this->assertSame(array('specialty-hyperion_x2', 'specialty-hyperion_x4', 'specialty-hyperion_x1.5'), $sources);
    }

    public function testContentXmlHasOwnIdNameAndDescription(): void
    {
        $zips = $this->build(array(2, 4), array($this->createHyperion()));

        $dom = $this->loadXML($this->readEntry($zips['hyperion'], 'cargo-size-specialty-hyperion/content.xml'));

        $content = $dom->documentElement;
        $this->assertSame('cargo-size-specialty-hyperion', $content->getAttribute('id'));
        $this->assertSame('Cargo Sizes - Hyperion', $content->getAttribute('name'));
        $this->assertSame('Increases the cargo size of the Hyperion.', $content->getAttribute('description'));
        $this->assertSame('91', $content->getAttribute('priority'));

        $dependencies = $dom->getElementsByTagName('dependency');
        $this->assertSame(1, $dependencies->length);
        $this->assertSame('true', $dependencies->item(0)->getAttribute('optional'));
        $this->assertSame('ego_dlc_test', $dependencies->item(0)->getAttribute('id'));
        $this->assertSame('Test DLC', $dependencies->item(0)->getAttribute('name'));
    }

    public function testContentXmlEscapesLabel(): void
    {
        $label = 'Ship "A" & <B>';
        $specialty = new SpecialtyShip('odd-ship', $label, 'ship_par_l_expeditionary_01_a_macro');

        $zips = $this->build(array(2), array($this->createSpecialtyResult($specialty, 'expeditionary_01')));

        $content = $this->loadXML($this->readEntry($zips['odd-ship'], 'cargo-size-specialty-odd-ship/content.xml'));
        $this->assertSame('Cargo Sizes - '.$label, $content->documentElement->getAttribute('name'));

        $info = $this->loadXML($this->readEntry($zips['odd-ship'], 'fomod/info.xml'));
        $this->assertSame('Cargo Sizes - '.$label, $info->getElementsByTagName('Name')->item(0)->textContent);

        $config = $this->loadXML($this->readEntry($zips['odd-ship'], 'fomod/ModuleConfig.xml'));
        $this->assertSame('Cargo Sizes - '.$label, $config->getElementsByTagName('moduleName')->item(0)->textContent);
        $this->assertSame($label, $config->getElementsByTagName('installStep')->item(0)->getAttribute('name'));
    }

    public function testInfoXmlNamesTheSpecialty(): void
    {
        $zips = $this->build(array(2), array($this->createHyperion()));

        $dom = $this->loadXML($this->readEntry($zips['hyperion'], 'fomod/info.xml'));

        $this->assertStringContainsString('Hyperion', $dom->getElementsByTagName('Name')->item(0)->textContent);

        $version = $dom->getElementsByTagName('Version')->item(0);
        $this->assertSame(ModInfo::getVersion(), $version->textContent);
        $this->assertSame(ModInfo::getVersion(), $version->getAttribute('MachineVersion'));
    }

    public function testZipContainsOnlyOwnShipFiles(): void
    {
        $multipliers = array(2, 4, 1.5);
        $zips = $this->build($multipliers, array($this->createHyperion(), $this->createNomad(), $this->createTransport()));

        $entries = $this->listEntries($zips['hyperion']);

        $shipFiles = array();
        $images = array();
        $fixed = array();

        foreach($entries as $entry)
        {
            if(str_starts_with($entry, 'specialty-hyperion_x')) {
                $shipFiles[] = $entry;
            } elseif(str_starts_with($entry, 'fomod/images/specialty-hyperion')) {
                $images[] = $entry;
            } else {
                $fixed[] = $entry;
            }
        }

        $this->assertSame(
            array('cargo-size-specialty-hyperion/content.xml', 'fomod/ModuleConfig.xml', 'fomod/info.xml'),
            $fixed
        );

        // Storage and flight file per multiplier.
        $this->assertCount(2 * count($multipliers), $shipFiles);
        $this->assertCount(count($entries), array_merge($shipFiles, $images, $fixed));

        foreach($entries as $entry) {
            $this->assertStringNotContainsString('expeditionary_02', $entry);
            $this->assertStringNotContainsString('trans_container', $entry);
            $this->assertStringNotContainsString('nomad', $entry);
        }
    }

    public function testZipFilesMatchTheCollectionOutput(): void
    {
        $zips = $this->build(array(2, 4, 1.5), array($this->createHyperion()));

        $storage = fn(string $folder) : string => $this->readEntry($zips['hyperion'], $folder.'/'.self::HYPERION_CARGO_PATH);

        $this->assertStringContainsString('14000', $storage('specialty-hyperion_x2'));
        $this->assertStringContainsString('28000', $storage('specialty-hyperion_x4'));
        $this->assertStringContainsString('10500', $storage('specialty-hyperion_x1.5'));

        $this->assertStringContainsString(
            'accfactors',
            $this->readEntry($zips['hyperion'], 'specialty-hyperion_x2/'.self::HYPERION_SHIP_PATH)
        );
    }

    public function testImagesAreIncludedOnlyForTheOwnSpecialtyAndOnlyWhenTheyExist(): void
    {
        $unknown = new SpecialtyShip('no-such-ship', 'No Such Ship', 'ship_par_l_expeditionary_02_a_macro');

        $zips = $this->build(
            array(2, 4),
            array($this->createHyperion(), $this->createSpecialtyResult($unknown, 'expeditionary_02'), $this->createTransport())
        );

        $images = array_values(array_filter(
            $this->listEntries($zips['hyperion']),
            static fn(string $entry) : bool => str_starts_with($entry, 'fomod/images/')
        ));

        $this->assertSame(
            array(
                'fomod/images/specialty-hyperion-x2.jpg',
                'fomod/images/specialty-hyperion-x4.jpg'
            ),
            $images
        );

        $this->assertSame(
            array(),
            array_filter(
                $this->listEntries($zips['no-such-ship']),
                static fn(string $entry) : bool => str_starts_with($entry, 'fomod/images/')
            )
        );
    }

    public function testMissingFilesForOneMultiplierOmitsItsOption(): void
    {
        // The multiplier 4 is offered by the writer, but no files exist for it.
        $zips = $this->build(array(2, 4), array($this->createHyperion()), array(4));

        $dom = $this->loadXML($this->readEntry($zips['hyperion'], 'fomod/ModuleConfig.xml'));
        $step = $dom->getElementsByTagName('installStep')->item(0);

        $this->assertSame(
            array('Increase cargo by x2'),
            array_map(static fn(DOMElement $p): string => $p->getAttribute('name'), $this->getPlugins($step))
        );
    }

    public function testGroupingNeverYieldsAnEmptyBucket(): void
    {
        $this->build(array(2, 4), array($this->createHyperion(), $this->createNomad()));

        $groups = FileCollection::getSpecialtyInstancesByID();

        $this->assertSame(array('hyperion', 'nomad'), array_keys($groups));
        $this->assertArrayNotHasKey('astrid', $groups);

        foreach($groups as $id => $collections) {
            $this->assertNotEmpty($collections);

            foreach($collections as $collection) {
                $this->assertSame($id, $collection->getSpecialtyID());
            }
        }
    }

    public function testFomodIdentityCarriesTheSpecialtyValues(): void
    {
        $this->build(array(2), array($this->createHyperion()));

        $writer = new SpecialtyFomodWriter(
            FileCollection::getSpecialtyInstancesByID()['hyperion'],
            array(2),
            FolderInfo::factory($this->outputFolder()),
            $this->createDataFolders()
        );

        $identity = $writer->getIdentity();

        $this->assertSame($this->outputFolder().'/cargo-size-fomod-hyperion-v'.ModInfo::getVersion().'.zip', $this->normalizePath($identity->zipPath));
        $this->assertSame('cargo-size-specialty-hyperion', $identity->extensionFolderName);
        $this->assertSame('cargo-size-specialty-hyperion', $identity->contentID);
        $this->assertSame('cargo-size-specialty-hyperion', $writer->getExtensionFolderName());
        $this->assertSame('Cargo Sizes - Hyperion', $writer->getName()->getInvariant());
        $this->assertSame('Increases the cargo size of the Hyperion.', $writer->getDescription()->getInvariant());
        $this->assertStringNotContainsString('x 2', $writer->getName()->getInvariant());
        $this->assertStringNotContainsString('x 2', $writer->getDescription()->getInvariant());
    }

    public function testExtensionFolderIsBuiltFromTheModPrefix(): void
    {
        $this->assertSame('cargo-size-specialty-hyperion', SpecialtyFomodWriter::getExtensionFolderFor('hyperion'));
        $this->assertSame(
            CargoSizeExtractor::MOD_PREFIX.'-specialty-astrid',
            SpecialtyFomodWriter::getExtensionFolderFor('astrid')
        );
    }

    public function testSpecialtyWithoutCollectionsProducesNoZip(): void
    {
        $multipliers = array(2, 4);

        $this->collect($multipliers, array($this->createTransport()));
        $this->assertSame(array(), FileCollection::getSpecialtyInstancesByID());

        $extractor = $this->createExtractor();
        $this->setProperty($extractor, 'multipliers', $multipliers);

        $folder = FolderInfo::factory($this->outputFolder());
        $folder->create();

        $this->runQuietly(function() use ($extractor, $folder) : void {
            (new ReflectionClass(CargoSizeExtractor::class))
                ->getMethod('writeFomodFiles')
                ->invoke($extractor, $folder);
        });

        $this->assertFileExists($this->outputFolder().'/cargo-size-fomod-v'.ModInfo::getVersion().'.zip');
        $this->assertSame(array(), (array)glob($this->outputFolder().'/cargo-size-fomod-*-v*.zip'));
    }

    public function testSpecialtyFomodCombinesWithMainFomodCategoryAndAioWithoutPathCollisions(): void
    {
        $multipliers = array(2, 4);
        $results = array($this->createHyperion(), $this->createTransport());

        $zips = $this->build($multipliers, $results);

        // The main FOMOD and the AIO ZIP are written from the same collections.
        $this->runQuietly(function() use ($multipliers) : void {
            (new FomodWriter($multipliers, FolderInfo::factory($this->outputFolder()), $this->createDataFolders()))->write();
        });

        $mainZip = $this->outputFolder().'/cargo-size-fomod-v'.ModInfo::getVersion().'.zip';
        $this->assertFileExists($mainZip);

        $aioEntries = $this->buildAioEntries($multipliers, $results);

        $specialty = $this->describeFomod($zips['hyperion']);
        $main = $this->describeFomod($mainZip);

        // No two installers share an extension folder.
        $this->assertSame(array('cargo-size-specialty-hyperion'), $specialty['folders']);
        $this->assertSame(array('cargo-size-fomod'), $main['folders']);
        $this->assertSame(array('cargo-size-aio-2x', 'cargo-size-aio-4x'), $aioEntries['folders']);

        // The main FOMOD's specialty step is the one intentional overlap.
        $this->assertNotEmpty($specialty['paths']);
        $this->assertSame($specialty['paths'], $main['specialtyPaths']);

        $this->assertSame(array(), array_intersect($specialty['paths'], $main['categoryPaths']));
        $this->assertSame(array(), array_intersect($specialty['paths'], $aioEntries['paths']));

        // Destination paths never collide, as the folders differ.
        $destinations = array_merge(
            $this->prefixPaths('cargo-size-specialty-hyperion', $specialty['paths']),
            $this->prefixPaths('cargo-size-fomod', $main['categoryPaths']),
            $this->prefixPaths('cargo-size-fomod', $main['specialtyPaths']),
            $this->prefixPaths('cargo-size-aio-2x', $aioEntries['paths'])
        );

        $this->assertSame(
            count($destinations),
            count(array_unique($destinations)),
            'Destination paths must be unique across installers.'
        );
    }

    // region: Helpers

    private function normalizePath(string $path) : string
    {
        return str_replace('\\', '/', $path);
    }

    private function outputFolder() : string
    {
        return $this->tempFolder.'/output';
    }

    /**
     * Writes the specialty FOMOD of every specialty that has collections.
     *
     * @param array<int,int|float> $multipliers
     * @param ShipResult[] $results
     * @param array<int,int|float> $skipMultipliers Multipliers for which no files are written,
     *        while the writer is still offered the full list of multipliers.
     * @return array<string,string> ZIP paths by specialty ID.
     */
    private function build(array $multipliers, array $results, array $skipMultipliers = array()) : array
    {
        $this->collect($multipliers, $results, $skipMultipliers);

        $folder = FolderInfo::factory($this->outputFolder());
        $folder->create();

        $zips = array();

        $this->runQuietly(function() use ($multipliers, $folder, &$zips) : void {
            foreach(FileCollection::getSpecialtyInstancesByID() as $specialtyID => $collections) {
                $writer = new SpecialtyFomodWriter($collections, $multipliers, $folder, $this->createDataFolders());
                $writer->write();
                $zips[$specialtyID] = $writer->getIdentity()->zipPath;
            }
        });

        return $zips;
    }

    /**
     * @param array<int,int|float> $multipliers
     * @param ShipResult[] $results
     * @param array<int,int|float> $skipMultipliers
     */
    private function collect(array $multipliers, array $results, array $skipMultipliers = array()) : void
    {
        FileCollection::reset();

        $extractor = $this->createExtractor();
        $baseFolder = FolderInfo::factory($this->tempFolder.'/build-'.uniqid());
        $baseFolder->create();

        $this->setProperty($extractor, 'results', $results);
        $this->setProperty($extractor, 'multipliers', $multipliers);

        $method = (new ReflectionClass(CargoSizeExtractor::class))->getMethod('writeFilesForMultiplier');

        $this->runQuietly(function() use ($method, $extractor, $baseFolder, $multipliers, $skipMultipliers) : void {
            foreach($multipliers as $multiplier) {
                if(!in_array($multiplier, $skipMultipliers, true)) {
                    $method->invoke($extractor, $baseFolder, $multiplier);
                }
            }
        });
    }

    /**
     * Writes the AIO ZIPs and reports their extension folders and the
     * relative file paths they contain.
     *
     * @param array<int,int|float> $multipliers
     * @param ShipResult[] $results
     * @return array{folders:string[],paths:string[]}
     */
    private function buildAioEntries(array $multipliers, array $results) : array
    {
        $extractor = $this->createExtractor();
        $baseFolder = FolderInfo::factory($this->tempFolder.'/aio-'.uniqid());
        $baseFolder->create();

        $this->setProperty($extractor, 'results', $results);
        $this->setProperty($extractor, 'multipliers', $multipliers);

        $reflection = new ReflectionClass(CargoSizeExtractor::class);

        $this->runQuietly(function() use ($reflection, $extractor, $baseFolder, $multipliers) : void {
            foreach($multipliers as $multiplier) {
                $reflection->getMethod('writeFilesForMultiplier')->invoke($extractor, $baseFolder, $multiplier);
            }

            $reflection->getMethod('writeZIPFiles')->invoke($extractor, $baseFolder);
        });

        $folders = array();
        $paths = array();

        foreach((array)glob($baseFolder->getPath().'/cargo-size-aio-*.zip') as $zipPath)
        {
            foreach($this->listEntries($zipPath) as $entry) {
                $parts = explode('/', $entry, 2);
                $folders[$parts[0]] = $parts[0];

                if($parts[1] !== 'content.xml' && $parts[1] !== '_readme.txt') {
                    $paths[$parts[1]] = $parts[1];
                }
            }
        }

        sort($folders);
        sort($paths);

        return array('folders' => $folders, 'paths' => $paths);
    }

    /**
     * Resolves what a FOMOD installs: its extension folders and the relative
     * paths of the files installed by the options, split into the
     * category options and the specialty options.
     *
     * @return array{folders:string[],paths:string[],categoryPaths:string[],specialtyPaths:string[]}
     */
    private function describeFomod(string $zipPath) : array
    {
        $dom = $this->loadXML($this->readEntry($zipPath, 'fomod/ModuleConfig.xml'));
        $entries = $this->listEntries($zipPath);

        $folders = array();
        $category = array();
        $specialty = array();

        foreach($dom->getElementsByTagName('folder') as $folder)
        {
            $source = $folder->getAttribute('source');
            $folders[$folder->getAttribute('destination')] = $folder->getAttribute('destination');

            foreach($entries as $entry) {
                if(!str_starts_with($entry, $source.'/')) {
                    continue;
                }

                $relative = substr($entry, strlen($source) + 1);

                if(str_starts_with($source, 'specialty-')) {
                    $specialty[$relative] = $relative;
                } else {
                    $category[$relative] = $relative;
                }
            }
        }

        $required = array();
        foreach($dom->getElementsByTagName('file') as $file) {
            $required[] = explode('/', $file->getAttribute('source'))[0];
        }

        $folders = array_values(array_unique(array_merge(array_values($folders), $required)));

        sort($folders);
        sort($category);
        sort($specialty);

        return array(
            'folders' => $folders,
            'paths' => $specialty,
            'categoryPaths' => $category,
            'specialtyPaths' => $specialty
        );
    }

    /**
     * @param string[] $paths
     * @return string[]
     */
    private function prefixPaths(string $folder, array $paths) : array
    {
        return array_map(static fn(string $path) : string => $folder.'/'.$path, $paths);
    }

    private function runQuietly(callable $callback) : void
    {
        ob_start();

        try {
            $callback();
        } finally {
            ob_end_clean();
        }
    }

    private function loadXML(string $xml) : DOMDocument
    {
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'The XML must be well-formed.');

        return $dom;
    }

    /**
     * @return DOMElement[]
     */
    private function getPlugins(DOMElement $step) : array
    {
        $plugins = array();
        foreach($step->getElementsByTagName('plugin') as $plugin) {
            $plugins[] = $plugin;
        }

        return $plugins;
    }

    /**
     * @return string[]
     */
    private function listEntries(string $zipPath) : array
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $entries = array();
        for($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = (string)$zip->getNameIndex($i);
        }

        $zip->close();
        sort($entries);

        return $entries;
    }

    private function readEntry(string $zipPath, string $entry) : string
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $content = $zip->getFromName($entry);
        $zip->close();

        $this->assertIsString($content, 'Missing ZIP entry: '.$entry);

        return $content;
    }

    private function deleteTree(string $path) : void
    {
        if(is_file($path)) {
            @unlink($path);
            return;
        }

        foreach((array)glob($path.'/*') as $child) {
            $this->deleteTree($child);
        }

        @rmdir($path);
    }

    /**
     * @return SpecialtyShip[]
     */
    private function getSpecialties() : array
    {
        return ShipTypeConfig::createFromFile(__DIR__.'/../files/ship-types/specialty-two.json')->getSpecialtyShips();
    }

    private function createHyperion() : ShipResult
    {
        return $this->createSpecialtyResult($this->getSpecialties()[0], 'expeditionary_01', 7000);
    }

    private function createNomad() : ShipResult
    {
        return $this->createSpecialtyResult($this->getSpecialties()[1], 'expeditionary_02', 9000);
    }

    private function createSpecialtyResult(SpecialtyShip $specialty, string $family, int $cargo = 7000) : ShipResult
    {
        $base = 'assets/units/size_l/macros/';

        return new ShipResult(
            $specialty->getLabel(),
            CargoSizeExtractor::SHIP_TYPE_SPECIALTY,
            $this->createShipFile('ship_par_l_'.$family.'_a_macro', $base.'ship_par_l_'.$family.'_a_macro.xml'),
            $this->createCargoFile('storage_par_l_'.$family.'_a_macro', $base.'storage_par_l_'.$family.'_a_macro.xml', $cargo),
            $specialty
        );
    }

    private function createTransport() : ShipResult
    {
        return new ShipResult(
            'Container Ship',
            CargoSizeExtractor::SHIP_TYPE_TRANSPORT,
            $this->createShipFile('ship_arg_l_trans_container_01_a_macro', self::TRANSPORT_SHIP_PATH),
            $this->createCargoFile('storage_arg_l_trans_container_01_a_macro', self::TRANSPORT_CARGO_PATH, 5000)
        );
    }

    private function createShipFile(string $macro, string $path) : ShipXMLFile
    {
        $file = $this->createStub(ShipXMLFile::class);
        $file->method('getMacroName')->willReturn($macro);
        $file->method('getFileName')->willReturn($macro.'.xml');
        $file->method('getRelativePath')->willReturn($path);
        $file->method('getSize')->willReturn('l');
        $file->method('getMass')->willReturn(1000.0);
        $file->method('getAccelerationFactors')->willReturn(new EmptyAccelerationFactors());

        return $file;
    }

    private function createCargoFile(string $macro, string $path, int $cargo) : CargoXMLFile
    {
        $file = $this->createStub(CargoXMLFile::class);
        $file->method('getMacroName')->willReturn($macro);
        $file->method('getFileName')->willReturn($macro.'.xml');
        $file->method('getRelativePath')->willReturn($path);
        $file->method('getCargoValue')->willReturn($cargo);
        $file->method('getCargoType')->willReturn('solid');

        return $file;
    }

    private function createExtractor() : CargoSizeExtractor
    {
        $extractor = $this->getMockBuilder(CargoSizeExtractor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array())
            ->getMock();

        $this->setProperty($extractor, 'gameVersion', '9.0');
        $this->setProperty($extractor, 'dataFolders', $this->createDataFolders());

        return $extractor;
    }

    private function createDataFolders() : DataFolders
    {
        $folder = $this->createStub(DataFolder::class);
        $folder->method('isExtension')->willReturn(true);
        $folder->method('getID')->willReturn('ego_dlc_test');
        $folder->method('getLabel')->willReturn('Test DLC');

        $folders = $this->createStub(DataFolders::class);
        $folders->method('getAll')->willReturn(array($folder));

        return $folders;
    }

    private function setProperty(CargoSizeExtractor $extractor, string $name, mixed $value) : void
    {
        (new ReflectionClass(CargoSizeExtractor::class))->getProperty($name)->setValue($extractor, $value);
    }

    // endregion
}
