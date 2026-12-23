<?php
declare(strict_types=1);

function layout(string $title, string $body, string $class = ''): string
{
    $me = me();
    $links = [['home', 'Search'], ['nations', 'Tribes'], ['languages', 'Languages'], ['compare', 'Compare'], ['calendar', 'Calendar']];
    if ($me) {
        array_push($links, ['branch', 'Start a branch'], ['profile', 'My profile']);
        if ($me['is_admin']) {
            $links[] = ['admin', 'Admin'];
        }
    } else {
        array_push($links, ['login', 'Sign in'], ['signup', 'Join']);
    }
    $here = input('p') ?: 'home';
    $nav = '';
    foreach ($links as [$p, $label]) {
        $current = ($p === $here || ($p === 'admin' && isset(ADMIN_PAGES[$here]))) && !($p === 'profile' && isset($_GET['u'])) ? ' aria-current="page"' : '';
        $nav .= '<li><a href="' . e($p === 'home' ? 'index.php' : url($p)) . '"' . $current . '>' . $label . '</a></li>';
    }
    if ($me) {
        $nav .= '<li><form method="post" action="' . e(url('logout')) . '">' . token() . '<button class="as-link">Sign out</button></form></li>';
    }
    $notice = $_SESSION['notice'] ?? '';
    unset($_SESSION['notice']);
    $notice = $notice !== '' ? '<p class="notice" role="status">' . e($notice) . '</p>' : '';
    if (viewingAs()) {
        $notice = '<div class="practice" role="status">You are using the site as ' . e($me['display_name']) . '.' . form('back', [], '', 'Back to admin', 'inline') . '</div>' . $notice;
    }
    $year = date('Y');
    $t = e($title);

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$t | Native languages</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto+Mono">
<link rel="stylesheet" href="assets/materialize.min.css">
<link rel="stylesheet" href="assets/oona.min.css">
<link rel="stylesheet" href="assets/colors.css">
<link rel="stylesheet" href="assets/native.css">
<link rel="icon" type="image/png" href="assets/favicon.png">
<script src="assets/curves.js" defer></script>
<script src="assets/flow.js" defer></script>
<script src="assets/record.js" defer></script>
</head>
<body class="page-home">
<canvas id="waves" aria-hidden="true"></canvas>
<header class="container top">
<a class="logo" href="https://youandmetech.com"><img src="assets/logo.png" alt="Phenom Technology" width="1105" height="570"></a>
<nav aria-label="Main"><ul>$nav</ul></nav>
</header>
<main id="main" class="container $class" tabindex="-1">$notice$body</main>
<footer class="container">
<p>Language names, codes and families come from <a href="https://glottolog.org">Glottolog</a> (<a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>). Words belong to their speakers and sources.</p>
<p>&copy; $year Phenom Technology</p>
</footer>
</body>
</html>
HTML;
}

function langLink(array $l): string
{
    return '<a href="' . e(url('language', ['id' => $l['id']])) . '">' . e($l['name']) . '</a>'
        . (!empty($l['handle']) ? ' <span class="by">by ' . personLink($l) . '</span>' : (!empty($l['official']) ? ' <span class="by">the nation’s own</span>' : ''))
        . (($l['visibility'] ?? '') === 'private' ? ' <span class="tag">private</span>' : '')
        . (!empty($l['hidden_by_admin']) ? ' <span class="tag">hidden</span>' : '');
}

function personLink(array $u): string
{
    return '<a href="' . e(url('profile', ['u' => $u['handle']])) . '">' . e($u['display_name']) . '</a>';
}

function nationLink(array $n): string
{
    return '<a href="' . e(url('nation', ['id' => $n['id']])) . '">' . e($n['name']) . '</a>';
}

function field(string $name, string $label, string $value = '', string $extra = '', string $hint = ''): string
{
    return '<div class="field"><label for="f-' . $name . '">' . e($label) . '</label>'
        . ($hint !== '' ? '<small id="h-' . $name . '">' . e($hint) . '</small>' : '')
        . '<input id="f-' . $name . '" name="' . $name . '" value="' . e($value) . '"' . ($hint !== '' ? ' aria-describedby="h-' . $name . '"' : '') . ' ' . $extra . '></div>';
}

function area(string $name, string $label, string $value = ''): string
{
    return '<div class="field"><label for="f-' . $name . '">' . e($label) . '</label><textarea id="f-' . $name . '" name="' . $name . '" rows="4">' . e($value) . '</textarea></div>';
}

function choose(string $name, string $label, array $options, string $value): string
{
    $o = '';
    foreach ($options as $k => $text) {
        $o .= '<option value="' . e($k) . '"' . ((string)$k === $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return '<div class="field"><label for="f-' . $name . '">' . e($label) . '</label><select class="browser-default" id="f-' . $name . '" name="' . $name . '">' . $o . '</select></div>';
}

function form(string $page, array $args, string $inside, string $button, string $class = ''): string
{
    return '<form method="post" action="' . e(url($page, $args)) . '"' . ($class ? ' class="' . $class . '"' : '') . '>' . token() . $inside . '<button class="go">' . e($button) . '</button></form>';
}

function problem(string $text): string
{
    return $text === '' ? '' : '<p class="notice bad" role="alert">' . e($text) . '</p>';
}

function wordTable(array $words, bool $withLanguage, bool $canEdit = false): string
{
    $out = '<div class="scroll"><table class="words"><thead><tr><th>Word</th><th>Meaning</th>' . ($withLanguage ? '<th>Language</th>' : '')
        . '<th>Speaker and source</th>' . ($canEdit ? '<th></th>' : '') . '</tr></thead><tbody>';
    foreach ($words as $w) {
        $source = e($w['source'] ?: 'No source given');
        if ($w['source_url']) {
            $source = '<a href="' . e($w['source_url']) . '" rel="noopener nofollow">' . $source . '</a>';
        }
        $out .= '<tr><td class="word">' . e($w['word']) . ($w['variety'] ? '<small>' . e($w['variety']) . '</small>' : '') . '</td><td>' . e($w['meaning']) . '</td>'
            . ($withLanguage ? '<td>' . langLink(['id' => $w['language_id']] + $w) . '</td>' : '')
            . '<td>' . ($w['speaker'] ? e($w['speaker']) . '. ' : '') . $source . ($w['source_place'] ? ', ' . e($w['source_place']) : '')
            . '<small>' . e(REUSE[$w['reuse_terms']]) . '</small>' . ($w['notes'] ? '<small>' . e($w['notes']) . '</small>' : '') . '</td>'
            . ($canEdit ? '<td><a href="' . e(url('word', ['id' => $w['id']])) . '">Edit<span class="sr"> ' . e($w['word']) . '</span></a></td>' : '') . '</tr>';
    }
    return $out . '</tbody></table></div>';
}
