<?php
/**
 * Tests the FOMOD install steps and file collections generated for
 * specialty ships: one exclusive step per ship, collision-free IDs,
 * step numbering, escaping and conflict-free file selection.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper\FolderInfo;
use AppUtils\ZIPHelper;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\FOMOD\FomodWriter;
use Mistralys\X4\Mods\CargoSizesMod\FOMOD\StepPluginImage;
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
class SpecialtyFomodTest extends TestCase
{
    private string $tempFolder;

    protected function setUp(): void
    {
        $this->tempFolder = sys_get_temp_dir().'/specialty-fomod-'.uniqid();
        mkdir($this->tempFolder, 0777, true);

        FileCollection::reset();
    }

    protected function tearDown(): void
    {
        FileCollection::reset();

        foreach((array)glob($this->tempFolder.'/*') as $file) {
            @unlink($file);
        }

        @rmdir($this->tempFolder);
    }

    public function testSpecialtyStepHasUnchangedAndOneOptionPerMultiplier(): void
    {
        $dom = $this->buildConfig(array(2, 4, 1.5), array($this->createHyperion()));

        $steps = $this->getSteps($dom);
        $step = $this->findStep($steps, 'Hyperion');
        $this->assertNotNull($step);

        $groups = $step->getElementsByTagName('group');
        $this->assertSame(1, $groups->length);
        $this->assertSame('SelectExactlyOne', $groups->item(0)->getAttribute('type'));

        $plugins = $this->getPlugins($step);
        $this->assertSame(
            array('Unchanged', 'Increase cargo by x2', 'Increase cargo by x4', 'Increase cargo by x1.5'),
            array_map(static fn(DOMElement $p): string => $p->getAttribute('name'), $plugins)
        );

        $unchanged = $plugins[0];
        $this->assertSame(0, $unchanged->getElementsByTagName('files')->length);
        $this->assertSame('Do not change this ship.', $unchanged->getElementsByTagName('description')->item(0)->textContent);
        $this->assertSame('Recommended', $unchanged->getElementsByTagName('type')->item(0)->getAttribute('name'));

        foreach(array_slice($plugins, 1) as $plugin) {
            $this->assertSame(1, $plugin->getElementsByTagName('folder')->length);
            $this->assertSame('cargo-size-fomod', $plugin->getElementsByTagName('folder')->item(0)->getAttribute('destination'));
            // x1.5 has no image file, so the image tag is conditional here;
            // image tags are covered by the dedicated image tests.
        }

        $this->assertSame('specialty-hyperion_x1.5', $plugins[3]->getElementsByTagName('folder')->item(0)->getAttribute('source'));
    }

    public function testCollectionIDsOfFractionalAndWholeMultipliersDiffer(): void
    {
        $category15 = FileCollection::create('trans', 'l', 1.5);
        $category15Whole = FileCollection::create('trans', 'l', 15);

        $this->assertNotSame($category15->getID(), $category15Whole->getID());
        $this->assertNotSame($category15, $category15Whole);

        $specialty = $this->getSpecialties()[0];
        $this->assertNotSame(
            FileCollection::createSpecialty($specialty, 'l', 1.5)->getID(),
            FileCollection::createSpecialty($specialty, 'l', 15)->getID()
        );

        $this->assertNotSame(
            FileCollection::createSpecialty($specialty, 'l', 1.5)->getInputFolderName(),
            FileCollection::createSpecialty($specialty, 'l', 15)->getInputFolderName()
        );
    }

    public function testCategoryFolderNamesAreUnchanged(): void
    {
        $this->assertSame('transport_l_x2', FileCollection::create(CargoSizeExtractor::SHIP_TYPE_TRANSPORT, 'l', 2)->getInputFolderName());
        $this->assertSame('transport_l_x1.5', FileCollection::create(CargoSizeExtractor::SHIP_TYPE_TRANSPORT, 'l', 1.5)->getInputFolderName());
    }

    public function testStepNumberingCountsCategoryAndSpecialtySteps(): void
    {
        $dom = $this->buildConfig(array(2), array($this->createTransport(), $this->createHyperion(), $this->createNomad()));

        $names = array_map(static fn(DOMElement $s): string => $s->getAttribute('name'), $this->getSteps($dom));

        $this->assertSame(
            array('Transport ships L (1/3)', 'Hyperion (2/3)', 'Nomad (3/3)'),
            $names
        );
    }

    public function testSpecialtyImageFileNames(): void
    {
        $this->assertSame('specialty-hyperion.jpg', StepPluginImage::forSpecialty('hyperion', null)->getFileName());
        $this->assertSame('specialty-hyperion-x4.jpg', StepPluginImage::forSpecialty('hyperion', 4)->getFileName());
        $this->assertSame('specialty-hyperion-x1.5.jpg', StepPluginImage::forSpecialty('hyperion', 1.5)->getFileName());
        $this->assertSame('fomod/images/specialty-hyperion-x2.jpg', StepPluginImage::forSpecialty('hyperion', 2)->getZIPPath());
    }

    public function testCategoryImageFileNamesAreUnchanged(): void
    {
        $this->assertSame('l-carrier.jpg', (new StepPluginImage('carrier', 'l', null))->getFileName());
        $this->assertSame('l-carrier-x2.jpg', (new StepPluginImage('carrier', 'l', 2))->getFileName());
    }

    public function testHyperionOptionsReferenceExistingPlaceholderImages(): void
    {
        $multipliers = array(2, 4, 6, 8, 10);
        $dom = $this->buildConfig($multipliers, array($this->createHyperion()));
        $plugins = $this->getPlugins($this->findStep($this->getSteps($dom), 'Hyperion'));

        $this->assertCount(count($multipliers) + 1, $plugins);

        $expected = array('specialty-hyperion.jpg');
        foreach($multipliers as $multiplier) {
            $expected[] = 'specialty-hyperion-x'.$multiplier.'.jpg';
        }

        foreach($plugins as $index => $plugin) {
            $images = $plugin->getElementsByTagName('image');
            $this->assertSame(1, $images->length);
            $this->assertSame('fomod/images/'.$expected[$index], $images->item(0)->getAttribute('path'));
            $this->assertFileExists(__DIR__.'/../../docs/fomod/'.$expected[$index]);
        }
    }

    public function testOptionWithoutImageFileHasNoImageTag(): void
    {
        $dom = $this->buildConfig(array(2), array($this->createNomad()));
        $step = $this->findStep($this->getSteps($dom), 'Nomad');

        $this->assertNotNull($step);
        $this->assertSame(0, $step->getElementsByTagName('image')->length);
    }

    public function testMissingImagesAreSkippedInTheZIP(): void
    {
        $writer = new FomodWriter(array(2), FolderInfo::factory($this->tempFolder), $this->createDataFolders());
        $reflection = new ReflectionClass(FomodWriter::class);

        $zipFile = $this->tempFolder.'/images.zip';
        $reflection->getProperty('zip')->setValue($writer, new ZIPHelper($zipFile));
        $reflection->getProperty('images')->setValue($writer, array(
            StepPluginImage::forSpecialty('hyperion', null),
            StepPluginImage::forSpecialty('hyperion', 2),
            StepPluginImage::forSpecialty('no-such-ship', null),
            StepPluginImage::forSpecialty('no-such-ship', 2),
        ));

        $reflection->getMethod('writeImages')->invoke($writer);
        $reflection->getProperty('zip')->getValue($writer)->save();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipFile));
        $this->assertNotFalse($zip->locateName('fomod/images/specialty-hyperion.jpg'));
        $this->assertNotFalse($zip->locateName('fomod/images/specialty-hyperion-x2.jpg'));
        $this->assertFalse($zip->locateName('fomod/images/specialty-no-such-ship.jpg'));
        $this->assertFalse($zip->locateName('fomod/images/specialty-no-such-ship-x2.jpg'));
        $zip->close();
    }

    public function testCategoryStepsAreUnchangedBySpecialties(): void
    {
        $without = $this->buildConfig(array(2, 4), array($this->createTransport()));
        $with = $this->buildConfig(array(2, 4), array($this->createTransport(), $this->createHyperion()));

        $categoryWithout = $this->getSteps($without)[0];
        $categoryWith = $this->getSteps($with)[0];

        $this->assertSame('Transport ships L (1/1)', $categoryWithout->getAttribute('name'));
        $this->assertSame('Transport ships L (1/2)', $categoryWith->getAttribute('name'));

        $this->assertSame(
            $this->describePlugins($categoryWithout),
            $this->describePlugins($categoryWith)
        );

        $this->assertStringNotContainsString('specialty', (string)$categoryWith->ownerDocument->saveXML($categoryWith));
    }

    public function testTwoSpecialtiesYieldIndependentSteps(): void
    {
        $dom = $this->buildConfig(array(2, 4), array($this->createHyperion(), $this->createNomad()));

        $steps = $this->getSteps($dom);
        $this->assertSame(array('Hyperion (1/2)', 'Nomad (2/2)'), array_map(static fn(DOMElement $s): string => $s->getAttribute('name'), $steps));

        $hyperion = $this->describePlugins($steps[0]);
        $nomad = $this->describePlugins($steps[1]);

        $this->assertStringContainsString('specialty-hyperion_x2', implode(' ', $hyperion));
        $this->assertStringNotContainsString('nomad', implode(' ', $hyperion));
        $this->assertStringContainsString('specialty-nomad_x4', implode(' ', $nomad));
        $this->assertStringNotContainsString('hyperion', implode(' ', $nomad));
    }

    public function testNoStepIsGeneratedForAbsentSpecialty(): void
    {
        $dom = $this->buildConfig(array(2), array($this->createTransport()));

        $this->assertNull($this->findStep($this->getSteps($dom), 'Hyperion'));
        $this->assertCount(1, $this->getSteps($dom));
    }

    public function testRepeatedCreateSpecialtyReturnsSameInstance(): void
    {
        $specialty = $this->getSpecialties()[0];

        $first = FileCollection::createSpecialty($specialty, 'l', 2);

        $this->assertSame($first, FileCollection::createSpecialty($specialty, 'l', 2));
        $this->assertNotSame($first, FileCollection::createSpecialty($specialty, 'l', 4));
        $this->assertNotSame($first, FileCollection::createSpecialty($this->getSpecialties()[1], 'l', 2));
        $this->assertCount(3, FileCollection::getSpecialtyInstances());
    }

    public function testSpecialtyWithoutFilesForOneMultiplierHasNoOptionForIt(): void
    {
        $specialty = $this->getSpecialties()[0];
        $results = array($this->createSpecialtyResult($specialty, 'expeditionary_01'));

        $dom = $this->buildConfig(array(2, 4), $results, array(4));

        $step = $this->findStep($this->getSteps($dom), 'Hyperion');
        $this->assertNotNull($step);

        $this->assertSame(
            array('Unchanged', 'Increase cargo by x2'),
            array_map(static fn(DOMElement $p): string => $p->getAttribute('name'), $this->getPlugins($step))
        );
    }

    public function testSpecialtyWithoutAnyFilesHasNoStep(): void
    {
        $results = array($this->createSpecialtyResult($this->getSpecialties()[0], 'expeditionary_01'));

        $dom = $this->buildConfig(array(2, 4), $results, array(2, 4));

        $this->assertNull($this->findStep($this->getSteps($dom), 'Hyperion'));
    }

    public function testDynamicLabelsAreEscapedAndConfigIsValidXML(): void
    {
        $specialty = new SpecialtyShip('odd-ship', 'Ship "A" & <B>', 'ship_par_l_expeditionary_01_a_macro');

        $dom = $this->buildConfig(array(2), array($this->createHyperion($specialty)));

        $step = $this->getSteps($dom)[0];
        $this->assertSame('Ship "A" & <B> (1/1)', $step->getAttribute('name'));

        $plugins = $this->getPlugins($step);
        $this->assertStringContainsString(
            'Increases the cargo size of the Ship "A" & <B> by x2.',
            $plugins[1]->getElementsByTagName('description')->item(0)->textContent
        );
    }

    public function testMainFomodSpecialtyOptionsStillInstallIntoCargoSizeFomod(): void
    {
        $dom = $this->buildConfig(
            array(2, 4),
            array($this->createTransport(), $this->createHyperion(), $this->createNomad())
        );

        $steps = $this->getSteps($dom);
        $this->assertSame(
            array('Transport ships L (1/3)', 'Hyperion (2/3)', 'Nomad (3/3)'),
            array_map(static fn(DOMElement $s): string => $s->getAttribute('name'), $steps)
        );

        foreach($steps as $step) {
            foreach($step->getElementsByTagName('folder') as $folder) {
                $this->assertSame('cargo-size-fomod', $folder->getAttribute('destination'));
            }
        }
    }

    public function testMainFomodModuleConfigIsUnchangedByTheBaseExtraction(): void
    {
        $dom = $this->buildConfig(
            array(2, 4, 1.5),
            array($this->createTransport(), $this->createHyperion(), $this->createNomad())
        );

        $this->assertSame(
            $this->normalizeConfigXML((string)file_get_contents(__DIR__.'/../files/fomod/main-moduleconfig.expected.xml')),
            $this->normalizeConfigXML((string)$dom->saveXML())
        );
    }

    /**
     * Canonicalizes a ModuleConfig, ignoring insignificant whitespace
     * and the random "Example: ..." sentences of the option descriptions.
     */
    private function normalizeConfigXML(string $xml): string
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $this->assertTrue($dom->loadXML($xml));

        foreach((new DOMXPath($dom))->query('//text()') as $text) {
            $value = (string)preg_replace('/\s*Example:.*$/s', '', (string)$text->nodeValue);
            $text->nodeValue = trim($value);
        }

        return (string)$dom->C14N();
    }

    public function testEverySelectionCombinationResolvesWithoutConflicts(): void
    {
        $dom = $this->buildConfig(
            array(2, 4, 1.5),
            array($this->createTransport(), $this->createHyperion(), $this->createNomad())
        );

        $filesBySource = $this->collectFilesBySourceFolder();

        // Category steps must contain no specialty files.
        $steps = $this->getSteps($dom);
        foreach($this->getPlugins($steps[0]) as $plugin) {
            foreach($plugin->getElementsByTagName('folder') as $folder) {
                foreach($filesBySource[$folder->getAttribute('source')] as $path) {
                    $this->assertStringNotContainsString('expeditionary', $path);
                }
            }
        }

        // Each specialty option installs only its own ship's two files.
        foreach(array(1 => 'expeditionary_01', 2 => 'expeditionary_02') as $index => $macroPart) {
            foreach($this->getPlugins($steps[$index]) as $plugin) {
                foreach($plugin->getElementsByTagName('folder') as $folder) {
                    $paths = $filesBySource[$folder->getAttribute('source')];
                    $this->assertCount(2, $paths);
                    foreach($paths as $path) {
                        $this->assertStringContainsString($macroPart, $path);
                    }
                }
            }
        }

        // Simulate every combination of one option per step.
        $options = array();
        foreach($steps as $step) {
            $stepOptions = array();
            foreach($this->getPlugins($step) as $plugin) {
                $paths = array();
                foreach($plugin->getElementsByTagName('folder') as $folder) {
                    foreach($filesBySource[$folder->getAttribute('source')] as $path) {
                        $paths[] = $folder->getAttribute('destination').'/'.$path;
                    }
                }
                $stepOptions[] = $paths;
            }
            $options[] = $stepOptions;
        }

        $combinations = array(array());
        foreach($options as $stepOptions) {
            $next = array();
            foreach($combinations as $combination) {
                foreach($stepOptions as $paths) {
                    $next[] = array_merge($combination, $paths);
                }
            }
            $combinations = $next;
        }

        $this->assertNotEmpty($combinations);
        foreach($combinations as $paths) {
            $this->assertSame($paths, array_values(array_unique($paths)), 'Duplicate destination path in a selection.');
        }
    }

    // region: Helpers

    /**
     * @param array<int,int|float> $multipliers
     * @param ShipResult[] $results
     * @param array<int,int|float> $skipMultipliers Multipliers for which no build folder is written
     *        (`writeFilesForMultiplier` is skipped), while `FomodWriter` still receives the full
     *        `$multipliers` list. This simulates multipliers whose output is missing.
     */
    private function buildConfig(array $multipliers, array $results, array $skipMultipliers = array()): DOMDocument
    {
        FileCollection::reset();

        $extractor = $this->createExtractor();
        $baseFolder = FolderInfo::factory($this->tempFolder.'/build-'.uniqid());
        $baseFolder->create();

        $this->setProperty($extractor, 'results', $results);
        $this->setProperty($extractor, 'multipliers', $multipliers);

        ob_start();

        try {
            $method = (new ReflectionClass(CargoSizeExtractor::class))->getMethod('writeFilesForMultiplier');
            foreach($multipliers as $multiplier) {
                if(in_array($multiplier, $skipMultipliers, true)) {
                    continue;
                }

                $method->invoke($extractor, $baseFolder, $multiplier);
            }

            $writer = new FomodWriter($multipliers, $baseFolder, $this->createDataFolders());
            $xml = (new ReflectionClass(FomodWriter::class))->getMethod('generateConfigXML')->invoke($writer);
        } finally {
            ob_end_clean();
        }

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'ModuleConfig.xml must be well-formed.');

        return $dom;
    }

    /**
     * @return DOMElement[]
     */
    private function getSteps(DOMDocument $dom): array
    {
        $steps = array();
        foreach((new DOMXPath($dom))->query('//installStep') as $node) {
            if($node instanceof DOMElement) {
                $steps[] = $node;
            }
        }

        return $steps;
    }

    /**
     * @param DOMElement[] $steps
     */
    private function findStep(array $steps, string $label): ?DOMElement
    {
        foreach($steps as $step) {
            if(str_starts_with($step->getAttribute('name'), $label.' (')) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @return DOMElement[]
     */
    private function getPlugins(DOMElement $step): array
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
    private function describePlugins(DOMElement $step): array
    {
        $result = array();
        foreach($this->getPlugins($step) as $plugin) {
            $result[] = $plugin->getAttribute('name').'|'.$plugin->ownerDocument->saveXML($plugin);
        }

        return $result;
    }

    /**
     * Writes all collections into a ZIP and returns, per source folder,
     * the file paths that the folder installs.
     *
     * @return array<string,string[]>
     */
    private function collectFilesBySourceFolder(): array
    {
        $zipPath = $this->tempFolder.'/fomod.zip';
        $zip = new ZIPHelper($zipPath);

        ob_start();

        try {
            foreach(array_merge(FileCollection::getInstances(), FileCollection::getSpecialtyInstances()) as $collection) {
                $collection->writeFiles($zip);
            }
        } finally {
            ob_end_clean();
        }

        $zip->save();

        $archive = new ZipArchive();
        $this->assertTrue($archive->open($zipPath) === true);

        $result = array();
        for($i = 0; $i < $archive->numFiles; $i++) {
            $name = (string)$archive->getNameIndex($i);
            $slash = strpos($name, '/');
            $result[substr($name, 0, $slash)][] = substr($name, $slash + 1);
        }

        $archive->close();

        return $result;
    }

    /**
     * @return SpecialtyShip[]
     */
    private function getSpecialties(): array
    {
        return ShipTypeConfig::createFromFile(__DIR__.'/../files/ship-types/specialty-two.json')->getSpecialtyShips();
    }

    private function createExtractor(): CargoSizeExtractor
    {
        $extractor = $this->getMockBuilder(CargoSizeExtractor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array())
            ->getMock();

        $this->setProperty($extractor, 'gameVersion', '9.0');
        $this->setProperty($extractor, 'dataFolders', $this->createDataFolders());

        return $extractor;
    }

    private function createDataFolders(): DataFolders
    {
        $folder = $this->createStub(DataFolder::class);
        $folder->method('isExtension')->willReturn(true);
        $folder->method('getID')->willReturn('ego_dlc_test');
        $folder->method('getLabel')->willReturn('Test DLC');

        $folders = $this->createStub(DataFolders::class);
        $folders->method('getAll')->willReturn(array($folder));

        return $folders;
    }

    private function createHyperion(?SpecialtyShip $specialty = null): ShipResult
    {
        return $this->createSpecialtyResult($specialty ?? $this->getSpecialties()[0], 'expeditionary_01');
    }

    private function createNomad(): ShipResult
    {
        return $this->createSpecialtyResult($this->getSpecialties()[1], 'expeditionary_02');
    }

    private function createSpecialtyResult(SpecialtyShip $specialty, string $family): ShipResult
    {
        return new ShipResult(
            $specialty->getLabel(),
            CargoSizeExtractor::SHIP_TYPE_SPECIALTY,
            $this->createShipFile('ship_par_l_'.$family.'_a_macro', 'assets/units/size_l/macros/ship_par_l_'.$family.'_a_macro.xml'),
            $this->createCargoFile('storage_par_l_'.$family.'_a_macro', 'assets/units/size_l/macros/storage_par_l_'.$family.'_a_macro.xml', 7000),
            $specialty
        );
    }

    private function createTransport(): ShipResult
    {
        return new ShipResult(
            'Container Ship',
            CargoSizeExtractor::SHIP_TYPE_TRANSPORT,
            $this->createShipFile('ship_arg_l_trans_container_01_a_macro', 'assets/units/size_l/macros/ship_arg_l_trans_container_01_a_macro.xml'),
            $this->createCargoFile('storage_arg_l_trans_container_01_a_macro', 'assets/units/size_l/macros/storage_arg_l_trans_container_01_a_macro.xml', 5000)
        );
    }

    private function createShipFile(string $macro, string $path): ShipXMLFile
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

    private function createCargoFile(string $macro, string $path, int $cargo): CargoXMLFile
    {
        $file = $this->createStub(CargoXMLFile::class);
        $file->method('getMacroName')->willReturn($macro);
        $file->method('getFileName')->willReturn($macro.'.xml');
        $file->method('getRelativePath')->willReturn($path);
        $file->method('getCargoValue')->willReturn($cargo);
        $file->method('getCargoType')->willReturn('solid');

        return $file;
    }

    private function setProperty(CargoSizeExtractor $extractor, string $name, mixed $value): void
    {
        (new ReflectionClass(CargoSizeExtractor::class))->getProperty($name)->setValue($extractor, $value);
    }

    // endregion
}
