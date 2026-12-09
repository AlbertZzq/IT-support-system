<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/knowledge.php';
$role = require_portal_role();
$admin = $role === 'Administrator';
$embedded = $role === 'Requester' && ($_GET['embedded'] ?? '') === '1';
$url = fn(array $params = []) => portal_url('knowledge_base.php', $params + ($embedded ? ['embedded' => 1] : []));
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$userId = current_user()['user_id'];
$states = ['Draft', 'Published', 'Archived'];
$article = null;
if ($id) {
    $stmt = $pdo->prepare('SELECT k.*, c.category_name FROM knowledge_base k JOIN categories c USING(category_id)
        WHERE k.kb_id = ?' . ($admin ? '' : " AND k.status = 'Published'"));
    $stmt->execute([$id]);
    $article = $stmt->fetch();
    if (!$article) { http_response_code(404); exit('Article not found.'); }
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';
    if (in_array($action, ['vote','solved'], true)) {
        if (!$article || $article['status'] !== 'Published' || ($action === 'solved' && $role !== 'Requester')) {
            http_response_code(403); exit('This action is unavailable.');
        }
        // Recheck publication at the write, even if an administrator archived the article meanwhile.
        if ($action === 'vote') {
            $vote = $_POST['helpful'] ?? '';
            if (!in_array($vote, ['0','1'], true)) { http_response_code(422); exit('Select Yes or No.'); }
            $pdo->prepare("INSERT INTO kb_feedback (kb_id,user_id,helpful)
                SELECT kb_id,?,? FROM knowledge_base WHERE kb_id=? AND status='Published'
                ON DUPLICATE KEY UPDATE helpful=VALUES(helpful)")->execute([$userId, $vote, $id]);
            flash('success', 'Your helpfulness vote was saved.');
        } else {
            $pdo->prepare("INSERT INTO kb_feedback (kb_id,user_id,solved_at)
                SELECT kb_id,?,NOW() FROM knowledge_base WHERE kb_id=? AND status='Published'
                ON DUPLICATE KEY UPDATE solved_at=COALESCE(solved_at,VALUES(solved_at))")->execute([$userId, $id]);
            flash('success', 'Resolution recorded. No ticket was created.');
        }
        header('Location: ' . $url(['id' => $id]), true, 303); exit;
    }
    if (!$admin || $action !== 'save') { access_failure('Knowledge Article',(string)$id,'Article administration denied.'); http_response_code(403); exit('Only administrators can manage articles.'); }
    $title = trim($_POST['title'] ?? '');
    $problem = trim($_POST['problem_description'] ?? '');
    $solution = trim($_POST['solution_text'] ?? '');
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $status = $_POST['status'] ?? 'Draft';
    $category = $pdo->prepare('SELECT category_id FROM categories WHERE category_id = ?');
    $category->execute([$categoryId]);
    if ($title === '' || mb_strlen($title) > 200 || $problem === '' || mb_strlen($problem) > 2000 || $solution === '' || mb_strlen($solution) > 10000 || !$category->fetchColumn() || !in_array($status, $states, true)) {
        $error = 'Enter a title, problem, troubleshooting steps, valid category and publication state within the limits shown.';
    } else {
        $values = [$title, $categoryId, $problem, $solution, $status];
        $pdo->beginTransaction();
        $previous=$id?auto_query($pdo,'SELECT status FROM knowledge_base WHERE kb_id=? FOR UPDATE',[$id])->fetchColumn():null;
        if ($id) {
            $pdo->prepare('UPDATE knowledge_base SET title=?, category_id=?, problem_description=?, solution_text=?, status=? WHERE kb_id=?')->execute([...$values, $id]);
        } else {
            $pdo->prepare('INSERT INTO knowledge_base (title,category_id,problem_description,solution_text,status) VALUES (?,?,?,?,?)')->execute($values);
            $id = (int) $pdo->lastInsertId();
        }
        audit_event($pdo,current_user(),$previous===null?'Article Created':($previous===$status?'Article Updated':'Publication Changed'),'Knowledge Article',(string)$id,($previous??'New').' -> '.$status);
        $pdo->commit();
        flash('success', 'Article saved.');
        header('Location: ' . $url(['id' => $id]), true, 303); exit;
    }
}
$categories = select_options($pdo, 'categories', 'category_id', 'category_name');
$pageTitle = 'Knowledge Base';
if ($article) {
    $related = array_slice(array_filter(kb_articles($pdo, 'Published', (int) $article['category_id']),
        fn($a) => (int) $a['kb_id'] !== $id), 0, 3);
    $steps = preg_split('/\R+/u', trim($article['solution_text']));
    if (count($steps) === 1) { $steps = preg_split('/(?<=[.!?])\s+(?=[A-Z])/u', $steps[0]); }
    $stmt = $pdo->prepare('SELECT helpful, solved_at FROM kb_feedback WHERE kb_id=? AND user_id=?');
    $stmt->execute([$id,$userId]);
    $mine = $stmt->fetch();
    if ($admin) {
        $stmt = $pdo->prepare('SELECT COUNT(CASE WHEN helpful=1 THEN 1 END) yes_votes, COUNT(CASE WHEN helpful=0 THEN 1 END) no_votes, COUNT(solved_at) resolutions FROM kb_feedback WHERE kb_id=?');
        $stmt->execute([$id]); $totals = $stmt->fetch();
    }
} else {
    $keyword = trim($_GET['q'] ?? '');
    $filterCategory = (int) ($_GET['category'] ?? 0);
    $state = $admin && in_array($_GET['state'] ?? '', $states, true) ? $_GET['state'] : 'Published';
    $articles = kb_articles($pdo, $state, $filterCategory, $keyword);
    $discover = $keyword === '' && !$filterCategory && $state === 'Published';
    if ($discover) {
        $popular = $pdo->query("SELECT k.kb_id,k.title,COUNT(*) supporters FROM knowledge_base k
            JOIN kb_feedback f USING(kb_id) WHERE k.status='Published' AND (f.helpful=1 OR f.solved_at IS NOT NULL)
            GROUP BY k.kb_id,k.title ORDER BY supporters DESC,k.kb_id LIMIT 3")->fetchAll();
    }
}
if (!$embedded) { require __DIR__ . '/includes/header.php'; }
else { ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Knowledge article</title><link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css"><link rel="stylesheet" href="<?= BASE_URL ?>/assets/workspace.css?v=phase5"></head>
<body class="dashboard-app"><main class="kb-reader"><?php display_flash(); ?>
<?php } ?>
<?php if (!$embedded): ?><header class="page-heading"><div><p class="eyebrow">Self-service support</p><h1>Knowledge Base</h1><p class="muted">Find a fix before opening a support ticket.</p></div>
<?php if ($article): ?><a class="button secondary" href="<?= e($url()) ?>">All articles</a><?php elseif ($admin): ?><a class="button" href="<?= e($url(['compose'=>1])) ?>#article-editor">New article</a><?php endif; ?></header><?php endif; ?>
<?php if ($article): ?>
<article class="panel kb-article"><span class="badge info"><?= e($article['category_name']) ?></span> <?php if ($admin): ?><span class="badge neutral"><?= e($article['status']) ?></span><?php endif; ?>
<h2><?= e($article['title']) ?></h2><small class="muted">Last updated: <?= e($article['updated_at']) ?></small>
<h3>Problem</h3><p><?= nl2br(e($article['problem_description'] ?: $article['title'])) ?></p>
<h3>Troubleshooting steps</h3><ol><?php foreach ($steps as $step): ?><li><?= e($step) ?></li><?php endforeach; ?></ol>
<?php if ($article['status'] === 'Published'): ?>
<form method="post" class="kb-feedback"><?= csrf_field() ?><input type="hidden" name="action" value="vote"><strong>Was this helpful?</strong>
<?php foreach (['Yes','No'] as $i => $label): $value = 1-$i; ?><button class="secondary small" name="helpful" value="<?= $value ?>" aria-pressed="<?= isset($mine['helpful']) && (int) $mine['helpful'] === $value ? 'true' : 'false' ?>"><?= $label ?></button><?php endforeach; ?></form>
<?php if ($role === 'Requester'): ?><div class="kb-outcome"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="solved"><button type="submit" <?= !empty($mine['solved_at']) ? 'disabled' : '' ?>><?= !empty($mine['solved_at']) ? 'Marked as solved' : 'This solved my problem' ?></button></form>
<a class="button secondary" data-return-ticket href="<?= BASE_URL ?>/requester/submit_ticket.php?article=<?= $id ?>">I still need support</a>
<?php if (!empty($mine['solved_at'])): ?><a href="<?= BASE_URL ?>/requester/dashboard.php" target="_top">Finish and return to my tickets</a><?php endif; ?></div><?php endif; endif; ?>
</article>
<section class="panel kb-links"><h2>Related articles</h2><?php if (!$related): ?><p class="muted">No other published guides in this category yet.</p><?php endif; ?>
<?php foreach ($related as $item): ?><a href="<?= e($url(['id'=>$item['kb_id']])) ?>"><?= e($item['title']) ?></a><?php endforeach; ?></section>
<?php if ($admin): ?><section class="panel"><h2>Reader feedback</h2><p><?= (int) $totals['yes_votes'] ?> helpful &middot; <?= (int) $totals['no_votes'] ?> not helpful &middot; <?= (int) $totals['resolutions'] ?> self-service resolutions</p></section><?php endif; ?>
<?php else: ?>
<form method="get" class="panel kb-search"><input type="hidden" name="role" value="<?= e($role) ?>">
<label>Search articles<input type="search" name="q" value="<?= e($keyword) ?>" placeholder="Try a symptom, device or error"></label>
<label>Category<select name="category"><option value="">All categories</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['category_id'] ?>" <?= (int) $c['category_id'] === $filterCategory ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?></select></label>
<?php if ($admin): ?><label>Publication state<select name="state"><?php foreach ($states as $s): ?><option <?= $s === $state ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></label><?php endif; ?><button>Search</button></form>
<?php if ($discover): ?><div class="two-column kb-discover">
<section class="panel kb-links"><h2>Popular troubleshooting articles</h2><?php if (!$popular): ?><p class="muted">Reader recommendations will appear here after the first helpful vote or self-service resolution.</p><?php endif; ?>
<?php foreach ($popular as $a): ?><a href="<?= e($url(['id'=>$a['kb_id']])) ?>"><?= e($a['title']) ?> <small><?= (int) $a['supporters'] ?> reader(s)</small></a><?php endforeach; ?></section>
<section class="panel kb-links"><h2>Recently updated</h2><?php foreach (array_slice($articles,0,3) as $a): ?><a href="<?= e($url(['id'=>$a['kb_id']])) ?>"><?= e($a['title']) ?> <small><?= e(substr($a['updated_at'],0,10)) ?></small></a><?php endforeach; ?><?php if (!$articles): ?><p>No published updates yet.</p><?php endif; ?></section></div><?php endif; ?>
<section class="panel kb-results"><h2><?= $discover ? 'Article directory' : 'Search results' ?> <span class="count-pill"><?= count($articles) ?></span></h2>
<?php if (!$articles): ?><p class="muted">No matching articles. Try a different keyword or category.</p><?php endif; ?>
<?php foreach ($articles as $a): ?><article class="comment"><span class="badge info"><?= e($a['category_name']) ?></span><h3><a href="<?= e($url(['id'=>$a['kb_id']])) ?>"><?= e($a['title']) ?></a></h3><p><?= e(mb_strimwidth($a['problem_description'] ?: $a['solution_text'],0,160,'...')) ?></p></article><?php endforeach; ?></section>
<?php if ($role === 'Requester'): ?><a class="button secondary" data-return-ticket href="<?= BASE_URL ?>/requester/submit_ticket.php">Still need help? Create ticket</a><?php endif; endif; ?>
<?php if ($admin): ?>
<details class="panel kb-editor" id="article-editor" <?= $error || (!$article && ($_GET['compose'] ?? '') === '1') ? 'open' : '' ?>><summary><?= $article ? 'Edit article' : 'Add article' ?></summary>
<?php if ($error): ?><p class="flash flash-error"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<label>Title<input name="title" required maxlength="200" value="<?= e($_POST['title'] ?? $article['title'] ?? '') ?>"></label>
<label>Category<select name="category_id" required><?php foreach ($categories as $c): ?><option value="<?= (int) $c['category_id'] ?>" <?= (int) ($_POST['category_id'] ?? $article['category_id'] ?? 0) === (int) $c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?></select></label>
<label>Problem description<textarea name="problem_description" required maxlength="2000" rows="2"><?= e($_POST['problem_description'] ?? $article['problem_description'] ?? $article['title'] ?? '') ?></textarea></label>
<label>Troubleshooting steps (one per line)<textarea name="solution_text" required maxlength="10000" rows="6"><?= e($_POST['solution_text'] ?? $article['solution_text'] ?? '') ?></textarea></label>
<label>Publication state<select name="status"><?php foreach ($states as $s): ?><option <?= $s === ($_POST['status'] ?? $article['status'] ?? 'Draft') ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></label>
<button type="submit">Save article</button></form></details><?php endif; ?>
<?php if (!$embedded) { require __DIR__ . '/includes/footer.php'; } else { ?>
<script>document.querySelector('[data-return-ticket]')?.addEventListener('click', function (event) {
    if (window.parent !== window) { event.preventDefault(); window.parent.postMessage('kb:resume-ticket', location.origin); }
});</script></main></body></html><?php } ?>
