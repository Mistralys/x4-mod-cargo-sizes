<?php
/**
 * Tests for the error code registry of {@see CargoSizeException}.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use Mistralys\X4\Mods\CargoSizesMod\CargoSizeException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Guards against duplicate or out-of-range error codes.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */
class CargoSizeExceptionTest extends TestCase
{
    private const MIN_CODE = 178001;

    /**
     * @return array<string,int>
     */
    private function getErrorCodes() : array
    {
        $codes = array();

        foreach((new ReflectionClass(CargoSizeException::class))->getReflectionConstants() as $constant)
        {
            if($constant->getDeclaringClass()->getName() !== CargoSizeException::class || strpos($constant->getName(), 'ERROR_') !== 0) {
                continue;
            }

            $codes[$constant->getName()] = $constant->getValue();
        }

        return $codes;
    }

    public function testErrorCodesAreInRange() : void
    {
        $codes = $this->getErrorCodes();

        $this->assertNotEmpty($codes);

        foreach($codes as $name => $value)
        {
            $this->assertGreaterThanOrEqual(self::MIN_CODE, $value, $name);
        }
    }

    public function testErrorCodesAreUnique() : void
    {
        $codes = $this->getErrorCodes();

        $this->assertSame(
            array(),
            array_keys(array_filter(array_count_values($codes), static fn(int $count) : bool => $count > 1)),
            'Duplicate error code values found.'
        );
    }
}
