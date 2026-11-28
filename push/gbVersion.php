<?php
/**
 * gbVersion.php — the small "DevBoard 1.5 · build 1612" line at the bottom of each app's menu.
 * version.json (repo root): build + date are set on every commit by tools/bump-build.sh (the pre-commit hook);
 * the release numbers per app are set by hand when a release goes out.
 */
function gbVersionHtml(string $app): string {
    static $v = null;
    if ($v === null) $v = json_decode((string) @file_get_contents(dirname(__DIR__) . '/version.json'), true) ?: [];
    $names = ['devboard' => 'DevBoard', 'pitchboard' => 'PitchBoard', 'cardboard' => 'CardBoard', 'billboard' => 'BillBoard'];
    $rel = (string) ($v['release'][$app] ?? '');
    $b = (int) ($v['build'] ?? 0);
    $t = ($names[$app] ?? $app) . ($rel !== '' ? ' ' . $rel : '') . ($b ? ' · build ' . $b : '');
    $title = $b && !empty($v['date']) ? ' title="Build ' . $b . ', ' . htmlspecialchars((string) $v['date'], ENT_QUOTES) . '"' : '';
    return '<div class="gb-ver"' . $title . ' style="padding:.45rem 1rem .55rem;font-size:.68rem;line-height:1.3;opacity:.55;text-align:left;cursor:default;user-select:text;white-space:nowrap">'
         . htmlspecialchars($t, ENT_QUOTES) . '</div>';
}
