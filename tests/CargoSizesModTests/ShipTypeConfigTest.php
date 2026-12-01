<?php
/**
 * Tests for the shared ship type configuration.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use Mistralys\X4\Mods\CargoSizesMod\CargoSizeException;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeExtractor;
use Mistralys\X4\Mods\CargoSizesMod\ShipTypeConfig;
use Mistralys\X4\Mods\CargoSizesMod\SpecialtyShip;
use PHPUnit\Framework\TestCase;

class ShipTypeConfigTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../files/ship-types/';

    protected function tearDown(): void
    {
        ShipTypeConfig::resetInstance();
    }

    public function testResolveTypeStandardKeywords(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertSame('transport', $config->resolveType('ship_arg_l_trans_01_a_macro'));
        $this->assertSame('transport', $config->resolveType('storage_arg_l_storage_01_a_macro'));
        $this->assertSame('mining', $config->resolveType('ship_arg_l_miner_solid_01_a_macro'));
        $this->assertSame('auxiliary', $config->resolveType('ship_arg_m_resupplier_01_a_macro'));
        $this->assertSame('carrier', $config->resolveType('ship_arg_xl_carrier_01_a_macro'));
    }

    public function testResolveTypeKeywordAliases(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertSame('transport', $config->resolveType('ship_pir_l_scavenger_01_a_macro'));
        $this->assertSame('mining', $config->resolveType('ship_xen_l_terraformer_01_a_macro'));
    }

    public function testResolveMacroKeywordStandard(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertSame('trans', $config->resolveMacroKeyword('ship_arg_l_trans_01_a_macro'));
        $this->assertSame('storage', $config->resolveMacroKeyword('ship_arg_l_storage_01_a_macro'));
        $this->assertSame('miner', $config->resolveMacroKeyword('ship_arg_l_miner_solid_01_a_macro'));
        $this->assertSame('resupplier', $config->resolveMacroKeyword('ship_arg_m_resupplier_01_a_macro'));
        $this->assertSame('carrier', $config->resolveMacroKeyword('ship_arg_xl_carrier_01_a_macro'));
    }

    public function testResolveMacroKeywordAliasReturnsPrimaryKeyword(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertSame('trans', $config->resolveMacroKeyword('ship_pir_l_scavenger_01_a_macro'));
        $this->assertSame('miner', $config->resolveMacroKeyword('ship_xen_l_terraformer_01_a_macro'));
    }

    public function testKeywordAliasesAreCheckedBeforeStandardKeywords(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertSame('transport', $config->resolveType('ship_xxx_l_scavenger_miner_01_macro'));
        $this->assertSame('trans', $config->resolveMacroKeyword('ship_xxx_l_scavenger_miner_01_macro'));
    }

    public function testResolveUnknownReturnsNull(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertNull($config->resolveType('ship_arg_s_fighter_01_a_macro'));
        $this->assertNull($config->resolveMacroKeyword('ship_arg_s_fighter_01_a_macro'));
    }

    public function testGetTypes(): void
    {
        $this->assertSame(
            array(
                array('type' => 'transport', 'label' => 'Transport ships'),
                array('type' => 'mining', 'label' => 'Mining ships'),
                array('type' => 'auxiliary', 'label' => 'Auxiliaries'),
                array('type' => 'carrier', 'label' => 'Carriers')
            ),
            ShipTypeConfig::getInstance()->getTypes()
        );
    }

    public function testGetTypeNames(): void
    {
        $this->assertSame(
            array('transport', 'mining', 'auxiliary', 'carrier'),
            ShipTypeConfig::getInstance()->getTypeNames()
        );
    }

    public function testSizesConstant(): void
    {
        $this->assertSame(array('xs', 's', 'm', 'l', 'xl'), ShipTypeConfig::SIZES);
    }

    public function testEveryMacroKeywordHasShipTypesEntry(): void
    {
        $data = json_decode((string)file_get_contents(__DIR__ . '/../../config/ship-types.json'), true);

        foreach($data['types'] as $type => $typeData) {
            foreach($typeData['macroKeywords'] as $keyword) {
                $this->assertArrayHasKey(
                    $keyword,
                    CargoSizeExtractor::SHIP_TYPES,
                    sprintf('Keyword [%s] of type [%s] has no SHIP_TYPES entry.', $keyword, $type)
                );
            }
        }
    }

    public function testInvalidPrimaryKeywordThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessage('invalid-primary-keyword.json');

        ShipTypeConfig::createFromFile(self::FIXTURES.'invalid-primary-keyword.json');
    }

    public function testFixtureKeywordAliasIsResolved(): void
    {
        $config = ShipTypeConfig::createFromFile(self::FIXTURES.'extra-alias.json');

        $this->assertSame('carrier', $config->resolveType('ship_xxx_xl_freighter_01_macro'));
        $this->assertSame('carrier', $config->resolveMacroKeyword('ship_xxx_xl_freighter_01_macro'));
    }

    public function testMissingFileThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessage('does-not-exist.json');

        ShipTypeConfig::createFromFile(self::FIXTURES.'does-not-exist.json');
    }

    public function testMalformedJsonThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessage('malformed.json');

        ShipTypeConfig::createFromFile(self::FIXTURES.'malformed.json');
    }

    public function testInvalidAliasTargetThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessage('invalid-alias-target.json');

        ShipTypeConfig::createFromFile(self::FIXTURES.'invalid-alias-target.json');
    }

    public function testTypeWithoutMacroKeywordsThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessage('no-macro-keywords.json');

        ShipTypeConfig::createFromFile(self::FIXTURES.'no-macro-keywords.json');
    }

    public function testMissingLabelThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessageMatches('/has no label.*missing-label\.json/s');

        ShipTypeConfig::createFromFile(self::FIXTURES.'missing-label.json');
    }

    public function testEmptyTypesThrows(): void
    {
        try {
            ShipTypeConfig::createFromFile(self::FIXTURES.'empty-types.json');
        } catch (CargoSizeException $e) {
            $this->assertSame(CargoSizeException::ERROR_INVALID_CONFIG, $e->getCode());
            $this->assertStringContainsString('no ship types', $e->getMessage());
            $this->assertStringContainsString('empty-types.json', $e->getMessage());
            return;
        }

        $this->fail('An empty "types" section must be rejected.');
    }

    public function testEmptyAliasesIsValid(): void
    {
        $config = ShipTypeConfig::createFromFile(self::FIXTURES.'empty-aliases.json');

        $this->assertSame('transport', $config->resolveType('ship_arg_l_trans_01_a_macro'));
        $this->assertSame('trans', $config->resolveMacroKeyword('ship_arg_l_trans_01_a_macro'));
    }

    public function testNonStringAliasTargetThrows(): void
    {
        $this->expectException(CargoSizeException::class);
        $this->expectExceptionMessage('non-string-alias-target.json');

        ShipTypeConfig::createFromFile(self::FIXTURES.'non-string-alias-target.json');
    }

    /**
     * Pinned contract: keyword matching is case-sensitive. X4 macro names
     * are lowercase, so an uppercase keyword is deliberately not matched.
     */
    public function testKeywordMatchingIsCaseSensitive(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertNull($config->resolveType('ship_arg_l_TRANS_01_a_macro'));
        $this->assertNull($config->resolveMacroKeyword('ship_arg_l_TRANS_01_a_macro'));
    }

    public function testDefaultConfigSpecialtyShips(): void
    {
        $ships = ShipTypeConfig::getInstance()->getSpecialtyShips();

        $ids = array_map(static fn(SpecialtyShip $ship) : string => $ship->getID(), $ships);
        $this->assertSame(array('hyperion', 'astrid'), $ids);

        $this->assertSame('Hyperion', $ships[0]->getLabel());
        $this->assertSame('ship_par_l_expeditionary_01_a_macro', $ships[0]->getMacroName());
        $this->assertSame('Astrid', $ships[1]->getLabel());
        $this->assertSame('ship_gen_m_yacht_01_a_macro', $ships[1]->getMacroName());
    }

    public function testAstridIsASpecialtyAndNotATransport(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertNull($config->resolveType('ship_gen_m_yacht_01_a_macro'));
        $this->assertNull($config->resolveMacroKeyword('ship_gen_m_yacht_01_a_macro'));
    }

    public function testDefaultConfigAddsMixedRoleShipsToTransport(): void
    {
        $config = ShipTypeConfig::getInstance();

        $macros = array(
            'ship_pir_l_scrapper_01_macro',     // Teuta, keyword alias
            'ship_gen_m_tugboat_01_a_macro',    // Manticore, keyword alias
            'ship_arg_m_bomber_02_a_macro'      // Minotaur Raider, macro alias
        );

        foreach($macros as $macro) {
            $this->assertSame('transport', $config->resolveType($macro), $macro);
            $this->assertSame('trans', $config->resolveMacroKeyword($macro), $macro);
        }
    }

    public function testMacroAliasDoesNotCatchOtherBombers(): void
    {
        $config = ShipTypeConfig::getInstance();

        $this->assertNull($config->resolveType('ship_arg_m_bomber_01_a_macro'));
        $this->assertNull($config->resolveType('ship_arg_m_bomber_01_b_macro'));
        $this->assertNull($config->resolveType('ship_tel_m_bomber_01_a_macro'));
        $this->assertNull($config->resolveType('ship_arg_m_bomber_02_b_macro'));
        $this->assertNull($config->resolveMacroKeyword('ship_arg_m_bomber_01_a_macro'));
    }

    public function testMacroAliasIsCheckedBeforeKeywordAliases(): void
    {
        $config = ShipTypeConfig::createFromFile(self::FIXTURES.'macro-alias-valid.json');

        // The "bomber" keyword alias targets mining; the exact macro alias wins.
        $this->assertSame('transport', $config->resolveType('ship_xxx_m_bomber_02_a_macro'));
        $this->assertSame('trans', $config->resolveMacroKeyword('ship_xxx_m_bomber_02_a_macro'));
        $this->assertSame('mining', $config->resolveType('ship_xxx_m_bomber_01_a_macro'));
        $this->assertSame('miner', $config->resolveMacroKeyword('ship_xxx_m_bomber_01_a_macro'));
    }

    public function testEmptyMacroAliasesIsValid(): void
    {
        $config = ShipTypeConfig::createFromFile(self::FIXTURES.'macro-alias-empty.json');

        $this->assertSame('mining', $config->resolveType('ship_xxx_m_bomber_02_a_macro'));
    }

    public function testAbsentMacroAliasesIsValid(): void
    {
        $config = ShipTypeConfig::createFromFile(self::FIXTURES.'empty-aliases.json');

        $this->assertNull($config->resolveType('ship_xxx_m_bomber_02_a_macro'));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function invalidMacroAliasProvider() : array
    {
        return array(
            'undefined target' => array('macro-alias-invalid-target.json', 'targets an undefined ship type'),
            'non-string target' => array('macro-alias-non-string-target.json', 'targets an undefined ship type'),
            'invalid macro name' => array('macro-alias-invalid-macro.json', 'not a valid macro name'),
            'not an object' => array('macro-alias-not-object.json', 'must be an object')
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidMacroAliasProvider')]
    public function testInvalidMacroAliasesThrow(string $fixture, string $reason): void
    {
        try {
            ShipTypeConfig::createFromFile(self::FIXTURES.$fixture);
        } catch (CargoSizeException $e) {
            $this->assertSame(CargoSizeException::ERROR_INVALID_CONFIG, $e->getCode());
            $this->assertStringContainsString($reason, $e->getMessage());
            $this->assertStringContainsString($fixture, $e->getMessage());
            return;
        }

        $this->fail('Invalid macroAliases must be rejected: '.$fixture);
    }

    public function testSpecialtyMacroMatchingIsExact(): void
    {
        $ship = ShipTypeConfig::createFromFile(self::FIXTURES.'specialty-one.json')->getSpecialtyShips()[0];

        $this->assertTrue($ship->matchesMacro('ship_par_l_expeditionary_01_a_macro'));
        $this->assertFalse($ship->matchesMacro('ship_par_l_expeditionary_01_b_macro'));
        $this->assertFalse($ship->matchesMacro('ship_par_l_expeditionary_01_a'));
        $this->assertFalse($ship->matchesMacro('ship_arg_l_expeditionary_01_a_macro'));
    }

    public function testSpecialtyDoesNotChangeTypeApis(): void
    {
        $config = ShipTypeConfig::createFromFile(self::FIXTURES.'specialty-one.json');

        $this->assertSame(array('transport'), $config->getTypeNames());
        $this->assertSame(array(array('type' => 'transport', 'label' => 'Transport ships')), $config->getTypes());
        $this->assertNull($config->resolveType('ship_par_l_expeditionary_01_a_macro'));
        $this->assertNull($config->resolveMacroKeyword('ship_par_l_expeditionary_01_a_macro'));
    }

    public function testTwoSpecialtiesLoadInOrder(): void
    {
        $ships = ShipTypeConfig::createFromFile(self::FIXTURES.'specialty-two.json')->getSpecialtyShips();

        $this->assertCount(2, $ships);
        $this->assertSame('hyperion', $ships[0]->getID());
        $this->assertSame('nomad', $ships[1]->getID());
        $this->assertSame('ship_par_l_expeditionary_02_a_macro', $ships[1]->getMacroName());
    }

    public function testEmptyOrAbsentSpecialtiesYieldEmptyList(): void
    {
        $this->assertSame(array(), ShipTypeConfig::createFromFile(self::FIXTURES.'specialty-empty.json')->getSpecialtyShips());
        $this->assertSame(array(), ShipTypeConfig::createFromFile(self::FIXTURES.'specialty-absent.json')->getSpecialtyShips());
    }

    /**
     * @return array<string,array{0:string,1:string}> Fixture name => expected message fragment.
     */
    public static function invalidSpecialtyProvider(): array
    {
        return array(
            'uppercase ID' => array('specialty-invalid-id-uppercase', 'Invalid specialty ship ID'),
            'unsafe ID' => array('specialty-invalid-id-unsafe', 'Invalid specialty ship ID'),
            'missing ID' => array('specialty-missing-id', 'needs string values'),
            'empty label' => array('specialty-empty-label', 'has no label'),
            'invalid macro' => array('specialty-invalid-macro', 'invalid macro name'),
            'empty macro' => array('specialty-empty-macro', 'invalid macro name'),
            'duplicate ID' => array('specialty-duplicate-id', 'Duplicate specialty ship ID'),
            'duplicate macro' => array('specialty-duplicate-macro', 'share the macro'),
            'role key collision' => array('specialty-role-key-collision', 'collides'),
            'aio collision' => array('specialty-aio-collision', 'collides'),
            'not a list' => array('specialty-not-a-list', 'must be a list'),
            'non-object entry' => array('specialty-non-object-entry', 'must be an object'),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSpecialtyProvider')]
    public function testInvalidSpecialtyThrows(string $fixture, string $fragment): void
    {
        try {
            ShipTypeConfig::createFromFile(self::FIXTURES.$fixture.'.json');
        } catch (CargoSizeException $e) {
            $this->assertSame(CargoSizeException::ERROR_INVALID_CONFIG, $e->getCode());
            $this->assertStringContainsString($fragment, $e->getMessage());
            $this->assertStringContainsString($fixture.'.json', $e->getMessage());
            return;
        }

        $this->fail('Fixture ['.$fixture.'] must be rejected.');
    }

    public function testSpecialtyShipRejectsInvalidValuesDirectly(): void
    {
        $this->expectException(CargoSizeException::class);

        new SpecialtyShip('Bad ID', 'Label', 'ship_macro');
    }
}
