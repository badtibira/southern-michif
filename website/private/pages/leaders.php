<?php
declare(strict_types=1);

// The pages for a nation's own managers and helpers: one home page with a few big buttons.

/** The nations this person helps run, or every nation they belong to. */
function myNations(bool $any = false): array
{
    return me() ? rows('SELECT n.*, p.role FROM nation_people p JOIN nations n ON n.id = p.nation_id WHERE p.user_id = ?' . ($any ? '' : " AND p.role <> 'member'") . ' AND ' . realNation('n.id') . ' ORDER BY n.name', [me()['id']]) : [];
}

/** Where a person lands after signing in. */
function page_start(): array
{
    $me = needMe();
    if (isset($_SESSION['invite'])) {
        go('join');
    }
    if (myNations()) {
        go('ournation');
    }
    $nations = $me['is_admin'] ? [] : myNations(true);
    count($nations) === 1 ? go('nation', ['id' => $nations[0]['id']]) : go('profile');
}

/** The nation a leader page is about. Stops anyone who may not add things there. */
function ourNation(bool $managersOnly = false): array
{
    needMe();
    $n = nation((int)input('nation'));
    if (!isStaff($n, $managersOnly)) {
        stop($managersOnly ? 'Only the nation’s managers can do that.' : 'Only the nation’s managers and helpers can do that. If you are one, turn on two-step sign-in first.', 403);
    }
    return $n;
}

/** The nation's own languages, apart from the shared directory. */
function ownLanguages(int $nationId): array
{
    return rows('SELECT ' . LANG_COLUMNS . ', (SELECT COUNT(*) FROM words w WHERE w.language_id = l.id AND w.draft = 0) words FROM languages l ' . LANG_JOINS . ' WHERE l.nation_id = ? AND l.official = 1 ORDER BY l.name, l.id', [$nationId]);
}

/** Recordings of speech that nobody has typed up yet. */
function toTypeUp(int $nationId): array
{
    return rows("SELECT i.* FROM culture_items i WHERE i.nation_id = ? AND i.kind IN ('language', 'song', 'story') AND COALESCE(i.body, '') = ''
                 AND EXISTS (SELECT 1 FROM culture_files f WHERE f.item_id = i.id AND (f.mime LIKE 'audio/%' OR f.mime LIKE 'video/%')) ORDER BY i.id DESC LIMIT 100", [$nationId]);
}

function bigButton(string $page, array $args, string $title, string $says): string
{
    return '<li><a class="big" href="' . e(url($page, $args)) . '"><strong>' . e($title) . '</strong> <span>' . e($says) . '</span></a></li>';
}

function page_ournation(): array
{
    $me = needMe();
    $mine = myNations();
    if (!$mine) {
        go('start');
    }
    if (count($mine) > 1 && !(int)input('id')) {
        return ['Our nations', '<section class="sheet"><h1>Which nation?</h1><ul class="bigs">' . implode('', array_map(fn($n) => bigButton('ournation', ['id' => $n['id']], $n['name'], ROLES[$n['role']]), $mine)) . '</ul></section>'];
    }
    $n = (int)input('id') ? (array_column($mine, null, 'id')[(int)input('id')] ?? stop('You do not help run that nation.', 403)) : $mine[0];
    $id = (int)$n['id'];
    $out = '<section class="sheet"><h1>' . e($n['name']) . '</h1>';
    if ($me['step_secret'] === null) {
        return [$n['name'], $out . '<p>One step is left before you can add anything. It keeps your nation’s records safe if someone learns your password.</p><p class="actions"><a class="cta" href="' . e(url('twostep')) . '">Turn on two-step sign-in</a></p></section>'];
    }
    if (!isConfirmed($n)) {
        return [$n['name'], $out . '<p class="notice">The nation’s yearly confirmation has run out, so adding and changing is paused. Nothing has been lost.</p><p class="actions"><a class="cta" href="' . e(url('claim', ['id' => $id])) . '">Ask to renew it</a> <a class="cta" href="' . e(url('nation', ['id' => $id])) . '">See our page</a></p></section>'];
    }
    $manager = $n['role'] === 'keeper';
    $own = ownLanguages($id);
    $waiting = (int)value('SELECT COUNT(*) FROM words w JOIN languages l ON l.id = w.language_id WHERE l.hidden_by_admin = 0 AND (l.id IN (SELECT language_id FROM nation_languages WHERE nation_id = ?) AND l.owner_id IS NULL AND l.official = 0 OR l.nation_id = ? AND l.official = 1)
        AND (w.draft = 1 OR (w.draft = 0 AND EXISTS (SELECT 1 FROM word_reports r WHERE r.word_id = w.id)))', [$id, $id]);
    $type = toTypeUp($id);
    $out .= '<p>Hello, ' . e($me['display_name']) . '. What would you like to do?</p><ul class="bigs">'
        . bigButton('addword', ['nation' => $id], 'Add a word', 'Type a word and what it means.')
        . bigButton('record', ['nation' => $id], 'Record a speaker', 'Tap, talk and save. Works on a phone.')
        . bigButton('addevent', ['nation' => $id], 'Add an event', 'Put a date on our calendar.')
        . ($manager ? bigButton('people', ['id' => $id], 'Invite someone', 'Send a link to a helper or a member.') : '')
        . bigButton('checks', [], $waiting ? 'Check words (' . number_format($waiting) . ')' : 'Check words', $waiting ? 'Say if these are right.' : 'Nothing is waiting now.')
        . ($type ? bigButton('typeup', ['nation' => $id], 'Type up recordings (' . count($type) . ')', 'Listen and write down the words.') : '') . '</ul>';

    $steps = [
        ['Start our word list', $own !== [], 'addword'],
        ['Record a speaker', (bool)value('SELECT 1 FROM culture_items WHERE nation_id = ? LIMIT 1', [$id]), 'record'],
        ['Invite someone to help', (bool)value('SELECT 1 FROM nation_people WHERE nation_id = ? AND user_id <> ? UNION SELECT 1 FROM nation_invites WHERE nation_id = ? AND expires_at > NOW() LIMIT 1', [$id, $me['id'], $id]), 'people'],
    ];
    if ($manager && in_array(false, array_column($steps, 1), true)) {
        $out .= '<h2>Getting started</h2><ul class="todo">';
        foreach ($steps as [$what, $done, $page]) {
            $out .= '<li' . ($done ? ' class="done"' : '') . '>' . ($done ? e($what) . ' <span class="by">done</span>' : '<a href="' . e(url($page, [$page === 'people' ? 'id' : 'nation' => $id])) . '">' . e($what) . '</a>') . '</li>';
        }
        $out .= '</ul>';
    }
    $out .= $own ? '<h2>Our languages</h2><ul class="plain">' . implode('', array_map(fn($l) => '<li>' . langLink($l) . ' <span class="by">' . $l['words'] . ((int)$l['words'] === 1 ? ' word' : ' words') . '</span></li>', $own)) . '</ul>' : '';
    $items = rows('SELECT i.*, (SELECT COUNT(*) FROM culture_files f WHERE f.item_id = i.id) files FROM culture_items i WHERE i.nation_id = ? AND i.hidden_by_admin = 0 ORDER BY i.id DESC LIMIT 5', [$id]);
    $out .= $items ? '<h2>Newest recordings and items</h2>' . itemList($items) : '';
    $events = array_slice(eventsBetween(date('Y-m-d'), date('Y-m-d', strtotime('+1 year')), $id), 0, 5);
    $out .= $events ? '<h2>Coming up</h2>' . eventList($events) : '';
    $more = [['nation', ['id' => $id], 'See our whole page'], ['additem', ['nation' => $id], 'Add a story, song, picture or document'], ['guide', [], 'Help, and a guide to print']];
    return [$n['name'], $out . '<h2>More</h2><ul class="plain">' . implode('', array_map(fn($m) => '<li><a href="' . e(url($m[0], $m[1])) . '">' . $m[2] . '</a></li>', $more)) . '</ul></section>'];
}

/** Goes to the nation's word list, or starts one with a single tap. */
function page_addword(): array
{
    $n = ourNation();
    $id = (int)$n['id'];
    $manager = isStaff($n, true);
    $own = ownLanguages($id);
    if (posted()) {
        if (!$manager) {
            stop('Only the nation’s managers can start a word list.', 403);
        }
        $from = (int)input('from') ? language((int)input('from')) : null;
        $name = $from ? $from['name'] : input('name', 150);
        if ($name === '') {
            stop('Give the language a name.');
        }
        if ($wrong = nameProblem($name)) {
            stop($wrong);
        }
        // Tapping twice does not make two lists.
        $same = value('SELECT id FROM languages WHERE nation_id = ? AND official = 1 AND name = ?', [$id, $name]);
        if (!$same) {
            run("INSERT INTO languages (name, branched_from, nation_id, official, family, visibility) VALUES (?, ?, ?, 1, ?, 'private')", [$name, $from['id'] ?? null, $id, $from['family'] ?? '']);
            $same = db()->lastInsertId();
        }
        go('word', ['language' => $same], 'Your word list is ready. Only your managers and helpers can see it until you change that.');
    }
    if (count($own) === 1 && !input('new')) {
        go('word', ['language' => $own[0]['id']]);
    }
    $out = '<section class="sheet"><h1>' . ($own ? 'Which language?' : 'Start our word list') . '</h1>';
    $out .= $own ? '<ul class="bigs">' . implode('', array_map(fn($l) => bigButton('word', ['language' => $l['id']], $l['name'], $l['words'] . ' words so far'), $own)) . '</ul>' : '';
    if (!$manager) {
        return ['Add a word', $out . ($own ? '' : '<p>A manager has to start the word list first. Then you can add words to it.</p>') . '</section>'];
    }
    $names = array_column($own, 'name');
    $languages = array_filter(rows('SELECT l.id, l.name FROM nation_languages nl JOIN languages l ON l.id = nl.language_id WHERE nl.nation_id = ? ORDER BY l.name', [$id]), fn($l) => !in_array($l['name'], $names, true));
    $out .= $own ? '<h2>Start another word list</h2>' : '<p>Choose your language. The list belongs to your nation, and only your managers and helpers can see it until you decide otherwise.</p>';
    foreach ($languages as $l) {
        $out .= form('addword', ['nation' => $id], '<input type="hidden" name="from" value="' . $l['id'] . '">', 'Start with ' . $l['name'], 'start');
    }
    return ['Add a word', $out . ($languages ? '<h3>Or use another name</h3>' : '') . form('addword', ['nation' => $id], field('name', 'What do you call your language?', '', 'required maxlength="150"'), 'Start our word list', 'short') . '</section>'];
}

/** Tap, talk, save. assets/record.js runs the buttons. */
function page_record(): array
{
    $n = ourNation();
    return ['Record a speaker', '<section class="sheet"><h1>Record a speaker</h1><p><a href="' . e(url('ournation', ['id' => $n['id']])) . '">Back to ' . e($n['name']) . '</a></p>'
        . '<div class="recorder easy" data-easy data-nation="' . $n['id'] . '" data-token="' . e($_SESSION['token']) . '">'
        . '<div data-first><p>Ask the speaker if they agree to be recorded. Then tap the button and talk.</p><p class="seen">Only us. Your managers and helpers can hear this, and nobody else.</p>'
        . '<p><button type="button" class="go huge" data-record="audio">Tap to record</button></p><p data-second><button type="button" class="as-link" data-record="video">Record video instead</button></p></div>'
        . '<video class="live" muted playsinline hidden></video><p data-status role="status"></p>'
        . '<div data-after hidden><div data-play></div>' . field('people', 'Who is speaking?', '', 'required maxlength="255"') . field('title', 'What is it about?', '', 'maxlength="190"', 'You can leave this empty.')
        . choose('kind', 'What is it?', ['language' => 'Words or talking', 'story' => 'A story', 'song' => 'A song'], 'language')
        . '<label class="tick"><input type="checkbox" name="agreed" value="1" required> <span>The speaker agreed to be recorded and to us keeping this.</span></label>'
        . '<p class="actions"><button type="button" class="go" data-keep>Save recording</button><button type="button" class="as-link" data-again>Throw it away and record again</button></p></div></div>'
        . '<p>You do not have to type what was said now. Someone else can do that later.</p></section>'];
}

/** Makes the item a new recording goes into. The sound itself follows in parts. Answers in JSON. */
function page_saverecording(): array
{
    header('Content-Type: application/json');
    try {
        if (!posted()) {
            stop('Send this as a form.', 405);
        }
        $n = ourNation();
        $who = input('people', 255);
        if ($who === '' || input('agreed') !== '1') {
            stop('Say who is speaking, and that they agreed.');
        }
        $kind = in_array(input('kind'), ['language', 'story', 'song'], true) ? input('kind') : 'language';
        $day = date('F j, Y');
        run("INSERT INTO culture_items (nation_id, kind, title, people, made_on, consent, visibility, place_visibility, added_by) VALUES (?, ?, ?, ?, ?, ?, 'private', 'private', ?)",
            [$n['id'], $kind, input('title') ?: mb_substr($who, 0, 150) . ', ' . $day, $who, $day, mb_substr('The speaker agreed when it was recorded on ' . $day . '. Noted by ' . me()['display_name'] . '.', 0, 255), me()['id']]);
        echo json_encode(['item' => (int)db()->lastInsertId()]);
    } catch (Problem $x) {
        http_response_code($x->getCode());
        echo json_encode(['error' => $x->getMessage()]);
    }
    exit;
}

/** Listening to a recording and writing down what was said. */
function page_typeup(): array
{
    if ((int)input('id')) {
        $i = item((int)input('id'));
        $n = nation((int)$i['nation_id']);
        if (!isStaff($n)) {
            stop('Only the nation’s managers and helpers can do that.', 403);
        }
        if (posted()) {
            run('UPDATE culture_items SET body = ? WHERE id = ?', [longInput('body', 200000), $i['id']]);
            go('item', ['id' => $i['id']], 'Saved.');
        }
        $play = '';
        foreach (rows("SELECT * FROM culture_files WHERE item_id = ? AND (mime LIKE 'audio/%' OR mime LIKE 'video/%') ORDER BY id", [$i['id']]) as $f) {
            $tag = strtok($f['mime'], '/');
            $play .= "<figure><$tag controls preload=\"metadata\" src=\"" . e(url('file', ['id' => $f['id']])) . "\"></$tag></figure>";
        }
        return ['Type it up', '<section class="sheet"><h1>' . e($i['title']) . '</h1><p>Play it, and write down what is said. You can save part of it and come back.</p>' . $play
            . form('typeup', ['id' => $i['id']], '<div class="field"><label for="f-body">What is said</label><textarea id="f-body" name="body" rows="10">' . e($i['body']) . '</textarea></div>' . letterPad('body'), 'Save', 'short') . '</section>'];
    }
    $n = ourNation();
    $list = implode('', array_map(fn($i) => bigButton('typeup', ['id' => $i['id']], $i['title'], $i['people']), toTypeUp((int)$n['id'])));
    return ['Type up recordings', '<section class="sheet"><h1>Recordings to type up</h1><p><a href="' . e(url('ournation', ['id' => $n['id']])) . '">Back to ' . e($n['name']) . '</a></p>' . ($list ? '<ul class="bigs">' . $list . '</ul>' : '<p>Everything has been typed up.</p>') . '</section>'];
}

/** One printed page that explains the whole site to a council or staff. */
function page_guide(): array
{
    $site = preg_replace('~^https?://~', '', siteAddress());
    $part = fn(string $title, string $text) => '<div><h2>' . $title . '</h2><p>' . $text . '</p></div>';
    return ['Guide for nations', '<section class="sheet guide"><h1>Our language, kept by us</h1><p class="lead">A one-page guide for a nation’s leaders and staff</p><p class="screen"><button type="button" class="go" data-print>Print this page</button></p><div class="parts">'
        . $part('What it is', 'A website where a nation keeps its own words, recordings, stories and dates. It is at <strong>' . e($site) . '</strong>.')
        . $part('Getting in', 'You get an invitation link after your nation’s government has confirmed you. Open it, type your name and email, and choose a password. Then connect an app on your phone that gives a 6-digit code each time you sign in.')
        . $part('Your home page', 'After you sign in, you see your nation and a few big buttons: <strong>Add a word</strong>, <strong>Record a speaker</strong>, <strong>Add an event</strong>, <strong>Invite someone</strong> and <strong>Check words</strong>.')
        . $part('Recording an elder', 'Ask first if they agree. Tap <strong>Record a speaker</strong>, then <strong>Tap to record</strong>. Talk, then tap <strong>Stop</strong>. Type who is speaking and tap <strong>Save recording</strong>. Someone else can type up the words later.')
        . $part('Who can see it', 'Everything you add starts on <strong>Only us</strong>. You can change each recording, event or word list.<br><strong>Only us:</strong> your managers and helpers.<br><strong>Our members:</strong> people you have added.<br><strong>Everyone:</strong> anyone on the internet.')
        . $part('Who does what', '<strong>Managers</strong> do everything and choose the people. <strong>Helpers</strong> add and change things. <strong>Members</strong> look at what you share with members.')
        . $part('Sacred places', 'A location has its own setting and starts on <strong>Only us</strong>. Think carefully before you show one, because it can put burial grounds and sacred places at risk.')
        . $part('Good to know', 'The person who runs the website cannot open your private items through the site. They do run the computer it is kept on, so talk with them before adding anything that must never leave your nation.')
        . $part('If you cannot sign in', 'Choose <strong>Forgot your password?</strong> on the sign-in page. If you lost your phone, use one of the recovery codes you wrote down. If you have neither, ask the person who runs the website.')
        . '</div></section>'];
}

// ---- Admin side: inviting a leader ----

function page_leaders(): array
{
    $me = needAdmin();
    $error = '';
    $made = '';
    $n = null;
    if (posted() && input('do') === 'cancel') {
        run("DELETE FROM nation_invites WHERE id = ? AND role = 'keeper'", [(int)input('invite')]);
        go('leaders', [], 'Invitation cancelled.');
    }
    if (input('nation') !== '') {
        $n = ctype_digit(input('nation')) ? nation((int)input('nation')) : pickedNation(input('nation'));
    }
    if ($n && posted() && input('do') === 'make') {
        $email = strtolower(input('email'));
        if (input('note', 120) === '' || input('role_title') === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Fill in the leader’s name, their role and their email address.';
        } elseif (input('directory_used', 255) === '' || input('person_reached', 255) === '' || input('sure') !== '1') {
            $error = 'Confirm this person with their government first. Then write down which directory you used and who you reached, and tick the box.';
        } elseif ($email === $me['email']) {
            $error = 'You cannot invite yourself.';
        } else {
            $secret = bin2hex(random_bytes(20));
            run('DELETE FROM nation_invites WHERE expires_at < NOW()');
            run("INSERT INTO nation_invites (nation_id, token_hash, note, role, email, role_title, directory_used, person_reached, added_by, expires_at) VALUES (?, ?, ?, 'keeper', ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 14 DAY))",
                [$n['id'], hash('sha256', $secret), input('note', 120), $email, input('role_title'), input('directory_used', 255), input('person_reached', 255), $me['id']]);
            logAdmin('Invited ' . input('note', 120) . ' to lead ' . $n['name'] . '. Reached: ' . input('person_reached', 120));
            $made = inviteLink($secret, $email, $n['name'], input('note', 120), 'keeper');
        }
    }
    $body = '<p>Do this after you have confirmed the person with their nation’s own government. They get one link that sets everything up. The nation shows as confirmed once they use it.</p>' . problem($error) . $made;
    if ($n && !$made) {
        [$name, $address, $note] = DIRECTORIES[$n['country']] ?? ['', '', ''];
        $body .= '<h2>' . e($n['name']) . '</h2>' . ($name ? '<p>Look up the government here: ' . ($address ? '<a href="' . e($address) . '" rel="noopener" target="_blank">' . e($name) . '</a>' : e($name)) . '. ' . e($note) . '</p>' : '')
            . form('leaders', ['nation' => $n['id']], '<input type="hidden" name="do" value="make">' . field('note', 'Leader’s name', input('note', 120), 'required maxlength="120"') . field('role_title', 'Their role with the nation', input('role_title'), 'required', 'Such as chair or language director.')
                . field('email', 'Their email address', input('email'), 'type="email" required', 'They must use this same address, so a link that is passed on does not work for anyone else.')
                . field('directory_used', 'Official directory you used', input('directory_used', 255) ?: $name, 'required maxlength="255"') . field('person_reached', 'Who you reached, how and when', input('person_reached', 255), 'required maxlength="255"', 'Such as “Tribal secretary, by phone, December 29”.')
                . '<label class="tick"><input type="checkbox" name="sure" value="1" required> <span>Their government confirmed that this person speaks for it.</span></label>', 'Make the invitation', 'short')
            . '<p><a href="' . e(url('leaders')) . '">Choose a different nation</a></p>';
    } else {
        $body .= '<h2>' . ($made ? 'Invite another leader' : 'Which nation?') . '</h2><form method="get" action="index.php" class="short"><input type="hidden" name="p" value="leaders">' . field('nation', 'Tribe or nation', '', 'list="nations" required autocomplete="off"', 'Start typing and pick from the list.') . nationOptions() . '<button class="go">Next</button></form>';
    }
    $open = '';
    foreach (rows("SELECT i.*, n.name nation FROM nation_invites i JOIN nations n ON n.id = i.nation_id WHERE i.role = 'keeper' AND i.expires_at > NOW() ORDER BY i.id DESC") as $i) {
        $open .= '<li>' . e($i['note']) . ' for ' . e($i['nation']) . ', until ' . date('F j', strtotime($i['expires_at'])) . form('leaders', [], '<input type="hidden" name="do" value="cancel"><input type="hidden" name="invite" value="' . $i['id'] . '">', 'Cancel', 'inline') . '</li>';
    }
    return adminPage('Invite a leader', $body . ($open ? '<h2>Not used yet</h2><ul class="plain">' . $open . '</ul>' : ''));
}

/** A new link, with ways to pass it on. The site itself sends nothing. */
function inviteLink(string $secret, string $email, string $nation, string $who, string $role): string
{
    $link = siteAddress() . '/' . url('join', ['t' => $secret]);
    $does = ['keeper' => 'manage', 'helper' => 'help with', 'member' => 'see'][$role];
    $text = 'Hello' . ($who !== '' ? ' ' . $who : '') . ",\n\nYou are invited to $does the pages of $nation on the Native languages site. Open this link to get started:\n\n$link\n\nIt works once, for 14 days." . ($email !== '' ? ' Please use this email address, ' . $email . ', when you set up your profile.' : '');
    return '<div class="notice"><p>The invitation is ready. Nothing has been sent. Pass this link on yourself. It works once, for 14 days, and is shown only now.</p><p><strong class="key" id="new-link">' . e($link) . '</strong></p>'
        . '<p class="actions"><button type="button" class="go" data-copy="new-link">Copy the link</button><a class="cta" href="' . e('mailto:' . rawurlencode($email) . '?subject=' . rawurlencode('Your invitation: ' . $nation) . '&body=' . rawurlencode($text)) . '">Write the email</a></p></div>';
}
