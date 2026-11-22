<?php
declare(strict_types=1);

namespace Site;

use DomainException;
use PDO;
use PDOException;
use Throwable;

final class Conflict extends DomainException {}

/** Working copies and publications are separate. Publishing is a transaction. */
final class PageRepository
{
    public function __construct(private readonly PDO $db) {}

    public function published(): array
    {
        return $this->db->query('SELECT slug, title, body, published_at AS updated_at
            FROM publications ORDER BY published_at DESC, page_id DESC')->fetchAll();
    }

    public function bySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM publications WHERE slug = ?');
        $stmt->execute([$slug]);
        return $stmt->fetch() ?: null;
    }

    public function all(): array
    {
        return $this->db->query('SELECT p.id, p.slug, p.title, p.status, p.version,
            pub.revision_version AS published_version, p.updated_at
            FROM pages p LEFT JOIN publications pub ON pub.page_id=p.id
            ORDER BY p.updated_at DESC, p.id DESC')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT p.*, pub.revision_version AS published_version,
            pub.slug AS published_slug, pub.published_at
            FROM pages p LEFT JOIN publications pub ON pub.page_id=p.id WHERE p.id=?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function revisions(int $pageId): array
    {
        $stmt = $this->db->prepare('SELECT version, title, status, author_id, created_at
            FROM revisions WHERE page_id = ? ORDER BY version DESC');
        $stmt->execute([$pageId]);
        return $stmt->fetchAll();
    }

    public function create(array $content, int $authorId): int
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("INSERT INTO pages (slug,title,body,status,version)
                VALUES (?,?,?,'draft',1)");
            $stmt->execute([$content['slug'], $content['title'], $content['body']]);
            $id = (int) $this->db->lastInsertId();
            $this->saveRevision($id, 1, $content, 'draft', $authorId);
            $this->db->commit();
            return $id;
        } catch (Throwable $error) {
            $this->rollback($error);
        }
    }

    public function update(int $pageId, array $content, int $version, int $authorId): void
    {
        $this->db->beginTransaction();
        try {
            $this->updateWorkingCopy($pageId, $version, $content);
            $this->saveRevision($pageId, $version + 1, $content, 'draft', $authorId);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollback($error);
        }
    }

    /** Restore a historical working copy as a NEW draft revision, never directly to public. */
    public function restore(int $pageId, int $revision, int $expected, int $authorId): void
    {
        $stmt = $this->db->prepare('SELECT title,body FROM revisions WHERE page_id=? AND version=?');
        $stmt->execute([$pageId, $revision]);
        $previous = $stmt->fetch();
        $current = $this->find($pageId);
        if (!$previous || !$current) {
            throw new Conflict('Revision not found.');
        }
        $this->update($pageId, ['slug' => $current['slug'], 'title' => $previous['title'],
            'body' => $previous['body']], $expected, $authorId);
    }

    /** Each requested review is bound to an exact working-copy version. */
    public function reviewForVersion(int $pageId, int $version): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM editorial_reviews
            WHERE page_id=? AND draft_version=?');
        $stmt->execute([$pageId, $version]);
        return $stmt->fetch() ?: null;
    }

    public function requestReview(int $pageId, int $version, int $authorId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT version FROM pages WHERE id=? FOR UPDATE');
            $stmt->execute([$pageId]);
            $current = $stmt->fetchColumn();
            if ($current === false || (int) $current !== $version) {
                throw new Conflict('Page changed; refresh the draft before requesting review.');
            }
            $stmt = $this->db->prepare('INSERT INTO editorial_reviews
                (page_id,draft_version,requested_by,status) VALUES (?,?,?,\'pending\')');
            $stmt->execute([$pageId,$version,$authorId]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollback($error);
        }
    }

    private function assertPublisher(int $userId): void
    {
        $stmt = $this->db->prepare("SELECT role FROM users WHERE id=? AND active=1");
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn() !== 'publisher') {
            throw new Conflict('An active publisher account is required.');
        }
    }

    public function decideReview(int $pageId, int $version, int $reviewer,
                                 bool $approve, string $note): void
    {
        $note = trim($note);
        if (!$approve && (strlen($note) < 10 || strlen($note) > 500)) {
            throw new DomainException('Rejection requires a reason between 10 and 500 characters.');
        }
        if (strlen($note) > 500) {
            throw new DomainException('Review note is too long.');
        }
        $this->db->beginTransaction();
        try {
            $this->assertPublisher($reviewer);
            $stmt = $this->db->prepare('SELECT version FROM pages WHERE id=? FOR UPDATE');
            $stmt->execute([$pageId]);
            if ((int) $stmt->fetchColumn() !== $version) {
                throw new Conflict('Draft changed since review was requested.');
            }
            $stmt = $this->db->prepare('SELECT id, requested_by, status FROM editorial_reviews
                WHERE page_id=? AND draft_version=? FOR UPDATE');
            $stmt->execute([$pageId,$version]);
            $review = $stmt->fetch();
            if (!$review || $review['status'] !== 'pending') {
                throw new Conflict('No pending review for this draft version.');
            }
            if ((int) $review['requested_by'] === $reviewer) {
                throw new Conflict('You cannot review a draft you submitted.');
            }
            $stmt = $this->db->prepare('UPDATE editorial_reviews
                SET status=?, reviewed_by=?, note=?, reviewed_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$approve ? 'approved' : 'rejected',$reviewer,$note,$review['id']]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollback($error);
        }
    }

    public function changeStatus(int $pageId, string $next, int $version, int $authorId): void
    {
        if (!in_array($next, ['draft','published'], true)) {
            throw new DomainException('Unsupported status.');
        }
        $this->db->beginTransaction();
        try {
            $this->assertPublisher($authorId);
            $current = $this->find($pageId);
            if (!$current) {
                throw new Conflict('Page not found.');
            }
            if ($next === 'published') {
                $stmt = $this->db->prepare('SELECT status FROM editorial_reviews
                    WHERE page_id=? AND draft_version=?');
                $stmt->execute([$pageId, $version]);
                if ($stmt->fetchColumn() !== 'approved') {
                    throw new Conflict('This draft version requires independent review approval.');
                }
            }
            $stmt = $this->db->prepare('UPDATE pages SET status=?, version=version+1
                WHERE id=? AND version=?');
            $stmt->execute([$next, $pageId, $version]);
            if ($stmt->rowCount() !== 1) {
                throw new Conflict('Page changed while you were editing. Refresh before retrying.');
            }
            if ($next === 'published') {
                // Lock the publication by page ID, never UPSERT on a shared slug index.
                // An UPSERT could otherwise overwrite another page with a matching slug.
                $stmt = $this->db->prepare('SELECT page_id FROM publications WHERE page_id=? FOR UPDATE');
                $stmt->execute([$pageId]);
                $exists = $stmt->fetchColumn() !== false;
                if ($exists) {
                    $stmt = $this->db->prepare('UPDATE publications SET slug=?,title=?,body=?,
                        revision_version=?,publisher_id=?,published_at=CURRENT_TIMESTAMP WHERE page_id=?');
                    $stmt->execute([$current['slug'],$current['title'],$current['body'],
                        $version + 1,$authorId,$pageId]);
                } else {
                    $stmt = $this->db->prepare('INSERT INTO publications
                        (slug,title,body,revision_version,publisher_id,page_id) VALUES (?,?,?,?,?,?)');
                    $stmt->execute([$current['slug'],$current['title'],$current['body'],
                        $version + 1,$authorId,$pageId]);
                }
            } else {
                $stmt = $this->db->prepare('DELETE FROM publications WHERE page_id=?');
                $stmt->execute([$pageId]);
            }
            $this->saveRevision($pageId, $version + 1,
                ['title'=>$current['title'],'body'=>$current['body']], $next, $authorId);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollback($error);
        }
    }

    private function updateWorkingCopy(int $id, int $version, array $data): void
    {
        $stmt = $this->db->prepare('UPDATE pages SET slug=?,title=?,body=?,version=version+1
            WHERE id=? AND version=?');
        $stmt->execute([$data['slug'],$data['title'],$data['body'],$id,$version]);
        if ($stmt->rowCount() !== 1) {
            throw new Conflict('Page changed while you were editing. Refresh before retrying.');
        }
    }

    private function saveRevision(int $id, int $version, array $data, string $status, int $author): void
    {
        $stmt = $this->db->prepare('INSERT INTO revisions
            (page_id,version,title,body,status,author_id) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$id,$version,$data['title'],$data['body'],$status,$author]);
    }

    private function rollback(Throwable $error): never
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            throw new Conflict('The slug or review for this version is already registered.', 0, $error);
        }
        throw $error;
    }
}
