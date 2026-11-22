<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Content.php';

use Site\Content;

function check(bool $value, string $message): void
{
    if (!$value) { throw new RuntimeException($message); }
}

$valid = Content::validate(' Site-Launch ', 'Website launch', 'An example page with enough text to be valid.');
check($valid['slug'] === 'site-launch', 'slug normalization');
check(Content::escape('<script>') === '&lt;script&gt;', 'HTML encoding');
check(str_contains(Content::renderParagraphs('A & B'), 'A &amp; B'), 'paragraph encoding');
foreach (['hello/world', '../escape', 'Invalid Slug', '--', ''] as $invalid) {
    try { Content::validate($invalid, 'Website launch', 'An example page with enough text to be valid.'); }
    catch (DomainException) { continue; }
    throw new RuntimeException("Invalid slug accepted: $invalid");
}
try { Content::validate('valid-slug', 'No', 'An example page with enough text to be valid.'); }
catch (DomainException) { echo "Domain and escaping tests passed.\n"; exit(0); }
throw new RuntimeException('Short title accepted');
