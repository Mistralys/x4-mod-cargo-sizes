<?php
/**
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod;

/**
 * Process exit codes shared by all build commands
 * (`build`, `build:baseline`, `build:parity`).
 *
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */
class ExitCodes
{
    /**
     * The command succeeded (build completed, or parity confirmed).
     */
    public const int OK = 0;

    /**
     * The command ran but failed: the build failed, or the parity
     * comparison found differences.
     */
    public const int FAILED = 1;

    /**
     * The command could not run (invalid input, missing baseline, I/O error).
     */
    public const int ERROR = 2;
}
