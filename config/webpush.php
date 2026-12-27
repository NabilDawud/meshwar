<?php

/*
| Only what differs from the package's own settings. The keys come from VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY.
*/

return [

    // The same database as everything else
    'database_connection' => null,

    // A push service that does not answer must not hold up the next alert, and none may lead us to another address
    'client_options' => ['timeout' => 10, 'allow_redirects' => false],

];
