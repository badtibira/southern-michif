<?php
declare(strict_types=1);

// Run once after filling in config.php: makes the tables, loads the starting
// directory and creates the first admin. It refuses to run again once an admin exists.

require __DIR__ . '/where.php';
require PRIVATE_DIR . '/bootstrap.php';
require PRIVATE_DIR . '/compare.php';
require PRIVATE_DIR . '/import.php';
require PRIVATE_DIR . '/nations.php';
require PRIVATE_DIR . '/pages/layout.php';

startSession();
$message = '';
$done = false;
try {
    $key = (string)config('setup_key');
    $ready = value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")
        && value('SELECT COUNT(*) FROM users WHERE is_admin = 1');
    if ($ready) {
        $message = 'Setup is already finished. Delete setup.php from the server.';
        $done = true;
    } elseif (strlen($key) < 12) {
        $message = 'First put a setup key of at least 12 characters in config.php.';
        $done = true;
    } elseif (posted()) {
        $email = strtolower(input('email'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!hash_equals($key, is_string($_POST['setup_key'] ?? null) ? $_POST['setup_key'] : '')) {
            sleep(2);
            $message = 'That setup key does not match config.php.';
        } elseif (!preg_match('/^[a-z0-9_-]{3,30}$/', strtolower(input('handle', 30))) || input('display_name', 80) === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Check your name, username and email. The username has 3 to 30 letters, numbers, dashes or underscores, and no spaces.';
        } elseif (!$message = passwordProblem($password)) {
            set_time_limit(300);
            foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', (string)file_get_contents(PRIVATE_DIR . '/schema.sql'))))) as $sql) {
                db()->exec($sql);
            }
            db()->beginTransaction();
            $rows = importDirectory(PRIVATE_DIR . '/seed/directory.csv');
            $words = importLanguages(PRIVATE_DIR . '/seed/languages.json');
            $draftFile = PRIVATE_DIR . '/seed/michif.json';
            $drafts = is_file($draftFile) ? importDrafts($draftFile) : 0;
            run('INSERT INTO users (handle, display_name, email, password_hash, is_admin) VALUES (?, ?, ?, ?, 1)', [strtolower(input('handle', 30)), input('display_name', 80), $email, password_hash($password, PASSWORD_DEFAULT)]);
            db()->commit();
            $message = "Finished: $rows directory rows and $words words loaded" . ($drafts ? ", plus $drafts Michif words waiting to be checked" : "") . ". Now delete setup.php from the server, then sign in.";
            $done = true;
        }
    }
} catch (Throwable $x) {
    error_log((string)$x);
    $message = 'The database could not be reached or set up. Check the details in config.php.';
    $done = true;
}
$form = $done ? '<p><a href="index.php">Open the site</a></p>' : '<form method="post" class="short">' . token()
    . field('setup_key', 'Setup key from config.php', '', 'type="password" required') . field('display_name', 'Your name', input('display_name', 80), 'required')
    . field('handle', 'Username', input('handle', 30), 'required', 'Shown publicly. 3 to 30 letters, numbers, dashes or underscores, no spaces. For example: micah') . field('email', 'Email', input('email'), 'type="email" required')
    . field('password', 'Password', '', 'type="password" required minlength="10" autocomplete="new-password"', 'At least 10 characters.') . '<button class="go">Set up the site</button></form>';
echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Set up</title>'
    . '<link rel="stylesheet" href="assets/materialize.min.css"><link rel="stylesheet" href="assets/oona.min.css"><link rel="stylesheet" href="assets/colors.css"><link rel="stylesheet" href="assets/native.css">'
    . '<body class="page-home"><main class="container"><section class="sheet"><h1>Set up the language database</h1>' . ($message ? '<p class="notice">' . e($message) . '</p>' : '') . $form . '</section></main>';
