<?php

use Illuminate\Support\Facades\Route;

/*
| Routes under /w/{workspace}/... — each module registers its own file.
| Loaded inside the auth + verified + workspace.member group (routes/web.php).
| Optional features can be switched off by the platform admin.
*/

require app_path('Modules/Workspaces/routes.php');
require app_path('Modules/Planning/routes.php');
require app_path('Modules/Ledger/routes.php');
Route::middleware('feature:goals')->group(app_path('Modules/Goals/routes.php'));
Route::middleware('feature:whatif')->group(app_path('Modules/Scenarios/routes.php'));
require app_path('Modules/Insights/routes.php');
Route::middleware('feature:debts')->group(app_path('Modules/Debts/routes.php'));
Route::middleware('feature:circles')->group(app_path('Modules/Circles/routes.php'));
require app_path('Modules/Wealth/routes.php');
require app_path('Modules/Household/routes.php');
require app_path('Modules/Offline/routes.php');
