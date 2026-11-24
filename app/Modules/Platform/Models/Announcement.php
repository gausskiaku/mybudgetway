<?php

namespace App\Modules\Platform\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bilingual banner or popup published by the platform admin.
 */
class Announcement extends Model
{
    use HasPublicId;

    public const TYPES = ['info', 'warning', 'success'];

    public const DISPLAYS = ['banner', 'modal'];

    public const AUDIENCES = ['all', 'new', 'admins'];

    protected $fillable = ['title_fr', 'title_en', 'body_fr', 'body_en', 'type', 'display', 'audience', 'starts_at', 'ends_at', 'dismissible', 'once', 'active', 'created_by'];

    protected $hidden = ['id', 'created_by'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'dismissible' => 'boolean',
            'once' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function dismissals(): HasMany
    {
        return $this->hasMany(AnnouncementDismissal::class);
    }

    public function title(): string
    {
        return app()->getLocale() === 'fr' ? $this->title_fr : $this->title_en;
    }

    public function body(): string
    {
        return app()->getLocale() === 'fr' ? $this->body_fr : $this->body_en;
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /**
     * Announcements to show to $user now. "Show once" announcements are
     * marked as seen as soon as they are returned.
     *
     * @return Collection<int, Announcement>
     */
    public static function forUser(User $user): Collection
    {
        $dismissed = DB::table('announcement_dismissals')->where('user_id', $user->id)->pluck('announcement_id')->all();

        $list = self::query()->live()->whereNotIn('id', $dismissed)->orderByDesc('id')->get()
            ->filter(fn (self $a) => match ($a->audience) {
                'admins' => $user->isPlatformAdmin(),
                'new' => $user->created_at !== null && $user->created_at->gte(now()->subDays(14)),
                default => true,
            })->values();

        foreach ($list->where('once', true) as $a) {
            $a->dismissFor($user);
        }

        return $list;
    }

    public function dismissFor(User $user): void
    {
        DB::table('announcement_dismissals')->insertOrIgnore([
            'announcement_id' => $this->id,
            'user_id' => $user->id,
            'dismissed_at' => now(),
        ]);
    }
}
