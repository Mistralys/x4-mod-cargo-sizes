<?php
/**
 * Tests the routing of specialty ships out of all ZIPs (category and
 * AIO) and into their own FOMOD collections, inspecting the archives that are actually written.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper\FolderInfo;
use AppUtils\ZIPHelper;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\Build\BuildConfig;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\ModInfo;
use Mistralys\X4\Mods\CargoSizesMod\References\BBCodeReference;
use Mistralys\X4\Mods\CargoSizesMod\References\MarkdownReference;
use Mistralys\X4\Mods\CargoSizesMod\References\ReleaseNotesGenerator;
use Mistralys\X4\Mods\CargoSizesMod\ShipResult;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\XML\CargoXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\XML\ShipXML\EmptyAccelerationFactors;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ZipArchive;

#[AllowMockObjectsWithoutExpectations]
class SpecialtyPackagingTest extends TestCase
{
    private const string HYPERION_SHIP_PATH = 'assets/units/size_l/macros/ship_par_l_expeditionary_01_a_macro.xml';
    private const string HYPERION_CARGO_PATH = 'assets/units/size_l/macros/storage_par_l_expeditionary_01_a_macro.xml';
    private const string TRANSPORT_SHIP_PATH = 'assets/units/size_l/macros/ship_arg_l_trans_container_01_a_macro.xml';
    private const string TRANSPORT_CARGO_PATH = 'assets/units/size_l/macros/storage_arg_l_trans_container_01_a_macro.xml';

    private string $tempFolder;

    protected function setUp(): void
    {
        $this->tempFolder = sys_get_temp_dir().'/specialty-packaging-'.uniqid();
        mkdir($this->tempFolder, 0777, true);

        FileCollection::reset();
    }

    protected function tearDown(): void
    {
        FileCollection::reset();

        foreach((array)glob($this->tempFolder.'/*/*') as $file) {
            @unlink($file);
        }

        foreach((array)glob($this->tempFolder.'/*') as $file) {
            is_dir($file) ? @rmdir($file) : @unlink($file);
        }

        @rmdir($this->tempFolder);
    }

    public function testNoStandaloneSpecialtyZipIsWritten(): void
    {
        $zips = $this->build(array(2, 4, 1.5), array($this->createHyperion(), $this->createTransport()));

        foreach(array_keys($zips) as $key) {
            $this->assertStringStartsNotWith('specialty-', (string)$key);
        }

        // The specialty ship is still collected for its own FOMOD installer.
        $this->assertCount(3, FileCollection::getSpecialtyInstances());
        $this->assertArrayHasKey('hyperion', FileCollection::getSpecialtyInstancesByID());
    }

    public function testAioExcludesSpecialtyAndCategoriesDoNot(): void
    {
        $zips = $this->build(array(2), array($this->createHyperion(), $this->createTransport()));

        $aio = $this->listEntries($zips['aio-2x']);
        $this->assertSame(0, $this->countEntry($aio, 'cargo-size-aio-2x/'.self::HYPERION_CARGO_PATH));
        $this->assertSame(0, $this->countEntry($aio, 'cargo-size-aio-2x/'.self::HYPERION_SHIP_PATH));
        $this->assertSame(1, $this->countEntry($aio, 'cargo-size-aio-2x/'.self::TRANSPORT_CARGO_PATH));

        $category = $this->listEntries($zips['transport-2x']);
        foreach($category as $entry) {
            $this->assertStringNotContainsString('expeditionary', $entry);
        }

        $this->assertContains('cargo-size-transport-2x/'.self::TRANSPORT_CARGO_PATH, $category);
    }

    public function testFomodCollectionsContainNoSpecialty(): void
    {
        $this->build(array(2, 4), array($this->createHyperion(), $this->createTransport()));

        $zip = new ZIPHelper($this->tempFolder.'/fomod.zip');

        ob_start();

        try {
            foreach(FileCollection::getInstances() as $collection) {
                $this->assertNotSame(CargoSizeExtractor::SHIP_TYPE_SPECIALTY, $collection->getShipType());
                $collection->writeFiles($zip);
            }
        } finally {
            ob_end_clean();
        }

        $zip->save();

        $entries = $this->listEntries($this->tempFolder.'/fomod.zip');
        $this->assertNotEmpty($entries);

        foreach($entries as $entry) {
            $this->assertStringNotContainsString('expeditionary', $entry);
        }
    }

    public function testCategoryOutputIsUnchangedByASpecialty(): void
    {
        $without = $this->build(array(2), array($this->createTransport()));
        $withSpecialty = $this->build(array(2), array($this->createTransport(), $this->createHyperion()));

        $this->assertSame(
            $this->listEntries($without['transport-2x']),
            $this->listEntries($withSpecialty['transport-2x'])
        );

        $this->assertSame(array_keys($without), array_keys($withSpecialty));

        foreach(array_keys($withSpecialty) as $key) {
            $this->assertStringStartsNotWith('specialty-', (string)$key);
        }
    }

    public function testReferencesShowSpecialtyHeading(): void
    {
        $extractor = $this->createExtractor();
        $this->setProperty($extractor, 'results', array($this->createHyperion(), $this->createTransport()));

        $categorized = $this->invoke($extractor, 'getResultsCategorized');

        $this->assertArrayHasKey('Specialty ships', $categorized);
        $this->assertCount(1, $categorized['Specialty ships']);
        $this->assertArrayHasKey('Transport ships L', $categorized);
    }

    public function testReferencesContainSpecialtyHeadingAndShipRow(): void
    {
        $extractor = $this->createExtractor();
        $this->setProperty($extractor, 'results', array($this->createHyperion(), $this->createTransport()));
        $categorized = $this->invoke($extractor, 'getResultsCategorized');

        $markdown = (new MarkdownReference(array(2), $categorized))->generate();
        $this->assertStringContainsString('### Specialty ships', $markdown);
        $this->assertStringContainsString('- _Hyperion_: 7,000 m3 > **14,000 m3**', $markdown);

        $bbcode = (new BBCodeReference(array(2), $categorized))->generate();
        $this->assertStringContainsString('[size=2][b]Specialty ships[/b][/size]', $bbcode);
        $this->assertStringContainsString('[*] [i]Hyperion[/i]: 7,000 m3 > [b]14,000 m3[/b]', $bbcode);
    }

    public function testReleaseNotesFooterDescribesSpecialtyFomods(): void
    {
        $with = $this->formatFooter(array($this->createHyperion(), $this->createTransport()));

        $this->assertStringContainsString('Specialty FOMODs', $with);
        $this->assertStringContainsString('Hyperion', $with);
        $this->assertStringContainsString('AIO', $with);
        $this->assertStringContainsString('except the specialty ships', $with);
        $this->assertStringNotContainsString('Specialty ZIPs', $with);
        $this->assertStringNotContainsString('Standalone ZIP per multiplier', $with);

        $this->assertStringNotContainsString('Specialty FOMODs', $this->formatFooter(array($this->createTransport())));
    }

    // region: Helpers

    /**
     * @param ShipResult[] $results
     */
    private function formatFooter(array $results): string
    {
        $generator = new ReleaseNotesGenerator(
            FolderInfo::factory($this->tempFolder),
            array(2),
            $results,
            new BuildConfig()
        );

        return (string)(new ReflectionClass(ReleaseNotesGenerator::class))
            ->getMethod('formatFooter')
            ->invoke($generator);
    }

    /**
     * Runs the extractor's multiplier and ZIP writing on the given
     * results and returns the written ZIP paths by ZIP key.
     *
     * @param array<int,int|float> $multipliers
     * @param ShipResult[] $results
     * @return array<string,string>
     */
    private function build(array $multipliers, array $results): array
    {
        FileCollection::reset();

        $extractor = $this->createExtractor();
        $baseFolder = FolderInfo::factory($this->tempFolder.'/build-'.uniqid());
        $baseFolder->create();

        $this->setProperty($extractor, 'results', $results);
        $this->setProperty($extractor, 'multipliers', $multipliers);

        ob_start();

        try {
            foreach($multipliers as $multiplier) {
                $this->invoke($extractor, 'writeFilesForMultiplier', $baseFolder, $multiplier);
            }

            $this->invoke($extractor, 'writeZIPFiles', $baseFolder);
        } finally {
            ob_end_clean();
        }

        $zips = array();
        foreach((array)glob($baseFolder->getPath().'/*.zip') as $path) {
            $name = basename($path, '_v'.ModInfo::getVersion().'.zip');
            $zips[substr($name, strlen(CargoSizeExtractor::MOD_PREFIX.'-'))] = $path;
        }

        return $zips;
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

    private function createHyperion(int $cargo = 7000): ShipResult
    {
        $specialty = ShipTypeConfig::createFromFile(__DIR__.'/../files/ship-types/specialty-one.json')
            ->getSpecialtyShips()[0];

        return new ShipResult(
            'Hyperion',
            CargoSizeExtractor::SHIP_TYPE_SPECIALTY,
            $this->createShipFile('ship_par_l_expeditionary_01_a_macro', self::HYPERION_SHIP_PATH),
            $this->createCargoFile('storage_par_l_expeditionary_01_a_macro', self::HYPERION_CARGO_PATH, $cargo),
            $specialty
        );
    }

    private function createTransport(): ShipResult
    {
        return new ShipResult(
            'Container Ship',
            CargoSizeExtractor::SHIP_TYPE_TRANSPORT,
            $this->createShipFile('ship_arg_l_trans_container_01_a_macro', self::TRANSPORT_SHIP_PATH),
            $this->createCargoFile('storage_arg_l_trans_container_01_a_macro', self::TRANSPORT_CARGO_PATH, 5000)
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

    /**
     * @return string[]
     */
    private function listEntries(string $zipPath): array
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

    /**
     * @param string[] $entries
     */
    private function countEntry(array $entries, string $entry): int
    {
        return count(array_keys($entries, $entry, true));
    }

    private function setProperty(CargoSizeExtractor $extractor, string $name, mixed $value): void
    {
        (new ReflectionClass(CargoSizeExtractor::class))->getProperty($name)->setValue($extractor, $value);
    }

    private function invoke(CargoSizeExtractor $extractor, string $method, mixed ...$args): mixed
    {
        return (new ReflectionClass(CargoSizeExtractor::class))->getMethod($method)->invoke($extractor, ...$args);
    }

    // endregion
}
