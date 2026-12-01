<?php
/**
 * Tests for {@see CargoSizeExtractor::resolveCargoConnection()}.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper\FileInfo;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CargoConnectionResolutionTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $tempFiles = array();

    protected function tearDown(): void
    {
        foreach($this->tempFiles as $file) {
            @unlink($file);
        }
    }

    public function testFirstStorageRefIsReturned(): void
    {
        $xml = $this->createShip(
            '<connection ref="con_cockpit"><macro ref="cockpit_macro"/></connection>'.
            '<connection ref="con_storage01"><macro ref="storage_first_macro"/></connection>'.
            '<connection ref="con_storage02"><macro ref="storage_second_macro"/></connection>'
        );

        $this->assertSame('storage_first_macro', $this->resolve($xml));
    }

    public function testNoStorageConnectionReturnsNull(): void
    {
        $xml = $this->createShip('<connection ref="con_cockpit"><macro ref="cockpit_macro"/></connection>');

        $this->assertNull($this->resolve($xml));
    }

    public function testStorageConnectionWithoutMacroIsSkipped(): void
    {
        $xml = $this->createShip(
            '<connection ref="con_storage01"/>'.
            '<connection ref="con_storage02"><macro ref="storage_second_macro"/></connection>'
        );

        $this->assertSame('storage_second_macro', $this->resolve($xml));
    }

    public function testOnlyMacroLessStorageConnectionReturnsNull(): void
    {
        $xml = $this->createShip('<connection ref="con_storage01"/>');

        $this->assertNull($this->resolve($xml));
    }

    private function resolve(ShipXMLFile $xml): ?string
    {
        $extractor = $this->getMockBuilder(CargoSizeExtractor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array())
            ->getMock();

        return $extractor->resolveCargoConnection($xml);
    }

    private function createShip(string $connections): ShipXMLFile
    {
        $path = sys_get_temp_dir().'/cargo-connection-'.uniqid().'.xml';
        $this->tempFiles[] = $path;

        file_put_contents(
            $path,
            '<?xml version="1.0" encoding="utf-8"?>'.
            '<macros><macro name="ship_test_m_macro" class="ship_m"><connections>'.
            $connections.
            '</connections></macro></macros>'
        );

        return new ShipXMLFile(FileInfo::factory($path), $this->createStub(DataFolder::class));
    }
}
