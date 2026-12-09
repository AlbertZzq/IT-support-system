<?php
// All discovery, including staff previews of related articles, defaults to published.
function kb_articles(PDO $pdo, string $status = 'Published', int $category = 0, string $query = ''): array
{
    $stmt = $pdo->prepare("SELECT k.*, c.category_name FROM knowledge_base k
        JOIN categories c USING(category_id) WHERE k.status = ? AND (? = 0 OR k.category_id = ?)
        AND LOCATE(?, CONCAT_WS(' ', k.title, k.problem_description, k.solution_text, c.category_name)) > 0
        ORDER BY k.updated_at DESC, k.kb_id DESC");
    $stmt->execute([$status, $category, $category, $query]);
    return $stmt->fetchAll();
}

function kb_words(string $text): array
{
    $text = preg_replace('/wi[\s-]?fi/iu', 'wifi', mb_strtolower($text));
    preg_match_all('/[\p{L}\p{N}]{2,}/u', $text, $matches);
    return array_diff(array_unique($matches[0]), explode(' ', 'the a an it in on at my to of not is are was for from with and or can cannot after when this that does have has help issue problem please work working'));
}

function kb_suggestions(array $articles, string $title, string $description, int $category): array
{
    $terms = array_fill_keys(kb_words($description), 1);
    foreach (kb_words($title) as $word) { $terms[$word] = 2; }
    $ranked = [];
    foreach ($articles as $article) {
        $score = 0;
        foreach (['title' => 6, 'problem_description' => 3, 'category_name' => 2, 'solution_text' => 1] as $field => $weight) {
            foreach (kb_words($article[$field] ?? '') as $word) { $score += ($terms[$word] ?? 0) * $weight; }
        }
        $sameCategory = $category === (int) $article['category_id'];
        if (!$score && ($terms || !$sameCategory)) { continue; }
        $ranked[] = ['id' => (int) $article['kb_id'], 'title' => $article['title'], 'category' => $article['category_name'], 'score' => $score + (int) $sameCategory];
    }
    usort($ranked, fn($a, $b) => ($b['score'] <=> $a['score']) ?: ($a['id'] <=> $b['id']));
    return array_slice($ranked, 0, 3);
}
