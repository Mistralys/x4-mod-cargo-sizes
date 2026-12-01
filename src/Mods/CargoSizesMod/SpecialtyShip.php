<?php
/**
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod;

/**
 * A single named ship that can be selected individually,
 * independently of the role-based ship types. Defined in the
 * `specialtyShips` section of `config/ship-types.json`.
 *
 * The ID is an explicit, stable identifier that is never inferred
 * from the label. The macro name is matched exactly, so a specialty
 * never implicitly covers other ships of the same family.
 *
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */
class SpecialtyShip
{
    /**
     * Lowercase alphanumeric segments separated by single hyphens.
     */
    public const string ID_PATTERN = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';

    /**
     * Lowercase alphanumeric segments separated by single underscores.
     */
    public const string MACRO_PATTERN = '/\A[a-z0-9]+(_[a-z0-9]+)*\z/';

    private string $id;
    private string $label;
    private string $macroName;

    /**
     * @param string $id Unique, safe identifier (for example `hyperion`).
     * @param string $label Human-readable name.
     * @param string $macroName Exact ship macro name.
     * @throws CargoSizeException
     */
    public function __construct(string $id, string $label, string $macroName)
    {
        if(preg_match(self::ID_PATTERN, $id) !== 1) {
            throw self::createError(sprintf(
                'Invalid specialty ship ID [%s]: use lowercase letters, digits and single hyphens.',
                $id
            ));
        }

        if(trim($label) === '') {
            throw self::createError(sprintf('Specialty ship [%s] has no label.', $id));
        }

        if(preg_match(self::MACRO_PATTERN, $macroName) !== 1) {
            throw self::createError(sprintf(
                'Specialty ship [%s] has an invalid macro name [%s]: use lowercase letters, digits and underscores.',
                $id,
                $macroName
            ));
        }

        $this->id = $id;
        $this->label = $label;
        $this->macroName = $macroName;
    }

    public function getID() : string
    {
        return $this->id;
    }

    public function getLabel() : string
    {
        return $this->label;
    }

    public function getMacroName() : string
    {
        return $this->macroName;
    }

    /**
     * Whether the given macro name is exactly this ship's macro.
     */
    public function matchesMacro(string $macroName) : bool
    {
        return $this->macroName === $macroName;
    }

    private static function createError(string $message) : CargoSizeException
    {
        return new CargoSizeException(
            $message,
            '',
            CargoSizeException::ERROR_INVALID_CONFIG
        );
    }
}
