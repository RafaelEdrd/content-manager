<?php
declare(strict_types=1);

namespace Site;

use DomainException;

final class Content
{
    public static function validate(string $slug, string $title, string $body): array
    {
        $slug = strtolower(trim($slug));
        $title = trim($title);
        $body = trim($body);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || strlen($slug) > 80) {
            throw new DomainException('Slug must use lowercase letters, numbers and hyphens.');
        }
        if (preg_match_all('/./us', $title) < 4 || preg_match_all('/./us', $title) > 120) {
            throw new DomainException('Title must contain 4 to 120 characters.');
        }
        if (preg_match_all('/./us', $body) < 20 || preg_match_all('/./us', $body) > 12000) {
            throw new DomainException('Content must contain 20 to 12000 characters.');
        }
        return ['slug' => $slug, 'title' => $title, 'body' => $body];
    }

    public static function excerpt(string $text, int $limit = 125): string
    {
        preg_match("/^(.{0,{$limit}})/us", trim($text), $match);
        return ($match[1] ?? "") . (strlen($text) > strlen($match[1] ?? "") ? "…" : "");
    }

    public static function escape(string|int|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function renderParagraphs(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/u', trim($text)) ?: [];
        return implode("\n", array_map(
            static fn (string $p): string => '<p>' . nl2br(self::escape(trim($p))) . '</p>',
            $paragraphs
        ));
    }
}
