<?php

/*
| Routes under /w/{workspace}/... — each module registers its own file.
| Loaded inside the auth + verified + workspace.member group (routes/web.php).
*/

require app_path('Modules/Workspaces/routes.php');
require app_path('Modules/Planning/routes.php');
require app_path('Modules/Ledger/routes.php');
require app_path('Modules/Goals/routes.php');
require app_path('Modules/Scenarios/routes.php');
require app_path('Modules/Insights/routes.php');
