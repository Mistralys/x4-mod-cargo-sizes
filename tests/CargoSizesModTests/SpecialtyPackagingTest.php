<?php
/**
 * Tests the routing of specialty ships into standalone and AIO ZIP
 * archives, inspecting the archives that are actually written.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper\FolderInfo;
use AppUtils\ZIPHelper;
use DOMDocument;
use Misc\Mods\CargoSizesMod\FOMOD\FileCollection;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\Build\BuildConfig;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\ContentXMLRenderer;
use Mistralys\X4\Mods\CargoSizesMod\ModInfo;
use Mistralys\X4\Mods\CargoSizesMod\References\BBCodeReference;
use Mistralys\X4\Mods\CargoSizesMod\References\MarkdownReference;
use Mistralys\X4\Mods\CargoSizesMod\References\ReleaseNotesGenerator;
use Mistralys\X4\Mods\CargoSizesMod\ShipResult;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\Translation;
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

    public function testEverySpecialtyHasOneStandaloneZipPerMultiplier(): void
    {
        $zips = $this->build(array(2, 4, 1.5), array($this->createHyperion(), $this->createTransport()));

        foreach(array(2, 4, 1.5) as $multiplier)
        {
            $key = 'specialty-hyperion-'.$multiplier.'x';
            $root = 'cargo-size-'.$key;

            $this->assertArrayHasKey($key, $zips);

            $entries = $this->listEntries($zips[$key]);

            $this->assertContains($root.'/_readme.txt', $entries);
            $this->assertContains($root.'/content.xml', $entries);
            $this->assertContains($root.'/'.self::HYPERION_CARGO_PATH, $entries);
            $this->assertContains($root.'/'.self::HYPERION_SHIP_PATH, $entries);
            $this->assertCount(4, $entries, 'Only the ship\'s own storage and flight files are allowed.');
        }

        $this->assertNotSame($zips['specialty-hyperion-2x'], $zips['specialty-hyperion-4x']);
    }

    public function testSpecialtyContentXMLIsValidAndResolvesTemplates(): void
    {
        $zips = $this->build(array(2), array($this->createHyperion()));

        $xml = $this->readEntry($zips['specialty-hyperion-2x'], 'cargo-size-specialty-hyperion-2x/content.xml');

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'content.xml must be well-formed.');

        $content = $dom->documentElement;
        $this->assertSame('cargo-size-specialty-hyperion-2x', $content->getAttribute('id'));
        $this->assertSame('Cargo Sizes x 2 - Hyperion', $content->getAttribute('name'));
        $this->assertSame('Increases the cargo size of the Hyperion by x 2', $content->getAttribute('description'));
        $this->assertSame('91', $content->getAttribute('priority'));

        $dependencies = $dom->getElementsByTagName('dependency');
        $this->assertSame(1, $dependencies->length);
        $this->assertSame('true', $dependencies->item(0)->getAttribute('optional'));
        $this->assertSame('ego_dlc_test', $dependencies->item(0)->getAttribute('id'));
        $this->assertSame('Test DLC', $dependencies->item(0)->getAttribute('name'));
    }

    public function testContentXMLEscapesSpecialCharactersInLabels(): void
    {
        $label = 'Ship "A" & <B>';

        $xml = (new ContentXMLRenderer(
            'test-id',
            new Translation(Translation::TYPE_NAME_SPECIALTY, array($label, 2)),
            new Translation(Translation::TYPE_DESCR_SPECIALTY, array($label, 2)),
            $this->createDataFolders()
        ))->render();

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $this->assertSame('Cargo Sizes x 2 - '.$label, $dom->documentElement->getAttribute('name'));
    }

    public function testCargoAndFractionalMultipliersUseTheExistingCeiling(): void
    {
        $zips = $this->build(array(2, 4, 1.5), array($this->createHyperion()));

        $storage = fn(string $key) : string => $this->readEntry(
            $zips[$key],
            'cargo-size-'.$key.'/'.self::HYPERION_CARGO_PATH
        );

        $this->assertStringContainsString('14000', $storage('specialty-hyperion-2x'));
        $this->assertStringContainsString('28000', $storage('specialty-hyperion-4x'));
        $this->assertStringContainsString('10500', $storage('specialty-hyperion-1.5x'));

        $this->assertSame(10502, $this->createHyperion(7001)->calculateCargoValue(1.5));

        $flight = $this->readEntry(
            $zips['specialty-hyperion-2x'],
            'cargo-size-specialty-hyperion-2x/'.self::HYPERION_SHIP_PATH
        );
        $this->assertStringContainsString('accfactors', $flight);
    }

    public function testAioContainsSpecialtyOnceAndCategoriesDoNot(): void
    {
        $zips = $this->build(array(2), array($this->createHyperion(), $this->createTransport()));

        $aio = $this->listEntries($zips['aio-2x']);
        $this->assertSame(1, $this->countEntry($aio, 'cargo-size-aio-2x/'.self::HYPERION_CARGO_PATH));
        $this->assertSame(1, $this->countEntry($aio, 'cargo-size-aio-2x/'.self::HYPERION_SHIP_PATH));
        $this->assertSame(1, $this->countEntry($aio, 'cargo-size-aio-2x/'.self::TRANSPORT_CARGO_PATH));

        $aioStorage = $this->readEntry($zips['aio-2x'], 'cargo-size-aio-2x/'.self::HYPERION_CARGO_PATH);
        $this->assertStringContainsString('14000', $aioStorage);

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

        $this->assertArrayNotHasKey('specialty-hyperion-2x', $without);
    }

    public function testReferencesShowSpecialtyHeading(): void
    {
        $extractor = $this->createExtractor();
        $this->setProperty($extractor, 'results', array($this->createHyperion(), $this->createTransport()));

        $categorized = $this->invoke($extractor, 'getResultsCategorized');

        $this->assertArrayHasKey('Specialty ship: Hyperion (L)', $categorized);
        $this->assertArrayHasKey('Transport ships L', $categorized);
    }

    public function testReferencesContainSpecialtyHeadingAndShipRow(): void
    {
        $extractor = $this->createExtractor();
        $this->setProperty($extractor, 'results', array($this->createHyperion(), $this->createTransport()));
        $categorized = $this->invoke($extractor, 'getResultsCategorized');

        $markdown = (new MarkdownReference(array(2), $categorized))->generate();
        $this->assertStringContainsString('### Specialty ship: Hyperion (L)', $markdown);
        $this->assertStringContainsString('- _Hyperion_: 7,000 m3 > **14,000 m3**', $markdown);

        $bbcode = (new BBCodeReference(array(2), $categorized))->generate();
        $this->assertStringContainsString('[size=2][b]Specialty ship: Hyperion (L)[/b][/size]', $bbcode);
        $this->assertStringContainsString('[*] [i]Hyperion[/i]: 7,000 m3 > [b]14,000 m3[/b]', $bbcode);
    }

    public function testReleaseNotesFooterDescribesSpecialtyZips(): void
    {
        $with = $this->formatFooter(array($this->createHyperion(), $this->createTransport()));

        $this->assertStringContainsString('Specialty ZIPs', $with);
        $this->assertStringContainsString('Hyperion', $with);
        $this->assertStringContainsString('AIO', $with);

        $this->assertStringNotContainsString('Specialty ZIPs', $this->formatFooter(array($this->createTransport())));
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

    private function readEntry(string $zipPath, string $entry): string
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $content = $zip->getFromName($entry);
        $zip->close();

        $this->assertIsString($content, 'Missing ZIP entry: '.$entry);

        return $content;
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
