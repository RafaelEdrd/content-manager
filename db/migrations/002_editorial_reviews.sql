-- v1.0 to v1.1. Execute once, after a backup and while writers are stopped.
-- A newly edited draft must be independently approved before being published.
CREATE TABLE editorial_reviews (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  page_id BIGINT UNSIGNED NOT NULL,
  draft_version INT UNSIGNED NOT NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reviewed_by BIGINT UNSIGNED NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL,
  UNIQUE KEY unq_review_page_version (page_id,draft_version),
  CONSTRAINT fk_review_page FOREIGN KEY (page_id) REFERENCES pages(id),
  CONSTRAINT fk_review_requester FOREIGN KEY (requested_by) REFERENCES users(id),
  CONSTRAINT fk_review_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
