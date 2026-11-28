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

];
