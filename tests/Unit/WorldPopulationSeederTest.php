<?php

declare(strict_types=1);

namespace GalaxyQuest\Tests\Unit;

use GalaxyQuest\Setup\WorldPopulationSeeder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../lib/WorldPopulationSeeder.php';

final class WorldPopulationSeederTest extends TestCase
{
    public function testConfigurationDefinesEveryFactionEconomyAtGalacticScale(): void
    {
        $config = WorldPopulationSeeder::loadConfiguration(
            __DIR__ . '/../../config/world_population.json'
        );

        self::assertSame('living-v2', $config['version']);
        self::assertSame(14000, $config['target_total_colonies']);
        self::assertGreaterThan(0, $config['active_fleets_per_100_colonies']);
        self::assertGreaterThan(0, $config['trade_routes_per_100_colonies']);
        foreach (['military', 'trade', 'science', 'pirate', 'ancient'] as $type) {
            self::assertArrayHasKey($type, $config['profiles']);
            self::assertNotEmpty($config['profiles'][$type]['satellite_types']);
            foreach ($config['profiles'][$type]['satellite_types'] as $colonyType) {
                self::assertArrayHasKey($colonyType, $config['resources']);
                self::assertArrayHasKey($colonyType, $config['buildings']);
                self::assertArrayHasKey($colonyType, $config['ships']);
                self::assertArrayHasKey($colonyType, $config['goods']);
            }
        }

        $galaxy = json_decode(
            file_get_contents(__DIR__ . '/../../config/galaxy_config.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame(
            100000,
            $galaxy['bootstrap']['initial_galaxy_count'] * $galaxy['bootstrap']['initial_systems']
        );
    }

    public function testColonyTargetsReachExactGalacticPopulation(): void
    {
        $targets = WorldPopulationSeeder::allocateColonyTargets(14000, 32);

        self::assertCount(32, $targets);
        self::assertSame(14000, array_sum($targets));
        self::assertSame(438, max($targets));
        self::assertSame(437, min($targets));
    }

    public function testMetadataBootstrapPreservesFullSystemStellarValues(): void
    {
        $metadata = generate_star_system_metadata(3, 9876);
        $full = generate_star_system(3, 9876);

        self::assertArrayNotHasKey('planets', $metadata);
        self::assertNotEmpty($full['planets']);
        foreach ($metadata as $key => $value) {
            self::assertArrayHasKey($key, $full);
            self::assertSame($value, $full[$key], $key);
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
