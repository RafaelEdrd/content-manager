# Engineering decisions

- Plain-text content is not a limitation by accident. It prevents stored XSS through editorial HTML and keeps the first version maintainable.
- Publishing is an explicit transaction; editing a published page remains visible immediately. A future requirement for pending drafts of currently published pages would justify separate content versions and a review/publish workflow.
- Revision records are appended in the same DB transaction. This is an application history, not a cryptographically tamper-proof archive.
- Optimistic concurrency uses `WHERE version = ?` to avoid silently replacing another editor's changes.
- Only `public/` is exposed to the web server. Secrets, SQL, scripts and source files stay outside document root.
- The first version has one editor role; an RBAC system is not implemented without demand.

## v1: live snapshots are independent from working drafts

The original design updated a public page directly. `publications` is now a separate table, keyed by page ID, whose content changes only in the publisher action. The editor continues to work in `pages`; `revisions` records immutable snapshots of working changes. Restoring historical content creates a **new** revision and does not rewrite the live publication. Publishing updates by `page_id`, never via a slug-based `ON DUPLICATE KEY` that might accidentally overwrite another page. Failed transactions roll back both live and draft changes.

Roles are deliberately narrow (`editor`, `publisher`). There is no claim of multi-level editorial approval or production IAM.

## v1.1 RC1: boundaries

A review references an exact draft version; the publisher cannot approve the requester’s own submission. The draft and public snapshot remain separate. We intentionally add one narrow review table rather than a general-purpose workflow engine. MySQL integration must run before accepting this release.
