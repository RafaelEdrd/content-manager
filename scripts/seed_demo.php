<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/PageRepository.php';

$db = \Site\Database::connect();
$user = $db->query("SELECT id FROM users WHERE role='editor' ORDER BY id LIMIT 1")->fetch();
if (!$user) { throw new RuntimeException('Create a separate editor account first.'); }
$repo = new \Site\PageRepository($db);
if (count($repo->all()) !== 0) { exit("Pages exist; seed skipped.\n"); }
$repo->create([
    'slug' => 'about',
    'title' => 'An independent product studio',
    'body' => "This synthetic website demonstrates an editorial workflow with separate draft and published states.\n\nThe administration panel provides controlled updates and revision history without a page builder.",
], (int) $user['id']);
$repo->create([
    'slug' => 'services',
    'title' => 'Web applications and integrations',
    'body' => "We design useful web applications with carefully scoped features, accessible interfaces and maintainable backend code.\n\nThis sample content is fictional and is not a customer testimonial.",
], (int) $user['id']);
print "Created two draft pages. Publish them in the editor.\n";
