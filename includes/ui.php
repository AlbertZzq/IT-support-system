<?php
const QUEUE_PAGE_SIZE = 15;

function queue_page(int $total): int
{
    return min(max(1,(int)($_GET['page']??1)),max(1,(int)ceil($total/QUEUE_PAGE_SIZE)));
}

function queue_pager(int $total, int $page, string $anchor): void
{
    if ($total<=QUEUE_PAGE_SIZE) return;
    $pages=(int)ceil($total/QUEUE_PAGE_SIZE);
    echo '<nav class="queue-pages" aria-label="Ticket queue pages"><span>Page '.$page.' of '.$pages.'</span>';
    foreach ([-1=>'Previous',1=>'Next'] as $step=>$label) {
        $next=$page+$step;
        if ($next>0 && $next<=$pages) echo '<a href="?'.e(http_build_query(['page'=>$next]+$_GET)).'#'.$anchor.'">'.$label.'</a>';
    }
    echo '</nav>';
}
// Presentation helpers only: no queries, authentication, or workflow decisions.
function ui_icon(string $name): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'tickets' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'assets' => '<rect x="3" y="3" width="18" height="13" rx="2"/><path d="M8 21h8M12 16v5"/>',
        'reports' => '<path d="M4 3v18h17M8 16v-5M13 16V7M18 16V4"/>',
        'book' => '<path d="M12 5v16M12 5C9 3 6 3 3 4v15c3-1 6-1 9 2 3-3 6-3 9-2V4c-3-1-6-1-9 1Z"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'refresh' => '<path d="M20 7V3l-3 3a8 8 0 1 0 3 9M20 7h-5"/>',
        'logout' => '<path d="M9 3H4v18h5M9 12h12m-4-4 4 4-4 4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'alert' => '<path d="m12 3 10 18H2L12 3ZM12 9v5M12 17h.01"/>',
    ];
    return '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['tickets']) . '</svg>';
}

function ui_avatar(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name));
    $initials = mb_substr($parts[0] ?? '', 0, 1);
    if (count($parts) > 1) { $initials .= mb_substr(end($parts), 0, 1); }
    return '<span class="avatar" aria-hidden="true">' . e(mb_strtoupper($initials)) . '</span>';
}

function ui_smart_score(array $smart): string
{
    if ($smart['score'] === null) { return '<span class="muted">Not active</span>'; }
    $html = '<details class="smart-score" data-score="' . $smart['score'] . '"><summary title="Show score explanation"><span class="score-value' . ($smart['score'] >= 70 ? ' score-high' : '') . '">' . $smart['score'] . '<small>/100</small></span></summary><div class="score-breakdown"><ul>';
    foreach ($smart['reasons'] as $reason) {
        $html .= '<li>' . e($reason['label']) . ': <strong>+' . $reason['points'] . '</strong></li>';
    }
    $html .= '</ul>';
    if ($smart['subtotal'] > 100) { $html .= '<p>Subtotal ' . $smart['subtotal'] . '; capped at 100.</p>'; }
    $html .= '<strong>Total: ' . $smart['score'] . '/100</strong></div></details>';
    return $html;
}

function ui_sla_risk(string $risk): string
{
    $class = match ($risk) {
        'On Track' => 'risk-on-track', 'At Risk' => 'risk-at-risk', 'Urgent' => 'risk-urgent',
        'Overdue' => 'risk-overdue', 'Completed' => 'risk-completed', default => 'risk-neutral',
    };
    return '<span class="badge sla-risk ' . $class . '" data-sla-risk="' . e($risk) . '">' . e($risk) . '</span>';
}
