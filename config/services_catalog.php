<?php

/*
| Service catalog options (docs/03-design/ANIS-SERVICES-002.md, ANIS-DEV-DEC-007).
|
| In-person sessions stay disabled until the association approves them
| (CNF-DEV-08). The switch lives here, not in the admin panel: while it is
| false the server refuses to allow in-person delivery on any service.
*/

return [

    'in_person_enabled' => (bool) env('ANIS_IN_PERSON_ENABLED', false),

    // T02-01a: how long one catalog statement waits for a row lock (MySQL and
    // MariaDB, this session only) before giving up. Each operation is attempted up
    // to three times. The server's global innodb_lock_wait_timeout is not changed.
    'lock_wait_seconds' => (int) env('CATALOG_LOCK_WAIT_SECONDS', 5),

];
