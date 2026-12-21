<?php

declare(strict_types=1);

namespace GalaxyQuest\Tests\Unit;

use GalaxyQuest\Setup\WorldPopulationSeeder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../lib/WorldPopulationSeeder.php';

final class WorldPopulationSeederTest extends TestCase
{
    public function testConfigurationDefinesEveryFactionEconomyAndTwoSatellites(): void
    {
        $config = WorldPopulationSeeder::loadConfiguration(
            __DIR__ . '/../../config/world_population.json'
        );

        self::assertSame('living-v1', $config['version']);
        self::assertSame(2, $config['satellites_per_faction']);
        foreach (['military', 'trade', 'science', 'pirate', 'ancient'] as $type) {
            self::assertArrayHasKey($type, $config['profiles']);
            self::assertCount(2, $config['profiles'][$type]['satellite_types']);
            foreach ($config['profiles'][$type]['satellite_types'] as $colonyType) {
                self::assertArrayHasKey($colonyType, $config['resources']);
                self::assertArrayHasKey($colonyType, $config['buildings']);
                self::assertArrayHasKey($colonyType, $config['ships']);
                self::assertArrayHasKey($colonyType, $config['goods']);
            }
        }
    }

    public function testPopulationDistributionPreservesAuthoritativeTotal(): void
    {
        $classes = WorldPopulationSeeder::distributePopulation(6501, [
            'colonist' => 62,
            'citizen' => 23,
            'specialist' => 12,
            'elite' => 3,
            'transcendent' => 0,
        ]);

        self::assertSame(6501, array_sum($classes));
        self::assertSame(0, $classes['transcendent']);
        self::assertGreaterThan($classes['citizen'], $classes['colonist']);
        self::assertGreaterThan($classes['specialist'], $classes['citizen']);
    }

    public function testPopulationDistributionRejectsIncompleteWeights(): void
    {
        $this->expectException(InvalidArgumentException::class);
        WorldPopulationSeeder::distributePopulation(100, [
            'colonist' => 90,
            'citizen' => 9,
        ]);
    }
}
