<?php
require_once __DIR__ . '/../includes/knowledge.php';
$row = fn($id, $title, $problem = '', $body = '', $category = 1) =>
    ['kb_id'=>$id, 'title'=>$title, 'problem_description'=>$problem, 'solution_text'=>$body, 'category_id'=>$category, 'category_name'=>'Network'];
$items = [$row(8,'Network guide','Reconnect Wi-Fi'), $row(3,'Wi-Fi setup'),
    $row(5,'Check signal','','Test your wifi'), $row(6,'WI FI setup'),
    $row(7,'Printer queue','','Clear a print job',2)];
function ids(array $items, string $title, string $description, int $category = 0): array
{
    return array_column(kb_suggestions($items, $title, $description, $category), 'id');
}
$checks = [
    [ids($items,'Wifi','','0'), [3,6,8]],
    [ids(array_reverse($items),'Wi-Fi',''), [3,6,8]],
    [ids($items,'','The printer is not working'), [7]],
    [ids($items,'unknownword','',1), []],
    [ids($items,'','',2), [7]],
    [ids($items,'',''), []],
    [ids($items,'wifi wifi wifi',''), ids($items,'wifi','')],
    [ids([$row(1,'Printer'), $row(2,'Wi-Fi')],'Wi-Fi','printer'), [2,1]],
];
foreach ($checks as [$actual,$expected]) {
    if ($actual !== $expected) { throw new RuntimeException(json_encode([$actual,$expected])); }
}
echo "PASS: 8 matching checks (title/body weighting, Wi-Fi normalization, ties, limits, empty, category and unmatched input).\n";
