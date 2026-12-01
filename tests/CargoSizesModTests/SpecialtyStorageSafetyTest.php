<?php
/**
 * Tests for the specialty storage exclusivity validation.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper;
use AppUtils\FileHelper\FolderInfo;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\Build\BuildConfig;
use Mistralys\X4\Mods\CargoSizesMod\Build\SpecialtyStorageValidator;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeException;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\Output\DiagnosticsLogger;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\SpecialtyShip;
use Mistralys\X4\Mods\CargoSizesMod\XML\CargoXMLFile;
use DOMDocument;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[AllowMockObjectsWithoutExpectations]
class SpecialtyStorageSafetyTest extends TestCase
{
    private const string HYPERION = 'ship_par_l_expeditionary_01_a_macro';
    private const string HYPERION_STORAGE = 'storage_par_l_expeditionary_01_a_macro';

    /**
     * @var string[]
     */
    private array $tempFolders = array();

    protected function tearDown(): void
    {
        foreach($this->tempFolders as $folder) {
            FileHelper::deleteTree($folder);
        }
    }

    public function testUniqueStorageSucceeds(): void
    {
        $validator = $this->createValidator(array(
            self::HYPERION,
            'ship_arg_l_expeditionary_01_a_macro'
        ));

        $validator->validate();

        $this->assertSame(array(), $validator->getWarnings());
        $this->assertSame(array(), $validator->getOwnedAliases());
    }

    public function testAbsentSpecialtyIsSkipped(): void
    {
        $validator = $this->createValidator(array('ship_arg_l_expeditionary_01_a_macro'));

        $validator->validate();

        $this->assertSame(array(), $validator->getOwnedAliases());
    }

    public function testUnsupportedRoleShipSharingStorageFails(): void
    {
        $validator = $this->createValidator(array(self::HYPERION, 'ship_xxx_l_unsupported_01_a_macro'));

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('[hyperion]', $message);
        $this->assertStringContainsString(self::HYPERION, $message);
        $this->assertStringContainsString('ship_xxx_l_unsupported_01_a_macro', $message);
        $this->assertStringContainsString(self::HYPERION_STORAGE, $message);
    }

    public function testSecondStorageConnectionOnOtherShipIsDetected(): void
    {
        $validator = $this->createValidator(array(self::HYPERION, 'ship_xxx_l_secondconn_01_a_macro'));

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('ship_xxx_l_secondconn_01_a_macro', $message);
        $this->assertStringContainsString(self::HYPERION_STORAGE, $message);
    }

    public function testSpecialtyWithSeveralStorageConnectionsFailsAsAmbiguous(): void
    {
        $validator = $this->createValidator(
            array('ship_par_l_twostorage_01_a_macro'),
            array(),
            array(new SpecialtyShip('twostorage', 'Two storage', 'ship_par_l_twostorage_01_a_macro'))
        );

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('[twostorage]', $message);
        $this->assertStringContainsString('ambiguous', $message);
    }

    public function testSpecialtyWithMissingStorageFails(): void
    {
        $validator = $this->createValidator(
            array('ship_par_l_noconn_01_a_macro'),
            array(),
            array(new SpecialtyShip('noconn', 'No connection', 'ship_par_l_noconn_01_a_macro'))
        );

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('[noconn]', $message);
        $this->assertStringContainsString('no storage connection', $message);
    }

    public function testShipReachingSpecialtyStorageThroughTransitiveStorageAliasFails(): void
    {
        $validator = $this->createValidator(
            array(self::HYPERION, 'ship_xxx_l_viaalias_01_a_macro'),
            $this->createStorageAliases() + array(
                'storage_xxx_alias_01_macro' => 'storage_xxx_alias_02_macro',
                'storage_xxx_alias_02_macro' => self::HYPERION_STORAGE
            )
        );

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('ship_xxx_l_viaalias_01_a_macro', $message);
        $this->assertStringContainsString(self::HYPERION_STORAGE, $message);
    }

    public function testStorageMacroAliasingSpecialtyStorageFails(): void
    {
        $validator = $this->createValidator(
            array(self::HYPERION),
            $this->createStorageAliases() + array('storage_xxx_clone_macro' => self::HYPERION_STORAGE)
        );

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('storage_xxx_clone_macro', $message);
        $this->assertStringContainsString(self::HYPERION_STORAGE, $message);
    }

    public function testTransitiveStorageAliasChainFails(): void
    {
        $validator = $this->createValidator(
            array(self::HYPERION),
            $this->createStorageAliases() + array(
                'storage_xxx_a_macro' => 'storage_xxx_b_macro',
                'storage_xxx_b_macro' => self::HYPERION_STORAGE
            )
        );

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('storage_xxx_a_macro', $message);
        $this->assertStringContainsString('storage_xxx_b_macro', $message);
    }

    public function testAliasOfSpecialtyIsOwnedAndDoesNotFail(): void
    {
        $validator = $this->createValidator(array(
            self::HYPERION,
            'ship_par_l_expeditionary_01_b_macro',
            'ship_par_l_expeditionary_01_c_macro'
        ));

        $validator->validate();

        $aliases = array_column($validator->getOwnedAliases(), 'alias');
        sort($aliases);

        $this->assertSame(
            array('ship_par_l_expeditionary_01_b_macro', 'ship_par_l_expeditionary_01_c_macro'),
            $aliases
        );
        $this->assertSame('hyperion', $validator->getOwnedAliases()[0]['specialtyID']);
        $this->assertSame(array(), $validator->getWarnings());
    }

    public function testTwoSpecialtiesSharingStorageFailNamingBothIDs(): void
    {
        $validator = $this->createValidator(
            array(self::HYPERION, 'ship_xxx_l_unsupported_01_a_macro'),
            null,
            array(
                new SpecialtyShip('hyperion', 'Hyperion', self::HYPERION),
                new SpecialtyShip('twin', 'Twin', 'ship_xxx_l_unsupported_01_a_macro')
            )
        );

        $message = $this->getFailure($validator);

        $this->assertStringContainsString('[hyperion]', $message);
        $this->assertStringContainsString('[twin]', $message);
        $this->assertStringContainsString(self::HYPERION_STORAGE, $message);
    }

    public function testAliasOnlySpecialtyYieldsNoErrorAndNoException(): void
    {
        $validator = $this->createValidator(
            array(self::HYPERION, 'ship_par_l_expeditionary_01_b_macro'),
            null,
            array(new SpecialtyShip('aliasonly', 'Alias only', 'ship_par_l_expeditionary_01_b_macro'))
        );

        $validator->validate();

        $this->assertSame(array(), $validator->getOwnedAliases());
        $this->assertSame(array(), $validator->getWarnings());
    }

    public function testMissingAliasTargetWarnsWithoutFailing(): void
    {
        $validator = $this->createValidator(array(self::HYPERION, 'ship_xxx_l_missingalias_01_a_macro'));

        $validator->validate();

        $this->assertCount(1, $validator->getWarnings());
        $this->assertStringContainsString('ship_xxx_l_missingalias_01_a_macro', $validator->getWarnings()[0]);
        $this->assertStringContainsString('missing', $validator->getWarnings()[0]);
    }

    public function testCyclicAliasWarnsWithoutFailing(): void
    {
        $validator = $this->createValidator(array(
            self::HYPERION,
            'ship_xxx_l_cycle_01_a_macro',
            'ship_xxx_l_cycle_01_b_macro'
        ));

        $validator->validate();

        $warnings = implode("\n", $validator->getWarnings());

        $this->assertStringContainsString('ship_xxx_l_cycle_01_a_macro', $warnings);
        $this->assertStringContainsString('cyclic', $warnings);
    }

    public function testBrokenStorageAliasTargetWarnsWithoutFailing(): void
    {
        $validator = $this->createValidator(
            array(self::HYPERION),
            $this->createStorageAliases() + array('storage_xxx_broken_macro' => 'storage_does_not_exist_macro')
        );

        $validator->validate();

        $this->assertStringContainsString('storage_xxx_broken_macro', implode("\n", $validator->getWarnings()));
    }

    public function testConflictFailsExtractionBeforeBuildOutputIsTouched(): void
    {
        $output = sys_get_temp_dir().'/specialty-storage-'.uniqid();
        $this->tempFolders[] = $output;

        $sentinel = $output.'/v'.str_replace('.', '-', \Mistralys\X4\Mods\CargoSizesMod\ModInfo::getVersion()).'-for-vtest/previous-build.txt';
        FileHelper::saveFile($sentinel, 'previous');

        $extractor = $this->createExtractor($output, array(self::HYPERION, 'ship_xxx_l_unsupported_01_a_macro'));

        try {
            ob_start();
            $extractor->extract(array(2));
            $this->fail('The extraction should have failed.');
        } catch(CargoSizeException $e) {
            $this->assertSame(CargoSizeException::ERROR_SPECIALTY_STORAGE_CONFLICT, $e->getCode());
        } finally {
            ob_end_clean();
        }

        $this->assertFileExists($sentinel);
        $this->assertSame('previous', file_get_contents($sentinel));
    }

    public function testDiagnosticsReportListsOwnedAliasesAndWarnings(): void
    {
        $logger = new DiagnosticsLogger();
        $logger->logOwnedAlias('ship_par_l_expeditionary_01_b_macro', 'hyperion', self::HYPERION);
        $logger->addAliasWarning('Ship alias macro [x] has a missing alias target - ignoring it.');

        $report = $logger->generateReport();

        $this->assertStringContainsString('Specialty alias ownership', $report);
        $this->assertStringContainsString('ship_par_l_expeditionary_01_b_macro is owned by specialty [hyperion]', $report);
        $this->assertStringContainsString('WARNING: Ship alias macro [x]', $report);
    }

    // region: Helpers

    private function getFailure(SpecialtyStorageValidator $validator): string
    {
        try {
            $validator->validate();
        } catch(CargoSizeException $e) {
            $this->assertSame(CargoSizeException::ERROR_SPECIALTY_STORAGE_CONFLICT, $e->getCode());
            return $e->getMessage();
        }

        $this->fail('The validation should have failed.');
    }

    /**
     * @param string[] $macros Fixture ship macros to load.
     * @param array<string,string|null>|null $storageAliases
     * @param SpecialtyShip[]|null $specialties
     */
    private function createValidator(array $macros, ?array $storageAliases = null, ?array $specialties = null): SpecialtyStorageValidator
    {
        return new SpecialtyStorageValidator(
            $this->loadShips($macros),
            $storageAliases ?? $this->createStorageAliases(),
            $specialties ?? $this->createSpecialties()
        );
    }

    /**
     * @return array<string,string|null>
     */
    private function createStorageAliases(): array
    {
        return array(
            self::HYPERION_STORAGE => null,
            'storage_arg_l_expeditionary_01_a_macro' => null,
            'storage_xxx_own_01_macro' => null
        );
    }

    /**
     * @return SpecialtyShip[]
     */
    private function createSpecialties(): array
    {
        return ShipTypeConfig::createFromFile(__DIR__.'/../files/ship-types/specialty-one.json')->getSpecialtyShips();
    }

    /**
     * @param string[] $macros
     * @return ShipXMLFile[]
     */
    private function loadShips(array $macros): array
    {
        $ships = array();

        foreach($macros as $macro) {
            $ships[] = $this->loadShip($macro);
        }

        return $ships;
    }

    /**
     * Loads a fixture as a real ship XML file, without
     * needing the game data folder it normally belongs to.
     */
    private function loadShip(string $macro): ShipXMLFile
    {
        $path = __DIR__.'/../files/specialty-storage/'.$macro.'.xml';
        $this->assertFileExists($path);

        $reflection = new ReflectionClass(ShipXMLFile::class);
        $ship = $reflection->newInstanceWithoutConstructor();

        $dom = new DOMDocument();
        $dom->load($path);

        $parent = $reflection->getParentClass();
        $parent->getProperty('dom')->setValue($ship, $dom);
        $parent->getProperty('xml')->setValue($ship, (string)file_get_contents($path));

        return $ship;
    }

    /**
     * @param string[] $macros
     */
    private function createExtractor(string $outputFolder, array $macros): CargoSizeExtractor
    {
        $reflection = new ReflectionClass(CargoSizeExtractor::class);
        $extractor = $reflection->newInstanceWithoutConstructor();

        $values = array(
            'shipTypeConfig' => ShipTypeConfig::createFromFile(__DIR__.'/../files/ship-types/specialty-one.json'),
            'shipMacros' => $this->loadShips($macros),
            'storageAliases' => $this->createStorageAliases(),
            'cargoMacros' => array(
                self::HYPERION_STORAGE => $this->createStub(CargoXMLFile::class),
                'storage_arg_l_expeditionary_01_a_macro' => $this->createStub(CargoXMLFile::class)
            ),
            'dataFolders' => $this->createStub(DataFolders::class),
            'outputFolder' => FolderInfo::factory($outputFolder),
            'gameVersion' => 'test',
            'buildConfig' => new BuildConfig()
        );

        foreach($values as $name => $value) {
            $reflection->getProperty($name)->setValue($extractor, $value);
        }

        return $extractor;
    }

    // endregion
}
