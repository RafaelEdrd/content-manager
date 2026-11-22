<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/PageRepository.php';

// Never even connect before verifying explicit test intent.
if (getenv('CONTENT_MANAGER_TEST_DB') !== 'yes') { exit("Set CONTENT_MANAGER_TEST_DB=yes for dedicated test database.\n"); }
$db = \Site\Database::connect();
$db->exec('DELETE FROM editorial_reviews');
$db->exec('DELETE FROM publications');
$db->exec('DELETE FROM revisions');
$db->exec('DELETE FROM pages');
$db->exec('DELETE FROM users');
$db->exec("INSERT INTO users (email, display_name, password_hash) VALUES ('demo@example.test', 'Demo', 'test-only-hash')");
$userId = (int) $db->lastInsertId();
$db->exec("INSERT INTO users (email, display_name, password_hash, role) VALUES ('publisher@example.test', 'Publisher', 'test-only-hash', 'publisher')");
$publisherId = (int) $db->lastInsertId();
$pages = new \Site\PageRepository($db);
function approve(\Site\PageRepository $pages, int $pageId, int $version, int $editor, int $publisher): void
{
    $pages->requestReview($pageId, $version, $editor);
    $pages->decideReview($pageId, $version, $publisher, true, 'Synthetic editorial review');
}

$data = ['slug' => 'sample', 'title' => 'Sample page', 'body' => 'Enough content for synthetic test page.'];
$id = $pages->create($data, $userId);
if ($pages->bySlug('sample') !== null) throw new RuntimeException('Draft should not be public.');
try { $pages->changeStatus($id, 'published', 1, $publisherId); }
catch (\Site\Conflict) { /* Approval required. */ }
if ($pages->bySlug('sample')) throw new RuntimeException('Unreviewed page was published.');
$pages->requestReview($id, 1, $userId);
try { $pages->decideReview($id, 1, $userId, true, 'Editor is not a publisher'); }
catch (\Site\Conflict) { /* Publisher role required. */ }
try { $pages->decideReview($id, 1, $userId, true, 'Self review'); }
catch (\Site\Conflict) { /* Reviewer cannot be author. */ }
$pages->decideReview($id, 1, $publisherId, true, 'Editorial approval');
$pages->changeStatus($id, 'published', 1, $publisherId);
if (!$pages->bySlug('sample')) throw new RuntimeException('Published page missing.');
$pages->update($id, ['slug' => 'sample', 'title' => 'Updated title', 'body' => 'Updated synthetic content for the page.'], 2, $userId);
if (count($pages->revisions($id)) !== 3) throw new RuntimeException('Revision history wrong.');
try { $pages->changeStatus($id, 'published', 3, $publisherId); }
catch (\Site\Conflict) { /* Changed draft needs a fresh review. */ }
if ($pages->bySlug('sample')['title'] !== 'Sample page') throw new RuntimeException('Unreviewed draft leaked.');
if ($pages->bySlug('sample')['title'] !== 'Sample page') throw new RuntimeException('Draft leaked into public page.');
$pages->restore($id, 1, 3, $userId);
if ($pages->find($id)['title'] !== 'Sample page') throw new RuntimeException('Revision restore failed.');
if ($pages->bySlug('sample')['title'] !== 'Sample page') throw new RuntimeException('Published snapshot changed during restore.');
approve($pages, $id, 4, $userId, $publisherId);
$pages->changeStatus($id, 'published', 4, $publisherId);
if ($pages->bySlug('sample')['revision_version'] != 5) throw new RuntimeException('New publication incorrect.');
// A working slug is no longer tied to a live slug. A second publication must never
// hijack the first published URL via an UPSERT on the unique slug index.
$pages->update($id, ['slug'=>'new-sample','title'=>'Sample page','body'=>'Enough content for a new draft revision.'], 5, $userId);
$other = $pages->create(['slug'=>'other','title'=>'Other page','body'=>'A second independent synthetic public page.'], $userId);
approve($pages, $other, 1, $userId, $publisherId);
$pages->changeStatus($other, 'published', 1, $publisherId);
$pages->update($other, ['slug'=>'sample','title'=>'Other page','body'=>'A second independent synthetic public page.'], 2, $userId);
approve($pages, $other, 3, $userId, $publisherId);
try { $pages->changeStatus($other, 'published', 3, $publisherId); }
catch (\Site\Conflict) { /* Expected: original publication owns the slug. */ }
if ($pages->bySlug('sample')['page_id'] != $id) throw new RuntimeException('Live URL ownership was stolen.');
if ($pages->bySlug('other')['page_id'] != $other) throw new RuntimeException('Rejected publish changed the other live page.');
try { $pages->changeStatus($id, 'draft', 2, $userId); }
catch (\Site\Conflict) { echo "Integration tests passed.\n"; exit(0); }
throw new RuntimeException('Stale version should be rejected.');
