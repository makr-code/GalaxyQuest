DROP TABLE IF EXISTS npc_colony_agent_decisions;
ALTER TABLE npc_colony_agents DROP INDEX idx_npc_colony_agents_enabled_due;
ALTER TABLE npc_colony_agents DROP COLUMN enabled;
