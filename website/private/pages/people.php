<?php
declare(strict_types=1);

function page_signup(): array
{
    if (me()) {
        go('start');
    }
    if (isset($_SESSION['invite'])) {
        go('join');
    }
    if (!config('signups', true)) {
        return ['Join', '<section class="sheet"><h1>Join</h1><p>New profiles are by invitation for now. If somebody sent you an invitation link, open that link again.</p></section>'];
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
                go('profile', [], 'Your profile is ready.');
            }
        }
    }
    return ['Join', '<section class="sheet"><h1>Create your profile</h1>' . problem($error)
        . form('signup', [], field('display_name', 'Your name', input('display_name', 80), 'required maxlength="80" autocomplete="name"', 'Shown on your profile and beside what you add.')
            . field('handle', 'Username', input('handle', 30), 'required maxlength="30" autocomplete="username"', 'Shown publicly. 3 to 30 letters, numbers, dashes or underscores, no spaces. For example: micah')
            . field('email', 'Email', input('email'), 'type="email" required autocomplete="email"', 'Used to sign in. Never shown to anyone.')
            . field('password', 'Password', '', 'type="password" required minlength="10" autocomplete="new-password"', 'At least 10 characters.'), 'Create profile', 'short')
        . '<p>Already have one? <a href="' . e(url('login')) . '">Sign in</a></p></section>'];
}

function page_login(): array
{
    if (me()) {
        go('start');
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
                go('start');
            }
            $error = 'That email and password do not match a profile.';
        }
    }
    return ['Sign in', '<section class="sheet"><h1>Sign in</h1>' . problem($error)
        . form('login', [], field('email', 'Email', input('email'), 'type="email" required autocomplete="email"') . field('password', 'Password', '', 'type="password" required autocomplete="current-password"'), 'Sign in', 'short')
        . '<p><a href="' . e(url('forgot')) . '">Forgot your password?</a></p>' . (config('signups', true) ? '<p>New here? <a href="' . e(url('signup')) . '">Create your profile</a></p>' : '') . '</section>'];
}

/** Asking for a new password by email. The answer is the same whether or not the email is known. */
function page_forgot(): array
{
    if (me()) {
        go('account');
    }
    $error = '';
    if (posted()) {
        $email = strtolower(input('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (!allowed('forgot', visitor(), 10, 3600)) {
            $error = 'Too many tries. Wait an hour and try again.';
        } else {
            if (allowed('forgot', $email, 3, 3600)) {
                // Sent after the page, so the time it takes gives nothing away.
                register_shutdown_function(function () use ($email): void {
                    function_exists('fastcgi_finish_request') && fastcgi_finish_request();
                    sendReset($email);
                });
            }
            return ['Check your email', '<section class="sheet"><h1>Check your email</h1><p>If a profile uses ' . e($email) . ', a link is on its way. It works once, for one hour.</p><p>Nothing after ten minutes? Look in your junk or spam folder. If it is not there, ask the person who runs this website to set a new password for you.</p><p><a href="' . e(url('login')) . '">Back to sign in</a></p></section>'];
        }
    }
    return ['Forgot your password?', '<section class="sheet"><h1>Forgot your password?</h1><p>Type the email you sign in with. We send you a link to choose a new password.</p>' . problem($error)
        . form('forgot', [], field('email', 'Email', input('email'), 'type="email" required autocomplete="email"'), 'Send me the link', 'short') . '<p><a href="' . e(url('login')) . '">Back to sign in</a></p></section>'];
}

function sendReset(string $email): void
{
    try {
        $u = row('SELECT * FROM users WHERE email = ? AND practice = 0 AND suspended = 0', [$email]);
        if (!$u) {
            return;
        }
        $secret = bin2hex(random_bytes(20));
        run('REPLACE INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))', [$u['id'], hash('sha256', $secret)]);
        $sent = sendMail($u['email'], 'Choose a new password', 'Hello ' . $u['display_name'] . ",\n\nOpen this link to choose a new password for the Native languages site:\n\n" . siteAddress() . '/' . url('reset', ['t' => $secret])
            . "\n\nIt works once, for one hour. If you did not ask for this, you can ignore it. Your password stays the same.");
        $sent || error_log('The password email could not be sent.');
    } catch (Throwable $x) {
        error_log((string)$x);
    }
}

/** Choosing a new password from the emailed link. Two-step sign-in is still asked for afterwards. */
function page_reset(): array
{
    if (preg_match('/^[a-f0-9]{40}$/', input('t'))) {
        // Kept out of the address bar, so it is not left in the browser's history.
        $_SESSION['reset'] = input('t');
        go('reset');
    }
    $u = row('SELECT u.* FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.token_hash = ? AND r.expires_at > NOW() AND u.suspended = 0', [hash('sha256', $_SESSION['reset'] ?? '')]);
    if (!$u) {
        unset($_SESSION['reset']);
        return ['Link not working', '<section class="sheet"><h1>That link does not work any more</h1><p>It may have been used already, or be more than an hour old.</p><p><a class="cta" href="' . e(url('forgot')) . '">Send me a new one</a></p></section>'];
    }
    $error = '';
    if (posted()) {
        $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        if (!$error = passwordProblem($new)) {
            unset($_SESSION['reset']);
            if (run('DELETE FROM password_resets WHERE user_id = ?', [$u['id']])->rowCount() !== 1) {
                go('login');
            }
            run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            sendMail($u['email'], 'Your password was changed', 'Hello ' . $u['display_name'] . ",\n\nThe password for your profile on the Native languages site was just changed. If this was not you, tell the person who runs the website right away.");
            $_SESSION['notice'] = 'Your new password is set.';
            if ($u['step_secret'] !== null) {
                $_SESSION['pending'] = (int)$u['id'];
                $_SESSION['pending_until'] = time() + 600;
                go('code');
            }
            signIn(row('SELECT * FROM users WHERE id = ?', [$u['id']]));
            go('start');
        }
    }
    return ['Choose a new password', '<section class="sheet"><h1>Choose a new password</h1>' . problem($error)
        . form('reset', [], '<input type="hidden" name="email" autocomplete="username" value="' . e($u['email']) . '">' . field('new_password', 'New password', '', 'type="password" required minlength="10" autocomplete="new-password"', 'At least 10 characters. Three or four words you will remember work well.'), 'Save new password', 'short') . '</section>'];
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
        stop('Nobody here has that username.', 404);
    }
    $mine = me() && (int)me()['id'] === (int)$u['id'];
    $list = function (string $where, string $empty) use ($u): string {
        $args = [$u['id']];
        $l = rows('SELECT ' . LANG_COLUMNS . ' FROM languages l ' . LANG_JOINS . ' WHERE ' . $where . ' AND ' . visible($args) . ' ORDER BY l.name, l.id', $args);
        return $l ? '<ul class="plain">' . implode('', array_map(fn($x) => '<li>' . langLink($x) . '</li>', $l)) . '</ul>' : $empty;
    };
    $helping = $list('l.id IN (SELECT language_id FROM language_editors WHERE user_id = ?)', '');
    return [$u['display_name'], '<section class="sheet"><h1>' . e($u['display_name']) . '</h1>' . ($u['about'] ? '<p>' . nl2br(e($u['about'])) . '</p>' : '')
        . ($mine ? '<p class="actions"><a class="cta" href="' . e(url('branch')) . '">Start your own version</a> <a class="cta" href="' . e(url('account')) . '">Edit profile</a> <a class="cta" href="' . e(url('twostep')) . '">Two-step sign-in</a> <a class="cta" href="' . e(url('family')) . '">Family tree</a> <a class="cta" href="' . e(url('checks')) . '">Words to check</a></p>' : '')
        . (($nations = rows('SELECT n.id, n.name, p.role FROM nation_people p JOIN nations n ON n.id = p.nation_id WHERE ' . realNation('n.id') . ' AND p.user_id = ?' . ($mine ? '' : " AND p.role = 'keeper'") . ' ORDER BY n.name', [$u['id']]))
            ? '<h2>Nations</h2><ul class="plain">' . implode('', array_map(fn($n) => '<li>' . ROLES[$n['role']] . ' for ' . nationLink($n) . '</li>', $nations)) . '</ul>' : '')
        . '<h2>Own versions of languages</h2>' . $list('l.owner_id = ?', '<p>None yet.</p>') . ($helping ? '<h2>Helping with</h2>' . $helping : '') . '</section>'];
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
