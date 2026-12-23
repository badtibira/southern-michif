<?php
// Copy this file to config.php and fill it in. Never share config.php or put it on GitHub.
return [
    // From the database page of your hosting account.
    'db_host'     => '',
    'db_port'     => 3306,
    'db_name'     => '',
    'db_user'     => '',
    'db_password' => '',

    // Make up a long random phrase. setup.php asks for it once, then you can empty it.
    'setup_key'   => '',

    // true: anyone can create a profile. false: sign-up is closed.
    'signups'     => true,

    // The site's own address, used in invitation links.
    'site_address' => 'https://native.youandmetech.com',

    // Recordings. Leave media_folder empty to keep them in private/media.
    'media_folder'      => '',
    'nation_storage_mb' => 2048,
    'file_max_mb'       => 500,

    // FamilySearch stays off until they approve the site and give it a key.
    // Use the key with false first: that reads their test data. Set true once they approve live use.
    'familysearch_key'  => '',
    'familysearch_live' => false,
];
