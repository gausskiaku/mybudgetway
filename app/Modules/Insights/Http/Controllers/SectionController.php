<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\View\View;

/**
 * "More" menu of the mobile bottom bar (secondary sections).
 */
class SectionController extends Controller
{
    public function more(Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        return view('sections.more', ['workspace' => $workspace]);
    }
}
