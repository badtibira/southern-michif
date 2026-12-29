<?php
declare(strict_types=1);

require __DIR__ . '/../private/bootstrap.php';
require __DIR__ . '/../private/compare.php';
require __DIR__ . '/../private/nations.php';
require __DIR__ . '/../private/media.php';
foreach (['layout', 'browse', 'people', 'edit', 'words', 'nation', 'culture', 'calendar', 'family', 'admin'] as $file) {
    require __DIR__ . '/../private/pages/' . $file . '.php';
}

const PAGES = ['home', 'sources', 'languages', 'language', 'nations', 'nation', 'compare', 'signup', 'login', 'logout', 'profile', 'account', 'admin', 'branch', 'settings', 'derivative', 'word', 'addlist', 'checks', 'report', 'missing',
    'claim', 'claims', 'people', 'twostep', 'code', 'item', 'additem', 'edititem', 'file', 'upload',
    'join', 'calendar', 'event', 'addevent', 'editevent', 'family', 'adminpeople', 'adminnations', 'admincontent', 'adminlog', 'practice', 'back'];

startSession();
try {
    $p = input('p') ?: 'home';
    if (!in_array($p, PAGES, true)) {
        stop('That page is not here.', 404);
    }
    [$title, $body, $class] = ('page_' . $p)() + [2 => ''];
    echo layout($title, $body, $class);
} catch (Problem $x) {
    http_response_code($x->getCode());
    echo layout('Something to fix', '<section class="sheet"><h1>That did not work</h1><p>' . e($x->getMessage()) . '</p><p><a href="index.php">Go to search</a></p></section>');
} catch (Throwable $x) {
    error_log((string)$x);
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Not available</title><p>The site cannot be reached right now. If you run it, check private/config.php and that setup.php has been run.</p>';
}
