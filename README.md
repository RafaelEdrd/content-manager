# Content Manager

[![CI](https://github.com/RafaelEdrd/content-manager/actions/workflows/ci.yml/badge.svg)](https://github.com/RafaelEdrd/content-manager/actions/workflows/ci.yml)

A lightweight editorial content management system built with PHP 8.3 and MySQL 8.

Content Manager provides an administrative interface for creating, reviewing, versioning and publishing website content without depending on a third-party CMS or a complex framework.

> Status: v1.1.0-rc.1 — Release candidate. Production readiness has not been established.

## Overview

The project demonstrates an editorial workflow with explicit publication controls and separation between working drafts and public content.

Editors can create and modify pages without immediately changing the live website. Publication requires an approved review of the current draft revision.

The system prioritizes maintainability, predictable database operations and a limited dependency footprint.

## Technology Stack

- PHP 8.3
- MySQL 8.0
- PDO with prepared statements
- HTML5, CSS3 and vanilla JavaScript
- Apache with URL rewriting
- GitHub Actions

No Composer or frontend build system is required by the current implementation.

## Architecture

```text
HTTP Request
     |
     v
public/index.php
     |
     +-- Security.php
     |   Authentication, sessions and CSRF
     |
     +-- Content.php
     |   Validation and safe rendering
     |
     +-- PageRepository.php
     |   Editorial operations
     |
     +-- Database.php
     |   PDO connection
     |
     v
MySQL
     |
     +-- users
     +-- pages
     +-- revisions
     +-- editorial_reviews
     +-- publications
```

Only the `public/` directory should be exposed by the web server.

Application source files, database migrations and administrative scripts must remain outside the document root.

## Features

### Editorial Management

- Create and edit pages
- Validate page titles, slugs and content
- Preview unpublished drafts
- Maintain revision history
- Restore previous revisions as new drafts

### Independent Publishing

Drafts and published content are stored separately.

Changes made by an editor do not automatically replace the public version.

Publication is performed through an explicit database transaction.

### Review Workflow

Editorial reviews are associated with a specific draft version.

The workflow requires:

1. An editor prepares a draft.
2. A review is requested.
3. An authorized publisher evaluates the revision.
4. The publisher approves or rejects the request.
5. An approved revision may be published.

A publisher cannot review their own submitted request.

Editing a draft invalidates the applicability of previous review decisions to the new version.

### Access Control

Two application roles are supported:

| Role | Responsibility |
| --- | --- |
| editor | Create, edit and request reviews |
| publisher | Editorial operations, approvals and publication |

This is a deliberately limited authorization model rather than a general-purpose IAM system.

### Revision History

Each content modification creates a versioned database record.

Restoring an earlier revision creates a new working revision rather than overwriting historical records.

The revision history is intended for application traceability. It is not a cryptographically tamper-proof audit log.

### Optimistic Concurrency

Version checks prevent concurrent editing operations from silently overwriting each other's changes.

## Project Structure

```text
content-manager/
|-- .github/workflows/
|-- db/
|   |-- migrations/
|   `-- schema.sql
|-- docs/
|   `-- decisions.md
|-- public/
|   |-- assets/
|   |-- index.php
|   |-- router.php
|   `-- .htaccess
|-- scripts/
|   |-- create_admin.php
|   `-- seed_demo.php
|-- src/
|   |-- Content.php
|   |-- Database.php
|   |-- PageRepository.php
|   |-- Security.php
|   `-- View.php
|-- tests/
|   |-- integration.php
|   `-- run.php
|-- .env.example
|-- CHANGELOG.md
`-- README.md
```

## Requirements

- PHP 8.3 with PDO MySQL
- MySQL 8.0
- Apache with mod_rewrite, or the PHP development server
- A dedicated application database

## Installation

Clone the repository:

```bash
git clone https://github.com/RafaelEdrd/content-manager.git
cd content-manager
```

Create a dedicated MySQL database and configure the application environment.

Required variables:

| Variable | Description |
| --- | --- |
| DB_HOST | MySQL hostname |
| DB_PORT | MySQL port |
| DB_NAME | Database name |
| DB_USER | Database username |
| DB_PASSWORD | Database password |
| APP_ENV | Application environment |

The `.env.example` file documents the expected configuration.

The application reads environment variables through PHP. It does not automatically parse `.env` files.

Import `db/schema.sql` into the dedicated database.

For existing installations, review the migration files before upgrading. Back up the database and disable writes during migrations.

## Administrator Setup

Configure the administrator credentials through environment variables:

- ADMIN_EMAIL
- ADMIN_PASSWORD
- ADMIN_ROLE

Run:

```bash
php scripts/create_admin.php
```

The password must contain at least 12 characters.

Remove administrative bootstrap credentials from the environment when they are no longer needed.

## Local Development

With PHP and the database configured, run:

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

Access the application at:

http://127.0.0.1:8000

Administration:

http://127.0.0.1:8000/admin/login

A synthetic content generator is available:

```bash
php scripts/seed_demo.php
```

It requires an existing editor account and does not replace existing pages.

## Security

The implementation includes:

- Password hashing and verification
- Session ID regeneration after authentication
- CSRF protection for POST requests
- HTML escaping for editorial content
- Prepared SQL statements
- Session cookie security attributes
- Content Security Policy
- Basic session-based login throttling
- Version checks for concurrent modifications
- Separate editor and publisher permissions

Editorial content is rendered as escaped plain text rather than unrestricted HTML.

The application should be deployed behind HTTPS with appropriate server-level restrictions, backups, monitoring and secure session configuration.

## Database Model

The application uses five principal tables.

| Table | Purpose |
| --- | --- |
| users | Editorial accounts and roles |
| pages | Current working copies |
| revisions | Versioned content history |
| editorial_reviews | Version-specific review decisions |
| publications | Publicly visible content snapshots |

The separation between `pages` and `publications` prevents unpublished edits from automatically affecting live content.

## Testing

Run domain and rendering tests:

```bash
php tests/run.php
```

Validate PHP syntax:

```bash
find public src scripts tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

Integration tests require a dedicated MySQL test database and explicit authorization:

```bash
CONTENT_MANAGER_TEST_DB=yes php tests/integration.php
```

**Warning:** integration tests delete data from the configured test database.

Never run them against a production database or a database containing information that must be retained.

The GitHub Actions workflow provisions MySQL 8.0 and PHP 8.3 to execute syntax validation, domain tests and database integration tests.

## Operational Considerations

Before deploying the application:

- Configure HTTPS and server-level access restrictions.
- Set the document root to `public/`.
- Use a dedicated MySQL account with limited privileges.
- Establish backups and database recovery procedures.
- Protect administrative credentials and sessions.
- Review migration procedures before upgrading.
- Confirm the full CI pipeline passes.

## Current Limitations

- No external authentication provider
- No media library or file uploads
- No rich-text HTML editor
- No multilingual content model
- No general-purpose workflow engine
- No cryptographically immutable audit log
- No confirmed production-readiness assessment

These boundaries are intentional for the current scope.

## Engineering Documentation

Architecture and design tradeoffs are documented in [Engineering Decisions](docs/decisions.md).

Version history is available in [CHANGELOG.md](CHANGELOG.md).

## License

No open-source license has been assigned. All rights are reserved unless a license is added.
