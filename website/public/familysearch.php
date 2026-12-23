<?php
// FamilySearch sends people back here after they sign in. This is the address to register with them.
header('Cache-Control: no-store');
header('Location: index.php?' . http_build_query(['p' => 'family', 'code' => (string)($_GET['code'] ?? ''), 'state' => (string)($_GET['state'] ?? 'none')]), true, 303);
