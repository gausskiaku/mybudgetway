<?php

use App\Modules\Platform\Http\Controllers\DeployController;
use Illuminate\Support\Facades\Route;

/*
| End of the automatic deployment (GitHub Actions > HostPapa): protected by
| the X-Deploy-Token header. No session, no CSRF, no database before the
| token check, so it also works on the very first upload (no .env yet).
*/
Route::post('/deploy', DeployController::class)->name('api.deploy');
