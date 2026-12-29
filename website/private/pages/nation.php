<?php
declare(strict_types=1);

/** One nation's section: its confirmation, languages with branches under them, and culture database. */
function page_nation(): array
{
    $n = nation((int)input('id'));
    $id = (int)$n['id'];
    $admin = me() && me()['is_admin'];
    $staff = isStaff($n);
    $keeper = isStaff($n, true);
    if (posted()) {
        if (!$admin && !$keeper) {
            stop('Only the nation’s keepers and site admins can change which languages are listed. You can add a branch instead.', 403);
        }
        if (input('remove') !== '') {
            run('DELETE FROM nation_languages WHERE nation_id = ? AND language_id = ?', [$id, (int)input('remove')]);
        } elseif ($l = picked(input('language'))) {
            run('INSERT IGNORE INTO nation_languages (nation_id, language_id) VALUES (?, ?)', [$id, $l['id']]);
        }
        run('UPDATE nations SET needs_check = 0 WHERE id = ?', [$id]);
        go('nation', ['id' => $id], 'Saved.');
    }

    $args = [$id];
    $languages = rows('SELECT ' . LANG_COLUMNS . ', (SELECT COUNT(*) FROM words w WHERE w.language_id = l.id AND w.draft = 0) words FROM nation_languages nl JOIN languages l ON l.id = nl.language_id
                       ' . LANG_JOINS . ' WHERE nl.nation_id = ? AND ' . visible($args) . ' ORDER BY l.name', $args);
    $args = [$id];
    $branches = [];
    foreach (rows('SELECT ' . LANG_COLUMNS . ', l.branched_from, (SELECT COUNT(*) FROM words w WHERE w.language_id = l.id AND w.draft = 0) words FROM languages l
                   ' . LANG_JOINS . ' WHERE l.nation_id = ? AND ' . visible($args) . ' ORDER BY l.official DESC, l.name, l.id', $args) as $b) {
        $branches[$b['id']] = $b;
    }
    // Every branch hangs under what it was branched from, when that is in this section too.
    $under = [];
    $listed = array_column($languages, 'id');
    foreach ($branches as $b) {
        $home = isset($branches[$b['branched_from']]) || in_array($b['branched_from'], $listed) ? (int)$b['branched_from'] : 0;
        $under[$home][] = $b;
    }
    $count = fn(array $l) => ' <span class="by">' . $l['words'] . ((int)$l['words'] === 1 ? ' word' : ' words') . '</span>';
    $draw = function (int $parent) use (&$draw, $under, $count): string {
        $items = implode('', array_map(fn($b) => '<li>' . langLink($b) . $count($b) . $draw((int)$b['id']) . '</li>', $under[$parent] ?? []));
        return $items === '' ? '' : '<ul class="tree">' . $items . '</ul>';
    };
    $link = fn(string $page, array $args, string $text, string $class = '') => '<a class="' . $class . '" href="' . e(url($page, $args)) . '">' . $text . '</a>';

    $role = nationRole($id);
    $out = '<section class="sheet"><h1>' . e($n['name']) . '</h1><p>' . e(implode(', ', array_filter([$n['region'], $n['country']]))) . '</p>';
    if (isConfirmed($n)) {
        $out .= '<p class="confirmed">Confirmed by the nation’s government. The parts marked “the nation’s own” are kept by people it named.</p>';
    } else {
        $out .= '<p>This nation’s government has not confirmed this section. ' . (me() ? $link('claim', ['id' => $id], 'I speak for this nation') : $link('login', [], 'Sign in if you speak for this nation')) . '</p>';
    }
    if (in_array($role, ['keeper', 'helper'], true) && !$staff) {
        $out .= '<p class="notice">' . (me()['step_secret'] === null ? 'Turn on ' . $link('twostep', [], 'two-step sign-in') . ' to add to this nation’s records.'
            : 'The nation’s confirmation has run out, so changes are paused. ' . $link('claim', ['id' => $id], 'Ask for it to be renewed') . '.') . '</p>';
    }
    $out .= ($n['needs_check'] ? '<p class="notice">The language match for this nation still needs checking.</p>' : '')
        . ($keeper ? '<p class="actions">' . $link('people', ['id' => $id], 'The nation’s people', 'cta') . '</p>' : '');

    $out .= '<h2>Languages</h2>';
    foreach ($languages as $l) {
        $out .= '<div class="root"><h3>' . langLink($l) . $count($l) . '</h3>' . $draw((int)$l['id']) . '<p>'
            . ($keeper ? $link('branch', ['from' => $l['id'], 'nation' => $id, 'official' => 1], 'Start the nation’s own database for ' . e($l['name'])) . '<br>' : '')
            . $link('branch', ['from' => $l['id'], 'nation' => $id], 'Add a branch under ' . e($l['name'])) . '</p>'
            . ($admin || $keeper ? form('nation', ['id' => $id], '<input type="hidden" name="remove" value="' . $l['id'] . '">', 'Remove this language from the nation', 'inline') : '') . '</div>';
    }
    $out .= $languages ? '' : '<p>No language is matched to this nation yet.</p>';
    $out .= isset($under[0]) ? '<h2>Other branches here</h2>' . $draw(0) : '';
    $out .= '<p class="actions">' . $link('branch', ['nation' => $id], 'Start a branch for this nation', 'cta') . '</p>'
        . '<p>Branches with a person’s name are that person’s own work and do not speak for the nation’s government.</p>';
    if ($admin || $keeper) {
        $out .= form('nation', ['id' => $id], field('language', 'Add a language to this nation', '', 'list="languages" required') . languageList(), 'Add language', 'short');
    }

    $events = eventsBetween(date('Y-m-d'), date('Y-m-d', strtotime('+1 year')), $id);
    $out .= '<h2>Coming up</h2>' . ($events ? eventList(array_slice($events, 0, 10)) : '<p>No events are listed.</p>') . ($staff ? '<p>' . $link('addevent', ['nation' => $id], 'Add an event') . '</p>' : '');

    $items = rows('SELECT i.*, (SELECT COUNT(*) FROM culture_files f WHERE f.item_id = i.id) files FROM culture_items i WHERE i.nation_id = ? AND i.hidden_by_admin = 0
                   AND i.visibility IN ' . levelsFor($id) . ' ORDER BY i.kind, i.title LIMIT 500', [$id]);
    $out .= '<h2>Culture</h2>' . ($items ? itemList($items) : '<p>Nothing is shared here' . ($role ? ' yet' : '. Each nation decides what to share, if anything') . '.</p>')
        . ($staff ? '<p class="actions">' . $link('additem', ['nation' => $id], 'Add to the culture database', 'cta') . '</p>' : '');
    return [$n['name'], $out . ($n['source_url'] ? '<p><a href="' . e($n['source_url']) . '" rel="noopener nofollow">Source of the nation’s name</a></p>' : '') . '</section>'];
}

/** Asking to speak for a nation. */
function page_claim(): array
{
    $me = needMe();
    $n = nation((int)input('id'));
    $id = (int)$n['id'];
    if ($me['step_secret'] === null) {
        go('twostep', [], 'Turn on two-step sign-in first. It protects the nation’s records.');
    }
    if (value("SELECT 1 FROM nation_claims WHERE nation_id = ? AND user_id = ? AND status = 'waiting'", [$id, $me['id']])) {
        return ['Request received', '<section class="sheet"><h1>Your request is waiting</h1><p>We will confirm it with the government of ' . e($n['name']) . ', using the contact details in the official government directory. Nothing is shown as confirmed before that.</p></section>'];
    }
    $error = '';
    if (posted()) {
        if (input('role_title') === '' || input('authorized_by') === '' || input('office_contact', 255) === '') {
            $error = 'Fill in your role, who authorized you, and the government office.';
        } elseif (!allowed('claim', (string)$me['id'], 5, 86400)) {
            $error = 'You have sent several requests today. Try again tomorrow.';
        } else {
            run('INSERT INTO nation_claims (nation_id, user_id, role_title, authorized_by, office_contact, message) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $me['id'], input('role_title'), input('authorized_by'), input('office_contact', 255), longInput('message')]);
            go('claim', ['id' => $id]);
        }
    }
    return ['Speak for this nation', '<section class="sheet"><h1>Speak for ' . e($n['name']) . '</h1>'
        . '<p>This is for people the nation’s own government has chosen. We confirm each request with that government, through the contact details in the official directory, before anything changes.</p>' . problem($error)
        . form('claim', ['id' => $id], field('role_title', 'Your role with the nation', input('role_title'), 'required', 'Such as language director or council secretary.')
            . field('authorized_by', 'Who in the government authorized you', input('authorized_by'), 'required', 'Their name and position.')
            . field('office_contact', 'Their office', input('office_contact', 255), 'required maxlength="255"', 'Department, phone or official email.')
            . area('message', 'Anything else we should know', longInput('message')), 'Send request', 'short') . '</section>'];
}

/** Admin side: every request, with the official directory to check it against. */
function page_claims(): array
{
    $me = needAdmin();
    $error = '';
    if (posted()) {
        $c = row("SELECT * FROM nation_claims WHERE id = ? AND status = 'waiting'", [(int)input('claim')]) ?? stop('That request was already answered.');
        if ((int)$c['user_id'] === (int)$me['id']) {
            $error = 'You cannot approve your own request.';
        } elseif (input('do') === 'decline') {
            run("UPDATE nation_claims SET status = 'declined', checked_by = ?, checked_at = NOW(), check_notes = ? WHERE id = ?", [$me['id'], longInput('check_notes'), $c['id']]);
            logAdmin('Declined a request for ' . nation((int)$c['nation_id'])['name']);
            go('claims', [], 'Request declined.');
        } elseif (input('directory_used', 255) === '' || input('person_reached', 255) === '') {
            $error = 'Before approving, record which official directory you used and who you reached at the nation’s government.';
        } else {
            db()->beginTransaction();
            run("UPDATE nation_claims SET status = 'approved', checked_by = ?, checked_at = NOW(), directory_used = ?, person_reached = ?, check_notes = ? WHERE id = ?",
                [$me['id'], input('directory_used', 255), input('person_reached', 255), longInput('check_notes'), $c['id']]);
            run('UPDATE nations SET confirmed_until = DATE_ADD(CURDATE(), INTERVAL 1 YEAR) WHERE id = ?', [$c['nation_id']]);
            run("INSERT INTO nation_people (nation_id, user_id, role, added_by) VALUES (?, ?, 'keeper', ?) ON DUPLICATE KEY UPDATE role = 'keeper'", [$c['nation_id'], $c['user_id'], $me['id']]);
            db()->commit();
            logAdmin('Confirmed ' . nation((int)$c['nation_id'])['name'] . '. Reached: ' . input('person_reached', 200));
            go('claims', [], 'Approved. The nation is confirmed for one year.');
        }
    }
    $out = '<section class="sheet">' . adminNav() . '<h1>Requests to speak for a nation</h1><p>Call or write to the nation’s government using the official directory. Do not use the contact details in the request, because anyone could have typed them.</p>' . problem($error);
    $all = rows("SELECT c.*, n.name nation, n.country, u.display_name, u.handle, u.email FROM nation_claims c JOIN nations n ON n.id = c.nation_id JOIN users u ON u.id = c.user_id WHERE c.status = 'waiting' ORDER BY c.id");
    foreach ($all as $c) {
        [$name, $address, $note] = DIRECTORIES[$c['country']] ?? ['', '', ''];
        $hidden = '<input type="hidden" name="claim" value="' . $c['id'] . '">';
        $out .= '<div class="root"><h3>' . nationLink(['id' => $c['nation_id'], 'name' => $c['nation']]) . '</h3><p>' . personLink($c) . ', ' . e($c['email']) . '<br>Role: ' . e($c['role_title']) . '<br>Authorized by: ' . e($c['authorized_by'])
            . '<br>Their office: ' . e($c['office_contact']) . ($c['message'] ? '<br>' . nl2br(e($c['message'])) : '') . '</p>'
            . ($name ? '<p>Check with: ' . ($address ? '<a href="' . e($address) . '" rel="noopener">' . e($name) . '</a>' : e($name)) . '. ' . e($note) . '</p>' : '')
            . form('claims', [], $hidden . field('directory_used', 'Official directory used', $name, 'maxlength="255"') . field('person_reached', 'Who you reached, how and when', '', 'maxlength="255"') . area('check_notes', 'Notes'), 'Approve for one year', 'short')
            . form('claims', [], $hidden . '<input type="hidden" name="do" value="decline">', 'Decline', 'inline') . '</div>';
    }
    return ['Requests', $out . ($all ? '' : '<p>No requests are waiting.</p>') . '</section>'];
}

/** The nation's keepers choose who can add and who can see members-only items. */
function page_people(): array
{
    $me = needMe();
    $n = nation((int)input('id'));
    $id = (int)$n['id'];
    if (!isStaff($n, true)) {
        stop('Only the nation’s keepers can open this page.', 403);
    }
    $roles = ['member' => 'Member: can see members-only items', 'helper' => 'Helper: can also add and change', 'keeper' => 'Keeper: can also choose the nation’s people'];
    $error = '';
    $made = '';
    if (posted()) {
        if (input('do') === 'invite') {
            $secret = bin2hex(random_bytes(20));
            run('DELETE FROM nation_invites WHERE expires_at < NOW()');
            run('INSERT INTO nation_invites (nation_id, token_hash, note, added_by, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 14 DAY))', [$id, hash('sha256', $secret), input('note', 120), $me['id']]);
            $made = '<p class="notice">Send this link to one person. It works once, for 14 days, and is shown only now.<br><strong class="key">' . e(siteAddress() . '/' . url('join', ['t' => $secret])) . '</strong></p>';
        } elseif (input('do') === 'cancel') {
            run('DELETE FROM nation_invites WHERE id = ? AND nation_id = ?', [(int)input('invite'), $id]);
            go('people', ['id' => $id], 'Invitation cancelled.');
        } elseif (input('remove') !== '') {
            if ((int)input('remove') === (int)$me['id']) {
                $error = 'You cannot remove yourself. Ask another keeper.';
            } else {
                run('DELETE FROM nation_people WHERE nation_id = ? AND user_id = ?', [$id, (int)input('remove')]);
                go('people', ['id' => $id], 'Removed.');
            }
        } else {
            $u = row('SELECT id FROM users WHERE handle = ? AND suspended = 0', [ltrim(strtolower(input('handle', 31)), '@')]);
            if (!$u || !isset($roles[input('role')])) {
                $error = 'No profile has that address. Ask the person for the address on their profile.';
            } elseif ((int)$u['id'] === (int)$me['id']) {
                $error = 'You cannot change your own role.';
            } else {
                run('INSERT INTO nation_people (nation_id, user_id, role, added_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE role = VALUES(role)', [$id, $u['id'], input('role'), $me['id']]);
                go('people', ['id' => $id], 'Saved.');
            }
        }
    }
    $list = '';
    foreach (rows('SELECT p.role, u.id, u.handle, u.display_name, u.step_secret IS NULL plain FROM nation_people p JOIN users u ON u.id = p.user_id WHERE p.nation_id = ? ORDER BY p.role, u.display_name', [$id]) as $p) {
        $list .= '<tr><td>' . personLink($p) . '</td><td>' . ucfirst($p['role']) . ($p['plain'] && $p['role'] !== 'member' ? '<small>Must turn on two-step sign-in before adding anything</small>' : '') . '</td><td>'
            . ((int)$p['id'] === (int)$me['id'] ? '' : form('people', ['id' => $id], '<input type="hidden" name="remove" value="' . $p['id'] . '">', 'Remove', 'inline')) . '</td></tr>';
    }
    $waiting = '';
    foreach (rows('SELECT * FROM nation_invites WHERE nation_id = ? AND expires_at > NOW() ORDER BY id', [$id]) as $i) {
        $waiting .= '<li>' . e($i['note'] ?: 'No name') . ', until ' . date('F j', strtotime($i['expires_at'])) . form('people', ['id' => $id], '<input type="hidden" name="do" value="cancel"><input type="hidden" name="invite" value="' . $i['id'] . '">', 'Cancel', 'inline') . '</li>';
    }
    return ['The nation’s people', '<section class="sheet"><h1>People of ' . e($n['name']) . '</h1><p><a href="' . e(url('nation', ['id' => $id])) . '">Back to the nation</a></p>' . problem($error) . $made
        . '<div class="scroll"><table><thead><tr><th>Name</th><th>Role</th><th></th></tr></thead><tbody>' . $list . '</tbody></table></div><h2>Invite a member</h2><p>This makes a private link for one person. They join as a member, and you can change their role after that.</p>'
        . form('people', ['id' => $id], '<input type="hidden" name="do" value="invite">' . field('note', 'Who is it for?', '', 'maxlength="120"', 'Only a reminder for the nation’s keepers.'), 'Make an invitation link', 'short') . ($waiting ? '<h3>Not used yet</h3><ul class="plain">' . $waiting . '</ul>' : '') . '<h2>Add someone who has a profile</h2>'
        . form('people', ['id' => $id], field('handle', 'Their profile address', '', 'required maxlength="31"') . choose('role', 'Role', $roles, 'member'), 'Add person', 'short') . '</section>'];
}

/** Opening an invitation link. The person says yes before anything changes. */
function page_join(): array
{
    if (preg_match('/^[a-f0-9]{40}$/', input('t'))) {
        $_SESSION['invite'] = input('t');
    }
    $i = row('SELECT i.*, n.name FROM nation_invites i JOIN nations n ON n.id = i.nation_id WHERE i.token_hash = ? AND i.expires_at > NOW()', [hash('sha256', $_SESSION['invite'] ?? '')]);
    if (!$i || !isConfirmed(nation((int)$i['nation_id']))) {
        unset($_SESSION['invite']);
        stop('That invitation has been used, was cancelled or has run out. Ask the nation for a new one.', 404);
    }
    if (!me()) {
        return ['Invitation', '<section class="sheet"><h1>You are invited to join ' . e($i['name']) . '</h1><p>Sign in or create a profile, and you will come straight back here.</p><p class="actions"><a class="cta" href="' . e(url('signup')) . '">Create your profile</a> <a class="cta" href="' . e(url('login')) . '">Sign in</a></p></section>'];
    }
    if (posted()) {
        unset($_SESSION['invite']);
        // Deleting first means a link can only ever be used once.
        if (run('DELETE FROM nation_invites WHERE id = ?', [$i['id']])->rowCount() === 1) {
            run("INSERT IGNORE INTO nation_people (nation_id, user_id, role, added_by) VALUES (?, ?, 'member', ?)", [$i['nation_id'], me()['id'], $i['added_by']]);
        }
        go('nation', ['id' => $i['nation_id']], 'You are now a member.');
    }
    return ['Invitation', '<section class="sheet"><h1>Join ' . e($i['name']) . '</h1><p>You will be able to see what the nation shares with its members. Its keepers will see your name.</p>' . form('join', [], '', 'Join as ' . me()['display_name'], '') . '</section>'];
}

// ---- Two-step sign-in pages ----

function page_twostep(): array
{
    $me = needMe();
    if (viewingAs()) {
        stop('Practice people already have two-step sign-in.');
    }
    if ($me['step_secret'] !== null) {
        return ['Two-step sign-in', '<section class="sheet"><h1>Two-step sign-in is on</h1><p>You have ' . count(json_decode((string)$me['recovery_codes'], true) ?: []) . ' recovery codes left.</p></section>'];
    }
    $error = '';
    $secret = $_SESSION['new_secret'] ??= base32(random_bytes(20));
    if (posted()) {
        $step = allowed('step', (string)$me['id'], 10, 900) ? matchStep($secret, preg_replace('/\s+/', '', input('code'))) : 0;
        if ($step) {
            $codes = array_map(fn() => bin2hex(random_bytes(5)), range(1, 8));
            run('UPDATE users SET step_secret = ?, step_last = ?, recovery_codes = ? WHERE id = ?', [$secret, $step, json_encode(array_map(fn($c) => hash('sha256', $c), $codes)), $me['id']]);
            unset($_SESSION['new_secret']);
            return ['Two-step sign-in', '<section class="sheet"><h1>Two-step sign-in is on</h1><p>Write these recovery codes down and keep them somewhere safe. Each one signs you in once if you lose your phone. They are shown only now.</p><ul class="codes"><li>'
                . implode('</li><li>', $codes) . '</li></ul><p><a class="cta" href="' . e(url('profile')) . '">I have saved them</a></p></section>'];
        }
        $error = 'That code did not match. Check that your phone’s clock is right and try the newest code.';
    }
    $link = 'otpauth://totp/' . rawurlencode('Native languages:' . $me['email']) . '?secret=' . $secret . '&issuer=' . rawurlencode('Native languages');
    return ['Two-step sign-in', '<section class="sheet"><h1>Turn on two-step sign-in</h1>' . problem($error)
        . '<p>Signing in will ask for your password and a 6-digit code from your phone.</p><ol><li>Install an authenticator app, such as Google Authenticator or Microsoft Authenticator.</li>'
        . '<li>On this phone, <a href="' . e($link) . '">open the app with your key</a>. On a computer, choose “enter a setup key” in the app and type:<br><strong class="key">' . trim(chunk_split($secret, 4, ' ')) . '</strong></li><li>Type the code the app shows.</li></ol>'
        . form('twostep', [], field('code', '6-digit code', '', 'required inputmode="numeric" autocomplete="one-time-code" maxlength="7"'), 'Turn it on', 'short') . '</section>'];
}

/** Second step of signing in. */
function page_code(): array
{
    $u = !empty($_SESSION['pending']) && $_SESSION['pending_until'] > time() ? row('SELECT * FROM users WHERE id = ? AND suspended = 0', [$_SESSION['pending']]) : null;
    if (!$u) {
        go('login', [], 'Sign in again.');
    }
    $error = '';
    if (posted()) {
        if (!allowed('code', (string)$u['id'], 8, 900)) {
            $error = 'Too many tries. Wait 15 minutes and try again.';
        } elseif (useCode($u, input('code', 40))) {
            unset($_SESSION['pending'], $_SESSION['pending_until']);
            signIn($u);
            go(isset($_SESSION['invite']) ? 'join' : 'profile');
        } else {
            $error = 'That code did not work. Wait for the next one and try again.';
        }
    }
    return ['Sign in', '<section class="sheet"><h1>Enter your code</h1>' . problem($error)
        . form('code', [], field('code', 'Code from your authenticator app', '', 'required autocomplete="one-time-code"', 'Or one of your recovery codes.'), 'Sign in', 'short') . '</section>'];
}
