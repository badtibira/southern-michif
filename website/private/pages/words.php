<?php
declare(strict_types=1);

// Adding words, and keeping wrong ones out.
// In a shared language nothing shows until a second person who knows it has approved it.

const WORD_SIZES = ['word' => 190, 'meaning' => 190, 'variety' => 120, 'speaker' => 190, 'source' => 500, 'source_place' => 190, 'source_url' => 500];
const SCRIPTS = ['Latin letters' => '\p{Latin}\p{Greek}', 'syllabics' => '\p{Canadian_Aboriginal}', 'Cherokee' => '\p{Cherokee}', 'Osage' => '\x{104B0}-\x{104FF}', 'Cyrillic' => '\p{Cyrillic}'];

/** One way of storing each letter, without the invisible characters that come along when copying from web pages. */
function cleanWord(string $word): string
{
    $word = preg_replace('/[\x{00AD}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}\x{FEFF}]/u', '', $word) ?? '';
    return trim(class_exists('Normalizer') ? (Normalizer::normalize($word, Normalizer::FORM_C) ?: $word) : $word);
}

/** What is wrong with a word, or ''. */
function wordProblem(array $v, bool $shared): string
{
    if ($v['word'] === '' || $v['meaning'] === '') {
        return 'Add both the word and its meaning.';
    }
    if (!preg_match('/\p{L}/u', $v['word']) || preg_match('/[<>{}\[\]_#@\\\\]|https?:/u', $v['word'])) {
        return '“' . $v['word'] . '” does not look like a word.';
    }
    $used = array_filter(SCRIPTS, fn($letters) => preg_match('/[' . $letters . ']/u', $v['word']));
    if (count($used) > 1) {
        return '“' . $v['word'] . '” mixes ' . implode(' and ', array_keys($used)) . '. Check for a letter that only looks right, or add each spelling as its own word.';
    }
    if ($v['source_url'] !== '' && !webLink($v['source_url'])) {
        return 'The link must start with http:// or https://.';
    }
    if ($shared && $v['speaker'] === '' && $v['source'] === '') {
        return 'Say who the word comes from: a speaker, a source, or both.';
    }
    return '';
}

/** The same word with the same meaning, already shown or waiting. */
function sameWord(int $language, array $v, int $except = 0): bool
{
    return (bool)value('SELECT 1 FROM words w JOIN meanings m ON m.id = w.meaning_id WHERE w.language_id = ? AND m.meaning_key = ? AND w.word_key = ? AND BINARY w.word = ? AND w.by_sound = ? AND w.draft < 2 AND w.id <> ? LIMIT 1',
        [$language, meaningKey($v['meaning']), wordKey($v['word']), $v['word'], $v['by_sound'], $except]);
}

function wordValues(array $v): array
{
    return [meaningId($v['meaning']), $v['word'], wordKey($v['word']), $v['by_sound'], $v['variety'], $v['speaker'], $v['source'], $v['source_place'], webLink($v['source_url']), $v['reuse_terms'], $v['notes']];
}

function addWord(int $language, array $v, bool $waiting): void
{
    run('INSERT INTO words (meaning_id, word, word_key, by_sound, variety, speaker, source, source_place, source_url, reuse_terms, notes, language_id, draft, added_by, last_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [...wordValues($v), $language, $waiting ? 1 : 0, me()['id'], me()['id']]);
}

/** Changes when any part of a word does, so nobody approves something other than what they read. */
function wordStamp(array $w): string
{
    return md5(implode('|', array_map(fn($k) => (string)$w[$k], ['word', 'meaning_id', 'by_sound', 'variety', 'speaker', 'source', 'source_place', 'source_url', 'reuse_terms', 'notes'])));
}

function readWord(): array
{
    $v = [];
    foreach (WORD_SIZES as $k => $max) {
        $v[$k] = input($k, $max);
    }
    $v['word'] = cleanWord($v['word']);
    $v['notes'] = longInput('notes');
    $v['by_sound'] = input('by_sound') === '1' ? 1 : 0;
    $v['reuse_terms'] = isset(REUSE[input('reuse_terms')]) ? input('reuse_terms') : 'unknown';
    return $v;
}

/** Fields that say where a word comes from. The person's own name is recorded from their account instead. */
function creditFields(array $v, bool $notes = false): string
{
    return field('speaker', 'Speaker', $v['speaker'], 'maxlength="190"', 'Who says it this way. Name people only if they agreed to be named here.')
        . field('source', 'Source', $v['source'], 'maxlength="500"', 'A book, a website, or “family knowledge”.')
        . '<details class="more"' . (array_filter([$v['source_place'], $v['source_url'], $v['variety'], $v['notes'] ?? '', $v['by_sound'], $v['reuse_terms'] !== 'unknown']) ? ' open' : '') . '><summary>More details</summary>' . field('source_place', 'Page or place in the source', $v['source_place'], 'maxlength="190"')
        . field('source_url', 'Link', (string)$v['source_url'], 'type="url" maxlength="500"') . choose('reuse_terms', 'How may others use it?', REUSE, $v['reuse_terms'])
        . field('variety', 'Dialect', $v['variety'], 'maxlength="120"')
        . choose('by_sound', 'How is it written?', ['0' => 'In a spelling or writing system people use', '1' => 'By sound, the way linguists note it'], (string)$v['by_sound']) . ($notes ? area('notes', 'Notes', (string)$v['notes']) : '') . '</details>';
}

function promise(): string
{
    return '<label class="tick"><input type="checkbox" name="promise" value="1" required> <span>The speaker and source are named correctly, and the speaker agreed or the source allows this.</span></label>';
}

const EMPTY_WORD = ['word' => '', 'meaning' => '', 'variety' => '', 'speaker' => '', 'source' => '', 'source_place' => '', 'source_url' => '', 'reuse_terms' => 'unknown', 'notes' => '', 'by_sound' => 0];

function page_word(): array
{
    $me = needMe();
    $w = null;
    if ((int)input('id')) {
        $w = row('SELECT w.*, m.meaning FROM words w JOIN meanings m ON m.id = w.meaning_id WHERE w.id = ?', [(int)input('id')]) ?? stop('That word is not here.', 404);
    }
    $l = language((int)($w['language_id'] ?? input('language')));
    $shared = isShared($l);
    $edit = canEdit($l);
    $mine = $w && $w['draft'] && (int)$w['added_by'] === (int)$me['id'];
    if (!$edit && !($shared && (!$w || $mine))) {
        stop($shared ? 'Only people who check this language can change its words. You can report a mistake instead.' : 'Only the people who keep this list can change words here. You can start your own version instead.', 403);
    }
    $back = $edit || !$w ? url('language', ['id' => $l['id']]) : url('checks');
    $here = $w ? ['id' => $w['id']] : ['language' => $l['id']];
    $error = '';
    $v = $w ?? EMPTY_WORD;
    if (posted()) {
        if ($w && input('do') === 'delete') {
            run('DELETE FROM words WHERE id = ?', [$w['id']]);
            go($edit ? 'language' : 'checks', $edit ? ['id' => $l['id']] : [], $w['word'] . ' was deleted.');
        }
        $v = readWord();
        $error = wordProblem($v, $shared);
        if (!$error && $shared && input('promise') !== '1') {
            $error = 'Tick the box to say the speaker and source are right.';
        }
        if (!$error && sameWord((int)$l['id'], $v, (int)($w['id'] ?? 0))) {
            $error = 'That word with that meaning is already here or waiting to be checked.';
        }
        if (!$error && !$w && $shared && !allowed('suggest', (string)$me['id'], 1000, 86400)) {
            $error = 'You have suggested 1,000 words today. Try again tomorrow.';
        }
        if (!$error) {
            if ($w) {
                // A changed word in a shared language has to be checked again, by someone other than whoever changed it.
                run('UPDATE words SET meaning_id=?, word=?, word_key=?, by_sound=?, variety=?, speaker=?, source=?, source_place=?, source_url=?, reuse_terms=?, notes=?, draft=?, last_by=?, checked_by=NULL, checked_at=NULL, check_note=\'\' WHERE id=?',
                    [...wordValues($v), $shared ? 1 : 0, $me['id'], $w['id']]);
                go($edit ? 'language' : 'checks', $edit ? ['id' => $l['id']] : [], $v['word'] . ' was saved.' . ($shared ? ' It shows again once somebody else checks it.' : ''));
            }
            addWord((int)$l['id'], $v, $shared);
            go('word', $here, $v['word'] . ($shared ? ' was sent. It shows once somebody else who knows the language checks it.' : ' was added. Add another, or go back to ' . $l['name'] . '.'));
        }
    }
    $meanings = '<datalist id="meanings">' . implode('', array_map(fn($m) => '<option value="' . e($m['meaning']) . '">', rows('SELECT meaning FROM meanings ORDER BY meaning LIMIT 3000'))) . '</datalist>';
    $title = $w ? 'Edit ' . $w['word'] : ($shared ? 'Suggest a word' : 'Add a word');
    return [$title, '<section class="sheet"><h1>' . e($title) . '</h1><p><a href="' . e($back) . '">Back' . ($edit || !$w ? ' to ' . e($l['name']) : '') . '</a></p>'
        . ($shared ? '<p>' . e($l['name']) . ' is shared by everyone, so a second person checks each word before it shows. Leave out plain European words. One belongs here only if it is part of a creole or mixed language, such as Michif.</p>' : '') . problem($error)
        . form('word', $here, field('word', 'Word', $v['word'], 'required maxlength="190" autocapitalize="off" autocorrect="off" spellcheck="false"', 'Any spelling or writing system.') . letterPad('word')
            . field('meaning', 'Meaning in English', $v['meaning'], 'required maxlength="190" list="meanings"', 'Pick one from the list when it fits, so your word lines up with other languages.') . $meanings
            . creditFields($v, true) . ($shared ? promise() : ''), $w ? 'Save word' : ($shared ? 'Send word' : 'Add word'), 'short')
        . ($w ? form('word', $here, '<input type="hidden" name="do" value="delete">', 'Delete this word', 'inline') : '') . '</section>'];
}

/** A whole list at once, pasted from a spreadsheet or typed. */
function page_addlist(): array
{
    $me = needMe();
    $l = language((int)input('language'));
    $shared = isShared($l);
    if (!$shared && !canEdit($l)) {
        stop('Only the people who keep this list can add words here. You can start your own version instead.', 403);
    }
    $v = EMPTY_WORD;
    $list = '';
    $problems = [];
    if (posted()) {
        $v = readWord();
        $list = longInput('list', 60000);
        $ready = [];
        $seen = [];
        $skipped = 0;
        foreach (preg_split('/\R/u', $list) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = preg_split('/\t|\s=\s/u', trim($line), 3);
            $one = ['word' => cleanWord(mb_substr(trim($parts[0]), 0, 191)), 'meaning' => trim(preg_replace('/\s+/u', ' ', $parts[1] ?? ''))] + $v;
            $wrong = wordProblem($one, $shared) ?: (mb_strlen($one['word']) > 190 || mb_strlen($one['meaning']) > 190 ? 'This is too long for one word.' : (isset($parts[2]) && trim($parts[2]) !== '' ? 'Use two columns only: the word, then its meaning.' : ''));
            if ($wrong) {
                $problems[] = 'Line ' . ($i + 1) . ': ' . $wrong;
                continue;
            }
            $same = $one['word'] . "\t" . meaningKey($one['meaning']);
            if (isset($seen[$same]) || sameWord((int)$l['id'], $one)) {
                $skipped++;
                continue;
            }
            $seen[$same] = true;
            $ready[] = $one;
        }
        if (count($ready) > 500) {
            $problems = ['Send up to 500 words at a time.'];
        } elseif (!$ready && !$problems) {
            $problems = [$skipped ? 'All of these are already here.' : 'Add at least one word.'];
        } elseif ($shared && input('promise') !== '1') {
            $problems[] = 'Tick the box to say the speaker and source are right.';
        }
        // Nothing is saved until every line is right, so a list never goes in half finished.
        if (!$problems) {
            if ($shared && !allowed('suggestlist', (string)$me['id'], 20, 86400)) {
                stop('You have sent 20 lists today. Try again tomorrow.');
            }
            db()->beginTransaction();
            foreach ($ready as $one) {
                addWord((int)$l['id'], $one, $shared);
            }
            db()->commit();
            go('language', ['id' => $l['id']], count($ready) . (count($ready) === 1 ? ' word was ' : ' words were ') . ($shared ? 'sent to be checked.' : 'added.') . ($skipped ? " $skipped already here were skipped." : ''));
        }
    }
    $wrong = $problems ? '<div class="notice bad" role="alert"><p>Nothing was saved yet.</p><ul>' . implode('', array_map(fn($p) => '<li>' . e($p) . '</li>', array_slice($problems, 0, 20))) . '</ul>' . (count($problems) > 20 ? '<p>And ' . (count($problems) - 20) . ' more.</p>' : '') . '</div>' : '';
    $title = $shared ? 'Suggest a list of words' : 'Add a list of words';
    return [$title, '<section class="sheet"><h1>' . $title . '</h1><p><a href="' . e(url('language', ['id' => $l['id']])) . '">Back to ' . e($l['name']) . '</a></p>'
        . '<p>Put one word on each line, then its English meaning. Copy two columns from a spreadsheet, or type them like this: <strong>word = meaning</strong>. Everything else on this page applies to the whole list, so send one list for each speaker or source.</p>'
        . ($shared ? '<p>A second person checks each word before it shows. Leave out plain European words. One belongs here only if it is part of a creole or mixed language, such as Michif.</p>' : '') . $wrong
        . form('addlist', ['language' => $l['id']], area('list', 'Words and meanings', $list) . letterPad('list') . creditFields($v) . ($shared ? promise() : ''), $shared ? 'Send list' : 'Add list', 'short') . '</section>'];
}

function page_checks(): array
{
    $me = needMe();
    if (posted()) {
        if (input('do') === 'place') {
            return placeDecision();
        }
        $w = row('SELECT w.*, a.practice FROM words w LEFT JOIN users a ON a.id = w.added_by WHERE w.id = ?', [(int)input('word')]) ?? stop('That word is not here any more.', 404);
        $l = language((int)$w['language_id']);
        if (!canEdit($l)) {
            stop('Only people who check this language can do that.', 403);
        }
        if (input('do') === 'keep') {
            run('DELETE FROM word_reports WHERE word_id = ?', [$w['id']]);
            go('checks', [], $w['word'] . ' stays, and the reports are closed.');
        }
        if ((int)$w['draft'] !== 1) {
            stop('Somebody has already dealt with that word.');
        }
        if (input('do') === 'decline') {
            if (input('why', 255) === '') {
                stop('Say why, so the person who sent it knows what to fix.');
            }
            run('UPDATE words SET draft = 2, checked_by = ?, checked_at = NOW(), check_note = ? WHERE id = ? AND draft = 1', [$me['id'], input('why', 255), $w['id']]);
            go('checks', [], $w['word'] . ' was declined. The person who sent it can see why.');
        }
        if ($w['practice']) {
            stop('Practice people’s words cannot be shown on the real site.');
        }
        if ($w['last_by'] !== null && (int)$w['last_by'] === (int)$me['id']) {
            stop('You added or last changed this word, so somebody else has to approve it.', 403);
        }
        if (!hash_equals(wordStamp($w), input('stamp'))) {
            stop('This word was changed while you were reading it. Go back and look at it again.');
        }
        run('UPDATE words SET draft = 0, checked_by = ?, checked_at = NOW() WHERE id = ? AND draft = 1', [$me['id'], $w['id']]);
        run('DELETE FROM word_reports WHERE word_id = ?', [$w['id']]);
        go('checks', input('back') ? ['language' => $l['id']] : [], $w['word'] . ' is approved and shows now.');
    }

    $only = (int)input('language');
    $args = $only ? [$only] : [];
    $open = '(w.draft = 1 OR (w.draft = 0 AND EXISTS (SELECT 1 FROM word_reports r WHERE r.word_id = w.id)))';
    $ids = array_column(rows("SELECT DISTINCT l.id FROM words w JOIN languages l ON l.id = w.language_id WHERE $open" . ($only ? ' AND l.id = ?' : '') . ' AND ' . visible($args), $args), 'id');
    $ids = array_values(array_filter($ids, fn($id) => canEdit(language((int)$id))));
    $list = '';
    $found = $ids ? rows('SELECT w.*, m.meaning, ' . WORD_CHECKS . ', ' . LANG_COLUMNS . ", w.id FROM words w JOIN meanings m ON m.id = w.meaning_id JOIN languages l ON l.id = w.language_id " . LANG_JOINS . "
        WHERE l.id IN (" . marks($ids) . ") AND $open ORDER BY w.draft, l.name, w.id LIMIT 51", $ids) : [];
    foreach (array_slice($found, 0, 50) as $w) {
        $hidden = '<input type="hidden" name="word" value="' . $w['id'] . '"><input type="hidden" name="do" value="%s">';
        $facts = array_filter(['Speaker' => $w['speaker'], 'Source' => $w['source'] . ($w['source_place'] ? ', ' . $w['source_place'] : ''), 'Dialect' => $w['variety'], 'Terms' => REUSE[$w['reuse_terms']], 'Notes' => (string)$w['notes'], 'Sent by' => (string)$w['adder']]);
        $list .= '<div class="check"><h3>' . e(written($w)) . ' <span class="by">' . e($w['meaning']) . '</span></h3><p>' . langLink(['id' => $w['language_id']] + $w) . '</p>';
        foreach ($facts as $k => $x) {
            $list .= '<p>' . $k . ': ' . e($x) . ($k === 'Source' && $w['source_url'] ? ' <a href="' . e($w['source_url']) . '" rel="noopener nofollow">Open the source</a>' : '') . '</p>';
        }
        foreach ($w['questioned'] ? rows('SELECT r.note, u.display_name FROM word_reports r JOIN users u ON u.id = r.user_id WHERE r.word_id = ?', [$w['id']]) : [] as $r) {
            $list .= '<p class="notice">' . e($r['display_name']) . ' says: ' . e($r['note']) . '</p>';
        }
        $own = $w['last_by'] !== null && (int)$w['last_by'] === (int)$me['id'];
        $list .= '<p><a href="' . e(url('word', ['id' => $w['id']])) . '">Edit<span class="sr"> ' . e($w['word']) . '</span></a></p>';
        if (!$w['draft']) {
            $list .= form('checks', [], sprintf($hidden, 'keep'), 'It is right, keep it', 'inline');
        } else {
            $list .= $own ? '<p>You added or last changed this, so somebody else has to approve it.</p>'
                : form('checks', [], sprintf($hidden, 'approve') . '<input type="hidden" name="stamp" value="' . wordStamp($w) . '">' . ($only ? '<input type="hidden" name="back" value="1"><input type="hidden" name="language" value="' . $only . '">' : ''), 'Approve');
            $list .= '<details><summary>Decline</summary>' . form('checks', [], sprintf($hidden, 'decline') . '<div class="field"><label for="why-' . $w['id'] . '">Why?</label><input id="why-' . $w['id'] . '" name="why" required maxlength="255"></div>', 'Decline', 'short') . '</details>';
        }
        $list .= '</div>';
    }
    $sent = '';
    foreach (rows('SELECT w.id, w.word, w.by_sound, w.draft, w.check_note, w.language_id, m.meaning, l.name FROM words w JOIN meanings m ON m.id = w.meaning_id JOIN languages l ON l.id = w.language_id
                   WHERE w.added_by = ? AND w.draft > 0 ORDER BY w.draft DESC, w.id DESC LIMIT 100', [$me['id']]) as $w) {
        $sent .= '<tr><td class="word">' . e(written($w)) . '</td><td>' . e($w['meaning']) . '</td><td>' . e($w['name']) . '</td><td>' . ((int)$w['draft'] === 2 ? 'Declined: ' . e($w['check_note']) : 'Waiting') . '</td><td><a href="' . e(url('word', ['id' => $w['id']])) . '">Edit<span class="sr"> ' . e($w['word']) . '</span></a></td></tr>';
    }
    $body = '<p>Approve a word only if you know the language or have looked at the source, and the speaker and source are named correctly. Decline plain European words, unless they are part of a creole or mixed language. Your name is recorded with each answer. Nobody can approve their own word.</p>'
        . ($list ?: '<p>Nothing is waiting for you.</p>') . (count($found) > 50 ? '<p>More will show as you finish these.</p>' : '')
        . placeRequests() . ($sent ? '<h2>Words you sent</h2><div class="scroll"><table><tbody>' . $sent . '</tbody></table></div>' : '');
    return $me['is_admin'] ? adminPage('Words to check', $body) : ['Words to check', '<section class="sheet"><h1>Words to check</h1>' . $body . '</section>'];
}

function page_report(): array
{
    $me = needMe();
    $w = row('SELECT w.*, m.meaning FROM words w JOIN meanings m ON m.id = w.meaning_id WHERE w.id = ? AND w.draft = 0', [(int)input('id')]) ?? stop('That word is not here.', 404);
    $l = language((int)$w['language_id']);
    $error = '';
    if (posted()) {
        if (input('note', 500) === '') {
            $error = 'Say what is wrong.';
        } elseif (!allowed('report', (string)$me['id'], 100, 86400)) {
            $error = 'You have sent 100 reports today. Try again tomorrow.';
        } else {
            run('INSERT INTO word_reports (word_id, user_id, note) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE note = VALUES(note)', [$w['id'], $me['id'], input('note', 500)]);
            go('language', ['id' => $l['id']], 'Thank you. The word is marked as questioned until somebody looks at it.');
        }
    }
    return ['Report a mistake', '<section class="sheet"><h1>Report a mistake</h1><p>' . e(written($w)) . ', “' . e($w['meaning']) . '”, in ' . langLink($l) . '</p>' . problem($error)
        . form('report', ['id' => $w['id']], field('note', 'What is wrong?', input('note', 500), 'required maxlength="500"', 'The word, its meaning, or the person or source it is credited to.'), 'Send report', 'short') . '</section>'];
}

function page_missing(): array
{
    $me = needMe();
    $error = '';
    if (posted()) {
        if (input('name', 150) === '' || input('country', 60) === '' || input('source', 500) === '') {
            $error = 'Fill in the name, the country and how you know about it.';
        } elseif (input('kind') === 'language' && $error = nameProblem(input('name', 150))) {
            // Said above the form.
        } elseif (!allowed('missing', (string)$me['id'], 20, 86400)) {
            $error = 'You have sent 20 today. Try again tomorrow.';
        } else {
            run('INSERT INTO missing_places (user_id, kind, name, country, region, source) VALUES (?, ?, ?, ?, ?, ?)', [$me['id'], input('kind') === 'language' ? 'language' : 'tribe', input('name', 150), input('country', 60), input('region', 120), input('source', 500)]);
            go(input('kind') === 'language' ? 'languages' : 'nations', [], 'Thank you. A site admin will look at it.');
        }
    }
    return ['Something missing', '<section class="sheet"><h1>What is missing?</h1><p>Every Native people and language belongs here, whether or not a government recognizes the tribe. Look for it first under another name.</p><p>' . AMERICAS_RULE . '</p>' . problem($error)
        . form('missing', [], choose('kind', 'What is it?', ['tribe' => 'A tribe, nation or people', 'language' => 'A language'], input('kind') ?: 'tribe') . field('name', 'Name', input('name', 150), 'required maxlength="150"', 'The name its own people use, if you know it.') . letterPad('name')
            . field('country', 'Country', input('country', 60), 'required maxlength="60"') . field('region', 'State, province or region', input('region', 120), 'maxlength="120"')
            . field('source', 'How do you know about it?', input('source', 500), 'required maxlength="500"', 'For example, you belong to it, or a book or website.'), 'Send', 'short') . '</section>'];
}

/** What people say is missing, for admins. */
function placeRequests(): string
{
    if (!me()['is_admin']) {
        return '';
    }
    $out = '';
    foreach (rows('SELECT r.*, u.display_name FROM missing_places r JOIN users u ON u.id = r.user_id WHERE u.practice = 0 ORDER BY r.id LIMIT 50') as $r) {
        $id = '<input type="hidden" name="do" value="place"><input type="hidden" name="place" value="' . $r['id'] . '">';
        $out .= '<div class="check"><h3>' . e($r['name']) . ' <span class="by">' . $r['kind'] . '</span></h3><p>' . e(implode(', ', array_filter([$r['region'], $r['country']]))) . '</p><p>' . e($r['display_name']) . ' says: ' . e($r['source']) . '</p>'
            . form('checks', [], $id . '<input type="hidden" name="add" value="1">', 'Add it') . form('checks', [], $id, 'Decline', 'inline') . '</div>';
    }
    return $out ? '<h2>Missing tribes and languages</h2>' . $out : '';
}

function placeDecision(): array
{
    needAdmin();
    $r = row('SELECT * FROM missing_places WHERE id = ?', [(int)input('place')]) ?? stop('That one is already done.', 404);
    if (input('add') === '1') {
        if ($r['kind'] === 'language' && $wrong = nameProblem($r['name'])) {
            stop($wrong . ' Decline this one instead.');
        }
        if (value($r['kind'] === 'tribe' ? 'SELECT 1 FROM nations WHERE name = ? AND country = ?' : 'SELECT 1 FROM languages WHERE name = ? AND owner_id IS NULL AND official = 0 AND ? <> \'\'', [$r['name'], $r['country']])) {
            stop($r['name'] . ' is already on the site. Decline this one instead.');
        }
        if ($r['kind'] === 'tribe') {
            run('INSERT INTO nations (name, country, region, needs_check) VALUES (?, ?, ?, 1)', [$r['name'], $r['country'], $r['region']]);
        } else {
            run('INSERT INTO languages (name, countries, place) VALUES (?, ?, ?)', [$r['name'], $r['country'], $r['region']]);
        }
    }
    run('DELETE FROM missing_places WHERE id = ?', [$r['id']]);
    logAdmin((input('add') === '1' ? 'Added missing ' : 'Declined missing ') . $r['kind'] . ' ' . $r['name']);
    go('checks', [], 'Done.');
}
