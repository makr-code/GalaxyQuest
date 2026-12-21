<?php

declare(strict_types=1);

use GalaxyQuest\Simulation\NpcColonyAgentRegistry;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/Simulation/NpcColonyAgentRegistry.php';

final class NpcColonyAgentRegistryTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec(
            'CREATE TABLE users ('
            . 'id INTEGER PRIMARY KEY,control_type TEXT,auth_enabled INTEGER,deleted_at TEXT'
            . ');'
            . 'CREATE TABLE colonies ('
            . 'id INTEGER PRIMARY KEY,user_id INTEGER,colony_type TEXT,name TEXT,metal REAL,'
            . 'crystal REAL,deuterium REAL,rare_earth REAL,food REAL,population INTEGER'
            . ');'
            . 'CREATE TABLE economy_npc_profiles ('
            . 'user_id INTEGER PRIMARY KEY,colony_id INTEGER,window_budget_cents INTEGER'
            . ');'
            . 'CREATE TABLE npc_colony_agents ('
            . 'colony_id INTEGER PRIMARY KEY,parent_user_id INTEGER,specialization TEXT,'
            . 'tasks_json TEXT,hourly_budget_cents INTEGER,enabled INTEGER DEFAULT 1,'
            . 'last_window INTEGER,summary_json TEXT,'
            . 'created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP'
            . ');'
            . 'CREATE TABLE npc_colony_agent_decisions ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT,colony_id INTEGER,parent_user_id INTEGER,'
            . 'decision_window INTEGER,specialization TEXT,action_type TEXT,applied INTEGER,'
            . 'remaining_budget_cents INTEGER,details_json TEXT,'
            . 'UNIQUE (colony_id,decision_window)'
            . ');'
            . "INSERT INTO users VALUES (10,'npc_engine',0,NULL),(20,'human',1,NULL);"
            . "INSERT INTO economy_npc_profiles VALUES (10,1,120000);"
            . "INSERT INTO colonies VALUES "
            . "(1,10,'military','A',100,100,100,0,0,1000),"
            . "(2,10,'research','B',100,100,100,0,0,1000),"
            . "(3,10,'industrial','C',100,100,100,0,0,1000),"
            . "(4,10,'agricultural','D',100,100,100,0,0,1000),"
            . "(5,20,'balanced','Human',100,100,100,0,0,1000);"
        );
    }

    public function testSynchronizesOneSpecializedAgentGroupPerNpcColony(): void
    {
        $registry = new NpcColonyAgentRegistry($this->db);

        self::assertSame(4, $registry->synchronize());
        self::assertSame(0, $registry->synchronize());
        $rows = $this->db->query(
            'SELECT colony_id,specialization,tasks_json,hourly_budget_cents FROM npc_colony_agents ORDER BY colony_id'
        )->fetchAll(PDO::FETCH_ASSOC);

        self::assertSame(['military', 'research', 'industrial', 'agricultural'], array_column(
            $rows,
            'specialization'
        ));
        self::assertContains('security', json_decode($rows[0]['tasks_json'], true, 512, JSON_THROW_ON_ERROR));
        self::assertContains('research', json_decode($rows[1]['tasks_json'], true, 512, JSON_THROW_ON_ERROR));
        self::assertContains('shipyard', json_decode($rows[2]['tasks_json'], true, 512, JSON_THROW_ON_ERROR));
        self::assertContains('population', json_decode($rows[3]['tasks_json'], true, 512, JSON_THROW_ON_ERROR));
        self::assertSame(480000, array_sum(array_map(
            static fn(array $row): int => (int)$row['hourly_budget_cents'],
            $rows
        )));
    }

    public function testMigrationIsAvailableToBothSetupPaths(): void
    {
        $manifest = require __DIR__ . '/../../config/migrations_manifest.php';

        self::assertContains('migrate_npc_colony_agents_v1.sql', $manifest);
        self::assertContains('migrate_npc_colony_agents_v2.sql', $manifest);
        self::assertStringContainsString(
            'migrate_npc_colony_agents_v1.sql',
            (string)file_get_contents(__DIR__ . '/../../setup.php')
        );
        self::assertStringContainsString(
            'migrate_npc_colony_agents_v2.sql',
            (string)file_get_contents(__DIR__ . '/../../setup.php')
        );
    }

    public function testRecordsOneIdempotentWindowAndRotatesDueColonies(): void
    {
        $registry = new NpcColonyAgentRegistry($this->db);
        $registry->synchronize();

        $first = $registry->due(101, 2);
        self::assertCount(2, $first);
        $registry->recordMany(101, array_map(
            static fn(array $agent): array => [
                'colony_id' => (int)$agent['colony_id'],
                'parent_user_id' => (int)$agent['parent_user_id'],
                'summary' => ['action' => 'observe', 'window' => 101],
            ],
            $first
        ));

        $processed = array_map(
            static fn(array $agent): int => (int)$agent['colony_id'],
            $first
        );
        $remaining = array_map(
            static fn(array $agent): int => (int)$agent['colony_id'],
            $registry->due(101, 10)
        );
        sort($remaining);
        self::assertSame(array_values(array_diff([1, 2, 3, 4], $processed)), $remaining);
        self::assertSame(2, (int)$this->db->query(
            'SELECT COUNT(*) FROM npc_colony_agents WHERE last_window=101'
        )->fetchColumn());
        self::assertSame(2, (int)$this->db->query(
            'SELECT COUNT(*) FROM npc_colony_agent_decisions WHERE decision_window=101'
        )->fetchColumn());
    }
}
