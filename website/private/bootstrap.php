<?php
declare(strict_types=1);

// Shared setup and helper functions.

ini_set('display_errors', '0');
mb_internal_encoding('UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' https://fonts.googleapis.com; img-src 'self'; media-src 'self' blob:; font-src https://fonts.gstatic.com; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

const REGIONS = ['north' => 'United States, Canada and Arctic', 'middle' => 'Mexico and Central America', 'caribbean' => 'Caribbean', 'south' => 'South America'];
const LANGUAGE_KINDS = ['signed' => 'Signed language', 'contact' => 'Contact language', 'little_known' => 'Known only from traces'];
const VITALITY = [1 => 'Not endangered', 2 => 'Threatened', 3 => 'Fewer children are learning it', 4 => 'Spoken mostly by elders', 5 => 'Very few speakers left', 6 => 'Sleeping or awakening'];
const REUSE = [
    'own'           => 'Shared by the speaker or their family',
    'open'          => 'Open license, credit the source',
    'noncommercial' => 'Non-commercial use only, credit the source',
    'permission'    => 'Used with permission',
    'ask'           => 'Ask the source before copying',
    'unknown'       => 'Not known',
];

/** Columns and joins for showing who a language belongs to. */
const WORD_CHECKS = '(SELECT COUNT(*) FROM word_reports r WHERE r.word_id = w.id) questioned, (SELECT a.display_name FROM users a WHERE a.id = w.added_by) adder, (SELECT c.display_name FROM users c WHERE c.id = w.checked_by) checker';
const LANG_COLUMNS = 'l.id, l.name, l.visibility, l.hidden_by_admin, l.official, u.handle, u.display_name, n.name nation_name';
const LANG_JOINS = 'LEFT JOIN users u ON u.id = l.owner_id LEFT JOIN nations n ON n.id = l.nation_id';

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Trimmed single-line text from the request. */
function input(string $name, int $max = 190): string
{
    $v = $_POST[$name] ?? $_GET[$name] ?? '';
    return is_string($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v) ?? ''), 0, $max) : '';
}

/** Trimmed text that may hold line breaks. */
function longInput(string $name, int $max = 5000): string
{
    $v = $_POST[$name] ?? '';
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim($v), 0, $max) : '';
}

function config(string $key, $default = '')
{
    static $config = null;
    if ($config === null) {
        $path = __DIR__ . '/config.php';
        $config = is_file($path) ? require $path : [];
    }
    return $config[$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', config('db_host'), config('db_port', 3306), config('db_name')),
            config('db_user'),
            config('db_password'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

function run(string $sql, array $args = []): PDOStatement
{
    $q = db()->prepare($sql);
    $q->execute($args);
    return $q;
}

function rows(string $sql, array $args = []): array
{
    return run($sql, $args)->fetchAll();
}

function row(string $sql, array $args = []): ?array
{
    return run($sql, $args)->fetch() ?: null;
}

function value(string $sql, array $args = [])
{
    return run($sql, $args)->fetchColumn();
}

/** "?,?,?" for an IN (...) list. */
function marks(array $list): string
{
    return implode(',', array_fill(0, count($list), '?'));
}

/** The site's own address, for links people send to each other. */
function siteAddress(): string
{
    return rtrim((string)config('site_address'), '/');
}

function url(string $page, array $args = []): string
{
    return 'index.php?' . http_build_query(['p' => $page] + $args);
}

function go(string $page, array $args = [], string $notice = ''): never
{
    if ($notice !== '') {
        $_SESSION['notice'] = $notice;
    }
    header('Location: ' . url($page, $args), true, 303);
    exit;
}

/** Ends the page with a message. index.php shows it. */
class Problem extends RuntimeException {}

function stop(string $message, int $status = 400): never
{
    throw new Problem($message, $status);
}

// ---- Sign-in -------------------------------------------------------------

function startSession(): void
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('native');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => rtrim((string)parse_url(siteAddress(), PHP_URL_PATH), '/') . '/']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    $_SESSION['token'] ??= bin2hex(random_bytes(16));
}

function signIn(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    // Changing a password signs out every other device.
    $_SESSION['stamp'] = hash('sha256', $user['password_hash']);
}

function me(): ?array
{
    static $me = false;
    if ($me === false) {
        $me = null;
        if (!empty($_SESSION['user_id'])) {
            $u = row('SELECT * FROM users WHERE id = ? AND suspended = 0', [$_SESSION['user_id']]);
            if ($u && hash_equals(hash('sha256', $u['password_hash']), $_SESSION['stamp'] ?? '')) {
                $me = $u;
                // An admin trying the site as one of the practice people, and only those.
                if ($u['is_admin'] && !empty($_SESSION['as'])) {
                    $me = row('SELECT * FROM users WHERE id = ? AND practice = 1', [$_SESSION['as']]) ?? $u;
                }
            }
        }
    }
    return $me;
}

function viewingAs(): bool
{
    return me() !== null && (bool)me()['practice'];
}

/** SQL condition that hides the practice nation from everyone who is not practising. */
function realNation(string $column): string
{
    return me() && (me()['is_admin'] || me()['practice']) ? '1 = 1' : "$column NOT IN (SELECT id FROM nations WHERE practice = 1)";
}

function needAdmin(): array
{
    $me = needMe();
    if (!$me['is_admin']) {
        stop('Only site admins can open this page.', 403);
    }
    return $me['step_secret'] !== null ? $me : go('twostep', [], 'Admins need two-step sign-in, because they confirm who speaks for a nation.');
}

function needMe(): array
{
    return me() ?? go('login', [], 'Sign in first.');
}

function posted(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    $sent = $_POST['token'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['token'], $sent)) {
        stop('This page was open too long. Go back, reload the page and try again.', 403);
    }
    return true;
}

function token(): string
{
    return '<input type="hidden" name="token" value="' . e($_SESSION['token']) . '">';
}

/** Allows a number of tries per key in a time window. */
function allowed(string $kind, string $who, int $max, int $seconds): bool
{
    $key = hash('sha256', $kind . '|' . $who);
    $now = time();
    run('INSERT INTO attempts (attempt_key, tries, until_time) VALUES (?, 1, ?)
         ON DUPLICATE KEY UPDATE tries = IF(until_time < ?, 1, tries + 1),
                                 until_time = IF(until_time < ?, ?, until_time)',
        [$key, $now + $seconds, $now, $now, $now + $seconds]);
    return (int)value('SELECT tries FROM attempts WHERE attempt_key = ?', [$key]) <= $max;
}

function visitor(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function passwordProblem(string $p): string
{
    if (strlen($p) < 10) {
        return 'Use a password of at least 10 characters.';
    }
    return strlen($p) > 72 ? 'Use a password of at most 72 characters.' : '';
}

// ---- Languages and who may do what ----------------------------------------

/** SQL condition: languages this visitor may see. Table alias is l. */
function visible(array &$args): string
{
    $real = realNation('l.nation_id');
    if ($real === '1 = 1') {
        return visibleTo($args);
    }
    return visibleTo($args) . " AND (l.nation_id IS NULL OR $real) AND (l.owner_id IS NULL OR l.owner_id NOT IN (SELECT id FROM users WHERE practice = 1))";
}

function visibleTo(array &$args): string
{
    $me = me();
    if (!$me) {
        return "(l.visibility = 'public' AND l.hidden_by_admin = 0)";
    }
    // A nation's own language: managers and helpers always, members when it is set to "Our members".
    $ours = "l.nation_id IN (SELECT nation_id FROM nation_people WHERE user_id = ? AND role <> 'member') OR (l.visibility = 'members' AND l.nation_id IN (SELECT nation_id FROM nation_people WHERE user_id = ?))";
    if ($me['is_admin']) {
        // Admins see everything except what a nation keeps private.
        array_push($args, $me['id'], $me['id']);
        return "(l.official = 0 OR l.visibility = 'public' OR $ours)";
    }
    array_push($args, $me['id'], $me['id'], $me['id'], $me['id']);
    return "((l.visibility = 'public' AND l.hidden_by_admin = 0) OR l.owner_id = ?
             OR l.id IN (SELECT language_id FROM language_editors WHERE user_id = ?)
             OR (l.official = 1 AND ($ours)))";
}

function language(int $id): array
{
    $args = [$id];
    $l = row('SELECT l.*, u.handle, u.display_name, n.name nation_name FROM languages l ' . LANG_JOINS . '
              WHERE l.id = ? AND ' . visible($args), $args);
    return $l ?? stop('That language is not here, or it is private.', 404);
}

/** Owner or site admin: settings, editors, derivatives, deleting. */
function canManage(array $l): bool
{
    $me = me();
    if ($l['official']) {
        return $me && isStaff(nation((int)$l['nation_id']), true);
    }
    return $me && ($me['is_admin'] || (int)$l['owner_id'] === (int)$me['id']);
}

/** A language in the shared directory, which belongs to no one person or nation. */
function isShared(array $l): bool
{
    return !$l['official'] && !$l['owner_id'];
}

/**
 * Can add and change words. In a shared language this means checking what others suggest:
 * site admins, people chosen for the language, and staff of a confirmed nation that uses it.
 */
function canEdit(array $l): bool
{
    if (isShared($l) && me()) {
        if (me()['practice']) {
            return false;
        }
        foreach (rows('SELECT n.* FROM nations n JOIN nation_languages nl ON nl.nation_id = n.id JOIN nation_people p ON p.nation_id = n.id WHERE nl.language_id = ? AND p.user_id = ? AND n.practice = 0', [$l['id'], me()['id']]) as $n) {
            if (isStaff($n)) {
                return true;
            }
        }
    }
    return canManage($l) || ($l['official'] && isStaff(nation((int)$l['nation_id']))) || (me() && value('SELECT 1 FROM language_editors WHERE language_id = ? AND user_id = ?', [$l['id'], me()['id']]));
}

/** "Michif by Micah #12": how a language is written in pickers. The number is what counts. */
function pickLabel(array $l): string
{
    $by = $l['display_name'] ?? '' ?: (!empty($l['official']) ? $l['nation_name'] : '');
    return $l['name'] . ($by ? ' by ' . $by : '') . ' #' . $l['id'];
}

/** Finds the language typed into a picker, by its #number or its exact name. */
function picked(string $text): ?array
{
    if (preg_match('/#(\d+)$/', $text, $m)) {
        return language((int)$m[1]);
    }
    if ($text === '') {
        return null;
    }
    $args = [$text];
    $l = row('SELECT l.id FROM languages l WHERE l.name = ? AND ' . visible($args) . ' ORDER BY l.owner_id IS NOT NULL, l.official, l.id LIMIT 1', $args);
    return $l ? language((int)$l['id']) : stop('No language called "' . $text . '" was found. Pick one from the list as you type.');
}

/** "Name (Country) #12": how a tribe is written in pickers. */
function nationLabel(array $n): string
{
    return $n['name'] . ' (' . $n['country'] . ') #' . $n['id'];
}

/** Finds the tribe typed into a picker, by its #number or its exact name. */
function pickedNation(string $text): ?array
{
    if ($text === '') {
        return null;
    }
    $n = preg_match('/#(\d+)$/', $text, $m) ? row('SELECT * FROM nations WHERE id = ? AND ' . realNation('id'), [(int)$m[1]]) : row('SELECT * FROM nations WHERE name = ? AND ' . realNation('id') . ' LIMIT 1', [$text]);
    return $n ?? stop('No tribe called "' . $text . '" was found. Pick one from the list as you type.');
}

function nationOptions(): string
{
    return '<datalist id="nations">' . implode('', array_map(fn($n) => '<option value="' . e(nationLabel($n)) . '">', rows('SELECT id, name, country FROM nations WHERE ' . realNation('id') . ' ORDER BY name LIMIT 3000'))) . '</datalist>';
}

function languageList(): string
{
    $args = [];
    $out = '<datalist id="languages">';
    foreach (rows('SELECT l.id, l.name, l.official, u.display_name, n.name nation_name FROM languages l ' . LANG_JOINS . ' WHERE ' . visible($args) . ' ORDER BY l.name LIMIT 3000', $args) as $l) {
        $out .= '<option value="' . e(pickLabel($l)) . '">';
    }
    return $out . '</datalist>';
}

/** Meanings are matched without case, a leading "the" or "a", or extra spaces. */
function meaningKey(string $meaning): string
{
    return preg_replace('/^(the|an|a) (?=.)/u', '', mb_strtolower(trim($meaning)));
}

function meaningId(string $meaning): int
{
    run('INSERT IGNORE INTO meanings (meaning_key, meaning) VALUES (?, ?)', [meaningKey($meaning), $meaning]);
    return (int)value('SELECT id FROM meanings WHERE meaning_key = ?', [meaningKey($meaning)]);
}

function webLink(string $u): ?string
{
    return preg_match('~^https?://~i', $u) && filter_var($u, FILTER_VALIDATE_URL) ? $u : null;
}
