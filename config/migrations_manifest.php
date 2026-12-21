<?php

/**
 * GalaxyQuest — canonical ordered migration manifest.
 *
 * This file defines the complete, ordered list of SQL migration files that
 * make up the GalaxyQuest database schema.  The migration runner
 * (lib/MigrationRunner.php / scripts/migrate.php) uses this order to
 * determine which migrations are pending and to apply them in the correct
 * sequence.
 *
 * Rules:
 *  - New migrations MUST be appended at the END of the list.
 *  - Never re-order or remove an entry; that would break existing deployments.
 *  - The schema.sql base install is handled separately by setup.php and is
 *    NOT included here. Runner bootstrap creates only the tracking table;
 *    it does not install or automatically record the base schema.
 *  - A down-migration companion file named <basename>_down.sql (same
 *    directory) enables the `rollback` command for that migration.
 *
 * @see scripts/migrate.php
 * @see lib/MigrationRunner.php
 * @see docs/technical/DATABASE_MIGRATIONS.md
 */

declare(strict_types=1);

return [
    // ── Core schema evolution (legacy v2 path) ────────────────────────────
    'migrate_v2.sql',

    // ── Gameplay / politics base models ──────────────────────────────────
    'migrate_gameplay_model_v1.sql',
    'migrate_politics_model_v1.sql',

    // ── Economy ───────────────────────────────────────────────────────────
    'migrate_economy_v1.sql',
    'migrate_economy_v2.sql',
    'migrate_economy_v3.sql',
    'migrate_economy_policies_v1.sql',
    'migrate_economy_shortage_v1.sql',
    'migrate_empire_categories_v1.sql',

    // ── Security / auth ───────────────────────────────────────────────────
    'migrate_security_v1.sql',
    'migrate_security_v2_totp.sql',
    'migrate_admin_user_crud_v1.sql',
    'migrate_rbac_v1.sql',

    // ── Actor / NPC models ────────────────────────────────────────────────
    'migrate_actor_model_v1.sql',
    'migrate_actor_model_v2_drop_is_npc.sql',

    // ── Colonization ──────────────────────────────────────────────────────
    'migrate_colonization_v1.sql',
    'migrate_colonization_v2.sql',
    'migrate_colony_buildings_v1.sql',

    // ── Galaxy / celestial bodies ─────────────────────────────────────────
    'migrate_unified_bodies_v1.sql',
    'migrate_unified_bodies_v2_hardcut.sql',
    'migrate_orbital_polar_coordinates_v1.sql',
    'migrate_galaxies_metadata.sql',
    'migrate_fog_of_war.sql',

    // ── Vessel blueprints ─────────────────────────────────────────────────
    'migrate_vessel_blueprints_v1.sql',
    'migrate_vessel_blueprints_v2.sql',
    'migrate_vessel_blueprints_v3.sql',
    'migrate_vessel_blueprints_v4.sql',
    'migrate_vessel_blueprints_v5.sql',
    'migrate_vessel_blueprints_v6_planetary_events.sql',
    'migrate_vessel_blueprints_v7_research_phase5.sql',
    'migrate_vessel_blueprints_v8_wormholes.sql',
    'migrate_vessel_blueprints_v9_wormhole_beacons.sql',
    'migrate_vessel_blueprints_v10_ftl_drives.sql',
    'migrate_vessel_blueprints_v11_ftl_phase4.sql',
    'migrate_vessel_blueprints_v12_npc_ftl.sql',

    // ── Combat / wars ─────────────────────────────────────────────────────
    'migrate_combat_model_v1.sql',
    'migrate_combat_v1_wars.sql',
    'migrate_npc_wars_v1.sql',
    'migrate_war_v3.sql',

    // ── Fleet / transport ─────────────────────────────────────────────────
    'migrate_fleet_labels_v1.sql',
    'migrate_transport_generic_v1.sql',

    // ── Faction / species ─────────────────────────────────────────────────
    'migrate_faction_species_v1.sql',
    'migrate_faction_agreements_v1.sql',

    // ── NPC / PvE ─────────────────────────────────────────────────────────
    'migrate_npc_pve_controller_v1.sql',
    'migrate_npc_pve_controller_v2.sql',

    // ── LLM / NPC-chat ────────────────────────────────────────────────────
    'migrate_llm_soc_v1.sql',
    'migrate_npc_chat_history_v1.sql',

    // ── Pirate system ─────────────────────────────────────────────────────
    'migrate_pirates_v2.sql',
    'migrate_pirates_v3.sql',

    // ── Traders / marketplace ─────────────────────────────────────────────
    'migrate_traders_system_v1.sql',
    'migrate_trade_proposals_v1.sql',
    'migrate_marketplace_advisor.sql',

    // ── Projections ───────────────────────────────────────────────────────
    'migrate_projection_system_snapshot_v1.sql',
    'migrate_projection_user_overview_v1.sql',
    'migrate_projection_runtime_v2.sql',

    // ── TTS ───────────────────────────────────────────────────────────────
    'migrate_tts_v1.sql',

    // ── Onboarding / quests ───────────────────────────────────────────────
    'migrate_prolog_quests_v1.sql',

    // ── World scenarios ───────────────────────────────────────────────────
    'migrate_world_scenarios_v1.sql',

    // ── Update system ──────────────────────────────────────────────────────
    'migrate_updates_system_v1.sql',
    'migrate_server_announcements_v1.sql',
    'migrate_faction_homeworlds_v1.sql',
    'migrate_registration_drafts_v1.sql',
    'migrate_registration_mentor_drafts_v2.sql',
    'migrate_registration_portraits_v1.sql',
    'migrate_body_resources_v1.sql',
    'migrate_colony_economy_precision_v1.sql',
    'migrate_star_spectral_wd_v1.sql',
    'migrate_planet_science_v1.sql',
    'migrate_app_state_v1.sql',
    'migrate_faction_government_v1.sql',
    'migrate_ship_build_queue_v1.sql',
    'migrate_glossary_cache_v1.sql',
    'migrate_alliance_wars_v1.sql',
    'migrate_projection_claim_token_v1.sql',
    'migrate_economy_on_demand_v1.sql',
    'migrate_body_terrain_v1.sql',
    'migrate_registration_play_v1.sql',
    'migrate_npc_daily_quests_v2.sql',
    'migrate_developer_blog_v1.sql',
    'migrate_developer_blog_v2.sql',
    'migrate_developer_blog_v3.sql',
    'migrate_developer_blog_v4.sql',
    'migrate_battle_report_fleet_link_v1.sql',
    'migrate_fleet_dispatch_receipts_v1.sql',
    'migrate_battle_encounters_v1.sql',
    'migrate_npc_icon_default_v1.sql',
    'migrate_galaxy_metadata_precision_v1.sql',
    'migrate_ship_wreck_fields_v1.sql',
    'migrate_live_battle_journal_v1.sql',
    'migrate_live_battle_journal_participants_v1.sql',

    // ── NPC worker replay protection ─────────────────────────────────────
    'migrate_npc_ai_worker_nonce_v1.sql',
    'migrate_body_development_v1.sql',

    // ── Hourly world tick: world events, mail outbox, mail opt-out ──────
    'migrate_world_events_v1.sql',
    'migrate_standing_trade_orders_v1.sql',
    'migrate_npc_economy_orders_v1.sql',
    'migrate_mail_templates_v1.sql',
    'migrate_economy_requests_v1.sql',
    'migrate_economy_request_purchase_v1.sql',
    'migrate_trader_transport_return_v1.sql',
    'migrate_npc_colony_agents_v1.sql',
    'migrate_npc_colony_agents_v2.sql',
];
