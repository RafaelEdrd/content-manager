<?php
declare(strict_types=1);

use Site\Content;
use Site\Database;
use Site\PageRepository;
use Site\Security;
use Site\View;

require dirname(__DIR__) . '/src/Content.php';
require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/PageRepository.php';
require dirname(__DIR__) . '/src/Security.php';
require dirname(__DIR__) . '/src/View.php';

Security::session();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'; script-src 'self'; style-src 'self'");

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}
function notFound(): never
{
    http_response_code(404);
    View::layout('Not found', '<p>This page does not exist.</p>');
    exit;
}
function failForm(string $message, ?array $page = null): never
{
    http_response_code(422);
    View::layout('Edit page', View::pageForm($page, $message), true);
    exit;
}
function postValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

if ($method === 'POST') {
    Security::assertCsrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null);
}

try {
    $db = Database::connect();
    $pages = new PageRepository($db);

    if ($path === '/' && $method === 'GET') {
        $cards = '';
        foreach ($pages->published() as $item) {
            $cards .= '<a class="card" href="/p/' . Content::escape($item['slug']) . '"><span class="eyebrow">Published page</span><h2>'
                . Content::escape($item['title']) . '</h2><p>' . Content::escape(Content::excerpt($item['body'])) . '</p></a>';
        }
        View::layout('Content managed without vendor lock-in',
            '<p class="lead">A small editorial system. The public site serves approved content; editors manage drafts, reviews and publication from one place.</p>'
            . '<section class="grid">' . ($cards ?: '<p>No published pages yet.</p>') . '</section>');
        exit;
    }
    if ($method === 'GET' && preg_match('#^/p/([a-z0-9-]+)$#D', $path, $match)) {
        $page = $pages->bySlug($match[1]);
        if ($page === null) notFound();
        View::layout($page['title'], '<article class="body-copy">' . Content::renderParagraphs($page['body']) . '</article>');
        exit;
    }
    if ($path === '/admin/login' && $method === 'GET') {
        View::layout('Editor access', '<div class="narrow"><p class="muted">Restricted to authorized editors.</p>'
            . '<form class="editor" method="post" action="/admin/login">' . View::csrf()
            . '<label for="email">Email</label><input id="email" type="email" name="email" autocomplete="username" required>'
            . '<label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required>'
            . '<button class="primary">Sign in</button></form></div>');
        exit;
    }
    if ($path === '/admin/login' && $method === 'POST') {
        $limit = $_SESSION['login_limit'] ?? ['until' => 0, 'attempts' => 0];
        if ($limit['until'] > time()) {
            http_response_code(429);
            View::layout('Login temporarily unavailable', '<p>Try again later.</p>');
            exit;
        }
        if (Security::authenticate($db, postValue('email'), postValue('password'))) {
            unset($_SESSION['login_limit']);
            redirect('/admin');
        }
        $attempts = ($limit['attempts'] ?? 0) + 1;
        $_SESSION['login_limit'] = $attempts >= 5
            ? ['until' => time() + 900, 'attempts' => 0]
            : ['until' => 0, 'attempts' => $attempts];
        http_response_code(401);
        View::layout('Access denied', '<p>Invalid credentials. <a href="/admin/login">Try again</a>.</p>');
        exit;
    }
    if ($path === '/admin/logout' && $method === 'POST') {
        Security::logout();
        redirect('/');
    }
    if (str_starts_with($path, '/admin')) {
        $identity = Security::currentEditor($db);
        $adminId = $identity['id'];
        $canPublish = $identity['role'] === 'publisher';
        if ($path === '/admin' && $method === 'GET') {
            $rows = '';
            foreach ($pages->all() as $page) {
                $rows .= '<tr><td>' . Content::escape($page['title']) . '</td><td>' . Content::escape($page['status'])
                    . '</td><td>v' . (int) $page['version'] . '</td><td><a href="/admin/pages/' . (int) $page['id'] . '/edit">Edit</a></td></tr>';
            }
            View::layout('Pages', '<p><a class="button" href="/admin/pages/new">Create page</a></p><div class="table-scroll"><table><thead><tr><th>Title</th><th>Status</th><th>Version</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>', true);
            exit;
        }
        if ($path === '/admin/pages/new' && $method === 'GET') {
            View::layout('New page', View::pageForm(), true);
            exit;
        }
        if ($path === '/admin/pages' && $method === 'POST') {
            $content = Content::validate(postValue('slug'), postValue('title'), postValue('body'));
            redirect('/admin/pages/' . $pages->create($content, $adminId) . '/edit');
        }
        if (preg_match('#^/admin/pages/(\d+)(?:/(edit|preview|publish|unpublish|revisions|restore|request-review|review-approve|review-reject))?$#D', $path, $match)) {
            $id = (int) $match[1];
            $mode = $match[2] ?? '';
            $page = $pages->find($id);
            if ($page === null) notFound();
            if ($method === 'GET' && $mode === 'edit') {
                $live = $page['published_version'] !== null;
                $pending = $live && (int) $page['published_version'] !== (int) $page['version'];
                $notice = $pending ? '<p class="muted">Unpublished edits. Public version: v' . (int) $page['published_version'] . '</p>' : '';
                $extras = '<div class="actions">';
                $review = $pages->reviewForVersion($id, (int) $page['version']);
                if (!$review) {
                    $extras .= '<form method="post" action="/admin/pages/' . $id . '/request-review">'
                        . View::csrf() . '<input type="hidden" name="version" value="' . (int) $page['version']
                        . '"><button type="submit">Request review</button></form>';
                } else {
                    $extras .= '<p class="muted">Review: ' . Content::escape($review['status']) . '</p>';
                    if ($canPublish && $review['status'] === 'pending') {
                        $extras .= '<form method="post" action="/admin/pages/' . $id . '/review-approve">'
                            . View::csrf() . '<input type="hidden" name="version" value="' . (int) $page['version']
                            . '"><button type="submit">Approve draft</button></form>';
                        $extras .= '<form method="post" action="/admin/pages/' . $id . '/review-reject">'
                            . View::csrf() . '<input type="hidden" name="version" value="' . (int) $page['version']
                            . '"><label>Reason <input name="note" minlength="10" maxlength="500" required></label>'
                            . '<button type="submit">Reject draft</button></form>';
                    }
                }
                if ($canPublish && $review && $review['status'] === 'approved') {
                    $extras .= '<form method="post" action="/admin/pages/' . $id . '/publish">' . View::csrf()
                        . '<input type="hidden" name="version" value="' . (int) $page['version'] . '"><button type="submit">Publish current draft</button></form>';
                }
                if ($canPublish && $live) {
                    $extras .= '<form method="post" action="/admin/pages/' . $id . '/unpublish">' . View::csrf()
                        . '<input type="hidden" name="version" value="' . (int) $page['version'] . '"><button type="submit">Unpublish</button></form>';
                }
                $extras .= '<a href="/admin/pages/' . $id . '/preview">Preview draft</a>'
                    . '<a href="/admin/pages/' . $id . '/revisions">Revision history</a></div>';
                $extras = $notice . $extras;
                View::layout('Edit page', View::pageForm($page) . $extras, true);
                exit;
            }
            if ($method === 'GET' && $mode === 'preview') {
                header('Cache-Control: no-store');
                View::layout('Draft preview: ' . $page['title'],
                    '<p class="muted">This draft is not public.</p><article class="body-copy">'
                    . Content::renderParagraphs($page['body']) . '</article>', true);
                exit;
            }
            if ($method === 'GET' && $mode === 'revisions') {
                $items = '';
                foreach ($pages->revisions($id) as $rev) {
                    $items .= '<li>Version ' . (int) $rev['version'] . ' · ' . Content::escape($rev['status'])
                        . ' · ' . Content::escape($rev['created_at'])
                        . '<form method="post" action="/admin/pages/' . $id . '/restore">' . View::csrf()
                        . '<input type="hidden" name="version" value="' . (int) $page['version'] . '">'
                        . '<input type="hidden" name="revision" value="' . (int) $rev['version'] . '">'
                        . '<button type="submit">Restore as draft</button></form></li>';
                }
                View::layout('Revision history', '<ol>' . $items . '</ol><a href="/admin/pages/' . $id . '/edit">Back</a>', true);
                exit;
            }
            if ($method === 'POST' && $mode === '') {
                $content = Content::validate(postValue('slug'), postValue('title'), postValue('body'));
                $pages->update($id, $content, (int) postValue('version'), $adminId);
                redirect('/admin/pages/' . $id . '/edit');
            }
            if ($method === 'POST' && $mode === 'restore') {
                $pages->restore($id, (int) postValue('revision'), (int) postValue('version'), $adminId);
                redirect('/admin/pages/' . $id . '/edit');
            }
            if ($method === 'POST' && $mode === 'request-review') {
                $pages->requestReview($id, (int) postValue('version'), $adminId);
                redirect('/admin/pages/' . $id . '/edit');
            }
            if ($method === 'POST' && in_array($mode, ['review-approve','review-reject'], true)) {
                if (!$canPublish) {
                    http_response_code(403);
                    View::layout('Forbidden', '<p>Publisher role required.</p>', true);
                    exit;
                }
                $pages->decideReview($id, (int) postValue('version'), $adminId,
                    $mode === 'review-approve', postValue('note'));
                redirect('/admin/pages/' . $id . '/edit');
            }
            if ($method === 'POST' && in_array($mode, ['publish', 'unpublish'], true)) {
                if (!$canPublish) {
                    http_response_code(403);
                    View::layout('Forbidden', '<p>Publisher role required.</p>', true);
                    exit;
                }
                $pages->changeStatus($id, $mode === 'publish' ? 'published' : 'draft',
                    (int) postValue('version'), $adminId);
                redirect('/admin/pages/' . $id . '/edit');
            }
        }
    }
    notFound();
} catch (\Site\Conflict $e) {
    http_response_code(409);
    View::layout('Conflict', '<p>' . Content::escape($e->getMessage()) . '</p><p><a href="/admin">Back to pages</a></p>', true);
} catch (\DomainException $e) {
    failForm($e->getMessage());
} catch (\Throwable $e) {
    $incident = bin2hex(random_bytes(6));
    error_log('content_manager incident=' . $incident . ' type=' . get_class($e));
    http_response_code(500);
    View::layout('Temporary error', '<p>Could not complete the request. Reference: ' . $incident . '</p>');
}
