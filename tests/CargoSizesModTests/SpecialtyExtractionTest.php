<?php
/**
 * Tests for specialty ship discovery and the specialty contract of {@see ShipResult}.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use Mistralys\X4\Mods\CargoSizesMod\CargoSizeException;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\Output\DiagnosticsLogger;
use Mistralys\X4\Mods\CargoSizesMod\ShipResult;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\XML\CargoXMLFile;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[AllowMockObjectsWithoutExpectations]
class SpecialtyExtractionTest extends TestCase
{
    private const string HYPERION = 'ship_par_l_expeditionary_01_a_macro';
    private const string OTHER_EXPEDITIONARY = 'ship_arg_l_expeditionary_01_a_macro';
    private const string CARGO_ID = 'storage_par_l_expeditionary_01_a_macro';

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

    public function testSpecialtyMacroIsRecognizedAndOthersAreNot(): void
    {
        $extractor = $this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json');
        $extractor = $this->withCargo($extractor);

        $this->analyze($extractor, $this->createShipFile(self::HYPERION));
        $this->analyze($extractor, $this->createShipFile(self::OTHER_EXPEDITIONARY));

        $results = $this->getResults($extractor);

        $this->assertCount(1, $results);
        $this->assertSame('hyperion', $results[0]->getSpecialtyID());
        $this->assertTrue($results[0]->isSpecialty());
    }

    public function testSpecialtyOverridesBroadRoleMatch(): void
    {
        $macro = 'ship_arg_l_trans_container_01_a_macro';
        $config = $this->createConfigFile($macro);

        $extractor = $this->withCargo($this->createExtractor($config));
        $this->analyze($extractor, $this->createShipFile($macro));

        $results = $this->getResults($extractor);

        $this->assertCount(1, $results);
        $this->assertSame('hyperion', $results[0]->getSpecialtyID());
        $this->assertSame(CargoSizeExtractor::SHIP_TYPE_SPECIALTY, $results[0]->getShipType());
    }

    public function testNonSpecialtyKeepsCategoryClassification(): void
    {
        $extractor = $this->withCargo($this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json'));
        $this->analyze($extractor, $this->createShipFile('ship_arg_l_trans_container_01_a_macro'));

        $results = $this->getResults($extractor);

        $this->assertCount(1, $results);
        $this->assertNull($results[0]->getSpecialtyID());
        $this->assertFalse($results[0]->isSpecialty());
        $this->assertSame(CargoSizeExtractor::SHIP_TYPE_TRANSPORT, $results[0]->getShipType());
        $this->assertSame('Transport ships', $results[0]->getTypeLabel());
    }

    public function testSpecialtyResultHasNoRoleOnlyFailures(): void
    {
        $result = $this->createSpecialtyResult();

        $this->assertSame('Hyperion', $result->getTypeLabel());
        $this->assertSame(CargoSizeExtractor::SHIP_TYPE_SPECIALTY, $result->getShipType());
        $this->assertSame('Specialty ships', CargoSizeExtractor::getTypeLabel($result->getShipType()));
        $this->assertSame(
            CargoSizeExtractor::SHIP_TYPE_SPECIALTY,
            CargoSizeExtractor::normalizeShipType($result->getShipType())
        );
        $this->assertNotContains(CargoSizeExtractor::SHIP_TYPE_SPECIALTY, array_keys(CargoSizeExtractor::SHIP_TYPES));
    }

    public function testDiagnosticsLoggerHandlesSpecialty(): void
    {
        $logger = new DiagnosticsLogger();
        $logger->logShip($this->createSpecialtyResult(), 1.2, 1.2, 1.0);

        $path = sys_get_temp_dir().'/specialty-diagnostics-'.uniqid().'.txt';
        $this->tempFiles[] = $path;
        $logger->writeToFile($path);

        $report = (string)file_get_contents($path);
        $this->assertStringContainsString('specialty [hyperion]', $report);
        $this->assertStringNotContainsString('Unknown', $report);
    }

    public function testAbsentSpecialtyWarnsAndProducesNoResult(): void
    {
        $extractor = $this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json');
        $this->setProperty($extractor, 'shipMacros', array($this->createShipFile(self::OTHER_EXPEDITIONARY)));

        $output = $this->invoke($extractor, 'checkSpecialtyShips');

        $this->assertStringContainsString('WARNING | Specialty ship [hyperion]', $output);
        $this->assertSame(array(), $this->getResults($extractor));
    }

    public function testPresentSpecialtyWithMissingCargoConnectionFails(): void
    {
        $extractor = $this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json');
        $extractor->method('resolveCargoConnection')->willReturn(null);

        $this->expectException(CargoSizeException::class);
        $this->expectExceptionCode(CargoSizeException::ERROR_SPECIALTY_SHIP_INCOMPLETE);

        $this->analyze($extractor, $this->createShipFile(self::HYPERION));
    }

    public function testPresentSpecialtyWithMissingCargoMacroFails(): void
    {
        $extractor = $this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json');
        $extractor->method('resolveCargoConnection')->willReturn('storage_does_not_exist');

        $this->expectException(CargoSizeException::class);
        $this->expectExceptionCode(CargoSizeException::ERROR_SPECIALTY_SHIP_INCOMPLETE);

        $this->analyze($extractor, $this->createShipFile(self::HYPERION));
    }

    public function testPresentSpecialtyWithEmptyLabelFailsWithLabelReason(): void
    {
        $extractor = $this->withCargo($this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json'));

        try {
            $this->analyze($extractor, $this->createShipFile(self::HYPERION, null, ''));
        } catch (CargoSizeException $e) {
            $this->assertSame(CargoSizeException::ERROR_SPECIALTY_SHIP_INCOMPLETE, $e->getCode());
            $this->assertStringContainsString('no ship label', $e->getMessage());
            $this->assertStringNotContainsString('XML alias', $e->getMessage());
            return;
        }

        $this->fail('The specialty with an empty label must fail the build.');
    }

    public function testOrdinaryShipWithEmptyLabelIsSkipped(): void
    {
        $extractor = $this->withCargo($this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json'));

        $this->analyze($extractor, $this->createShipFile(self::OTHER_EXPEDITIONARY, null, ''));

        $this->assertSame(array(), $this->getResults($extractor));
    }

    public function testAliasOfSpecialtyIsNotEmitted(): void
    {
        $extractor = $this->withCargo($this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json'));

        $alias = $this->createShipFile('ship_par_l_expeditionary_01_b_macro', self::HYPERION);
        $this->analyze($extractor, $alias);

        $this->assertSame(array(), $this->getResults($extractor));
    }

    public function testSpecialtyMacroThatIsAnAliasFailsTheBuild(): void
    {
        $extractor = $this->createExtractor(__DIR__.'/../files/ship-types/specialty-one.json');
        $this->setProperty($extractor, 'shipMacros', array(
            $this->createShipFile(self::HYPERION, 'ship_par_l_expeditionary_01_x_macro')
        ));

        $this->expectException(CargoSizeException::class);
        $this->expectExceptionCode(CargoSizeException::ERROR_SPECIALTY_SHIP_INCOMPLETE);
        $this->expectExceptionMessage('its macro is an XML alias');

        $this->invoke($extractor, 'checkSpecialtyShips');
    }

    // region: Helpers

    private function createSpecialtyResult(): ShipResult
    {
        $specialty = ShipTypeConfig::createFromFile(__DIR__.'/../files/ship-types/specialty-one.json')
            ->getSpecialtyShips()[0];

        return new ShipResult(
            'Hyperion',
            CargoSizeExtractor::SHIP_TYPE_SPECIALTY,
            $this->createShipFile(self::HYPERION),
            $this->createStub(CargoXMLFile::class),
            $specialty
        );
    }

    private function createShipFile(string $macroName, ?string $alias = null, ?string $label = null): ShipXMLFile
    {
        $file = $this->createStub(ShipXMLFile::class);
        $file->method('getMacroName')->willReturn($macroName);
        $file->method('getAliasName')->willReturn($alias);
        $file->method('resolveShipLabel')->willReturn($label ?? 'Label of '.$macroName);
        $file->method('getSize')->willReturn('l');

        return $file;
    }

    private function createConfigFile(string $specialtyMacro): string
    {
        $path = sys_get_temp_dir().'/specialty-config-'.uniqid().'.json';
        $this->tempFiles[] = $path;

        file_put_contents($path, json_encode(array(
            'types' => array(
                'transport' => array(
                    'label' => 'Transport ships',
                    'primaryKeyword' => 'trans',
                    'macroKeywords' => array('trans')
                )
            ),
            'keywordAliases' => new \stdClass(),
            'specialtyShips' => array(
                array('id' => 'hyperion', 'label' => 'Hyperion', 'macro' => $specialtyMacro)
            )
        )));

        return $path;
    }

    /**
     * Creates an extractor (partial mock) without running its constructor,
     * using the specialty config of the given file.
     */
    private function createExtractor(string $configFile): CargoSizeExtractor&MockObject
    {
        $extractor = $this->getMockBuilder(CargoSizeExtractor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('resolveCargoConnection'))
            ->getMock();

        $extractor->method('resolveCargoConnection')->willReturn(self::CARGO_ID);

        $extractor->setShipTypeConfig(ShipTypeConfig::createFromFile($configFile));

        return $extractor;
    }

    private function withCargo(CargoSizeExtractor $extractor): CargoSizeExtractor
    {
        $this->setProperty($extractor, 'cargoMacros', array(
            self::CARGO_ID => $this->createStub(CargoXMLFile::class)
        ));

        return $extractor;
    }

    private function analyze(CargoSizeExtractor $extractor, ShipXMLFile $file): void
    {
        $this->invoke($extractor, 'analyzeShipMacro', $file);
    }

    /**
     * @return ShipResult[]
     */
    private function getResults(CargoSizeExtractor $extractor): array
    {
        $property = (new ReflectionClass(CargoSizeExtractor::class))->getProperty('results');

        return $property->getValue($extractor);
    }

    private function setProperty(CargoSizeExtractor $extractor, string $name, mixed $value): void
    {
        (new ReflectionClass(CargoSizeExtractor::class))->getProperty($name)->setValue($extractor, $value);
    }

    /**
     * Invokes a private method, returning what it printed to the console.
     */
    private function invoke(CargoSizeExtractor $extractor, string $method, mixed ...$args): string
    {
        $reflection = (new ReflectionClass(CargoSizeExtractor::class))->getMethod($method);

        ob_start();

        try {
            $reflection->invoke($extractor, ...$args);
        } finally {
            $output = (string)ob_get_clean();
        }

        return $output;
    }

    // endregion
}
