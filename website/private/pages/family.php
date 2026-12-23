<?php
declare(strict_types=1);

// Optional link to a person's own FamilySearch account. Switched off until familysearch_key is set.
// Follows FamilySearch's rules: sign-in happens on their page, and nothing read from them is saved here.
// Only people marked as not living are shown, and only to the person who connected.

function familyHost(string $kind): string
{
    $live = config('familysearch_live', false);
    return config('familysearch_test_' . $kind) ?: ['ident' => $live ? 'https://ident.familysearch.org' : 'https://identbeta.familysearch.org', 'api' => $live ? 'https://api.familysearch.org' : 'https://apibeta.familysearch.org'][$kind];
}

/** Returns [status, decoded body, Location header]. */
function familyCall(string $url, array $post = []): array
{
    $place = '';
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $post ? ['Accept: application/json'] : ['Accept: application/x-fs-v1+json', 'Authorization: Bearer ' . $_SESSION['family']],
        CURLOPT_HEADERFUNCTION => function ($c, string $h) use (&$place): int {
            if (stripos($h, 'location:') === 0) {
                $place = trim(substr($h, 9));
            }
            return strlen($h);
        }]);
    if ($post) {
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($c);
    return [(int)curl_getinfo($c, CURLINFO_HTTP_CODE), json_decode((string)$body, true) ?: [], $place];
}

function familyReturn(): string
{
    return siteAddress() . '/familysearch.php';
}

function page_family(): array
{
    needMe();
    if (viewingAs()) {
        stop('Practice people cannot connect to FamilySearch.');
    }
    $key = (string)config('familysearch_key');
    $top = '<section class="sheet"><h1>Your family tree</h1>';
    if ($key === '') {
        return ['Family tree', $top . '<p>Connecting to FamilySearch is not turned on yet. FamilySearch has to approve this site first.</p><p>You can use it on its own at <a href="https://www.familysearch.org/">familysearch.org</a>. Accounts there are free.</p></section>'];
    }
    if (posted()) {
        unset($_SESSION['family']);
        go('family', [], 'Disconnected from FamilySearch.');
    }
    if (input('do') === 'connect') {
        $check = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $_SESSION['family_check'] = $check;
        $_SESSION['family_state'] = bin2hex(random_bytes(16));
        header('Location: ' . familyHost('ident') . '/cis-web/oauth2/v3/authorization?' . http_build_query(['response_type' => 'code', 'client_id' => $key, 'redirect_uri' => familyReturn(), 'state' => $_SESSION['family_state'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $check, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256']), true, 303);
        exit;
    }
    if (input('state') !== '') {
        $state = $_SESSION['family_state'] ?? '';
        $check = $_SESSION['family_check'] ?? '';
        unset($_SESSION['family_state'], $_SESSION['family_check']);
        if ($state === '' || !hash_equals($state, input('state')) || input('code', 2000) === '') {
            go('family', [], 'FamilySearch was not connected. Try again.');
        }
        [$status, $answer] = familyCall(familyHost('ident') . '/cis-web/oauth2/v3/token', ['grant_type' => 'authorization_code', 'code' => input('code', 2000), 'client_id' => $key, 'redirect_uri' => familyReturn(), 'code_verifier' => $check]);
        if ($status !== 200 || empty($answer['access_token'])) {
            go('family', [], 'FamilySearch did not accept the sign-in. Try again.');
        }
        // Kept only in this sign-in session. Signing out removes it.
        $_SESSION['family'] = (string)$answer['access_token'];
        go('family');
    }
    if (empty($_SESSION['family'])) {
        return ['Family tree', $top . '<p>Connect your own FamilySearch account to see your ancestors here. You sign in on FamilySearch’s own page.</p><p>Only you can see them. Nothing from your tree is saved on this site, and living people are left out.</p>'
            . '<p><a class="cta" data-plain href="' . e(url('family', ['do' => 'connect'])) . '">Go to FamilySearch to connect</a></p></section>'];
    }
    [$status, $answer, $place] = familyCall(familyHost('api') . '/platform/tree/current-person');
    $person = $answer['persons'][0]['id'] ?? (preg_match('~/persons/([A-Z0-9-]+)~', $place, $m) ? $m[1] : '');
    if ($person !== '') {
        [$status, $answer] = familyCall(familyHost('api') . '/platform/tree/ancestry?' . http_build_query(['person' => $person, 'generations' => 5, 'personDetails' => 'true']));
    }
    if ($status === 401) {
        unset($_SESSION['family']);
        go('family', [], 'Your FamilySearch sign-in ran out. Connect again.');
    }
    $list = '';
    $left = 0;
    foreach ($status === 200 ? ($answer['persons'] ?? []) : [] as $p) {
        // Anyone not clearly marked as deceased is treated as living.
        if (($p['living'] ?? true) !== false) {
            $left++;
            continue;
        }
        $d = $p['display'] ?? [];
        $list .= '<tr><td>' . e($d['name'] ?? 'Name not given') . '</td><td>' . e($d['lifespan'] ?? '') . '</td><td>' . e($d['birthPlace'] ?? '') . '</td></tr>';
    }
    return ['Family tree', $top . ($list ? '<div class="scroll"><table><thead><tr><th>Ancestor</th><th>Lived</th><th>Born in</th></tr></thead><tbody>' . $list . '</tbody></table></div>'
        : '<p>' . ($status === 200 ? 'No ancestors who have passed on were found in your tree yet.' : 'FamilySearch could not be read right now. Try again later.') . '</p>')
        . ($left ? '<p>' . $left . ($left === 1 ? ' living person is' : ' living people are') . ' left out.</p>' : '') . '<p>From FamilySearch. Only you can see this, and it is not saved here.</p>' . form('family', [], '', 'Disconnect', 'inline') . '</section>'];
}
