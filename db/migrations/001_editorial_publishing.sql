-- Run once on a database created with the original v0.1 schema.
-- BACK UP first. Execute during maintenance, with writes disabled.
ALTER TABLE users ADD COLUMN role ENUM('editor', 'publisher') NOT NULL DEFAULT 'editor';
-- Existing administrators must explicitly be promoted to publisher.
CREATE TABLE publications (
  page_id BIGINT UNSIGNED PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  title VARCHAR(120) NOT NULL,
  body TEXT NOT NULL,
  revision_version INT UNSIGNED NOT NULL,
  publisher_id BIGINT UNSIGNED NOT NULL,
  published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_publication_page FOREIGN KEY (page_id) REFERENCES pages(id),
  CONSTRAINT fk_publication_publisher FOREIGN KEY (publisher_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Preserve currently public pages during the upgrade.
INSERT INTO publications (page_id, slug, title, body, revision_version, publisher_id)
SELECT p.id, p.slug, p.title, p.body, p.version, r.author_id
FROM pages p
JOIN revisions r ON r.page_id=p.id AND r.version=p.version
WHERE p.status='published';
