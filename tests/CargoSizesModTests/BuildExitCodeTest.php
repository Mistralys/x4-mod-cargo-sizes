<?php
/**
 * Tests the mapping of a build result to a process exit code.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use Mistralys\X4\Mods\CargoSizesMod\CargoSizeBuildTools;
use Mistralys\X4\Mods\CargoSizesMod\CargoSizeException;
use Mistralys\X4\Mods\CargoSizesMod\ExitCodes;
use PHPUnit\Framework\TestCase;

class BuildExitCodeTest extends TestCase
{
    public function testSuccessfulBuildExitsWithZero(): void
    {
        $this->assertSame(0, CargoSizeBuildTools::resolveExitCode(true));
    }

    /**
     * A build that failed with an exception makes the build runner
     * return false, which must map to a nonzero code.
     */
    public function testFailedBuildExitsNonZero(): void
    {
        $code = CargoSizeBuildTools::resolveExitCode(false);

        $this->assertNotSame(0, $code);
        $this->assertSame(ExitCodes::FAILED, $code);
    }

    public function testExecuteBuildFailsAndDisplaysErrorOnException(): void
    {
        ob_start();
        $result = CargoSizeBuildTools::executeBuild(static function () : void {
            throw new CargoSizeException(
                'Extraction failed.',
                'Details of the failure.',
                CargoSizeException::ERROR_FILE_WRITE
            );
        });
        $output = (string)ob_get_clean();

        $this->assertFalse($result);
        $this->assertStringContainsString('An exception occurred.', $output);
        $this->assertStringContainsString('Extraction failed.', $output);
        $this->assertSame(ExitCodes::FAILED, CargoSizeBuildTools::resolveExitCode($result));
    }

    public function testExecuteBuildSucceedsWhenNothingIsThrown(): void
    {
        $called = false;

        ob_start();
        $result = CargoSizeBuildTools::executeBuild(static function () use (&$called) : void {
            $called = true;
        });
        $output = (string)ob_get_clean();

        $this->assertTrue($called);
        $this->assertTrue($result);
        $this->assertSame('', $output);
        $this->assertSame(ExitCodes::OK, CargoSizeBuildTools::resolveExitCode($result));
    }

    /**
     * Composer and external callers rely on these literal process
     * exit codes, so their values are part of the build contract.
     */
    public function testExitCodeValuesArePinned(): void
    {
        $this->assertSame(0, ExitCodes::OK);
        $this->assertSame(1, ExitCodes::FAILED);
        $this->assertSame(2, ExitCodes::ERROR);
    }

    /**
     * Only {@see \AppUtils\BaseException} is caught by
     * design; any other throwable must propagate to the caller. Also,
     * `init()` stays outside this seam on purpose.
     */
    public function testExecuteBuildLetsNonBaseExceptionsPropagate(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unexpected non-base failure.');

        ob_start();
        try {
            CargoSizeBuildTools::executeBuild(static function () : void {
                throw new \RuntimeException('Unexpected non-base failure.');
            });
        } finally {
            ob_end_clean();
        }
    }
}
