-- v1.73.0 (client: "a note option where we can note anything, for example an important notice"): the Notice Board.
-- A notice is shown on the dashboard to everyone; an Urgent one also as a banner on every page until each person presses "Got it".
-- Notices are archived, never deleted. Only adds two tables; nothing existing is changed.

CREATE TABLE notices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    message TEXT NULL,
    priority VARCHAR(10) NOT NULL DEFAULT 'info',
    pinned TINYINT(1) NOT NULL DEFAULT 0,
    show_until DATE NULL,
    archived_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_notices_live ON notices (archived_at, show_until);

CREATE TABLE notice_dismissals (
    notice_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    dismissed_at DATETIME NOT NULL,
    PRIMARY KEY (notice_id, user_id),
    CONSTRAINT fk_notice_dismissals_notice FOREIGN KEY (notice_id) REFERENCES notices (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
