<?php
declare(strict_types=1);

function layout(string $title, string $body, string $class = ''): string
{
    $me = me();
    $links = [['home', 'Search'], ['nations', 'Tribes'], ['languages', 'Languages'], ['compare', 'Compare'], ['calendar', 'Calendar']];
    $leads = function_exists('myNations') ? myNations() : [];
    if ($me && $leads && !$me['is_admin']) {
        // A nation's managers and helpers get a short menu that starts with their own nation.
        $links = [['ournation', count($leads) === 1 ? 'Our nation' : 'Our nations'], ['home', 'Search'], ['languages', 'Languages'], ['calendar', 'Calendar'], ['guide', 'Help'], ['profile', 'My profile']];
    } elseif ($me) {
        if ($leads) {
            array_unshift($links, ['ournation', 'Our nation']);
        }
        $links[] = ['profile', 'My profile'];
        if ($me['is_admin']) {
            $links[] = ['admin', 'Admin'];
        }
    } else {
        $links[] = ['login', 'Sign in'];
        if (config('signups', true)) {
            $links[] = ['signup', 'Join'];
        }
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
    // The number changes with the file, so browsers never mix an old script with a new page.
    $asset = fn(string $file) => 'assets/' . $file . '?v=' . @filemtime(dirname((string)$_SERVER['SCRIPT_FILENAME']) . '/assets/' . $file);
    $year = date('Y');
    $t = e($title);

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$t | Native languages</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto+Mono&amp;family=Noto+Sans&amp;family=Noto+Sans+Canadian+Aboriginal&amp;family=Noto+Sans+Cherokee&amp;family=Noto+Sans+Osage&amp;display=swap">
<link rel="stylesheet" href="{$asset('materialize.min.css')}">
<link rel="stylesheet" href="{$asset('oona.min.css')}">
<link rel="stylesheet" href="{$asset('colors.css')}">
<link rel="stylesheet" href="{$asset('native.css')}">
<link rel="icon" type="image/png" href="assets/favicon.png">
<script src="{$asset('curves.js')}" defer></script>
<script src="{$asset('flow.js')}" defer></script>
<script src="{$asset('record.js')}" defer></script>
<script src="{$asset('letters.js')}" defer></script>
<script src="{$asset('easy.js')}" defer></script>
</head>
<body class="page-home">
<canvas id="waves" aria-hidden="true"></canvas>
<header class="container top">
<a class="logo" href="https://youandmetech.com"><img src="assets/logo.png" alt="Phenom Technology" width="1105" height="570"></a>
<nav aria-label="Main"><ul>$nav</ul></nav>
</header>
<main id="main" class="container $class" tabindex="-1">$notice$body</main>
<footer class="container">
<p>Language details come from <a href="https://glottolog.org">Glottolog 5.4</a> and words written by sound from the <a href="https://asjp.clld.org">ASJP Database 21</a>, both <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>, with changes. See <a href="index.php?p=sources">sources</a>. Other words belong to their speakers and sources.</p>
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
        . (!empty($l['official']) ? (($l['visibility'] ?? 'public') === 'public' ? '' : ' ' . seenBy($l['visibility'])) : (($l['visibility'] ?? '') === 'private' ? ' <span class="tag">private</span>' : ''))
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

/** Words written by sound go between slashes, the way linguists mark them. */
function written(array $w): string
{
    return $w['by_sound'] ? '/' . $w['word'] . '/' : $w['word'];
}

/** Who added and who checked a word. These come from the signed-in accounts, so nobody can type them in. */
function checkedBy(array $w): string
{
    $out = !empty($w['checker']) ? ($w['adder'] ? 'Added by ' . $w['adder'] . ', checked by ' : 'Checked by ') . $w['checker'] : (!empty($w['handle']) ? 'From one person’s own version, not checked' : '');
    return ($out !== '' ? '<small>' . e($out) . '</small>' : '') . (!empty($w['questioned']) ? '<span class="tag">questioned</span>' : '');
}

/** Buttons for letters a keyboard may not have. assets/letters.js fills it in. */
function letterPad(string $name, string $id = ''): string
{
    return '<details class="letters" data-for="' . e($id ?: 'f-' . $name) . '"><summary>Letters not on your keyboard</summary></details>';
}

/** A word's speaker, source and terms. */
function credit(array $w): string
{
    $source = e($w['source'] ?: ($w['speaker'] ? '' : 'No source given'));
    if ($w['source_url']) {
        $source = '<a href="' . e($w['source_url']) . '" rel="noopener nofollow">' . ($source ?: 'Link') . '</a>';
    }
    return ($w['speaker'] ? e($w['speaker']) . '. ' : '') . $source . ($w['source_place'] ? ', ' . e($w['source_place']) : '') . '<small>' . e(REUSE[$w['reuse_terms']]) . '</small>';
}

function wordTable(array $words, bool $withLanguage, bool $canEdit = false): string
{
    // When a whole list written by sound has one source, it is credited once above the list instead of on every row.
    $lists = array_unique(array_map('credit', array_filter($words, fn($w) => $w['by_sound'])));
    $once = !$withLanguage && count($lists) === 1 ? reset($lists) : '';
    $out = ($once !== '' ? '<div class="credit">Words between slashes: ' . $once . '</div>' : '') . '<div class="scroll"><table class="words"><thead><tr><th>Word</th><th>Meaning</th>' . ($withLanguage ? '<th>Language</th>' : '')
        . '<th>Speaker and source</th><th></th></tr></thead><tbody>';
    foreach ($words as $w) {
        $credit = $w['by_sound'] && $once !== '' ? 'As above' : credit($w);
        $out .= '<tr><td class="word">' . e(written($w)) . ($w['variety'] ? '<small>' . e($w['variety']) . '</small>' : '') . '</td><td>' . e($w['meaning']) . '</td>'
            . ($withLanguage ? '<td>' . langLink(['id' => $w['language_id']] + $w) . '</td>' : '')
            . '<td>' . $credit . checkedBy($w) . ($w['notes'] ? '<small>' . e($w['notes']) . '</small>' : '') . '</td><td><a href="'
            . e(url($canEdit ? 'word' : 'report', ['id' => $w['id']])) . '">' . ($canEdit ? 'Edit<span class="sr"> ' : 'Report<span class="sr"> a mistake in ') . e($w['word']) . '</span></a></td></tr>';
    }
    return $out . '</tbody></table></div>';
}
