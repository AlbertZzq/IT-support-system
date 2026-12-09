<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/knowledge.php';
require_role('Requester');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }
verify_csrf();
$suggestions = kb_suggestions(kb_articles(db()), mb_substr((string) ($_POST['title'] ?? ''), 0, 200),
    mb_substr((string) ($_POST['description'] ?? ''), 0, 4000), (int) ($_POST['category_id'] ?? 0));
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(array_map(fn($a) => ['title' => $a['title'], 'category' => $a['category'],
    'url' => portal_url('knowledge_base.php', ['id' => $a['id']])], $suggestions), JSON_THROW_ON_ERROR);
