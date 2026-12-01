<?php
/**
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod\Build;

use Mistralys\X4\Mods\CargoSizesMod\CargoSizeException;
use Mistralys\X4\Mods\CargoSizesMod\ShipXMLFile;
use Mistralys\X4\Mods\CargoSizesMod\SpecialtyShip;

/**
 * Verifies that every specialty ship that is present in the game data
 * has storage that it owns exclusively.
 *
 * A storage override changes the shared storage macro for every ship that
 * references it, so a specialty can only be selected individually when no
 * other macro resolves to the same storage. The validator examines every
 * discovered ship macro (including roles that are not supported by any
 * category) across all `con_storage*` connections and alias chains.
 *
 * Alias ownership rule: a ship macro whose alias chain resolves to the
 * specialty macro is owned by the specialty. It inherits the overrides in
 * the game anyway, so it is reported ({@see self::getOwnedAliases()}) but
 * never an error, and never emitted separately. Missing or cyclic alias
 * targets only produce a warning ({@see self::getWarnings()}).
 *
 * The validator works on plain data and performs no output, so it can
 * be tested without a full extraction.
 *
 * @package X4 Mods
 * @subpackage Cargo Sizes
 */
class SpecialtyStorageValidator
{
    private const string PROBLEM_MISSING = 'missing';
    private const string PROBLEM_CYCLIC = 'cyclic';

    /**
     * @var ShipXMLFile[]
     */
    private array $ships;

    /**
     * Every known storage macro name, with its alias target (or null).
     *
     * @var array<string,string|null>
     */
    private array $storageAliases;

    /**
     * @var SpecialtyShip[]
     */
    private array $specialties;

    /**
     * @var array<string,string|null>
     */
    private array $shipAliases = array();

    /**
     * @var string[]
     */
    private array $warnings = array();

    /**
     * @var array<int,array{alias:string,specialtyID:string,specialtyMacro:string}>
     */
    private array $ownedAliases = array();

    /**
     * @var string[]
     */
    private array $errors = array();

    /**
     * @var array<string,true>
     */
    private array $reportedPairs = array();

    /**
     * @param ShipXMLFile[] $ships All discovered ship macros, whatever their role.
     * @param array<string,string|null> $storageAliases All discovered storage macro names mapped to their alias target, or null.
     * @param SpecialtyShip[] $specialties
     */
    public function __construct(array $ships, array $storageAliases, array $specialties)
    {
        $this->ships = $ships;
        $this->storageAliases = $storageAliases;
        $this->specialties = $specialties;
    }

    /**
     * Runs the validation. Warnings and owned aliases are available
     * afterwards, also when the validation fails.
     *
     * @throws CargoSizeException Listing every conflict found.
     */
    public function validate() : void
    {
        $this->warnings = array();
        $this->ownedAliases = array();
        $this->errors = array();
        $this->reportedPairs = array();

        $this->indexShipAliases();
        $this->collectAliasWarnings('Ship', $this->shipAliases);
        $this->collectAliasWarnings('Storage', $this->storageAliases);

        foreach($this->specialties as $specialty) {
            $this->validateSpecialty($specialty);
        }

        if(empty($this->errors)) {
            return;
        }

        throw new CargoSizeException(
            'Specialty storage is not exclusive: '.implode(' ', $this->errors),
            '',
            CargoSizeException::ERROR_SPECIALTY_STORAGE_CONFLICT
        );
    }

    /**
     * Alias macros that resolve to a specialty macro and are
     * therefore owned by it.
     *
     * @return array<int,array{alias:string,specialtyID:string,specialtyMacro:string}>
     */
    public function getOwnedAliases() : array
    {
        return $this->ownedAliases;
    }

    /**
     * @return string[]
     */
    public function getWarnings() : array
    {
        return $this->warnings;
    }

    private function indexShipAliases() : void
    {
        $this->shipAliases = array();

        foreach($this->ships as $ship) {
            $this->shipAliases[$ship->getMacroName()] = $ship->getAliasName();
        }
    }

    /**
     * @param string $kind
     * @param array<string,string|null> $aliases
     */
    private function collectAliasWarnings(string $kind, array $aliases) : void
    {
        foreach($aliases as $macro => $alias)
        {
            if($alias === null) {
                continue;
            }

            $problem = self::resolveChain((string)$macro, $aliases)[1];
            if($problem !== null) {
                $this->warnings[] = sprintf(
                    '%s alias macro [%s] has a %s alias target - ignoring it.',
                    $kind,
                    $macro,
                    $problem
                );
            }
        }
    }

    private function validateSpecialty(SpecialtyShip $specialty) : void
    {
        $ship = $this->findShip($specialty->getMacroName());

        // Absent specialties are skipped, and alias-only macros are
        // rejected by the extractor's own check: not a storage concern.
        if($ship === null || $ship->getAliasName() !== null) {
            return;
        }

        $identity = sprintf('Specialty ship [%s] (macro [%s])', $specialty->getID(), $specialty->getMacroName());
        $refs = array_values(array_unique($ship->getStorageMacroRefs()));

        if(count($refs) === 0) {
            $this->errors[] = $identity.' has no storage connection.';
            return;
        }

        if(count($refs) > 1) {
            $this->errors[] = sprintf(
                '%s has several storage connections (ambiguous): [%s].',
                $identity,
                implode('], [', $refs)
            );
            return;
        }

        $storage = self::resolveChain($refs[0], $this->storageAliases)[0];

        $this->checkShips($specialty, $identity, $storage);
        $this->checkStorageAliases($identity, $refs[0], $storage);
    }

    private function checkShips(SpecialtyShip $specialty, string $identity, string $storage) : void
    {
        foreach($this->ships as $other)
        {
            $otherMacro = $other->getMacroName();

            if($otherMacro === $specialty->getMacroName()) {
                continue;
            }

            if($other->getAliasName() !== null) {
                $this->registerShipAlias($specialty, $otherMacro);
                continue;
            }

            foreach($other->getStorageMacroRefs() as $ref)
            {
                if(self::resolveChain($ref, $this->storageAliases)[0] !== $storage) {
                    continue;
                }

                $this->addPairError(
                    sprintf(
                        '%s shares its storage [%s] with ship macro [%s]%s.',
                        $identity,
                        $storage,
                        $otherMacro,
                        $this->describeOtherSpecialty($otherMacro)
                    ),
                    $specialty->getMacroName(),
                    $otherMacro
                );

                break;
            }
        }
    }

    private function registerShipAlias(SpecialtyShip $specialty, string $aliasMacro) : void
    {
        [$terminal, $problem] = self::resolveChain($aliasMacro, $this->shipAliases);

        if($problem !== null || $terminal !== $specialty->getMacroName()) {
            return;
        }

        $this->ownedAliases[] = array(
            'alias' => $aliasMacro,
            'specialtyID' => $specialty->getID(),
            'specialtyMacro' => $specialty->getMacroName()
        );
    }

    private function checkStorageAliases(string $identity, string $ownRef, string $storage) : void
    {
        $own = self::chainMembers($ownRef, $this->storageAliases);

        foreach($this->storageAliases as $macro => $alias)
        {
            $macro = (string)$macro;

            if($alias === null || isset($own[$macro])) {
                continue;
            }

            [$terminal, $problem] = self::resolveChain($macro, $this->storageAliases);

            if($problem === null && $terminal === $storage) {
                $this->errors[] = sprintf(
                    '%s has its storage [%s] shared by storage alias macro [%s].',
                    $identity,
                    $storage,
                    $macro
                );
            }
        }
    }

    private function describeOtherSpecialty(string $macro) : string
    {
        foreach($this->specialties as $specialty) {
            if($specialty->matchesMacro($macro)) {
                return sprintf(' (specialty [%s])', $specialty->getID());
            }
        }

        return '';
    }

    /**
     * Records a ship conflict once per pair of ships, whichever
     * side is examined first.
     */
    private function addPairError(string $message, string $macroA, string $macroB) : void
    {
        $pair = array($macroA, $macroB);
        sort($pair);
        $key = implode('|', $pair);

        if(isset($this->reportedPairs[$key])) {
            return;
        }

        $this->reportedPairs[$key] = true;
        $this->errors[] = $message;
    }

    private function findShip(string $macroName) : ?ShipXMLFile
    {
        foreach($this->ships as $ship) {
            if($ship->getMacroName() === $macroName) {
                return $ship;
            }
        }

        return null;
    }

    /**
     * Follows an alias chain to its end.
     *
     * @param string $name
     * @param array<string,string|null> $aliases Known macros with their alias target.
     * @return array{0:string,1:string|null} The final macro name, and
     *         `missing` or `cyclic` when the chain is broken. A cyclic
     *         chain resolves to the starting name.
     */
    private static function resolveChain(string $name, array $aliases) : array
    {
        $seen = array();
        $current = $name;

        while(true)
        {
            if(isset($seen[$current])) {
                return array($name, self::PROBLEM_CYCLIC);
            }

            $seen[$current] = true;

            if(!array_key_exists($current, $aliases)) {
                // An unknown starting macro is simply terminal; an
                // unknown alias target is a broken chain.
                return array($current, $current === $name ? null : self::PROBLEM_MISSING);
            }

            $next = $aliases[$current];
            if($next === null) {
                return array($current, null);
            }

            $current = $next;
        }
    }

    /**
     * @param string $name
     * @param array<string,string|null> $aliases
     * @return array<string,true> Every macro name visited by the chain.
     */
    private static function chainMembers(string $name, array $aliases) : array
    {
        $members = array();
        $current = $name;

        while($current !== null && !isset($members[$current])) {
            $members[$current] = true;
            $current = $aliases[$current] ?? null;
        }

        return $members;
    }
}
