<?php
declare(strict_types=1);

namespace Site;

final class View
{
    public static function layout(string $title, string $content, bool $admin = false): void
    {
        $heading = Content::escape($title);
        $nav = $admin
            ? '<a href="/admin">Pages</a><form method="post" action="/admin/logout"><input type="hidden" name="csrf" value="' . Security::csrfToken() . '"><button type="submit">Sign out</button></form>'
            : '<a href="/">Home</a><a href="/admin">Editor</a>';
        echo '<!doctype html><html lang="en"><head><meta charset="UTF-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<meta name="referrer" content="strict-origin-when-cross-origin">';
        echo '<title>' . $heading . ' · Content Manager</title><link rel="stylesheet" href="/assets/site.css">';
        if ($admin) { echo '<script src="/assets/admin.js" defer></script>'; }
        echo '</head>';
        echo '<body><header class="shell"><a class="brand" href="/">Content Manager<span> / RA</span></a><nav aria-label="Main">' . $nav . '</nav></header>';
        echo '<main id="main" class="shell"><h1>' . $heading . '</h1>' . $content . '</main>';
        echo '<footer class="shell">Independent demonstration · Synthetic content</footer></body></html>';
    }

    public static function field(string $name, string $label, string $value = '', bool $long = false): string
    {
        $name = Content::escape($name);
        $label = Content::escape($label);
        $value = Content::escape($value);
        $field = $long
            ? '<textarea id="' . $name . '" name="' . $name . '" maxlength="12000" rows="9" required>' . $value . '</textarea>'
            : '<input id="' . $name . '" name="' . $name . '" value="' . $value . '" required>';
        return '<label for="' . $name . '">' . $label . '</label>' . $field;
    }

    public static function csrf(): string
    {
        return '<input type="hidden" name="csrf" value="' . Security::csrfToken() . '">';
    }

    public static function pageForm(?array $page = null, string $error = ''): string
    {
        $action = $page ? '/admin/pages/' . (int) $page['id'] : '/admin/pages';
        $data = $page ?? ['slug' => '', 'title' => '', 'body' => '', 'version' => 0];
        $status = $page ? '<p class="muted">State: ' . Content::escape($page['status']) . ' · Version ' . (int) $page['version'] . '</p>' : '';
        $message = $error !== '' ? '<p class="error" role="alert">' . Content::escape($error) . '</p>' : '';
        return $message . $status . '<form class="editor" method="post" action="' . $action . '">' . self::csrf()
            . '<input type="hidden" name="version" value="' . (int) $data['version'] . '">'
            . self::field('slug', 'URL slug', $data['slug'])
            . self::field('title', 'Page title', $data['title'])
            . self::field('body', 'Content (plain text)', $data['body'], true)
            . '<p class="muted" id="body-count" aria-live="polite"></p>'
            . '<button class="primary" type="submit">Save changes</button></form>';
    }
}
