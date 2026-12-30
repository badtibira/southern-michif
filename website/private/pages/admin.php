<?php
declare(strict_types=1);

// The super admin pages. Admins run the site, but what a nation keeps private stays private from them too.

const ADMIN_PAGES = ['admin' => 'Overview', 'leaders' => 'Invite a leader', 'claims' => 'Nation requests', 'adminpeople' => 'People', 'adminnations' => 'Nations', 'checks' => 'Words to check', 'admincontent' => 'Content', 'practice' => 'Practice', 'adminlog' => 'Log'];

function adminNav(): string
{
    $here = input('p');
    $waiting = (int)value("SELECT COUNT(*) FROM nation_claims WHERE status = 'waiting'");
    $out = '';
    foreach (ADMIN_PAGES as $p => $label) {
        $out .= '<li><a href="' . e(url($p)) . '"' . ($p === $here ? ' aria-current="page"' : '') . '>' . $label . ($p === 'claims' && $waiting ? " ($waiting)" : '') . '</a></li>';
    }
    return '<nav class="tabs" aria-label="Admin"><ul>' . $out . '</ul></nav>';
}

function logAdmin(string $action): void
{
    run('INSERT INTO admin_log (user_id, action) VALUES (?, ?)', [me()['id'], mb_substr($action, 0, 255)]);
}

function adminPage(string $title, string $body): array
{
    return [$title, '<section class="sheet">' . adminNav() . '<h1>' . e($title) . '</h1>' . $body . '</section>'];
}

function page_admin(): array
{
    $me = needAdmin();
    if (posted() && input('do') === 'testmail') {
        if (!allowed('testmail', (string)$me['id'], 5, 3600)) {
            stop('You have sent several test emails. Try again in an hour.');
        }
        $sent = sendMail($me['email'], 'Test from the Native languages site', "This is the test you asked for. Email from the site works, so people can reset a forgotten password.");
        go('admin', [], $sent ? 'The server took the test email. Look in your inbox, and in junk or spam.' : 'The server refused to send the email. Forgotten passwords have to be reset under People for now.');
    }
    $counts = row("SELECT (SELECT COUNT(*) FROM users WHERE practice = 0) people, (SELECT COUNT(*) FROM nations WHERE practice = 0) nations, (SELECT COUNT(*) FROM nations WHERE practice = 0 AND confirmed_until >= CURDATE()) `nations confirmed`,
        (SELECT COUNT(*) FROM languages) languages, (SELECT COUNT(*) FROM words WHERE draft = 0) words, (SELECT COUNT(*) FROM words WHERE draft = 1) `words to check`, (SELECT COUNT(*) FROM culture_items) `culture items`, (SELECT COUNT(*) FROM events) events");
    $boxes = '';
    foreach ($counts as $label => $n) {
        $boxes .= '<div><dt>' . e($label) . '</dt><dd>' . number_format((int)$n) . '</dd></div>';
    }
    $folder = mediaPath();
    $probe = $folder . 'probe-' . bin2hex(random_bytes(4));
    $writes = @file_put_contents($probe, 'x') === 1;
    @unlink($probe);
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $missing = array_filter(['pdo_mysql', 'mbstring', 'gd', 'fileinfo', 'curl', 'exif', 'intl'], fn($x) => !extension_loaded($x));
    $checks = [
        ['Secure address (https)', $https, $https ? 'On' : 'Off. Turn on SSL before anyone signs in.'],
        ['PHP version', PHP_VERSION_ID >= 80100, PHP_VERSION],
        ['PHP parts the site uses', !$missing, $missing ? 'Missing: ' . implode(', ', $missing) : 'All there'],
        ['Database', true, (string)value('SELECT VERSION()')],
        ['Database is up to date', databaseVersion() >= DATABASE_VERSION, databaseVersion() >= DATABASE_VERSION ? 'Yes' : 'No. The database account may not be allowed to add columns.'],
        ['Recordings can be saved', $writes, $writes ? 'Yes' : 'No. The server cannot write to the media folder.'],
        ['Setup page removed', !is_file(dirname((string)$_SERVER['SCRIPT_FILENAME']) . '/setup.php'), is_file(dirname((string)$_SERVER['SCRIPT_FILENAME']) . '/setup.php') ? 'Delete setup.php from the server.' : 'Yes'],
        ['Setup key emptied', config('setup_key') === '', config('setup_key') === '' ? 'Yes' : 'Empty setup_key in config.php.'],
    ];
    $list = '';
    foreach ($checks as [$what, $ok, $says]) {
        $list .= '<tr><td>' . e($what) . '</td><td>' . ($ok ? 'Good' : '<strong>Fix</strong>') . '</td><td>' . e($says) . '</td></tr>';
    }
    $used = (int)value('SELECT COALESCE(SUM(bytes), 0) FROM culture_files');
    $list .= '<tr><td>New profiles</td><td>' . (config('signups', true) ? 'Open' : 'Closed') . '</td><td>Set in config.php.</td></tr>'
        . '<tr><td>FamilySearch</td><td>' . (config('familysearch_key') ? 'On' : 'Off') . '</td><td>' . (config('familysearch_key') ? (config('familysearch_live', false) ? 'Live' : 'Test data') : 'Needs a key from FamilySearch.') . '</td></tr>'
        . '<tr><td>Recordings and files</td><td>' . megabytes($used) . '</td><td>' . number_format((int)config('nation_storage_mb', 2048)) . ' MB allowed for each nation</td></tr>';
    $list .= '<tr><td>Email</td><td>From ' . e(mailFrom()) . '</td><td>' . form('admin', [], '<input type="hidden" name="do" value="testmail">', 'Send me a test email', 'inline') . '</td></tr>';
    return adminPage('Overview', '<dl class="counts">' . $boxes . '</dl><h2>Site check</h2><div class="scroll"><table><tbody>' . $list . '</tbody></table></div>');
}

function page_adminpeople(): array
{
    $me = needAdmin();
    $notice = '';
    if (posted()) {
        $u = row('SELECT * FROM users WHERE id = ? AND practice = 0', [(int)input('user')]) ?? stop('That person is not here.', 404);
        if ((int)$u['id'] === (int)$me['id']) {
            stop('You cannot change your own account here. Use your profile.');
        }
        switch (input('do')) {
            case 'suspend':
                run('UPDATE users SET suspended = 1 - suspended WHERE id = ?', [$u['id']]);
                logAdmin(($u['suspended'] ? 'Restored ' : 'Suspended ') . $u['handle']);
                break;
            case 'admin':
                run('UPDATE users SET is_admin = 1 - is_admin WHERE id = ?', [$u['id']]);
                logAdmin(($u['is_admin'] ? 'Removed admin from ' : 'Made admin: ') . $u['handle']);
                break;
            case 'unstep':
                if (input('sure') !== '1') {
                    stop('Tick the box first, to say you confirmed who is asking.');
                }
                if ($u['is_admin']) {
                    stop('An admin’s two-step sign-in cannot be turned off here.');
                }
                run('UPDATE users SET step_secret = NULL, step_last = 0, recovery_codes = NULL WHERE id = ?', [$u['id']]);
                logAdmin('Turned off two-step sign-in for ' . $u['handle'] . ', who lost their phone');
                $notice = '<p class="notice">Two-step sign-in is off for ' . e($u['display_name']) . '. They can sign in with their password and set it up again. They cannot change a nation’s records until they do.</p>';
                break;
            case 'password':
                $new = bin2hex(random_bytes(8));
                run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
                logAdmin('Set a new password for ' . $u['handle']);
                $notice = '<p class="notice">New password for ' . e($u['display_name']) . ': <strong>' . $new . '</strong>. It is shown only this once.</p>';
        }
        $notice = $notice ?: '<p class="notice">Changed.</p>';
    }
    $q = input('q', 100);
    $at = max(1, (int)input('page'));
    $found = rows('SELECT * FROM users WHERE practice = 0 AND (display_name LIKE ? OR handle LIKE ? OR email LIKE ?) ORDER BY id DESC LIMIT 51 OFFSET ' . (($at - 1) * 50), [like($q), like($q), like($q)]);
    $list = '';
    foreach (array_slice($found, 0, 50) as $u) {
        $do = fn(string $what, string $label) => form('adminpeople', ['q' => $q, 'page' => $at], '<input type="hidden" name="user" value="' . $u['id'] . '"><input type="hidden" name="do" value="' . $what . '">', $label, 'inline');
        $list .= '<tr><td>' . personLink($u) . ($u['is_admin'] ? ' <span class="tag">admin</span>' : '') . ($u['suspended'] ? ' <span class="tag">suspended</span>' : '') . '<small>' . e($u['email']) . '</small></td><td>' . ($u['step_secret'] === null ? 'Password only' : 'Two-step' . ($u['is_admin'] ? '' : '<details><summary>Lost phone</summary>' . form('adminpeople', ['q' => $q, 'page' => $at], '<input type="hidden" name="user" value="' . $u['id'] . '"><input type="hidden" name="do" value="unstep"><label class="tick"><input type="checkbox" name="sure" value="1" required> <span>I called their nation’s office, using the official directory, and confirmed it is them.</span></label>', 'Turn off two-step', '') . '</details>')) . '</td><td>'
            . ((int)$u['id'] === (int)$me['id'] ? 'You' : $do('suspend', $u['suspended'] ? 'Restore' : 'Suspend') . $do('password', 'New password') . $do('admin', $u['is_admin'] ? 'Remove admin' : 'Make admin')) . '</td></tr>';
    }
    return adminPage('People', $notice . filterForm('adminpeople', $q, 'Name, username or email') . '<div class="scroll"><table><thead><tr><th>Person</th><th>Sign-in</th><th></th></tr></thead><tbody>' . $list . '</tbody></table></div>' . pager('adminpeople', ['q' => $q], $at, count($found) > 50));
}

function page_adminnations(): array
{
    needAdmin();
    $n = (int)input('id') ? nation((int)input('id')) : null;
    $error = '';
    if (posted()) {
        if ($n && input('do') === 'end') {
            run('UPDATE nations SET confirmed_until = NULL WHERE id = ?', [$n['id']]);
            logAdmin('Ended the confirmation of ' . $n['name']);
            go('adminnations', ['id' => $n['id']], 'The confirmation has ended. The nation’s people can still see their records but cannot change them.');
        }
        if ($n && input('do') === 'removeperson') {
            run('DELETE FROM nation_people WHERE nation_id = ? AND user_id = ?', [$n['id'], (int)input('user')]);
            logAdmin('Removed a person from ' . $n['name']);
            go('adminnations', ['id' => $n['id']], 'Removed.');
        }
        $link = input('source_url', 500);
        if (input('name') === '' || input('country', 60) === '') {
            $error = 'Give the name and the country.';
        } elseif ($link !== '' && !webLink($link)) {
            $error = 'The link must start with http:// or https://.';
        } elseif (value('SELECT 1 FROM nations WHERE name = ? AND country = ? AND id <> ?', [input('name'), input('country', 60), $n['id'] ?? 0])) {
            $error = 'That nation is already listed.';
        } else {
            $set = [input('name'), input('country', 60), input('region', 120), $link ?: null];
            if ($n) {
                run('UPDATE nations SET name = ?, country = ?, region = ?, source_url = ? WHERE id = ?', [...$set, $n['id']]);
                $id = (int)$n['id'];
            } else {
                run('INSERT INTO nations (name, country, region, source_url) VALUES (?, ?, ?, ?)', $set);
                $id = (int)db()->lastInsertId();
            }
            logAdmin(($n ? 'Changed ' : 'Added ') . input('name'));
            go('adminnations', ['id' => $id], 'Saved.');
        }
    }
    $fields = form('adminnations', $n ? ['id' => $n['id']] : [], field('name', 'Name', $n['name'] ?? '', 'required') . field('country', 'Country', $n['country'] ?? '', 'required maxlength="60"') . field('region', 'State, province or region', $n['region'] ?? '', 'maxlength="120"')
        . field('source_url', 'Link to where the name comes from', $n['source_url'] ?? '', 'type="url" maxlength="500"'), $n ? 'Save nation' : 'Add nation', 'short');
    if ($n) {
        $people = '';
        foreach (rows('SELECT p.role, u.id, u.handle, u.display_name FROM nation_people p JOIN users u ON u.id = p.user_id WHERE p.nation_id = ? ORDER BY p.role', [$n['id']]) as $p) {
            $people .= '<li>' . personLink($p) . ', ' . strtolower(ROLES[$p['role']]) . form('adminnations', ['id' => $n['id']], '<input type="hidden" name="do" value="removeperson"><input type="hidden" name="user" value="' . $p['id'] . '">', 'Remove', 'inline') . '</li>';
        }
        return adminPage($n['name'], '<p>' . nationLink(['name' => 'Open its section'] + $n) . '. ' . (isConfirmed($n) ? 'Confirmed until ' . date('F j, Y', strtotime($n['confirmed_until'])) . '.' : 'Not confirmed.') . '</p>' . problem($error) . $fields
            . '<h2>Its people</h2>' . ($people ? '<ul class="plain">' . $people . '</ul>' : '<p>Nobody yet.</p>') . (isConfirmed($n) ? form('adminnations', ['id' => $n['id']], '<input type="hidden" name="do" value="end">', 'End the confirmation now', 'inline') : ''));
    }
    $q = input('q', 100);
    $found = rows('SELECT n.*, (SELECT COALESCE(SUM(f.bytes), 0) FROM culture_files f JOIN culture_items i ON i.id = f.item_id WHERE i.nation_id = n.id) bytes FROM nations n WHERE n.practice = 0 AND ' . ($q === '' ? 'n.confirmed_until IS NOT NULL' : 'n.name LIKE ?') . ' ORDER BY n.name LIMIT 100', $q === '' ? [] : [like($q)]);
    $list = '';
    foreach ($found as $x) {
        $list .= '<tr><td><a href="' . e(url('adminnations', ['id' => $x['id']])) . '">' . e($x['name']) . '</a></td><td>' . (isConfirmed($x) ? 'Confirmed until ' . e($x['confirmed_until']) : 'Not confirmed') . '</td><td class="num">' . ($x['bytes'] ? megabytes((int)$x['bytes']) : '') . '</td></tr>';
    }
    return adminPage('Nations', filterForm('adminnations', $q, 'Find a nation to change') . ($list ? '<div class="scroll"><table><thead><tr><th>Nation</th><th>Confirmation</th><th class="num">Files</th></tr></thead><tbody>' . $list . '</tbody></table></div>'
        : '<p>' . ($q === '' ? 'No nation has been confirmed yet. Search to find one.' : 'No nation matches.') . '</p>') . '<h2>Add a nation</h2>' . problem($error) . $fields);
}

/** Public things an admin can take down. Private things are listed nowhere here. */
function page_admincontent(): array
{
    needAdmin();
    $tables = ['language' => 'languages', 'item' => 'culture_items', 'event' => 'events'];
    if (posted()) {
        if (input('hide') !== '') {
            $kind = 'language';
            $id = (int)picked(input('hide'))['id'];
        } else {
            $kind = input('kind');
            $id = (int)input('thing');
        }
        if (!isset($tables[$kind])) {
            stop('Choose something to hide.');
        }
        run("UPDATE {$tables[$kind]} SET hidden_by_admin = 1 - hidden_by_admin WHERE id = ? AND visibility = 'public'", [$id]);
        logAdmin("Hid or showed $kind $id");
        go('admincontent', [], 'Changed.');
    }
    $part = function (string $kind, string $title, string $sql, string $name) use ($tables): string {
        $list = '';
        foreach (rows($sql) as $x) {
            $list .= '<tr><td>' . ($x['hidden_by_admin'] && $kind === 'event' ? e($x[$name]) : '<a href="' . e(url($kind, ['id' => $x['id']])) . '">' . e($x[$name]) . '</a>') . ($x['hidden_by_admin'] ? ' <span class="tag">hidden</span>' : '') . '</td><td>' . e($x['whose']) . '</td><td>'
                . form('admincontent', [], '<input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="thing" value="' . $x['id'] . '">', $x['hidden_by_admin'] ? 'Show again' : 'Hide', 'inline') . '</td></tr>';
        }
        return '<h2>' . $title . '</h2>' . ($list ? '<div class="scroll"><table><tbody>' . $list . '</tbody></table></div>' : '<p>None yet.</p>');
    };
    return adminPage('Content', '<p>The newest public things, in case one has to be taken down. What nations and people keep private is not shown to admins.</p>'
        . $part('language', 'People’s and nations’ own versions', "SELECT l.id, l.name, l.hidden_by_admin, COALESCE(u.display_name, n.name) whose FROM languages l " . LANG_JOINS . " WHERE l.visibility = 'public' AND (l.owner_id IS NOT NULL OR l.official = 1) ORDER BY l.id DESC LIMIT 50", 'name')
        . $part('item', 'Recordings and culture', "SELECT i.id, i.title, i.hidden_by_admin, n.name whose FROM culture_items i JOIN nations n ON n.id = i.nation_id WHERE i.visibility = 'public' ORDER BY i.id DESC LIMIT 50", 'title')
        . $part('event', 'Events', "SELECT v.id, v.title, v.hidden_by_admin, COALESCE(n.name, 'Site') whose FROM events v LEFT JOIN nations n ON n.id = v.nation_id WHERE v.visibility = 'public' ORDER BY v.id DESC LIMIT 50", 'title')
        . '<h2>Hide or show any language</h2>' . form('admincontent', [], field('hide', 'Language', '', 'list="languages" required') . languageList(), 'Hide or show', 'short'));
}

function page_adminlog(): array
{
    needAdmin();
    $list = '';
    foreach (rows('SELECT g.*, u.display_name FROM admin_log g LEFT JOIN users u ON u.id = g.user_id ORDER BY g.id DESC LIMIT 300') as $g) {
        $list .= '<tr><td>' . e($g['created_at']) . '</td><td>' . e($g['display_name'] ?? 'Removed person') . '</td><td>' . e($g['action']) . '</td></tr>';
    }
    return adminPage('Log', '<p>What admins have changed, newest first.</p>' . ($list ? '<div class="scroll"><table><tbody>' . $list . '</tbody></table></div>' : '<p>Nothing yet.</p>'));
}

// ---- Practice: a pretend nation with pretend people, so everything can be tried safely ----

const PRACTICE = ['keeper' => 'Speaks for the practice nation. Can do everything there.', 'helper' => 'Can add and change words, recordings and events.', 'member' => 'Can see what is set to “Our members”.', 'visitor' => 'An ordinary person. Can ask to speak for the practice nation.'];

function clearPractice(): void
{
    foreach (rows('SELECT i.id FROM culture_items i JOIN nations n ON n.id = i.nation_id WHERE n.practice = 1') as $i) {
        dropFiles((int)$i['id']);
    }
    run('DELETE FROM words WHERE added_by IN (SELECT id FROM users WHERE practice = 1)');
    run('DELETE FROM languages WHERE nation_id IN (SELECT id FROM nations WHERE practice = 1) OR owner_id IN (SELECT id FROM users WHERE practice = 1)');
    run('DELETE FROM nations WHERE practice = 1');
    run('DELETE FROM users WHERE practice = 1');
}

function page_practice(): array
{
    needAdmin();
    if (posted()) {
        if (input('do') === 'view') {
            $u = row('SELECT id, display_name FROM users WHERE practice = 1 AND id = ?', [(int)input('user')]) ?? stop('Start practice first.');
            $_SESSION['as'] = (int)$u['id'];
            go('start');
        }
        clearPractice();
        if (input('do') === 'start') {
            db()->beginTransaction();
            run("INSERT INTO nations (name, country, region, confirmed_until, practice) VALUES ('Practice Nation', 'Practice', 'Not a real nation', DATE_ADD(CURDATE(), INTERVAL 1 YEAR), 1)");
            $id = (int)db()->lastInsertId();
            foreach (array_keys(PRACTICE) as $role) {
                // '!' matches no password, so nobody can sign in to these. Admins switch to them instead.
                run('INSERT INTO users (handle, display_name, email, password_hash, step_secret, practice) VALUES (?, ?, ?, ?, ?, 1)', ["practice-$role", 'Practice ' . strtolower(ROLES[$role] ?? $role), "practice-$role@example.invalid", '!', base32(random_bytes(20))]);
                if ($role !== 'visitor') {
                    run('INSERT INTO nation_people (nation_id, user_id, role) VALUES (?, ?, ?)', [$id, (int)db()->lastInsertId(), $role]);
                }
            }
            db()->commit();
        }
        logAdmin(input('do') === 'start' ? 'Started practice' : 'Removed practice');
        go('practice', [], input('do') === 'start' ? 'The practice nation is ready.' : 'Everything from practice is gone.');
    }
    $n = row('SELECT * FROM nations WHERE practice = 1');
    if (!$n) {
        return adminPage('Practice', '<p>Practice makes a pretend nation and four pretend people. You can switch to any of them and try the whole site as they would see it. Visitors never see any of it, and one button removes it all.</p>' . form('practice', [], '<input type="hidden" name="do" value="start">', 'Start practice', ''));
    }
    $list = '';
    foreach (rows('SELECT id, handle, display_name FROM users WHERE practice = 1 ORDER BY id') as $u) {
        $list .= '<tr><td>' . e($u['display_name']) . '</td><td>' . (PRACTICE[substr($u['handle'], 9)] ?? '') . '</td><td>' . form('practice', [], '<input type="hidden" name="do" value="view"><input type="hidden" name="user" value="' . $u['id'] . '">', 'Use the site as this person', 'inline') . '</td></tr>';
    }
    return adminPage('Practice', '<p>Practice is on. Only admins can see ' . nationLink($n) . ' and what these people make.</p><div class="scroll"><table><tbody>' . $list . '</tbody></table></div>'
        . '<h2>Try these</h2><ul class="steps"><li>As the visitor, ask to speak for Practice Nation. Then come back and approve it under Nation requests.</li><li>As the manager, use the big buttons to add a word, record a speaker and add an event.</li><li>As the member, check that private things do not show.</li><li>As the helper, add words and an event.</li></ul>'
        . form('practice', [], '<input type="hidden" name="do" value="clear">', 'Remove everything from practice', 'inline'));
}

function page_back(): array
{
    if (posted()) {
        unset($_SESSION['as']);
    }
    go('practice');
}
