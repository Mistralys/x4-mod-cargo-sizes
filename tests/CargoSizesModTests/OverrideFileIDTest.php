<?php
/**
 * Ensures ships that share a storage macro keep separate flight
 * mechanics files, while their storage override stays a single file.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use AppUtils\FileHelper\FolderInfo;
use Mistralys\X4\Mods\CargoSizesMod\Output\FlightMechanicsOverrideFile;
use Mistralys\X4\Mods\CargoSizesMod\StorageOverrideFile;
use Mistralys\X4\Mods\CargoSizesMod\ShipResult;
use PHPUnit\Framework\TestCase;

class OverrideFileIDTest extends TestCase
{
    public function testFlightFilesOfShipsSharingStorageHaveDifferentIDs(): void
    {
        $argon = $this->createShip('ship_arg_xl_carrier_01_a_macro');
        $split = $this->createShip('ship_spl_xl_carrier_01_a_macro');

        $this->assertNotSame(
            $this->createFlightFile($argon)->getID(),
            $this->createFlightFile($split)->getID()
        );
    }

    public function testFlightFileIDIsStableForTheSameShip(): void
    {
        $ship = $this->createShip('ship_arg_xl_carrier_01_a_macro');

        $this->assertSame(
            $this->createFlightFile($ship)->getID(),
            $this->createFlightFile($ship)->getID()
        );
    }

    public function testStorageFilesOfShipsSharingStorageStayDeduplicated(): void
    {
        $folder = FolderInfo::factory(sys_get_temp_dir());

        $this->assertSame(
            (new StorageOverrideFile($folder, 4, $this->createShip('ship_arg_xl_carrier_01_a_macro')))->getID(),
            (new StorageOverrideFile($folder, 4, $this->createShip('ship_spl_xl_carrier_01_a_macro')))->getID()
        );
    }

    private function createFlightFile(ShipResult $ship): FlightMechanicsOverrideFile
    {
        return new FlightMechanicsOverrideFile(FolderInfo::factory(sys_get_temp_dir()), 4, $ship);
    }

    private function createShip(string $shipFileName): ShipResult
    {
        $ship = $this->createStub(ShipResult::class);
        $ship->method('getShipFileName')->willReturn($shipFileName);
        $ship->method('getCargoFileName')->willReturn('storage_arg_xl_carrier_01_a_macro');
        $ship->method('getCargoValue')->willReturn(19000);
        $ship->method('getShipType')->willReturn('carrier');
        $ship->method('getSize')->willReturn('xl');

        return $ship;
    }
}
