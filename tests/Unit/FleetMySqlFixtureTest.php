<?php

declare(strict_types=1);

namespace GalaxyQuest\Tests\Integration\FleetMySql;

use PDO;
use PHPUnit\Framework\TestCase;

final class FleetMySqlFixtureTest extends TestCase
{
    public function testArrivalFixtureLoadsTraderRouteDependency(): void
    {
        require_once __DIR__ . '/../Integration/fleet_mysql_fixture.php';
        load_fleet_functions();

        $withoutRoutes = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $withRoutes = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([$withoutRoutes, $withRoutes] as $db) {
            $db->sqliteCreateFunction('NOW', static fn(): string => '2026-01-01 00:00:00');
            $db->exec('CREATE TABLE fleets (id INTEGER PRIMARY KEY, arrival_time TEXT)');
        }
        $withRoutes->exec('CREATE TABLE trader_routes (fleet_id INTEGER)');
        $withRoutes->exec("INSERT INTO fleets VALUES (1, '2025-01-01 00:00:00')");
        $withRoutes->exec('INSERT INTO trader_routes VALUES (1)');

        self::assertFalse(fleet_trader_route_table_exists($withoutRoutes));
        self::assertTrue(fleet_trader_route_table_exists($withRoutes));
        process_fleet_arrival_locked($withoutRoutes, 1);
        process_fleet_arrival_locked($withRoutes, 1);
        self::assertSame(1, (int)$withRoutes->query('SELECT COUNT(*) FROM fleets')->fetchColumn());
    }
}
