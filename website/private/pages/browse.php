<?php
declare(strict_types=1);

function like(string $q): string
{
    return '%' . addcslashes($q, '%_\\') . '%';
}

function page_home(): array
{
    $q = input('q', 100);
    $search = '<form method="get" action="index.php" class="search" role="search"><input type="hidden" name="p" value="home">'
        . '<label for="q">A word, a meaning, a language or a tribe</label><div><input id="q" name="q" type="search" value="' . e($q) . '"><button class="go">Search</button></div>' . letterPad('q', 'q') . '</form>';

    if ($q === '') {
        $n = row('SELECT (SELECT COUNT(*) FROM nations WHERE practice = 0) nations, (SELECT COUNT(*) FROM languages WHERE owner_id IS NULL AND official = 0 AND hidden_by_admin = 0) languages,
                  (SELECT COUNT(*) FROM languages WHERE (owner_id IS NOT NULL OR official = 1) AND visibility = \'public\' AND hidden_by_admin = 0 AND (nation_id IS NULL OR nation_id NOT IN (SELECT id FROM nations WHERE practice = 1)) AND (owner_id IS NULL OR owner_id NOT IN (SELECT id FROM users WHERE practice = 1))) branches');
        $args = [];
        $words = value('SELECT COUNT(*) FROM words w JOIN languages l ON l.id = w.language_id WHERE w.draft = 0 AND ' . visible($args), $args);
        $join = me() ? '<a class="cta" href="' . e(url('branch')) . '">Start your own version</a>' : (config('signups', true) ? '<a class="cta" href="' . e(url('signup')) . '">Create your profile</a>' : '<a class="cta" href="' . e(url('login')) . '">Sign in</a>');
        return ['Search', '<section class="intro"><h1>Every tribe’s language, kept by the people who speak it.</h1>'
            . '<p class="lead">Look up a word, open a tribe’s section, or see what languages share.</p>' . $search . '</section>'
            . '<section class="sheet"><h2>In the database now</h2><dl class="counts"><div><dt><a href="' . e(url('nations')) . '">tribes and nations</a></dt><dd>' . number_format((int)$n['nations'])
            . '</dd></div><div><dt>languages in the directory</dt><dd>' . number_format((int)$n['languages']) . '</dd></div><div><dt>versions people have made</dt><dd>' . number_format((int)$n['branches'])
            . '</dd></div><div><dt>words</dt><dd>' . number_format((int)$words) . '</dd></div></dl>'
            . '<h2>For a nation’s leaders</h2><p>A nation can keep its own words, recordings, stories and dates here, and choose who sees them. <a href="' . e(url('guide')) . '">Read the one-page guide</a>.</p><h2>Make your own version of a language</h2><p>Your family or town may say things its own way. Start your own version, and decide what goes in it, who can help and who can see it.</p><p>' . $join . '</p></section>', 'home'];
    }

    $key = wordKey($q);
    $args = [$key === '' ? '' : like($key), like($q)];
    $words = rows('SELECT w.*, m.meaning, ' . WORD_CHECKS . ', ' . LANG_COLUMNS . ' , w.id FROM words w JOIN meanings m ON m.id = w.meaning_id JOIN languages l ON l.id = w.language_id
                   ' . LANG_JOINS . ' WHERE (w.word_key LIKE ? OR m.meaning LIKE ?) AND w.draft = 0 AND ' . visible($args) . ' ORDER BY (w.word_key = ? OR m.meaning = ?) DESC, w.by_sound, m.meaning, l.name LIMIT 100', [...$args, $key, $q]);
    $args = [like($q), like($q)];
    $langs = rows('SELECT ' . LANG_COLUMNS . ' FROM languages l ' . LANG_JOINS . ' WHERE (l.name LIKE ? OR l.other_names LIKE ?) AND ' . visible($args) . ' ORDER BY l.name LIMIT 50', $args);
    $nations = rows('SELECT * FROM nations WHERE name LIKE ? AND ' . realNation('id') . ' ORDER BY name LIMIT 50', [like($q)]);

    $out = '<section class="sheet"><h1>Search</h1>' . $search;
    if (!$words && !$langs && !$nations) {
        $out .= '<p>Nothing matches “' . e($q) . '”. Try part of the word, or its English meaning.</p>';
    }
    if ($words) {
        $out .= '<h2>Words</h2>' . (count($words) === 100 ? '<p>Showing the first 100.</p>' : '') . wordTable($words, true);
    }
    if ($langs) {
        $out .= '<h2>Languages</h2><ul class="plain">' . implode('', array_map(fn($l) => '<li>' . langLink($l) . '</li>', $langs)) . '</ul>';
    }
    if ($nations) {
        $out .= '<h2>Tribes and nations</h2>' . nationList($nations);
    }
    return ['Search', $out . '</section>'];
}

function nationList(array $nations): string
{
    $ids = array_column($nations, 'id');
    $langs = [];
    $args = $ids;
    foreach (rows('SELECT nl.nation_id, ' . LANG_COLUMNS . ' FROM nation_languages nl JOIN languages l ON l.id = nl.language_id ' . LANG_JOINS . '
                   WHERE nl.nation_id IN (' . marks($ids) . ') AND ' . visible($args) . ' ORDER BY l.name', $args) as $l) {
        $langs[$l['nation_id']][] = langLink($l);
    }
    $out = '<ul class="nations">';
    foreach ($nations as $n) {
        $out .= '<li>' . nationLink($n) . ' <span class="by">' . e(implode(', ', array_filter([$n['region'], $n['country']]))) . '</span><br>'
            . (isset($langs[$n['id']]) ? implode(', ', $langs[$n['id']]) : 'Language not matched yet') . (!empty($n['confirmed_until']) && isConfirmed($n) ? ' <span class="tag">confirmed</span>' : '') . (!empty($n['needs_check']) ? ' <span class="tag">needs checking</span>' : '') . '</li>';
    }
    return $out . '</ul>';
}

function pager(string $page, array $args, int $at, bool $more): string
{
    return '<p class="pager">' . ($at > 1 ? '<a href="' . e(url($page, $args + ['page' => $at - 1])) . '">Previous</a> ' : '')
        . ($more ? '<a href="' . e(url($page, $args + ['page' => $at + 1])) . '">Next</a>' : '') . '</p>';
}

function filterForm(string $page, string $q, string $label, array $keep = []): string
{
    $kept = '';
    foreach ($keep as $k => $v) {
        $kept .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return '<form method="get" action="index.php" class="search"><input type="hidden" name="p" value="' . $page . '">' . $kept . '<label for="q">' . $label . '</label><div><input id="q" name="q" type="search" value="' . e($q) . '"><button class="go">Filter</button></div></form>';
}

function page_nations(): array
{
    $q = input('q', 100);
    $at = max(1, (int)input('page'));
    $found = rows('SELECT * FROM nations WHERE (name LIKE ? OR region LIKE ? OR country LIKE ?) AND ' . realNation('id') . ' ORDER BY name LIMIT 51 OFFSET ' . (($at - 1) * 50), [like($q), like($q), like($q)]);
    return ['Tribes', '<section class="sheet"><h1>Tribes and nations</h1><p>Each tribe has its own section. The languages shown are a starting point, matched from reference lists. Some matches will be wrong, and people from each tribe know best. <a href="' . e(url('missing')) . '">Tell us about a missing tribe or language</a>.</p>'
        . filterForm('nations', $q, 'Name, state, province or country')
        . ($found ? nationList(array_slice($found, 0, 50)) : '<p>No tribe matches “' . e($q) . '”.</p>') . pager('nations', ['q' => $q], $at, count($found) > 50) . '</section>'];
}

function page_languages(): array
{
    $q = input('q', 100);
    $region = isset(REGIONS[input('region')]) ? input('region') : '';
    $at = max(1, (int)input('page'));
    $args = [like($q), like($q), like($q), $region, $region];
    $found = rows('SELECT ' . LANG_COLUMNS . ', l.family, (SELECT COUNT(*) FROM words w WHERE w.language_id = l.id AND w.draft = 0) words FROM languages l ' . LANG_JOINS . '
                   WHERE (l.name LIKE ? OR l.family LIKE ? OR l.other_names LIKE ?) AND (? = \'\' OR l.region = ?) AND ' . visible($args) . ' ORDER BY l.name, l.id LIMIT 61 OFFSET ' . (($at - 1) * 60), $args);
    $where = [];
    foreach (['' => 'Everywhere'] + REGIONS as $key => $label) {
        $where[] = '<a href="' . e(url('languages', array_filter(['q' => $q, 'region' => $key]))) . '"' . ($key === $region ? ' aria-current="true"' : '') . '>' . $label . '</a>';
    }
    $list = '';
    foreach (array_slice($found, 0, 60) as $l) {
        $list .= '<tr><td>' . langLink($l) . '</td><td>' . e($l['family']) . '</td><td class="num">' . $l['words'] . '</td></tr>';
    }
    return ['Languages', '<section class="sheet"><h1>Languages</h1><p>Plain names are the shared directory. Names with a person beside them are that person’s own version. <a href="' . e(url('missing')) . '">Tell us about a missing language</a>.</p>' . filterForm('languages', $q, 'Language, other name or family', $region ? ['region' => $region] : [])
        . '<p class="pager">' . implode('', $where) . '</p>'
        . ($list ? '<div class="scroll"><table><thead><tr><th>Language</th><th>Family</th><th class="num">Words</th></tr></thead><tbody>' . $list . '</tbody></table></div>' : '<p>No language matches “' . e($q) . '”.</p>')
        . pager('languages', array_filter(['q' => $q, 'region' => $region]), $at, count($found) > 60) . '</section>'];
}

/** Languages placed under this one, and under those, as a nested list. */
function tree(int $id, array $seen, bool $manage): string
{
    $args = [$id];
    $kids = rows('SELECT ' . LANG_COLUMNS . ' FROM derivatives d JOIN languages l ON l.id = d.child_id ' . LANG_JOINS . ' WHERE d.parent_id = ? AND ' . visible($args) . ' ORDER BY l.name', $args);
    $out = '';
    foreach ($kids as $k) {
        $remove = $manage ? form('derivative', ['id' => $id], '<input type="hidden" name="remove" value="' . $k['id'] . '">', 'Remove', 'inline') : '';
        // A language already on this path is shown but not opened again, so circles cannot loop.
        $below = in_array((int)$k['id'], $seen, true) || count($seen) > 6 ? '' : tree((int)$k['id'], [...$seen, (int)$k['id']], false);
        $out .= '<li>' . langLink($k) . $remove . $below . '</li>';
    }
    return $out === '' ? '' : '<ul class="tree">' . $out . '</ul>';
}

function page_language(): array
{
    $l = language((int)input('id'));
    $id = (int)$l['id'];
    $manage = canManage($l);
    $edit = canEdit($l);
    $at = max(1, (int)input('page'));

    $facts = array_filter([$l['family'] ? 'Family: ' . e($l['family']) : '', $l['iso_code'] ? 'Code: ' . e($l['iso_code']) : '']);
    $out = '<section class="sheet"><h1>' . e($l['name']) . '</h1><p>' . ($l['handle'] ? 'This version is kept by ' . personLink($l) . '.' : ($l['official'] ? 'The nation’s own word list.' : 'Part of the shared directory.'))
        . ($l['official'] ? ' ' . seenBy($l['visibility']) : ($l['visibility'] === 'private' ? ' <span class="tag">private</span>' : '')) . ($l['hidden_by_admin'] ? ' <span class="tag">hidden by an admin</span>' : '') . ' ' . implode(' ', $facts) . '</p>';
    if ($l['nation_id']) {
        $out .= '<p>Part of the pages of ' . nationLink(row('SELECT id, name FROM nations WHERE id = ?', [$l['nation_id']])) . '.</p>';
    }
    if ($l['branched_from']) {
        $args = [$l['branched_from']];
        $from = row('SELECT ' . LANG_COLUMNS . ' FROM languages l ' . LANG_JOINS . ' WHERE l.id = ? AND ' . visible($args), $args);
        $out .= $from ? '<p>Started from ' . langLink($from) . '.</p>' : '';
    }
    $out .= languageDetails($l);
    $out .= $l['about'] ? '<p>' . nl2br(e($l['about'])) . '</p>' : '';
    $shared = isShared($l);
    $adding = $edit || ($shared && me());
    $out .= '<p class="actions">' . ($adding ? '<a class="cta" href="' . e(url('word', ['language' => $id])) . '">' . ($shared ? 'Suggest a word' : 'Add a word') . '</a> <a class="cta" href="' . e(url('addlist', ['language' => $id])) . '">' . ($shared ? 'Suggest a list' : 'Add a list') . '</a> ' : '')
        . (me() ? '<a class="cta" href="' . e(url('branch', ['from' => $id] + ($l['nation_id'] ? ['nation' => $l['nation_id']] : []))) . '">Start your own version</a> ' : '')
        . ($manage ? '<a class="cta" href="' . e(url('settings', ['id' => $id])) . '">Settings</a>' : '') . '</p>';

    $nations = rows('SELECT n.* FROM nations n JOIN nation_languages nl ON nl.nation_id = n.id WHERE nl.language_id = ? AND ' . realNation('n.id') . ' ORDER BY n.name', [$id]);
    if ($nations) {
        $names = array_map(fn($n) => nationLink($n) . ($n['needs_check'] ? ' (needs checking)' : ''), $nations);
        $out .= '<details' . (count($names) <= 12 ? ' open' : '') . '><summary>Tribes and nations (' . count($names) . ')</summary><p>' . implode('; ', $names) . '</p></details>';
    }

    $waiting = $edit ? (int)value('SELECT COUNT(*) FROM words WHERE language_id = ? AND draft = 1', [$id]) : 0;
    if ($waiting) {
        $out .= '<p class="notice"><a href="' . e(url('checks', ['language' => $id])) . '">' . $waiting . ($waiting === 1 ? ' word is' : ' words are') . ' waiting to be checked</a>. Only people who check this language can see ' . ($waiting === 1 ? 'it' : 'them') . '.</p>';
    }
    $total = (int)value('SELECT COUNT(*) FROM words WHERE language_id = ? AND draft = 0', [$id]);
    $out .= '<h2>Words (' . number_format($total) . ')</h2>';
    $words = rows('SELECT w.*, m.meaning, ' . WORD_CHECKS . ' FROM words w JOIN meanings m ON m.id = w.meaning_id WHERE w.language_id = ? AND w.draft = 0 ORDER BY w.by_sound, m.meaning, w.id LIMIT 100 OFFSET ' . (($at - 1) * 100), [$id]);
    $out .= $shared ? '<p>Words people suggest here show only after a second person has checked them.</p>' : ($l['official'] ? '' : '<p>This is one person’s own version. Its words are their own work and nobody else has checked them.</p>');
    $out .= $words ? (in_array(1, array_column($words, 'by_sound')) ? '<p>Words between slashes are written by sound, in the symbols linguists use. They are not the community’s own spelling.</p>' : '') . wordTable($words, false, $edit) . pager('language', ['id' => $id], $at, $total > $at * 100) : '<p>No words yet.' . ($shared ? ' Anyone with a profile can suggest the first one.' : '') . '</p>';

    $tree = tree($id, [$id], $manage);
    $out .= '<h2>Languages under this one</h2>' . ($tree ?: '<p>None placed here yet.</p>');
    if ($manage) {
        $out .= form('derivative', ['id' => $id], field('child', 'Add a language or dialect that belongs under ' . $l['name'], '', 'list="languages" required', 'Start typing and pick from the list.') . languageList(), 'Add it here', 'short');
    }
    $args = [$id];
    $placed = rows('SELECT ' . LANG_COLUMNS . ' FROM derivatives d JOIN languages l ON l.id = d.parent_id ' . LANG_JOINS . ' WHERE d.child_id = ? AND ' . visible($args) . ' ORDER BY l.name', $args);
    if ($placed) {
        $out .= '<p>Others have placed ' . e($l['name']) . ' under: ' . implode(', ', array_map('langLink', $placed)) . '.</p>';
    }
    $args = [$id];
    $branches = rows('SELECT ' . LANG_COLUMNS . ' FROM languages l ' . LANG_JOINS . ' WHERE l.branched_from = ? AND ' . visible($args) . ' ORDER BY l.name, l.id', $args);
    if ($branches) {
        $out .= '<h2>Versions people have made</h2><ul class="plain">' . implode('', array_map(fn($b) => '<li>' . langLink($b) . '</li>', $branches)) . '</ul>';
    }

    $items = array_filter(rows('SELECT i.*, (SELECT COUNT(*) FROM culture_files f WHERE f.item_id = i.id) files FROM culture_items i WHERE i.language_id = ? AND i.hidden_by_admin = 0 AND ' . realNation('i.nation_id') . ' ORDER BY i.title LIMIT 500', [$id]),
        fn($i) => canSeeLevel((int)$i['nation_id'], $i['visibility']));
    $out .= $items ? '<h2>Recordings and culture</h2>' . itemList($items) : '';

    $near = closest($id);
    if ($near) {
        $out .= '<h2>Most in common with</h2><div class="scroll"><table><thead><tr><th>Language</th><th class="num">Meanings both have</th><th class="num">Words that look alike</th><th></th></tr></thead><tbody>';
        foreach ($near as $n) {
            $out .= '<tr><td>' . langLink($n['language']) . '</td><td class="num">' . $n['shared'] . '</td><td class="num">' . $n['alike'] . '</td><td><a href="'
                . e(url('compare', ['a' => pickLabel($l), 'b' => pickLabel($n['language'])])) . '">Compare</a></td></tr>';
        }
        $out .= '</tbody></table></div>';
    }
    return [$l['name'], $out . '</section>'];
}

/** What Glottolog records about a directory language. */
function languageDetails(array $l): string
{
    $lines = fn(string $k) => array_filter(explode("\n", (string)$l[$k]));
    $out = '';
    $facts = array_filter([
        'Where' => implode(', ', array_filter([$l['place'], $l['countries']])),
        'Status' => VITALITY[(int)$l['vitality']] ?? '',
        'Kind' => LANGUAGE_KINDS[$l['kind']] ?? '',
    ]);
    foreach ($facts as $k => $v) {
        $out .= '<div><dt>' . $k . '</dt><dd>' . e($v) . '</dd></div>';
    }
    $out = $out ? '<dl class="facts">' . $out . '</dl>' : '';
    if ($names = $lines('other_names')) {
        $out .= '<details><summary>Other names on record (' . count($names) . ')</summary><p>' . e(implode('; ', $names)) . '</p><p>Some were given by outsiders, and people may not want them used.</p></details>';
    }
    if ($dialects = $lines('dialects')) {
        $out .= '<details><summary>Dialects on record (' . count($dialects) . ')</summary><p>' . e(implode('; ', $dialects)) . '</p></details>';
    }
    if ($books = array_filter($lines('books'), fn($b) => knownBook($b) !== 'x')) {
        $out .= '<details><summary>Books and studies (' . count($books) . ')</summary><ul class="plain">' . implode('', array_map(fn($b) => '<li>' . e($b) . bookLinks($b) . '</li>', $books)) . '</ul></details>';
    }
    return $out;
}

/** What book-links.php has for one citation, or ''. */
function knownBook(string $citation): string
{
    static $known = null;
    $known ??= is_file(__DIR__ . '/book-links.php') ? require __DIR__ . '/book-links.php' : [];
    return $known[substr(md5(trim($citation)), 0, 12)] ?? '';
}

/** Links under one citation: the work's own page or a library's where one is known, and always a search. */
function bookLinks(string $citation): string
{
    [$ref, $kind, $to] = explode(' ', knownBook($citation) . '  ');
    $links = match ($kind) {
        'w' => [[$to, 'Open its page']],
        'g' => [['https://books.google.com/books?id=' . $to, 'Google Books']],
        'l' => [[$to, 'Library record']],
        default => [],
    };
    if ($ref !== '') {
        $links[] = ['https://glottolog.org/resource/reference/id/' . $ref, 'Glottolog record'];
    }
    // "Surname, First. 1935. Title. Publisher." becomes "Surname Title".
    $title = preg_match('/^(.+?)\.? \[?\d{4}[^.]*\. (.+?)(?:\. |\.?$)/u', $citation, $m) ? strtok($m[1], ',') . ' "' . trim(str_replace('"', '', $m[2])) . '"' : $citation;
    if (isset($m[2]) && mb_strlen($m[2]) < 12) {
        $title = mb_substr($citation, 0, 150); // Too short to find by title alone.
    }
    $links[] = ['https://www.google.com/search?q=' . rawurlencode($title), 'Search the web for it'];
    return '<small class="book-links">' . implode(' &nbsp; ', array_map(fn($l) => '<a href="' . e($l[0]) . '" target="_blank" rel="noopener">' . $l[1] . '</a>', $links)) . '</small>';
}

function page_sources(): array
{
    $by = '<a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>';
    return ['Sources', '<section class="sheet"><h1>Sources</h1>'
        . '<p>Words people add keep their own speaker, source and terms, shown beside each word. The starting directory comes from these.</p>'
        . '<h2>Languages</h2><p>Hammarström, Harald, Robert Forkel, Martin Haspelmath and Sebastian Bank. 2026. <a href="https://glottolog.org">Glottolog 5.4</a>. Leipzig: Max Planck Institute for Evolutionary Anthropology. ' . $by . '.</p>'
        . '<h2>Words written by sound</h2><p>Wichmann, Søren, Eric W. Holman, Cecil H. Brown, Matthew S. Dryer and Qibin Ran (eds.). 2025. <a href="https://asjp.clld.org">The ASJP Database (version 21)</a>. ' . $by . '.</p>'
        . '<h2>What was changed</h2><p>Languages of the Americas and Hawaii were chosen. Some names were changed to ones the peoples use, some other names were left out, and “Eskimo-Aleut” became “Inuit-Yupik-Unangan”. One word list was kept for each language, and some sound symbols were simplified. Some languages were placed under a wider one, such as Zapotec, following Glottolog’s family tree.</p>'
        . '<h2>What the status means</h2><p>It is an estimate by outside researchers, collected by Glottolog, and can be out of date. “Sleeping or awakening” means no first-language speakers were on record. Many of these languages are being learned and spoken again.</p>'
        . '<h2>Tribes and nations</h2><p>Names come from government lists, linked on each tribe’s page where there is one. Which language goes with which tribe is a starting point, and people from each tribe know best.</p></section>'];
}

function page_compare(): array
{
    $chosen = [];
    foreach (['a', 'b', 'c', 'd'] as $k) {
        $l = picked(input($k));
        if ($l) {
            $chosen[$l['id']] = $l;
        }
    }
    $fields = '';
    foreach (['a' => 'First language', 'b' => 'Second language', 'c' => 'Third (optional)', 'd' => 'Fourth (optional)'] as $k => $label) {
        $fields .= field($k, $label, input($k), 'list="languages" autocomplete="off"');
    }
    $out = '<section class="sheet"><h1>What do they have in common?</h1><p>Pick two to four languages. Every meaning they share is lined up, and words that look alike are marked.</p>'
        . '<form method="get" action="index.php" class="pick"><input type="hidden" name="p" value="compare">' . $fields . languageList() . '<button class="go">Compare</button></form>';
    if (count($chosen) < 2) {
        return ['Compare', $out . (count($chosen) === 1 ? '<p>Pick at least two different languages.</p>' : '') . '</section>'];
    }
    $table = sideBySide(array_keys($chosen));
    if (!$table) {
        return ['Compare', $out . '<p>These languages have no meanings in common yet. Add the same meanings to both, such as “water” or “dog”, and they will appear here.</p></section>'];
    }
    $alike = 0;
    $body = '';
    foreach ($table as $t) {
        $match = [];
        foreach ($t['words'] as $x => $xs) {
            foreach ($t['words'] as $y => $ys) {
                if ($x < $y && bestLikeness($xs, $ys) >= ALIKE) {
                    $match[$x] = $match[$y] = true;
                }
            }
        }
        $alike += $match ? 1 : 0;
        $body .= '<tr><th scope="row">' . e($t['meaning']) . '</th>';
        foreach ($chosen as $id => $_) {
            $body .= '<td class="word' . (isset($match[$id]) ? ' alike' : '') . '">' . (isset($t['words'][$id]) ? e(implode(', ', $t['words'][$id])) . (isset($match[$id]) ? '<small>alike</small>' : '') : '') . '</td>';
        }
        $body .= '</tr>';
    }
    $n = count($table);
    $out .= '<h2>' . $alike . ' of ' . $n . ' shared ' . ($n === 1 ? 'meaning' : 'meanings') . ' look alike</h2>'
        . '<p>This compares how the words are written. Words between slashes are written by sound, so they compare best with each other. A match is a lead to check with speakers: it can come from a shared origin, a borrowed word or chance, and related words spelled differently can be missed.</p>'
        . '<div class="scroll"><table class="words"><thead><tr><th>Meaning</th>' . implode('', array_map(fn($l) => '<th>' . langLink($l) . '</th>', $chosen)) . '</tr></thead><tbody>' . $body . '</tbody></table></div>';
    return ['Compare', $out . '</section>'];
}
