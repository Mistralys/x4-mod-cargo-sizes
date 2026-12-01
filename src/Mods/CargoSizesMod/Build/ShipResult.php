<?php
/**
 * @package X4 Cargo Sizes Mod
 * @subpackage Extractor
 */

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod;

use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\Mods\CargoSizesMod\XML\CargoXMLFile;

/**
 * @package X4 Cargo Sizes Mod
 * @subpackage Extractor
 */
class ShipResult
{
    private string $shipType;
    private string $shipLabel;
    private ShipXMLFile $shipXMLFile;
    private CargoXMLFile $cargoXMLFile;
    private ?SpecialtyShip $specialty;

    /**
     * @param string $shipLabel
     * @param string $shipType Role key from {@see CargoSizeExtractor::SHIP_TYPES}, or
     *                         {@see CargoSizeExtractor::SHIP_TYPE_SPECIALTY} for a specialty ship.
     * @param ShipXMLFile $xmlFile
     * @param CargoXMLFile $cargoXMLFile
     * @param SpecialtyShip|null $specialty The specialty definition if this is an individually selectable ship.
     */
    public function __construct(
        string $shipLabel,
        string $shipType,
        ShipXMLFile $xmlFile,
        CargoXMLFile $cargoXMLFile,
        ?SpecialtyShip $specialty = null
    )
    {
        if($specialty !== null) {
            // A specialty is never carried under a category role.
            $shipType = CargoSizeExtractor::SHIP_TYPE_SPECIALTY;
        }

        $this->shipLabel = $shipLabel;
        $this->shipType = $shipType;
        $this->shipXMLFile = $xmlFile;
        $this->cargoXMLFile = $cargoXMLFile;
        $this->specialty = $specialty;
    }

    /**
     * @return string|null The specialty ID, or null for an ordinary category ship.
     */
    public function getSpecialtyID() : ?string
    {
        return $this->specialty?->getID();
    }

    public function isSpecialty() : bool
    {
        return $this->specialty !== null;
    }

    public function getSpecialty() : ?SpecialtyShip
    {
        return $this->specialty;
    }

    public function getShipXMLFile(): ShipXMLFile
    {
        return $this->shipXMLFile;
    }

    public function getCargoXMLFile(): CargoXMLFile
    {
        return $this->cargoXMLFile;
    }

    public function getDataFolder() : DataFolder
    {
        return $this->shipXMLFile->getDataFolder();
    }

    public function getCargoFileName(): string
    {
        return $this->cargoXMLFile->getFileName();
    }

    public function getShipFileName(): string
    {
        return $this->shipXMLFile->getFileName();
    }

    public function getCargoValue(): int
    {
        return $this->cargoXMLFile->getCargoValue();
    }

    public function getShipType(): string
    {
        return $this->shipType;
    }

    public function getCargoType(): string
    {
        return $this->cargoXMLFile->getCargoType();
    }

    public function getSize(): string
    {
        return $this->shipXMLFile->getSize();
    }

    public function getShipLabel(): string
    {
        return $this->shipLabel;
    }

    public function getTypeLabel() : string
    {
        if($this->specialty !== null) {
            return $this->specialty->getLabel();
        }

        return CargoSizeExtractor::SHIP_TYPES[$this->getShipType()]['label'] ?? 'Unknown';
    }

    public function calculateCargoValue(float|int $multiplier) : int
    {
        return (int)ceil($this->getCargoValue() * $multiplier);
    }
}
