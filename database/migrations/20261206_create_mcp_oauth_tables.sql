-- PHP MCP OAuth 2.1 persistence.
-- Apply once to the production MariaDB/MySQL database before enabling the new OAuth routes.
-- Take and verify a database backup before applying.

CREATE TABLE IF NOT EXISTS mcp_oauth_clients (
    client_id VARCHAR(64) NOT NULL,
    client_name VARCHAR(100) NOT NULL,
    redirect_uris JSON NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mcp_oauth_codes (
    code_hash CHAR(64) NOT NULL,
    client_id VARCHAR(64) NOT NULL,
    redirect_uri VARCHAR(2048) NOT NULL,
    code_challenge CHAR(43) NOT NULL,
    scope VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (code_hash),
    KEY idx_mcp_oauth_codes_expiry (expires_at),
    CONSTRAINT fk_mcp_oauth_codes_client
        FOREIGN KEY (client_id) REFERENCES mcp_oauth_clients (client_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mcp_oauth_refresh_tokens (
    token_hash CHAR(64) NOT NULL,
    client_id VARCHAR(64) NOT NULL,
    scope VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (token_hash),
    KEY idx_mcp_oauth_refresh_expiry (expires_at),
    CONSTRAINT fk_mcp_oauth_refresh_client
        FOREIGN KEY (client_id) REFERENCES mcp_oauth_clients (client_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
