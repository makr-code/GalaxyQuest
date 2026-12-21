ALTER TABLE npc_colony_agents
    ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER hourly_budget_cents;

CREATE INDEX idx_npc_colony_agents_enabled_due
    ON npc_colony_agents (enabled, last_window, specialization);

CREATE TABLE IF NOT EXISTS npc_colony_agent_decisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    colony_id INT NOT NULL,
    parent_user_id INT NOT NULL,
    decision_window BIGINT UNSIGNED NOT NULL,
    specialization VARCHAR(24) NOT NULL,
    action_type VARCHAR(40) NOT NULL,
    applied TINYINT(1) NOT NULL DEFAULT 0,
    remaining_budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    details_json JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_npc_colony_agent_window (colony_id, decision_window),
    INDEX idx_npc_colony_agent_decisions_parent (parent_user_id, decision_window),
    INDEX idx_npc_colony_agent_decisions_action (action_type, decision_window),
    CONSTRAINT fk_npc_colony_agent_decisions_colony
        FOREIGN KEY (colony_id) REFERENCES colonies (id) ON DELETE CASCADE,
    CONSTRAINT fk_npc_colony_agent_decisions_parent
        FOREIGN KEY (parent_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
