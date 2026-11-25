<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Models\Announcement;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements', [
            'announcements' => Announcement::query()->withCount('dismissals')->latest('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $a = Announcement::create($this->validated($request) + ['created_by' => $request->user()->id]);
        SecurityLogger::audit('admin.announcement.created', $a, ['title_fr', 'title_en'], null);

        return back()->with('toast', __('admin_settings.announcement_saved'));
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request));
        SecurityLogger::audit('admin.announcement.updated', $announcement, array_keys($announcement->getChanges()), null);

        return back()->with('toast', __('admin_settings.announcement_saved'));
    }

    public function toggle(Announcement $announcement): RedirectResponse
    {
        $announcement->update(['active' => ! $announcement->active]);
        SecurityLogger::audit('admin.announcement.updated', $announcement, ['active'], null);

        return back()->with('toast', __('common.saved'));
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        SecurityLogger::audit('admin.announcement.deleted', $announcement, [], null);
        $announcement->delete();

        return back()->with('toast', __('common.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title_fr' => ['required', 'string', 'max:120'],
            'title_en' => ['required', 'string', 'max:120'],
            'body_fr' => ['required', 'string', 'max:2000'],
            'body_en' => ['required', 'string', 'max:2000'],
            'type' => ['required', Rule::in(Announcement::TYPES)],
            'display' => ['required', Rule::in(Announcement::DISPLAYS)],
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        return $data + [
            'dismissible' => $request->boolean('dismissible'),
            'once' => $request->boolean('once'),
            'active' => $request->boolean('active', true),
        ];
    }
}
