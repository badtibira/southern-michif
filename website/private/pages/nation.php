<?php
declare(strict_types=1);

/** One nation's section: its confirmation, languages with people's own versions under them, and recordings. */
function page_nation(): array
{
    $n = nation((int)input('id'));
    $id = (int)$n['id'];
    $admin = me() && me()['is_admin'];
    $staff = isStaff($n);
    $keeper = isStaff($n, true);
    if (posted()) {
        if (!$admin && !$keeper) {
            stop('Only the nation’s managers and site admins can change which languages are listed. You can start your own version instead.', 403);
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
    // Every version hangs under what it was started from, when that is in this section too.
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
        . ($staff ? '<p>' . $link('ournation', ['id' => $id], 'Back to our home page') . '</p>' : '') . ($keeper ? '<p class="actions">' . $link('people', ['id' => $id], 'Our people', 'cta') . '</p>' : '');

    $out .= '<h2>Languages</h2>';
    foreach ($languages as $l) {
        $out .= '<div class="root"><h3>' . langLink($l) . $count($l) . '</h3>' . $draw((int)$l['id']) . '<p>'
            . ($keeper ? $link('branch', ['from' => $l['id'], 'nation' => $id, 'official' => 1], 'Start our own word list for ' . e($l['name'])) . '<br>' : '')
            . $link('branch', ['from' => $l['id'], 'nation' => $id], 'Start your own version of ' . e($l['name'])) . '</p>'
            . ($admin || $keeper ? form('nation', ['id' => $id], '<input type="hidden" name="remove" value="' . $l['id'] . '">', 'Remove this language from the nation', 'inline') : '') . '</div>';
    }
    $out .= $languages ? '' : '<p>No language is matched to this nation yet.</p>';
    $out .= isset($under[0]) ? '<h2>Other versions here</h2>' . $draw(0) : '';
    $out .= '<p class="actions">' . $link('branch', ['nation' => $id], 'Start a version for this nation', 'cta') . '</p>'
        . '<p>Versions with a person’s name are that person’s own work and do not speak for the nation’s government.</p>';
    if ($admin || $keeper) {
        $out .= form('nation', ['id' => $id], field('language', 'Add a language to this nation', '', 'list="languages" required') . languageList(), 'Add language', 'short');
    }

    $events = eventsBetween(date('Y-m-d'), date('Y-m-d', strtotime('+1 year')), $id);
    $out .= '<h2>Coming up</h2>' . ($events ? eventList(array_slice($events, 0, 10)) : '<p>No events are listed.</p>') . ($staff ? '<p>' . $link('addevent', ['nation' => $id], 'Add an event') . '</p>' : '');

    $items = rows('SELECT i.*, (SELECT COUNT(*) FROM culture_files f WHERE f.item_id = i.id) files FROM culture_items i WHERE i.nation_id = ? AND i.hidden_by_admin = 0
                   AND i.visibility IN ' . levelsFor($id) . ' ORDER BY i.kind, i.title LIMIT 500', [$id]);
    $out .= '<h2>Recordings and culture</h2>' . ($items ? itemList($items) : '<p>Nothing is shared here' . ($role ? ' yet' : '. Each nation decides what to share, if anything') . '.</p>')
        . ($staff ? '<p class="actions">' . $link('record', ['nation' => $id], 'Record a speaker', 'cta') . ' ' . $link('additem', ['nation' => $id], 'Add a story, song, picture or document', 'cta') . '</p>' : '');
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

/** The nation's managers choose who can add and who can see members-only items. */
function page_people(): array
{
    $me = needMe();
    $n = nation((int)input('id'));
    $id = (int)$n['id'];
    if (!isStaff($n, true)) {
        stop('Only the nation’s managers can open this page.', 403);
    }
    $roles = ['member' => 'Member: sees what is set to “Our members”', 'helper' => 'Helper: can also add and change things', 'keeper' => 'Manager: can also choose the people'];
    $error = '';
    $made = '';
    if (posted()) {
        if (input('do') === 'invite') {
            $as = input('role') === 'helper' ? 'helper' : 'member';
            $email = strtolower(input('email'));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Enter a valid email address.';
            } elseif ($as === 'helper' && $email === '') {
                $error = 'Add the helper’s email address. A helper can change your records, so the link must work only for them.';
            } elseif ($email === $me['email']) {
                $error = 'You cannot invite yourself.';
            } else {
                $secret = bin2hex(random_bytes(20));
                run('DELETE FROM nation_invites WHERE expires_at < NOW()');
                run('INSERT INTO nation_invites (nation_id, token_hash, note, role, email, added_by, expires_at) VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 14 DAY))', [$id, hash('sha256', $secret), input('note', 120), $as, $email, $me['id']]);
                $made = inviteLink($secret, $email, $n['name'], input('note', 120), $as);
            }
        } elseif (input('do') === 'cancel') {
            run("DELETE FROM nation_invites WHERE id = ? AND nation_id = ? AND role <> 'keeper'", [(int)input('invite'), $id]);
            go('people', ['id' => $id], 'Invitation cancelled.');
        } elseif (input('remove') !== '') {
            if ((int)input('remove') === (int)$me['id']) {
                $error = 'You cannot remove yourself. Ask another manager.';
            } else {
                run('DELETE FROM nation_people WHERE nation_id = ? AND user_id = ?', [$id, (int)input('remove')]);
                go('people', ['id' => $id], 'Removed.');
            }
        } else {
            $u = row('SELECT id FROM users WHERE handle = ? AND suspended = 0', [ltrim(strtolower(input('handle', 31)), '@')]);
            if (!$u || !isset($roles[input('role')])) {
                $error = 'Nobody here has that username. Ask the person for the username on their profile.';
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
        $list .= '<tr><td>' . personLink($p) . '</td><td>' . ROLES[$p['role']] . ($p['plain'] && $p['role'] !== 'member' ? '<small>Must turn on two-step sign-in before adding anything</small>' : '') . '</td><td>'
            . ((int)$p['id'] === (int)$me['id'] ? '' : form('people', ['id' => $id], '<input type="hidden" name="remove" value="' . $p['id'] . '">', 'Remove', 'inline')) . '</td></tr>';
    }
    $waiting = '';
    foreach (rows("SELECT * FROM nation_invites WHERE nation_id = ? AND role <> 'keeper' AND expires_at > NOW() ORDER BY id", [$id]) as $i) {
        $waiting .= '<li>' . e($i['note'] ?: 'No name') . ', ' . strtolower(ROLES[$i['role']]) . ', until ' . date('F j', strtotime($i['expires_at'])) . form('people', ['id' => $id], '<input type="hidden" name="do" value="cancel"><input type="hidden" name="invite" value="' . $i['id'] . '">', 'Cancel', 'inline') . '</li>';
    }
    return ['Our people', '<section class="sheet"><h1>People of ' . e($n['name']) . '</h1><p><a href="' . e(url('ournation', ['id' => $id])) . '">Back to our home page</a></p>' . problem($error) . $made
        . '<h2>Invite someone</h2><p>This makes a link for one person. You send it to them yourself.</p>'
        . form('people', ['id' => $id], '<input type="hidden" name="do" value="invite">' . field('note', 'Their name', $made ? '' : input('note', 120), 'required maxlength="120"')
            . choose('role', 'What will they do?', array_slice($roles, 0, 2), $made ? 'member' : (input('role') ?: 'member')) . field('email', 'Their email address', $made ? '' : input('email'), 'type="email"', 'Needed for a helper. The link then works only for this address.'), 'Make the invitation', 'short') . ($waiting ? '<h3>Not used yet</h3><ul class="plain">' . $waiting . '</ul>' : '') . '<h2>Our people</h2><div class="scroll"><table><thead><tr><th>Name</th><th>Role</th><th></th></tr></thead><tbody>' . $list . '</tbody></table></div><h2>Add someone who already has a profile, or change a role</h2>'
        . form('people', ['id' => $id], field('handle', 'Their username', '', 'required maxlength="31"') . choose('role', 'Role', $roles, 'member'), 'Save', 'short') . '</section>'];
}

/** Opening an invitation link. It can set up a new profile, or add the nation to one that exists. */
function page_join(): array
{
    if (preg_match('/^[a-f0-9]{40}$/', input('t'))) {
        // Kept out of the address bar and the browser's history.
        $_SESSION['invite'] = input('t');
        go('join');
    }
    $i = row('SELECT i.*, n.name, n.practice, n.confirmed_until FROM nation_invites i JOIN nations n ON n.id = i.nation_id JOIN users u ON u.id = i.added_by
              WHERE i.token_hash = ? AND i.expires_at > NOW() AND u.suspended = 0', [hash('sha256', $_SESSION['invite'] ?? '')]);
    // Whoever made it must still be allowed to: an admin for a leader, one of the nation's managers for anyone else.
    $good = $i && ($i['role'] === 'keeper' ? value('SELECT 1 FROM users WHERE id = ? AND is_admin = 1', [$i['added_by']])
        : isConfirmed($i) && value("SELECT 1 FROM nation_people WHERE nation_id = ? AND user_id = ? AND role = 'keeper'", [$i['nation_id'], $i['added_by']]));
    if (!$good) {
        unset($_SESSION['invite']);
        stop('That invitation has been used, was cancelled or has run out. Ask the person who sent it for a new one.', 404);
    }
    $me = me();
    if ($i['practice'] && !($me && $me['practice'])) {
        stop('This invitation is for practice. Open Admin, then Practice, choose a person to be, and open the link again.');
    }
    if ($me && $me['practice'] && !$i['practice']) {
        stop('Go back to being yourself before you open a real invitation.');
    }
    $does = ['keeper' => 'You will manage its pages: add words, recordings and events, and choose who helps.', 'helper' => 'You will help keep its words, recordings and events.', 'member' => 'You will see what the nation shares with its members.'][$i['role']];
    $top = '<section class="sheet"><h1>' . ($i['role'] === 'member' ? 'Join ' : ($i['role'] === 'helper' ? 'Help ' : 'Lead ')) . e($i['name']) . '</h1><p>' . $does . '</p>';
    if ($me) {
        if ((int)$i['added_by'] === (int)$me['id']) {
            return ['Invitation', $top . '<p class="notice">You made this invitation, so you cannot use it yourself. Send the link to the person it is for.</p></section>'];
        }
        if ($i['email'] !== '' && !$i['practice'] && $i['email'] !== $me['email']) {
            return ['Invitation', $top . '<p class="notice">This invitation is for ' . e(maskedEmail($i['email'])) . ', and you are signed in with a different email. Sign out, then open the link again.</p></section>'];
        }
        if (posted()) {
            acceptInvite($i, $me);
        }
        return ['Invitation', $top . form('join', [], '', 'Yes, join as ' . $me['display_name'], '') . '</section>'];
    }
    $error = '';
    if (posted()) {
        $email = strtolower(input('email'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (input('display_name', 80) === '') {
            $error = 'Type your name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif ($i['email'] !== '' && $i['email'] !== $email) {
            $error = 'This invitation is for ' . maskedEmail($i['email']) . '. Use that email address.';
        } elseif (!$error = passwordProblem($password)) {
            if (!allowed('signup', visitor(), 20, 3600)) {
                $error = 'Too many new profiles from here. Try again in an hour.';
            } elseif (value('SELECT 1 FROM users WHERE email = ?', [$email])) {
                $error = 'You already have a profile with that email. Sign in below instead.';
            } else {
                run('INSERT INTO users (handle, display_name, email, password_hash) VALUES (?, ?, ?, ?)', [freeUsername(input('display_name', 80)), input('display_name', 80), $email, password_hash($password, PASSWORD_DEFAULT)]);
                $u = row('SELECT * FROM users WHERE email = ?', [$email]);
                signIn($u);
                acceptInvite($i, $u);
            }
        }
    }
    return ['Invitation', $top . '<p>Set up your sign-in here. It takes a minute.</p>' . problem($error)
        . form('join', [], field('display_name', 'Your name', input('display_name', 80), 'required maxlength="80" autocomplete="name"', 'Shown beside what you add.')
            . field('email', 'Your email', input('email'), 'type="email" required autocomplete="email"', $i['email'] !== '' ? 'Use the address this invitation is for: ' . maskedEmail($i['email']) : 'You sign in with this. Nobody else sees it.')
            . field('password', 'Choose a password', '', 'type="password" required minlength="10" autocomplete="new-password"', 'At least 10 characters. Three or four words you will remember work well.'), 'Get started', 'short')
        . '<p>Already have a profile? <a href="' . e(url('login')) . '">Sign in</a>, and you come straight back here.</p></section>'];
}

/** "ma***@example.com": enough to recognize your own address, not enough to learn someone else's. */
function maskedEmail(string $email): string
{
    [$name, $host] = explode('@', $email, 2);
    return mb_substr($name, 0, min(2, mb_strlen($name) - 1)) . '***@' . $host;
}

/** A username made from the person's name, so they do not have to invent one. */
function freeUsername(string $name): string
{
    $base = trim(substr(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(class_exists('Normalizer') ? preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($name, Normalizer::FORM_D) ?: $name) : $name)), 0, 24), '-');
    $base = strlen($base) < 3 ? 'person' : $base;
    for ($i = 1, $try = $base; value('SELECT 1 FROM users WHERE handle = ?', [$try]); $try = $base . '-' . ++$i) {
    }
    return $try;
}

function acceptInvite(array $i, array $u): never
{
    unset($_SESSION['invite']);
    db()->beginTransaction();
    // Deleting first means a link can only ever be used once.
    if (run('DELETE FROM nation_invites WHERE id = ?', [$i['id']])->rowCount() !== 1) {
        db()->rollBack();
        stop('That invitation has just been used. Ask for a new one.');
    }
    if ($i['role'] === 'keeper') {
        // The same record an approved request leaves: who confirmed this person, and how.
        run("INSERT INTO nation_claims (nation_id, user_id, role_title, authorized_by, office_contact, message, status, checked_by, directory_used, person_reached, checked_at) VALUES (?, ?, ?, ?, ?, 'Invited by a site admin.', 'approved', ?, ?, ?, NOW())",
            [$i['nation_id'], $u['id'], $i['role_title'], mb_substr($i['person_reached'], 0, 190), $i['directory_used'], $i['added_by'], $i['directory_used'], $i['person_reached']]);
        run('UPDATE nations SET confirmed_until = DATE_ADD(CURDATE(), INTERVAL 1 YEAR) WHERE id = ?', [$i['nation_id']]);
        run('INSERT INTO admin_log (user_id, action) VALUES (?, ?)', [$i['added_by'], mb_substr('Confirmed ' . $i['name'] . ': ' . $u['handle'] . ' used their invitation to lead it.', 0, 255)]);
    }
    // Roles are kept from most to least, so an invitation never takes anything away.
    run('INSERT INTO nation_people (nation_id, user_id, role, added_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE role = IF(role + 0 <= VALUES(role) + 0, role, VALUES(role))', [$i['nation_id'], $u['id'], $i['role'], $i['added_by']]);
    db()->commit();
    if ($i['role'] === 'member') {
        go('nation', ['id' => $i['nation_id']], 'You are now a member.');
    }
    $u['step_secret'] === null ? go('twostep', [], 'You are in. One last step protects your nation’s records.') : go('ournation', ['id' => $i['nation_id']], 'Welcome.');
}

// ---- Two-step sign-in pages ----

function recoveryCodes(int $userId): string
{
    $codes = array_map(fn() => bin2hex(random_bytes(5)), range(1, 8));
    run('UPDATE users SET recovery_codes = ? WHERE id = ?', [json_encode(array_map(fn($c) => hash('sha256', $c), $codes)), $userId]);
    return '<p>Write these recovery codes down and keep them somewhere safe, away from your phone. Each one signs you in once if you lose your phone. They are shown only now.</p><ul class="codes"><li>'
        . implode('</li><li>', $codes) . '</li></ul><p class="actions"><button type="button" class="go" data-print>Print this page</button> <a class="cta" href="' . e(url('start')) . '">I have saved them</a></p>';
}

function page_twostep(): array
{
    $me = needMe();
    if (viewingAs()) {
        stop('Practice people already have two-step sign-in.');
    }
    $error = '';
    $moving = ($_SESSION['moving_until'] ?? 0) > time();
    if ($me['step_secret'] !== null && !$moving) {
        if (posted()) {
            if (!allowed('code', (string)$me['id'], 8, 900)) {
                $error = 'Too many tries. Wait 15 minutes and try again.';
            } elseif (!useCode($me, input('code', 40))) {
                $error = 'That code did not work. Wait for the next one and try again.';
            } elseif (input('do') === 'move') {
                $_SESSION['moving_until'] = time() + 900;
                unset($_SESSION['new_secret']);
                go('twostep');
            } else {
                return ['New recovery codes', '<section class="sheet"><h1>Your new recovery codes</h1><p>The old ones no longer work.</p>' . recoveryCodes((int)$me['id']) . '</section>'];
            }
        }
        $left = count(json_decode((string)$me['recovery_codes'], true) ?: []);
        return ['Two-step sign-in', '<section class="sheet"><h1>Two-step sign-in is on</h1><p>You have ' . $left . ($left === 1 ? ' recovery code' : ' recovery codes') . ' left.</p>' . problem($error)
            . '<h2>Need to change something?</h2>' . form('twostep', [], choose('do', 'What do you need?', ['codes' => 'New recovery codes', 'move' => 'Move to a new phone'], input('do') ?: 'codes')
                . field('code', 'A code from your phone now', '', 'required autocomplete="one-time-code"', 'Or one of your recovery codes.'), 'Continue', 'short') . '</section>'];
    }
    $secret = $_SESSION['new_secret'] ??= base32(random_bytes(20));
    if (posted()) {
        $step = allowed('step', (string)$me['id'], 10, 900) ? matchStep($secret, preg_replace('/\s+/', '', input('code'))) : 0;
        if ($step) {
            run('UPDATE users SET step_secret = ?, step_last = ? WHERE id = ?', [$secret, $step, $me['id']]);
            unset($_SESSION['new_secret'], $_SESSION['moving_until']);
            return ['Two-step sign-in', '<section class="sheet"><h1>' . ($moving ? 'Your new phone is ready' : 'Two-step sign-in is on') . '</h1>' . recoveryCodes((int)$me['id']) . '</section>'];
        }
        $error = 'That code did not match. Check that your phone’s clock is right and try the newest code.';
    }
    $link = 'otpauth://totp/' . rawurlencode('Native languages:' . $me['email']) . '?secret=' . $secret . '&issuer=' . rawurlencode('Native languages');
    return ['Two-step sign-in', '<section class="sheet"><h1>' . ($moving ? 'Set up your new phone' : 'Turn on two-step sign-in') . '</h1>' . problem($error)
        . '<p>After this, signing in asks for your password and a 6-digit code from your phone. Someone who learns your password still cannot get in.</p>'
        . '<h2>1. Get the app</h2><p>On your phone, open the App Store or Play Store and install <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong>. Both are free. Skip this if you have one.</p>'
        . '<h2>2. Connect it</h2><p><strong>On a computer?</strong> In the app, tap <strong>+</strong>, choose to scan a QR code, and point your phone at this square:</p>' . qrPicture($link, 'Square code to scan with your authenticator app')
        . '<p><strong>On your phone now?</strong> <a data-plain href="' . e($link) . '">Tap here to open the app</a>.</p><details class="more"><summary>Neither works? Type a key instead</summary><p>In the app, choose “Enter a setup key” and type:<br><strong class="key">' . trim(chunk_split($secret, 4, ' ')) . '</strong></p></details>'
        . '<h2>3. Type the code</h2>' . form('twostep', [], field('code', 'The 6-digit code the app shows', '', 'required inputmode="numeric" autocomplete="one-time-code" maxlength="7"', 'It changes every 30 seconds. Use the newest one.'), 'Turn it on', 'short') . '</section>'];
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
            go('start');
        } else {
            $error = 'That code did not work. Wait for the next one and try again.';
        }
    }
    return ['Sign in', '<section class="sheet"><h1>Enter your code</h1>' . problem($error)
        . form('code', [], field('code', 'The 6-digit code on your phone', '', 'required autocomplete="one-time-code" autocapitalize="off"', 'Open your authenticator app and find “Native languages”.'), 'Sign in', 'short')
        . '<details class="more"><summary>I do not have my phone</summary><p>Type one of the recovery codes you wrote down when you turned this on. Each works once.</p><p>No recovery codes? Ask the person who runs this website. They will confirm it is you with your nation’s office, then turn the code off so you can sign in and set it up again.</p></details></section>'];
}
