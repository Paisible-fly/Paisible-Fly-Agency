-- Historique Keyna par client (MySQL).
-- SQLite est créé automatiquement dans generated/chat-history.sqlite.

CREATE TABLE IF NOT EXISTS chat_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id VARCHAR(190) NOT NULL,
    session_id VARCHAR(64) NOT NULL DEFAULT '',
    channel VARCHAR(32) NOT NULL DEFAULT '',
    message_role VARCHAR(16) NOT NULL,
    content MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_chat_history_client_time (client_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
