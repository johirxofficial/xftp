<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$query = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($query, 'UTF-8') > 80) {
    $query = mb_substr($query, 0, 80, 'UTF-8');
}

if (mb_strlen($query, 'UTF-8') < 1) {
    echo json_encode(['q' => '', 'items' => []]);
    exit;
}

$rows = ctg_search_index();
$matches = $rows ? ctg_search_index_query($rows, $query, 'relevance') : [];
$items = [];
foreach (array_slice($matches, 0, 6) as $row) {
    $items[] = [
        'title' => $row['title'],
        'year' => $row['year'],
        'kind' => $row['kind'] === 'series' ? 'series' : 'movie',
        'label' => $row['label'],
        'url' => ctg_title_url($row['path'], $row['source'] ?? null),
    ];
}

echo json_encode(['q' => $query, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
