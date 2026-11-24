<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\View\View;

/**
 * Sections that are not built yet render an honest "coming soon" state.
 * Each method is replaced by its module's controller once implemented.
 */
class SectionController extends Controller
{
    private function soon(Workspace $workspace, string $section): View
    {
        $this->authorize('view', $workspace);

        return view('sections.coming-soon', ['workspace' => $workspace, 'section' => $section]);
    }

    public function dashboard(Workspace $workspace): View
    {
        return $this->soon($workspace, 'overview');
    }

    public function planning(Workspace $workspace): View
    {
        return $this->soon($workspace, 'planning');
    }

    public function transactions(Workspace $workspace): View
    {
        return $this->soon($workspace, 'transactions');
    }

    public function goals(Workspace $workspace): View
    {
        return $this->soon($workspace, 'goals');
    }

    public function reports(Workspace $workspace): View
    {
        return $this->soon($workspace, 'reports');
    }

    public function whatIf(Workspace $workspace): View
    {
        return $this->soon($workspace, 'whatif');
    }

    public function more(Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        return view('sections.more', ['workspace' => $workspace]);
    }
}
