<?php

declare(strict_types=1);

namespace GalaxyQuest\Simulation;

use JsonException;
use PDO;
use PDOException;
use RuntimeException;

final class NpcColonyAgentRegistry
{
    public const DEFAULT_PARENT_BUDGET_CENTS = 10_000_000;

    /** @var array<string, list<string>> */
    private const TASKS = [
        'agricultural' => ['governance', 'population', 'sustainment', 'trade'],
        'balanced' => ['governance', 'economy', 'population', 'logistics'],
        'industrial' => ['governance', 'production', 'shipyard', 'logistics'],
        'military' => ['governance', 'economy', 'shipyard', 'security'],
        'mining' => ['governance', 'extraction', 'logistics', 'security'],
        'research' => ['governance', 'research', 'economy', 'diplomacy'],
    ];

    public function __construct(private PDO $db)
    {
    }

    public function available(): bool
    {
        try {
            $this->db->query('SELECT colony_id FROM npc_colony_agents LIMIT 1');
            return true;
        } catch (PDOException $error) {
            if ($error->getCode() === '42S02'
                || str_contains($error->getMessage(), 'no such table: npc_colony_agents')) {
                return false;
            }
            throw $error;
        }
    }

    public function synchronize(): int
    {
        if (!$this->available()) {
            return 0;
        }
        $statement = $this->db->query(
            'SELECT c.id AS colony_id,c.user_id,c.colony_type,'
            . 'COALESCE(p.window_budget_cents,' . self::DEFAULT_PARENT_BUDGET_CENTS . ') AS hourly_budget '
            . 'FROM colonies c '
            . 'JOIN users u ON u.id=c.user_id '
            . 'LEFT JOIN economy_npc_profiles p ON p.user_id=c.user_id '
            . 'LEFT JOIN npc_colony_agents a ON a.colony_id=c.id '
            . "WHERE u.control_type='npc_engine' AND u.auth_enabled=0 AND u.deleted_at IS NULL "
            . 'AND a.colony_id IS NULL '
            . 'ORDER BY c.id'
        );
        $insert = $this->db->prepare(
            'INSERT INTO npc_colony_agents '
            . '(colony_id,parent_user_id,specialization,tasks_json,hourly_budget_cents) '
            . 'VALUES (?,?,?,?,?)'
        );
        $created = 0;
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $specialization = self::specialization((string)$row['colony_type']);
                $budget = max(0, (int)$row['hourly_budget']);
                $insert->execute([
                    (int)$row['colony_id'],
                    (int)$row['user_id'],
                    $specialization,
                    self::encodeTasks($specialization),
                    $budget,
                ]);
                $created++;
            }
            if ($ownsTransaction) {
                $this->db->commit();
            }
        } catch (\Throwable $error) {
            if ($ownsTransaction) {
                $this->db->rollBack();
            }
            throw $error;
        }
        return $created;
    }

    /** @return list<array<string, mixed>> */
    public function due(int $window, int $limit): array
    {
        if (!$this->available() || $limit < 1) {
            return [];
        }
        $statement = $this->db->prepare(
            'SELECT a.colony_id,a.parent_user_id,a.specialization,a.tasks_json,a.hourly_budget_cents,'
            . 'c.colony_type,c.name,c.metal,c.crystal,c.deuterium,c.rare_earth,c.food,c.population '
            . 'FROM npc_colony_agents a '
            . 'JOIN colonies c ON c.id=a.colony_id '
            . "JOIN users u ON u.id=a.parent_user_id AND u.control_type='npc_engine' "
            . 'WHERE c.user_id=a.parent_user_id '
            . 'AND a.enabled=1 '
            . 'AND u.auth_enabled=0 AND u.deleted_at IS NULL '
            . 'AND (a.last_window IS NULL OR a.last_window < ?) '
            . 'ORDER BY COALESCE(a.last_window,0),((a.colony_id + ?) % 13),a.colony_id '
            . 'LIMIT ' . (int)$limit
        );
        $statement->execute([$window, $window]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function record(int $colonyId, int $parentUserId, int $window, array $summary): void
    {
        $this->recordMany($window, [[
            'colony_id' => $colonyId,
            'parent_user_id' => $parentUserId,
            'summary' => $summary,
        ]]);
    }

    /** @param list<array{colony_id:int,parent_user_id:int,summary:array<string,mixed>}> $records */
    public function recordMany(int $window, array $records): void
    {
        if ($records === []) {
            return;
        }
        $summaryCases = [];
        $parentCases = [];
        $parameters = [$window];
        $summaryParameters = [];
        $parentParameters = [];
        $colonyIds = [];
        foreach ($records as $record) {
            $colonyId = (int)$record['colony_id'];
            $parentUserId = (int)$record['parent_user_id'];
            if ($colonyId < 1 || $parentUserId < 1 || in_array($colonyId, $colonyIds, true)) {
                throw new RuntimeException('NPC colony decision batch contains invalid or duplicate identities.');
            }
            $summaryCases[] = 'WHEN ? THEN ?';
            $summaryParameters[] = $colonyId;
            $summaryParameters[] = json_encode(
                $record['summary'],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            );
            $parentCases[] = 'WHEN ? THEN ?';
            $parentParameters[] = $colonyId;
            $parentParameters[] = $parentUserId;
            $colonyIds[] = $colonyId;
        }
        $parameters = array_merge(
            $parameters,
            $summaryParameters,
            $colonyIds,
            $parentParameters
        );
        $statement = $this->db->prepare(
            'UPDATE npc_colony_agents SET '
            . 'last_window=?,'
            . 'summary_json=CASE colony_id ' . implode(' ', $summaryCases) . ' ELSE summary_json END,'
            . 'updated_at=CURRENT_TIMESTAMP '
            . 'WHERE colony_id IN (' . implode(',', array_fill(0, count($colonyIds), '?')) . ') '
            . 'AND parent_user_id=CASE colony_id ' . implode(' ', $parentCases) . ' ELSE -1 END'
        );
        $statement->execute($parameters);
        if ($statement->rowCount() !== count($records)) {
            throw new RuntimeException('NPC colony agent changed ownership during its decision.');
        }
        $this->appendDecisions($window, $records);
    }

    /** @param list<array{colony_id:int,parent_user_id:int,summary:array<string,mixed>}> $records */
    private function appendDecisions(int $window, array $records): void
    {
        if ($records === []) {
            return;
        }
        $values = [];
        $parameters = [];
        foreach ($records as $record) {
            $summary = $record['summary'];
            $values[] = '(?,?,?,?,?,?,?,?)';
            $parameters[] = (int)$record['colony_id'];
            $parameters[] = (int)$record['parent_user_id'];
            $parameters[] = $window;
            $parameters[] = (string)($summary['specialization'] ?? 'balanced');
            $parameters[] = (string)($summary['action'] ?? 'observe');
            $parameters[] = !in_array(($summary['action'] ?? 'observe'), ['observe', 'deferred'], true) ? 1 : 0;
            $parameters[] = max(0, (int)($summary['remaining_budget_cents'] ?? 0));
            $parameters[] = json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        $statement = $this->db->prepare(
            'INSERT INTO npc_colony_agent_decisions '
            . '(colony_id,parent_user_id,decision_window,specialization,action_type,'
            . 'applied,remaining_budget_cents,details_json) VALUES '
            . implode(',', $values)
        );
        $statement->execute($parameters);
    }

    public static function specialization(string $colonyType): string
    {
        return array_key_exists($colonyType, self::TASKS) ? $colonyType : 'balanced';
    }

    /** @return list<string> */
    public static function tasks(string $specialization): array
    {
        return self::TASKS[self::specialization($specialization)];
    }

    private static function encodeTasks(string $specialization): string
    {
        try {
            return json_encode(self::tasks($specialization), JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('Cannot encode NPC colony tasks.', 0, $error);
        }
    }
}
