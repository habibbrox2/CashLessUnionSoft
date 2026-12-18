-- MCP audit/activity log table.
-- Stores sanitized MCP tool/OAuth activity for admin visibility.
-- Apply before enabling DB-backed MCP log UI.

CREATE TABLE IF NOT EXISTS mcp_audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    event_type VARCHAR(50) NOT NULL, -- tool_call, oauth_authorize, oauth_token, oauth_register, rpc_error
    method_name VARCHAR(100) DEFAULT NULL,
    tool_name VARCHAR(100) DEFAULT NULL,
    actor_type VARCHAR(30) DEFAULT NULL, -- session_admin, bearer_token, oauth_client, anonymous
    actor_id VARCHAR(100) DEFAULT NULL,
    client_id VARCHAR(64) DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    ok TINYINT(1) NOT NULL DEFAULT 0,
    http_status INT DEFAULT NULL,
    duration_ms DECIMAL(10,2) DEFAULT NULL,
    error_code VARCHAR(100) DEFAULT NULL,
    error_class VARCHAR(100) DEFAULT NULL,
    meta_json JSON DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_mcp_audit_created (created_at),
    KEY idx_mcp_audit_event (event_type),
    KEY idx_mcp_audit_tool (tool_name),
    KEY idx_mcp_audit_actor (actor_type, actor_id),
    KEY idx_mcp_audit_client (client_id),
    KEY idx_mcp_audit_ok (ok)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
