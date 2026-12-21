<?php

declare(strict_types=1);

namespace GalaxyQuest\Setup;

use FactionHomeworldSeeder;
use GalaxyQuest\Economy\OnDemandEconomy;
use GalaxyQuest\Simulation\NpcColonyAgentRegistry;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/FactionHomeworldSeeder.php';
require_once __DIR__ . '/../src/Economy/OnDemandEconomy.php';
require_once __DIR__ . '/../src/Simulation/NpcColonyAgentRegistry.php';

final class WorldPopulationSeeder
{
    public function __construct(private PDO $db, private array $config)
    {
        self::validateConfiguration($config);
    }

    public static function loadConfiguration(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Cannot read world population configuration: ' . $path);
        }
        $config = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config)) {
            throw new InvalidArgumentException('Invalid world population configuration.');
        }
        self::validateConfiguration($config);
        return $config;
    }

    public static function distributePopulation(int $population, array $weights): array
    {
        if ($population < 1 || array_sum($weights) !== 100) {
            throw new InvalidArgumentException(
                'Population weights must allocate 100 percent of a positive population.'
            );
        }
        $classes = ['colonist', 'citizen', 'specialist', 'elite', 'transcendent'];
        $result = array_fill_keys($classes, 0);
        $remaining = $population;
        $last = end($classes);
        foreach ($classes as $class) {
            if ($class === $last) {
                $result[$class] = $remaining;
                break;
            }
            $count = (int)round($population * ((int)($weights[$class] ?? 0) / 100));
            $result[$class] = min($remaining, max(0, $count));
            $remaining -= $result[$class];
        }
        return $result;
    }

    public static function allocateColonyTargets(int $target, int $factionCount): array
    {
        if ($target < $factionCount || $factionCount < 1) {
            throw new InvalidArgumentException('Colony target must provide at least one colony per faction.');
        }
        $base = intdiv($target, $factionCount);
        $remainder = $target % $factionCount;
        return array_map(
            static fn(int $index): int => $base + ($index < $remainder ? 1 : 0),
            array_keys(array_fill(0, $factionCount, true))
        );
    }

    public function seed(?int $now = null, bool $dryRun = false): array
    {
        $now ??= time();
        $version = (string)$this->config['version'];
        $factions = $this->factions($dryRun);
        $result = [
            'version' => $version,
            'factions' => count($factions),
            'target_total_colonies' => (int)$this->config['target_total_colonies'],
            'created' => 0,
            'enriched' => 0,
            'reused' => 0,
            'colonies_created' => 0,
            'fleets_created' => 0,
            'trade_routes_created' => 0,
            'member_actors_bound' => 0,
            'colony_agents_created' => 0,
            'skipped' => 0,
            'dry_run' => $dryRun,
            'worlds' => [],
        ];
        $targets = $factions === [] ? [] : self::allocateColonyTargets(
            (int)$this->config['target_total_colonies'],
            count($factions)
        );
        foreach ($factions as $index => $faction) {
            $marker = $this->marker($version, (string)$faction['code']);
            if ($this->hasMarker($marker)) {
                $result['skipped']++;
                continue;
            }
            $existingColonies = $this->ownedColonyCount((int)$faction['user_id']);
            $satellites = max(0, $targets[$index] - $existingColonies);
            $positions = $satellites > 0
                ? $this->findSatellitePositions($faction, $satellites, $dryRun)
                : [];
            if ($dryRun) {
                $result['worlds'][] = [
                    'code' => (string)$faction['code'],
                    'faction_id' => (int)$faction['faction_id'],
                    'colonies' => $targets[$index],
                    'fleets' => $this->fleetTarget($targets[$index]),
                    'trade_routes' => $this->tradeRouteTarget($targets[$index]),
                ];
                continue;
            }
            $world = $this->seedFaction($faction, $positions, $marker, $now);
            $result['created']++;
            $result['enriched'] += $world['enriched'];
            $result['colonies_created'] += $world['colonies_created'];
            $result['fleets_created'] += $world['fleets_created'];
            $result['trade_routes_created'] += $world['trade_routes_created'];
            $result['reused'] += $world['reused'];
            $result['worlds'][] = $world;
        }
        $result['member_actors_bound'] = $this->seedMemberEconomies($version, $now, $dryRun);
        $result['colony_agents_created'] = $dryRun
            ? 0
            : (new NpcColonyAgentRegistry($this->db))->synchronize();
        return $result;
    }

    private static function validateConfiguration(array $config): void
    {
        $version = $config['version'] ?? null;
        if (!is_string($version) || !preg_match('/^[a-z0-9_.-]{1,20}$/', $version)) {
            throw new InvalidArgumentException('World population version is invalid.');
        }
        $targetColonies = $config['target_total_colonies'] ?? null;
        if (!is_int($targetColonies) || $targetColonies < 32 || $targetColonies > 100000) {
            throw new InvalidArgumentException('World population target must be between 32 and 100000 colonies.');
        }
        foreach (['active_fleets_per_100_colonies', 'trade_routes_per_100_colonies'] as $key) {
            if (!isset($config[$key]) || !is_int($config[$key]) || $config[$key] < 0 || $config[$key] > 100) {
                throw new InvalidArgumentException('World population ratio is invalid: ' . $key);
            }
        }
        foreach (['military', 'trade', 'science', 'pirate', 'ancient'] as $type) {
            $profile = $config['profiles'][$type] ?? null;
            if (
                !is_array($profile)
                || !in_array($profile['capital_type'] ?? null, array_keys($config['population'] ?? []), true)
                || !is_array($profile['satellite_types'] ?? null)
                || $profile['satellite_types'] === []
                || !isset($profile['economic_profile'], $profile['trader_strategy'], $profile['research_level'])
            ) {
                throw new InvalidArgumentException('World population profile is invalid: ' . $type);
            }
        }
        foreach (($config['population_weights'] ?? []) as $weights) {
            if (!is_array($weights) || array_sum($weights) !== 100) {
                throw new InvalidArgumentException('World population class weights must total 100.');
            }
        }
        foreach (['population', 'population_weights', 'resources', 'buildings', 'ships', 'goods'] as $section) {
            if (!isset($config[$section]) || !is_array($config[$section]) || $config[$section] === []) {
                throw new InvalidArgumentException('Missing world population section: ' . $section);
            }
        }
        foreach ((array)$config['population'] as $type => $population) {
            if (
                !is_int($population)
                || $population < 1
                || !isset($config['population_weights'][$type])
                || !isset($config['resources'][$type], $config['buildings'][$type])
                || !isset($config['ships'][$type], $config['goods'][$type])
            ) {
                throw new InvalidArgumentException('Incomplete world population colony template: ' . $type);
            }
        }
    }

    private function factions(bool $allowEmpty = false): array
    {
        $statement = $this->db->query(
            'SELECT f.id AS faction_id,f.code,f.name,f.faction_type,'
            . 'h.user_id,h.colony_id,c.name AS homeworld_name,'
            . 'cb.galaxy_index AS galaxy,cb.system_index AS `system`,cb.position,'
            . 's.x_ly,s.y_ly,s.z_ly '
            . 'FROM faction_homeworlds h '
            . 'JOIN npc_factions f ON f.id=h.faction_id '
            . 'JOIN colonies c ON c.id=h.colony_id '
            . 'JOIN celestial_bodies cb ON cb.id=c.body_id '
            . 'JOIN star_systems s ON s.galaxy_index=cb.galaxy_index AND s.system_index=cb.system_index '
            . 'ORDER BY f.code'
        );
        $factions = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($factions === [] && !$allowEmpty) {
            throw new RuntimeException('No faction homeworlds exist; run homeworld seeding first.');
        }
        return $factions;
    }

    private function findSatellitePositions(array $faction, int $count, bool $dryRun): array
    {
        $bootstrap = galaxy_bootstrap_config();
        $firstGalaxy = (int)$bootstrap['initial_galaxy_index'];
        $lastGalaxy = $firstGalaxy + (int)$bootstrap['initial_galaxy_count'] - 1;
        $statement = $this->db->prepare(
            'SELECT s.galaxy_index AS galaxy,s.system_index AS `system`,s.x_ly,s.y_ly,s.z_ly,'
            . 'POW(s.x_ly-?,2)+POW(s.y_ly-?,2)+POW(s.z_ly-?,2) AS distance_sq '
            . 'FROM star_systems s '
            . 'WHERE s.galaxy_index BETWEEN ? AND ? '
            . 'AND (s.galaxy_index<>? OR s.system_index<>?) '
            . 'AND NOT EXISTS ('
            . 'SELECT 1 FROM colonies c JOIN celestial_bodies cb ON cb.id=c.body_id '
            . 'WHERE cb.galaxy_index=s.galaxy_index AND cb.system_index=s.system_index'
            . ') '
            . 'ORDER BY distance_sq,s.system_index LIMIT ?'
        );
        $statement->execute([
            $faction['x_ly'], $faction['y_ly'], $faction['z_ly'],
            $firstGalaxy, $lastGalaxy, $faction['galaxy'], $faction['system'], $count * 12,
        ]);
        $positions = [];
        $seeder = new FactionHomeworldSeeder($this->db);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $galaxy = (int)$row['galaxy'];
            $system = (int)$row['system'];
            $generated = generate_star_system($galaxy, $system);
            $planet = null;
            foreach ($generated['planets'] as $candidate) {
                if (!empty($candidate['can_colonize'])) {
                    $planet = $candidate;
                    break;
                }
            }
            if ($planet === null) {
                continue;
            }
            $position = [
                'galaxy' => $galaxy,
                'system' => $system,
                'position' => (int)$planet['position'],
            ];
            if (!$dryRun) {
                $seeder->prepareSystem($galaxy, $system);
                $planetRow = $this->db->prepare(
                    'SELECT p.id FROM planets p '
                    . 'WHERE p.galaxy=? AND p.`system`=? AND p.position=?'
                );
                $planetRow->execute([$galaxy, $system, $position['position']]);
                $planetId = (int)$planetRow->fetchColumn();
                if ($planetId < 1) {
                    throw new RuntimeException('Prepared colony planet is missing: ' . $galaxy . ':' . $system);
                }
                $reserved = $this->db->prepare(
                    'SELECT token FROM registration_drafts WHERE planet_id=? AND expires_at>UTC_TIMESTAMP() LIMIT 1'
                );
                $reserved->execute([$planetId]);
                if ($reserved->fetchColumn() !== false) {
                    continue;
                }
                $position['planet_id'] = $planetId;
            }
            $positions[] = $position;
            if (count($positions) === $count) {
                break;
            }
        }
        if (count($positions) !== $count) {
            throw new RuntimeException(
                'Not enough prepared unowned neighbor worlds for faction ' . $faction['code']
            );
        }
        return $positions;
    }

    private function seedFaction(array $faction, array $positions, string $marker, int $now): array
    {
        $db = $this->db;
        $profile = $this->profileFor((string)$faction['faction_type']);
        $factionId = (int)$faction['faction_id'];
        $userId = (int)$faction['user_id'];
        $homeworldId = (int)$faction['colony_id'];
        $coloniesCreated = 0;
        $reused = 0;
        $db->beginTransaction();
        try {
            $actor = $db->prepare('SELECT id FROM users WHERE id=?' . $this->lockSuffix());
            $actor->execute([$userId]);
            if (!$actor->fetchColumn()) {
                throw new RuntimeException('Faction owner is missing: ' . $faction['code']);
            }
            $db->prepare('UPDATE users SET credits=GREATEST(credits,?) WHERE id=?')
                ->execute([(int)$this->config['minimum_credits'], $userId]);
            $this->enrichColony($homeworldId, (string)$profile['capital_type'], $now);
            $colonyIds = [$homeworldId];
            foreach ($positions as $index => $position) {
                $type = (string)$profile['satellite_types'][$index % count($profile['satellite_types'])];
                $name = $this->satelliteName((string)$faction['name'], $type, $index);
                $existing = $db->prepare('SELECT id FROM colonies WHERE user_id=? AND name=? LIMIT 1');
                $existing->execute([$userId, $name]);
                $colonyId = (int)$existing->fetchColumn();
                if ($colonyId > 0) {
                    $reused++;
                } else {
                    $colonyId = (new FactionHomeworldSeeder($db))->createColony(
                        $userId,
                        $name,
                        $position,
                        null,
                        false,
                        false
                    );
                    $coloniesCreated++;
                }
                $this->enrichColony($colonyId, $type, $now);
                $colonyIds[] = $colonyId;
            }
            $this->seedResearch($userId, (int)$profile['research_level']);
            $this->seedTrader($factionId, $userId, $homeworldId, $profile);
            $this->seedEconomyProfile($userId, $homeworldId, $profile);
            $fleetCount = $this->seedFleets($userId, $colonyIds, $now);
            $routeCount = $this->seedTradeRoutes($userId, $colonyIds, $now);
            (new OnDemandEconomy($db))->settle($homeworldId, $userId, $now, true);
            $summary = json_encode([
                'seeded_at' => $now,
                'colonies' => count($colonyIds),
                'fleet' => $fleetCount,
                'route' => $routeCount,
            ], JSON_THROW_ON_ERROR);
            $db->prepare(
                'INSERT INTO app_state (state_key,state_value) VALUES (?,?) '
                . 'ON DUPLICATE KEY UPDATE state_value=VALUES(state_value),updated_at=CURRENT_TIMESTAMP'
            )->execute([$marker, $summary]);
            $db->commit();
            return [
                'code' => (string)$faction['code'],
                'faction_id' => $factionId,
                'user_id' => $userId,
                'enriched' => count($colonyIds),
                'colonies_created' => $coloniesCreated,
                'reused' => $reused,
                'fleets_created' => $fleetCount,
                'trade_routes_created' => $routeCount,
                'colony_ids' => $colonyIds,
            ];
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    private function enrichColony(int $colonyId, string $type, int $now): void
    {
        $resources = $this->config['resources'][$type];
        $population = (int)$this->config['population'][$type];
        $statement = $this->db->prepare(
            'UPDATE colonies SET colony_type=?,'
            . 'metal=GREATEST(metal,?),crystal=GREATEST(crystal,?),deuterium=GREATEST(deuterium,?),'
            . 'rare_earth=GREATEST(rare_earth,?),food=GREATEST(food,?),energy=GREATEST(energy,?),'
            . 'population=?,max_population=GREATEST(max_population,?),happiness=GREATEST(happiness,74),'
            . 'public_services=GREATEST(public_services,65),last_update=? WHERE id=?'
        );
        $statement->execute([
            $type, $resources['metal'], $resources['crystal'], $resources['deuterium'],
            $resources['rare_earth'], $resources['food'], $resources['energy'], $population,
            $population, gmdate('Y-m-d H:i:s', $now), $colonyId,
        ]);
        $building = $this->db->prepare(
            'INSERT INTO buildings (colony_id,type,level) VALUES (?,?,?) '
            . 'ON DUPLICATE KEY UPDATE level=GREATEST(level,VALUES(level))'
        );
        foreach ($this->config['buildings'][$type] as $name => $level) {
            $building->execute([$colonyId, $name, (int)$level]);
        }
        $classes = self::distributePopulation($population, $this->config['population_weights'][$type]);
        $people = $this->db->prepare(
            'INSERT INTO economy_pop_classes '
            . '(colony_id,pop_class,count,satisfaction_index,employment_level,satisfaction_ticks,shortage_ticks) '
            . 'VALUES (?,?,?,?,?,0,0) '
            . 'ON DUPLICATE KEY UPDATE count=VALUES(count),satisfaction_index=VALUES(satisfaction_index),'
            . 'employment_level=VALUES(employment_level),satisfaction_ticks=0,shortage_ticks=0'
        );
        foreach ($classes as $class => $count) {
            $people->execute([$colonyId, $class, $count, 74, 92]);
        }
        $goods = $this->db->prepare(
            'INSERT INTO economy_processed_goods '
            . '(colony_id,good_type,quantity,capacity,production_rate_per_hour,'
            . 'consumption_rate_per_hour,last_calculated_at) '
            . 'VALUES (?,?,?,?,0,0,UTC_TIMESTAMP()) '
            . 'ON DUPLICATE KEY UPDATE quantity=GREATEST(quantity,VALUES(quantity)),'
            . 'capacity=GREATEST(capacity,VALUES(capacity)),last_calculated_at=UTC_TIMESTAMP()'
        );
        foreach ($this->config['goods'][$type] as $name => $quantity) {
            $goods->execute([$colonyId, $name, $quantity, max(10000, (int)$quantity * 4)]);
        }
        $ship = $this->db->prepare(
            'INSERT INTO ships (colony_id,type,count) VALUES (?,?,?) '
            . 'ON DUPLICATE KEY UPDATE count=GREATEST(count,VALUES(count))'
        );
        foreach ($this->config['ships'][$type] as $name => $count) {
            $ship->execute([$colonyId, $name, (int)$count]);
        }
        $this->db->prepare(
            "INSERT IGNORE INTO player_system_visibility (user_id,galaxy,`system`,level,scouted_at) "
            . "SELECT c.user_id,cb.galaxy_index,cb.system_index,'own',UTC_TIMESTAMP() "
            . 'FROM colonies c JOIN celestial_bodies cb ON cb.id=c.body_id WHERE c.id=?'
        )->execute([$colonyId]);
    }

    private function seedResearch(int $userId, int $level): void
    {
        $this->db->prepare(
            'UPDATE research SET level=GREATEST(level,?) WHERE user_id=? '
            . "AND type IN ('energy_tech','computer_tech','combustion_drive','impulse_drive',"
            . "'hyperspace_drive','weapons_tech','shielding_tech','armor_tech','quantum_computing')"
        )->execute([$level, $userId]);
    }

    private function seedEconomyProfile(int $userId, int $colonyId, array $profile): void
    {
        $this->db->prepare(
            'INSERT INTO economy_npc_profiles (user_id,colony_id,profile,window_budget_cents) '
            . 'VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)'
        )->execute([$userId, $colonyId, $profile['economic_profile'], 10000000]);
    }

    private function seedMemberEconomies(string $version, int $now, bool $dryRun): int
    {
        $marker = 'worldpop:' . $version . ':member-actors';
        if ($this->hasMarker($marker)) {
            return 0;
        }
        $members = $this->db->query(
            'SELECT u.id AS user_id,f.faction_type,MIN(c.id) AS colony_id '
            . 'FROM users u '
            . 'JOIN npc_faction_memberships m ON m.user_id=u.id '
            . 'JOIN npc_factions f ON f.id=m.faction_id '
            . 'JOIN colonies c ON c.user_id=u.id '
            . "LEFT JOIN faction_homeworlds h ON h.user_id=u.id "
            . "WHERE u.control_type='npc_engine' AND u.auth_enabled=0 AND u.deleted_at IS NULL "
            . 'AND h.user_id IS NULL '
            . 'GROUP BY u.id,f.faction_type ORDER BY u.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        if ($dryRun) {
            return count($members);
        }
        $this->db->beginTransaction();
        try {
            foreach ($members as $member) {
                $userId = (int)$member['user_id'];
                $colonyId = (int)$member['colony_id'];
                $profile = $this->profileFor((string)$member['faction_type']);
                $this->db->prepare('UPDATE users SET credits=GREATEST(credits,?) WHERE id=?')
                    ->execute([(int)$this->config['minimum_credits'], $userId]);
                $this->enrichColony($colonyId, (string)$profile['capital_type'], $now);
                $this->seedResearch($userId, (int)$profile['research_level']);
                $this->seedEconomyProfile($userId, $colonyId, $profile);
                (new OnDemandEconomy($this->db))->settle($colonyId, $userId, $now, true);
            }
            $this->db->prepare(
                'INSERT INTO app_state (state_key,state_value) VALUES (?,?) '
                . 'ON DUPLICATE KEY UPDATE state_value=VALUES(state_value),updated_at=CURRENT_TIMESTAMP'
            )->execute([$marker, (string)count($members)]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        return count($members);
    }

    private function seedTrader(int $factionId, int $userId, int $colonyId, array $profile): void
    {
        $select = $this->db->prepare('SELECT id FROM npc_traders WHERE user_id=? LIMIT 1');
        $select->execute([$userId]);
        if ($select->fetchColumn()) {
            $this->db->prepare(
                'UPDATE npc_traders SET base_colony_id=COALESCE(base_colony_id,?),'
                . 'capital_credits=GREATEST(capital_credits,500000),max_fleets=GREATEST(max_fleets,6) '
                . 'WHERE user_id=?'
            )->execute([$colonyId, $userId]);
            return;
        }
        $name = $this->db->prepare('SELECT name FROM npc_factions WHERE id=?');
        $name->execute([$factionId]);
        $factionName = (string)$name->fetchColumn();
        $this->db->prepare(
            'INSERT INTO npc_traders '
            . '(faction_id,name,user_id,base_colony_id,capital_credits,active_fleets,'
            . 'max_fleets,strategy,specialization) '
            . "VALUES (?,?,?, ?,500000,0,6,?,?)"
        )->execute([
            $factionId, substr($factionName . ' Logistics', 0, 64), $userId, $colonyId,
            $profile['trader_strategy'], $profile['trader_specialization'],
        ]);
    }

    private function seedFleet(int $userId, int $sourceColonyId, int $targetColonyId, int $now): int
    {
        $source = $this->colonyNode($sourceColonyId);
        $target = $this->colonyNode($targetColonyId);
        $debit = $this->db->prepare(
            "UPDATE ships SET count=count-3 WHERE colony_id=? AND type='small_cargo' AND count>=3"
        );
        $debit->execute([$sourceColonyId]);
        if ($debit->rowCount() !== 1) {
            throw new RuntimeException('Initial transport fleet has insufficient cargo ships: ' . $sourceColonyId);
        }
        $cargo = ['metal' => 5000.0, 'food' => 1000.0];
        $resources = $this->db->prepare(
            'UPDATE colonies SET metal=metal-?,food=food-? WHERE id=? AND metal>=? AND food>=?'
        );
        $resources->execute([$cargo['metal'], $cargo['food'], $sourceColonyId, $cargo['metal'], $cargo['food']]);
        if ($resources->rowCount() !== 1) {
            throw new RuntimeException('Initial transport fleet cargo is unavailable: ' . $sourceColonyId);
        }
        $distance = $this->distance($source, $target);
        $duration = max(
            (int)$this->config['minimum_fleet_duration_seconds'],
            (int)ceil($distance / (float)$this->config['fleet_speed_ly_h'] * 3600)
        );
        $departure = $now - (int)$this->config['fleet_departure_seconds_ago'];
        $arrival = $departure + $duration;
        $this->db->prepare(
            'INSERT INTO fleets '
            . '(user_id,origin_colony_id,target_galaxy,target_system,target_position,mission,ships_json,'
            . 'cargo_metal,cargo_crystal,cargo_deuterium,cargo_payload,'
            . 'origin_x_ly,origin_y_ly,origin_z_ly,target_x_ly,target_y_ly,target_z_ly,'
            . 'speed_ly_h,distance_ly,departure_time,arrival_time) '
            . "VALUES (?,?,?,?,?,'transport',?,?,?,0,?, ?,?,?, ?,?,?, ?,?,?,?)"
        )->execute([
            $userId, $sourceColonyId, $target['galaxy'], $target['system'], $target['position'],
            json_encode(['small_cargo' => 3], JSON_THROW_ON_ERROR),
            $cargo['metal'], 0, json_encode($cargo, JSON_THROW_ON_ERROR),
            $source['x_ly'], $source['y_ly'], $source['z_ly'],
            $target['x_ly'], $target['y_ly'], $target['z_ly'],
            (float)$this->config['fleet_speed_ly_h'], $distance,
            gmdate('Y-m-d H:i:s', $departure), gmdate('Y-m-d H:i:s', $arrival),
        ]);
        return 1;
    }

    private function seedFleets(int $userId, array $colonyIds, int $now): int
    {
        $target = min(count($colonyIds) - 1, $this->fleetTarget(count($colonyIds)));
        $created = 0;
        for ($index = 0; $index < $target; $index++) {
            $sourceIndex = 1 + $index % (count($colonyIds) - 1);
            $targetIndex = ($sourceIndex + 7) % count($colonyIds);
            if ($targetIndex === $sourceIndex) {
                $targetIndex = 0;
            }
            $created += $this->seedFleet(
                $userId,
                (int)$colonyIds[$sourceIndex],
                (int)$colonyIds[$targetIndex],
                $now
            );
        }
        return $created;
    }

    private function seedTradeRoute(int $userId, int $sourceColonyId, int $targetColonyId, int $now): int
    {
        $payload = ['metal' => 5000.0, 'food' => 1000.0];
        $existing = $this->db->prepare(
            'SELECT id FROM trade_routes WHERE user_id=? AND origin_colony_id=? AND target_colony_id=?'
        );
        $existing->execute([$userId, $sourceColonyId, $targetColonyId]);
        if ($existing->fetchColumn()) {
            return 0;
        }
        $interval = (int)$this->config['trade_interval_hours'];
        $this->db->prepare(
            'INSERT INTO trade_routes '
            . '(user_id,origin_colony_id,target_colony_id,cargo_metal,cargo_crystal,cargo_deuterium,'
            . 'cargo_payload,interval_hours,last_dispatch,is_active) '
            . 'VALUES (?,?,?,?,0,0,?,?,?,1)'
        )->execute([
            $userId, $sourceColonyId, $targetColonyId, $payload['metal'],
            json_encode($payload, JSON_THROW_ON_ERROR), $interval,
            gmdate('Y-m-d H:i:s', $now - intdiv($interval, 2) * 3600),
        ]);
        return 1;
    }

    private function seedTradeRoutes(int $userId, array $colonyIds, int $now): int
    {
        $target = min(
            count($colonyIds) * (count($colonyIds) - 1),
            $this->tradeRouteTarget(count($colonyIds))
        );
        $created = 0;
        for ($index = 0; $index < $target; $index++) {
            $sourceIndex = 1 + $index % (count($colonyIds) - 1);
            $offset = 1 + intdiv($index, count($colonyIds) - 1);
            $targetIndex = ($sourceIndex + $offset) % count($colonyIds);
            if ($targetIndex === $sourceIndex) {
                $targetIndex = ($targetIndex + 1) % count($colonyIds);
            }
            $created += $this->seedTradeRoute(
                $userId,
                (int)$colonyIds[$sourceIndex],
                (int)$colonyIds[$targetIndex],
                $now
            );
        }
        return $created;
    }

    private function colonyNode(int $colonyId): array
    {
        $statement = $this->db->prepare(
            'SELECT c.id,cb.galaxy_index AS galaxy,cb.system_index AS `system`,cb.position,'
            . 's.x_ly,s.y_ly,s.z_ly FROM colonies c '
            . 'JOIN celestial_bodies cb ON cb.id=c.body_id '
            . 'JOIN star_systems s ON s.galaxy_index=cb.galaxy_index AND s.system_index=cb.system_index '
            . 'WHERE c.id=?'
        );
        $statement->execute([$colonyId]);
        $node = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$node) {
            throw new RuntimeException('Initial fleet colony is missing: ' . $colonyId);
        }
        foreach (['id', 'galaxy', 'system', 'position'] as $key) {
            $node[$key] = (int)$node[$key];
        }
        foreach (['x_ly', 'y_ly', 'z_ly'] as $key) {
            $node[$key] = (float)$node[$key];
        }
        return $node;
    }

    private function distance(array $a, array $b): float
    {
        return max(
            0.1,
            sqrt(
                ($a['x_ly'] - $b['x_ly']) ** 2
                + ($a['y_ly'] - $b['y_ly']) ** 2
                + ($a['z_ly'] - $b['z_ly']) ** 2
            )
        );
    }

    private function profileFor(string $factionType): array
    {
        $profiles = $this->config['profiles'];
        return $profiles[$factionType] ?? $profiles['trade'];
    }

    private function satelliteName(string $factionName, string $type, int $index): string
    {
        $suffix = match ($type) {
            'mining' => 'Mining Reach',
            'industrial' => 'Industrial Ring',
            'research' => 'Research Enclave',
            'agricultural' => 'Agri World',
            default => 'Forward Colony',
        };
        $number = str_pad((string)($index + 1), 4, '0', STR_PAD_LEFT);
        return mb_substr($factionName . ' ' . $suffix, 0, 59) . ' ' . $number;
    }

    private function ownedColonyCount(int $userId): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM colonies WHERE user_id=?');
        $statement->execute([$userId]);
        return (int)$statement->fetchColumn();
    }

    private function fleetTarget(int $colonies): int
    {
        return (int)ceil($colonies * (int)$this->config['active_fleets_per_100_colonies'] / 100);
    }

    private function tradeRouteTarget(int $colonies): int
    {
        return (int)ceil($colonies * (int)$this->config['trade_routes_per_100_colonies'] / 100);
    }

    private function marker(string $version, string $code): string
    {
        return 'worldpop:' . $version . ':' . $code;
    }

    private function hasMarker(string $marker): bool
    {
        $statement = $this->db->prepare('SELECT state_key FROM app_state WHERE state_key=?');
        $statement->execute([$marker]);
        return $statement->fetchColumn() !== false;
    }

    private function lockSuffix(): string
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }
}
