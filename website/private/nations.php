<?php
declare(strict_types=1);

// Who may act for a nation, and the two-step sign-in that protects those accounts.

/** Where an admin finds a nation's government. Contact it using these details, never the ones in the request. */
const DIRECTORIES = [
    'United States' => ['Bureau of Indian Affairs, Tribal Leaders Directory', 'https://www.bia.gov/service/tribal-leaders-directory', 'It covers federally recognized tribes. For a tribe recognized only by a state, use that state’s own tribal office.'],
    'Canada'        => ['First Nation Profiles, Government of Canada', 'https://fnp-ppn.aadnc-aandc.gc.ca/fnp/main/Index.aspx?lang=eng', 'It covers First Nations. For Inuit and Métis governments, use the government’s own official office.'],
    'Mexico'        => ['National Catalogue of Indigenous Peoples and Communities (INPI)', 'https://www.gob.mx/inpi', 'INPI records each community’s own authorities. Its catalogue office is catalogo@inpi.gob.mx.'],
    'Practice'      => ['Practice only', '', 'There is no real government to call. Write anything here.'],
];

const LEVELS = ['private' => 'Only us: our managers and helpers', 'members' => 'Our members: people we have added', 'public' => 'Everyone: anyone on the internet'];
const LEVEL_NAMES = ['private' => 'Only us', 'members' => 'Our members', 'public' => 'Everyone'];

/** What each role is called on the site. The names on the left are what the database keeps. */
const ROLES = ['keeper' => 'Manager', 'helper' => 'Helper', 'member' => 'Member'];

/** Shows who can see one of a nation's items. */
function seenBy(string $level): string
{
    return '<span class="tag seen-' . $level . '">Seen by: ' . LEVEL_NAMES[$level] . '</span>';
}

/** The three choices, all in view, so nobody has to open a list to see what is set. */
function whoSees(string $name, string $label, string $value): string
{
    $out = '';
    foreach (LEVELS as $level => $text) {
        [$short, $long] = explode(': ', $text);
        $out .= '<label class="tick"><input type="radio" name="' . $name . '" value="' . $level . '"' . ($level === $value ? ' checked' : '') . '> <span><strong>' . $short . '</strong><small>' . ucfirst($long) . '</small></span></label>';
    }
    return '<fieldset class="levels"><legend>' . e($label) . '</legend>' . $out . '</fieldset>';
}

// ---- Two-step sign-in (the standard 6-digit codes used by authenticator apps) ----

function base32(string $bytes): string
{
    $bits = '';
    foreach (str_split($bytes) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    return implode('', array_map(fn($b) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec(str_pad($b, 5, '0'))], str_split($bits, 5)));
}

function unbase32(string $text): string
{
    $bits = '';
    foreach (str_split($text) as $c) {
        $bits .= str_pad(decbin((int)strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $c)), 5, '0', STR_PAD_LEFT);
    }
    return implode('', array_map(fn($b) => strlen($b) === 8 ? chr(bindec($b)) : '', str_split($bits, 8)));
}

function stepCode(string $secret, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), unbase32($secret), true);
    $at = ord($h[19]) & 15;
    return str_pad((string)((unpack('N', substr($h, $at, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT);
}

/** The 30-second step a code belongs to, or 0. One step either side allows for clock drift. */
function matchStep(string $secret, string $code, int $after = 0): int
{
    $now = intdiv(time(), 30);
    foreach ([$now, $now - 1, $now + 1] as $step) {
        if ($step > $after && hash_equals(stepCode($secret, $step), $code)) {
            return $step;
        }
    }
    return 0;
}

/** Checks an app code or a one-time recovery code, and uses it up. */
function useCode(array $u, string $code): bool
{
    $code = strtolower(preg_replace('/[\s-]+/', '', $code));
    if (preg_match('/^\d{6}$/', $code)) {
        $step = matchStep($u['step_secret'], $code, (int)$u['step_last']);
        // The WHERE stops the same code being used twice, even at the same moment.
        return $step && run('UPDATE users SET step_last = ? WHERE id = ? AND step_last < ?', [$step, $u['id'], $step])->rowCount() === 1;
    }
    $left = json_decode((string)$u['recovery_codes'], true) ?: [];
    $i = array_search(hash('sha256', $code), $left, true);
    if ($i === false) {
        return false;
    }
    unset($left[$i]);
    return run('UPDATE users SET recovery_codes = ? WHERE id = ? AND recovery_codes = ?', [json_encode(array_values($left)), $u['id'], $u['recovery_codes']])->rowCount() === 1;
}

// ---- What a person may do for a nation ----

function nation(int $id): array
{
    return row('SELECT * FROM nations WHERE id = ? AND ' . realNation('id'), [$id]) ?? stop('That tribe is not here.', 404);
}

/** Confirmation lasts a year, because councils and staff change. */
function isConfirmed(array $n): bool
{
    return $n['confirmed_until'] !== null && $n['confirmed_until'] >= date('Y-m-d');
}

function nationRole(int $nationId): string
{
    static $roles = [];
    if (!me()) {
        return '';
    }
    return $roles[$nationId] ??= (string)value('SELECT role FROM nation_people WHERE nation_id = ? AND user_id = ?', [$nationId, me()['id']]);
}

/** Can add and change the nation's own records. Needs two-step sign-in and a current confirmation. */
function isStaff(array $n, bool $keeperOnly = false): bool
{
    $role = nationRole((int)$n['id']);
    return ($role === 'keeper' || ($role === 'helper' && !$keeperOnly)) && me()['step_secret'] !== null && isConfirmed($n);
}

/** Site admins get no special view here: private means private to the nation. */
function canSeeLevel(int $nationId, string $level): bool
{
    $role = nationRole($nationId);
    return $level === 'public' || ($level === 'members' && $role !== '') || in_array($role, ['keeper', 'helper'], true);
}

/** SQL condition for the levels this visitor may see at one nation. */
function levelsFor(int $nationId): string
{
    $see = array_filter(array_keys(LEVELS), fn($l) => canSeeLevel($nationId, $l));
    return "('" . implode("','", $see) . "')";
}
