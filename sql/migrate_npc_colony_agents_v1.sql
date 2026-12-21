CREATE TABLE IF NOT EXISTS npc_colony_agents (
    colony_id INT NOT NULL,
    parent_user_id INT NOT NULL,
    specialization VARCHAR(24) NOT NULL,
    tasks_json JSON NOT NULL,
    hourly_budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_window BIGINT UNSIGNED DEFAULT NULL,
    summary_json JSON DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (colony_id),
    INDEX idx_npc_colony_agents_parent (parent_user_id),
    INDEX idx_npc_colony_agents_due (last_window, specialization),
    CONSTRAINT fk_npc_colony_agents_colony
        FOREIGN KEY (colony_id) REFERENCES colonies (id) ON DELETE CASCADE,
    CONSTRAINT fk_npc_colony_agents_parent
        FOREIGN KEY (parent_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
