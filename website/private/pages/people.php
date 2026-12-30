<?php
declare(strict_types=1);

function page_signup(): array
{
    if (me()) {
        go('profile');
    }
    if (!config('signups', true)) {
        return ['Join', '<section class="sheet"><h1>Join</h1><p>New profiles are closed for now.</p></section>'];
    }
    $error = '';
    if (posted()) {
        $handle = strtolower(input('handle', 30));
        $email = strtolower(input('email'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!preg_match('/^[a-z0-9_-]{3,30}$/', $handle)) {
            $error = 'Use 3 to 30 letters, numbers, dashes or underscores for the username, with no spaces.';
        } elseif (input('display_name', 80) === '') {
            $error = 'Add the name to show on your profile.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (!$error = passwordProblem($password)) {
            if (!allowed('signup', visitor(), 5, 3600)) {
                $error = 'Too many new profiles from here. Try again in an hour.';
            } elseif (value('SELECT 1 FROM users WHERE handle = ?', [$handle])) {
                $error = 'That username is taken. Try another.';
            } elseif (value('SELECT 1 FROM users WHERE email = ?', [$email])) {
                $error = 'A profile with that email already exists. Sign in instead.';
            } else {
                run('INSERT INTO users (handle, display_name, email, password_hash) VALUES (?, ?, ?, ?)', [$handle, input('display_name', 80), $email, password_hash($password, PASSWORD_DEFAULT)]);
                signIn(row('SELECT * FROM users WHERE handle = ?', [$handle]));
                if (isset($_SESSION['invite'])) {
                    go('join');
                }
                go('branch', [], 'Your profile is ready. Start your first branch.');
            }
        }
    }
    return ['Join', '<section class="sheet"><h1>Create your profile</h1>' . problem($error)
        . form('signup', [], field('display_name', 'Your name', input('display_name', 80), 'required maxlength="80" autocomplete="name"', 'Shown on your profile and branches.')
            . field('handle', 'Username', input('handle', 30), 'required maxlength="30" autocomplete="username"', 'Shown publicly. 3 to 30 letters, numbers, dashes or underscores, no spaces. For example: micah')
            . field('email', 'Email', input('email'), 'type="email" required autocomplete="email"', 'Used to sign in. Never shown to anyone.')
            . field('password', 'Password', '', 'type="password" required minlength="10" autocomplete="new-password"', 'At least 10 characters.'), 'Create profile', 'short')
        . '<p>Already have one? <a href="' . e(url('login')) . '">Sign in</a></p></section>'];
}

function page_login(): array
{
    if (me()) {
        go('profile');
    }
    $error = '';
    if (posted()) {
        $email = strtolower(input('email'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!allowed('login', visitor(), 30, 900) || !allowed('login', $email, 10, 900)) {
            $error = 'Too many tries. Wait 15 minutes and try again.';
        } else {
            $u = row('SELECT * FROM users WHERE email = ? AND practice = 0', [$email]);
            // Checking against a dummy hash keeps the timing the same when the email is unknown.
            $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$vMimi/Ck0/VTI/AqfLHDBOgbWqqluMUFnsAIQMR3G2hS0G00epkqK');
            if ($u && $ok && !$u['suspended']) {
                if ($u['step_secret'] !== null) {
                    $_SESSION['pending'] = (int)$u['id'];
                    $_SESSION['pending_until'] = time() + 600;
                    go('code');
                }
                signIn($u);
                go(isset($_SESSION['invite']) ? 'join' : 'profile');
            }
            $error = 'That email and password do not match a profile.';
        }
    }
    return ['Sign in', '<section class="sheet"><h1>Sign in</h1>' . problem($error)
        . form('login', [], field('email', 'Email', input('email'), 'type="email" required autocomplete="email"') . field('password', 'Password', '', 'type="password" required autocomplete="current-password"'), 'Sign in', 'short')
        . '<p>New here? <a href="' . e(url('signup')) . '">Create your profile</a></p></section>'];
}

function page_logout(): array
{
    if (posted()) {
        $_SESSION = ['token' => bin2hex(random_bytes(16))];
        session_regenerate_id(true);
    }
    go('home', [], 'You are signed out.');
}

function page_profile(): array
{
    $u = isset($_GET['u']) ? row('SELECT * FROM users WHERE handle = ? AND suspended = 0' . (me() && (me()['is_admin'] || me()['practice']) ? '' : ' AND practice = 0'), [input('u', 30)]) : needMe();
    if (!$u) {
        stop('No profile at that address.', 404);
    }
    $mine = me() && (int)me()['id'] === (int)$u['id'];
    $list = function (string $where, string $empty) use ($u): string {
        $args = [$u['id']];
        $l = rows('SELECT ' . LANG_COLUMNS . ' FROM languages l ' . LANG_JOINS . ' WHERE ' . $where . ' AND ' . visible($args) . ' ORDER BY l.name, l.id', $args);
        return $l ? '<ul class="plain">' . implode('', array_map(fn($x) => '<li>' . langLink($x) . '</li>', $l)) . '</ul>' : $empty;
    };
    $helping = $list('l.id IN (SELECT language_id FROM language_editors WHERE user_id = ?)', '');
    return [$u['display_name'], '<section class="sheet"><h1>' . e($u['display_name']) . '</h1>' . ($u['about'] ? '<p>' . nl2br(e($u['about'])) . '</p>' : '')
        . ($mine ? '<p class="actions"><a class="cta" href="' . e(url('branch')) . '">Start a branch</a> <a class="cta" href="' . e(url('account')) . '">Edit profile</a> <a class="cta" href="' . e(url('twostep')) . '">Two-step sign-in</a> <a class="cta" href="' . e(url('family')) . '">Family tree</a> <a class="cta" href="' . e(url('checks')) . '">Words to check</a></p>' : '')
        . (($nations = rows('SELECT n.id, n.name, p.role FROM nation_people p JOIN nations n ON n.id = p.nation_id WHERE ' . realNation('n.id') . ' AND p.user_id = ?' . ($mine ? '' : " AND p.role = 'keeper'") . ' ORDER BY n.name', [$u['id']]))
            ? '<h2>Nations</h2><ul class="plain">' . implode('', array_map(fn($n) => '<li>' . ucfirst($n['role']) . ' for ' . nationLink($n) . '</li>', $nations)) . '</ul>' : '')
        . '<h2>Branches</h2>' . $list('l.owner_id = ?', '<p>No branches yet.</p>') . ($helping ? '<h2>Helping with</h2>' . $helping : '') . '</section>'];
}

function page_account(): array
{
    $me = needMe();
    if (viewingAs()) {
        stop('Practice people have no account settings.');
    }
    $error = '';
    if (posted()) {
        if (isset($_POST['new_password'])) {
            $new = is_string($_POST['new_password']) ? $_POST['new_password'] : '';
            if (!password_verify(is_string($_POST['password'] ?? null) ? $_POST['password'] : '', $me['password_hash'])) {
                $error = 'Your current password is not right.';
            } elseif (!$error = passwordProblem($new)) {
                run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
                signIn(row('SELECT * FROM users WHERE id = ?', [$me['id']]));
                go('profile', [], 'Password changed.');
            }
        } elseif (input('display_name', 80) === '') {
            $error = 'Your name cannot be empty.';
        } else {
            run('UPDATE users SET display_name = ?, about = ? WHERE id = ?', [input('display_name', 80), longInput('about'), $me['id']]);
            go('profile', [], 'Profile saved.');
        }
    }
    return ['Edit profile', '<section class="sheet"><h1>Edit profile</h1>' . problem($error)
        . form('account', [], field('display_name', 'Your name', $me['display_name'], 'required maxlength="80"') . area('about', 'About you', (string)$me['about']), 'Save profile', 'short')
        . '<h2>Change password</h2>' . form('account', [], field('password', 'Current password', '', 'type="password" required autocomplete="current-password"')
        . field('new_password', 'New password', '', 'type="password" required minlength="10" autocomplete="new-password"'), 'Change password', 'short') . '</section>'];
}
