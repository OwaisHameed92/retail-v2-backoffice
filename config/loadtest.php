<?php

/*
 * Module 7.6 step 1 (docs/scale-plan.md): the load-test kit (`loadtest:seed`, `loadtest:run`, `loadtest:report`).
 * Off unless LOADTEST_ENABLED=true, and refused on the live portals whatever the switch says: it makes hundreds of
 * synthetic businesses and pushes sales as fast as real tills would. Run it on a short-lived test server only.
 */
return [
    'enabled' => (bool) env('LOADTEST_ENABLED', false),

    // Hosts the kit never runs on or pushes to (APP_URL of this install, and the --url of a run).
    'refuse_hosts' => [
        'retail-v2-portal.sspos.co.uk',
        'pak-pos.sspos.co.uk',
        'portal.sspos.co.uk',
    ],

    // Synthetic businesses are named with this prefix, so they are easy to find (and to purge) afterwards.
    'name_prefix' => 'Load test',

    // Under storage/app/private (the local disk): the seeded tills and their sync keys (tills.json), and the run results (CSV).
    'directory' => 'loadtest',
];
