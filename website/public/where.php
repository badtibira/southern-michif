<?php
// Finds the private folder. On the server it is native-private, next to the youandmetech.com folder,
// so no web address reaches it. On a test computer it is the private folder beside this one.
define('PRIVATE_DIR', is_file(__DIR__ . '/../../native-private/bootstrap.php') ? __DIR__ . '/../../native-private' : __DIR__ . '/../private');
