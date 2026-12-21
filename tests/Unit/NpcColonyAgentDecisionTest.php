<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../api/npc_ai.php';

final class NpcColonyAgentDecisionTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
        $this->db->exec(
            'CREATE TABLE colonies ('
            . 'id INTEGER PRIMARY KEY,user_id INTEGER,colony_type TEXT,name TEXT,metal REAL,'
            . 'crystal REAL,deuterium REAL,rare_earth REAL,food REAL,population INTEGER'
            . ');'
            . 'CREATE TABLE buildings ('
            . 'colony_id INTEGER,type TEXT,level INTEGER,upgrade_end TEXT,'
            . 'PRIMARY KEY (colony_id,type)'
            . ');'
            . 'CREATE TABLE research (user_id INTEGER,type TEXT,level INTEGER,'
            . 'research_start TEXT,research_end TEXT);'
            . "INSERT INTO colonies VALUES (7,11,'agricultural','Farm',1000,1000,1000,0,500,5000);"
        );
    }

    public function testAgriculturalAgentExecutesOneBudgetedLocalUpgrade(): void
    {
        $decision = npc_colony_agent_decide($this->db, [
            'colony_id' => 7,
            'parent_user_id' => 11,
            'colony_type' => 'agricultural',
            'specialization' => 'agricultural',
            'hourly_budget_cents' => 1_000_000,
            'metal' => 1000,
            'crystal' => 1000,
            'deuterium' => 1000,
            'population' => 5000,
        ], 12345);

        self::assertSame('building_upgrade', $decision['action']);
        self::assertSame('hydroponic_farm', $decision['building']);
        self::assertGreaterThanOrEqual(0, $decision['remaining_budget_cents']);
        self::assertSame(1, (int)$this->db->query(
            "SELECT level FROM buildings WHERE colony_id=7 AND type='hydroponic_farm'"
        )->fetchColumn());
        self::assertLessThan(1000, (float)$this->db->query(
            'SELECT metal FROM colonies WHERE id=7'
        )->fetchColumn());
    }

    public function testAgentCannotSpendBeyondItsOwnHourlyPolicyBudget(): void
    {
        $decision = npc_colony_agent_decide($this->db, [
            'colony_id' => 7,
            'parent_user_id' => 11,
            'colony_type' => 'agricultural',
            'specialization' => 'agricultural',
            'hourly_budget_cents' => 1,
            'metal' => 1000,
            'crystal' => 1000,
            'deuterium' => 1000,
            'population' => 5000,
        ], 12346);

        self::assertSame('observe', $decision['action']);
        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM buildings')->fetchColumn());
        self::assertSame(1000.0, (float)$this->db->query(
            'SELECT metal FROM colonies WHERE id=7'
        )->fetchColumn());
    }

    public function testDueResearchCompletesForBoundParentsBeforeTheirNextDecision(): void
    {
        $this->db->exec(
            "INSERT INTO research VALUES (11,'energy_tech',2,'2020-01-01 00:00:00','2020-01-01 00:01:00')"
        );

        self::assertSame(1, npc_complete_due_research($this->db, 11));
        self::assertSame(3, (int)$this->db->query(
            "SELECT level FROM research WHERE user_id=11 AND type='energy_tech'"
        )->fetchColumn());
        self::assertNull($this->db->query(
            "SELECT research_end FROM research WHERE user_id=11 AND type='energy_tech'"
        )->fetchColumn() ?: null);
    }
}
