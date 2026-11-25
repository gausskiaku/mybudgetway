<?php

namespace App\Modules\Planning\Services;

use App\Modules\Planning\Models\Category;
use App\Modules\Workspaces\Events\WorkspaceCreated;

/**
 * Suggested categories for a new workspace (names in the owner's language;
 * they are ordinary records and can be renamed or archived).
 */
class DefaultCategories
{
    /** key => [icon, color, essential] */
    public const SET = [
        'housing' => ['home', '#5B9BD5', true],
        'utilities' => ['bolt', '#E8B04A', true],
        'internet_phone' => ['wifi', '#56B6C2', true],
        'groceries' => ['cart', '#39B982', true],
        'transportation' => ['car', '#D19A66', true],
        'insurance' => ['shield', '#8C969E', true],
        'health' => ['heart', '#E5534B', true],
        'children' => ['child', '#C678DD', false],
        'restaurants' => ['utensils', '#E8B04A', false],
        'clothing' => ['shirt', '#C678DD', false],
        'entertainment' => ['film', '#9FE3C4', false],
        'travel' => ['plane', '#56B6C2', false],
        'personal_amount' => ['wallet', '#7CB342', false],
        'unexpected' => ['shield', '#D19A66', false],
        'miscellaneous' => ['dots', '#8C969E', false],
    ];

    public function handle(WorkspaceCreated $event): void
    {
        $this->createFor($event->workspace->id, $event->owner->preferredLocale());
    }

    public function createFor(int $workspaceId, string $locale): void
    {
        $sort = 0;
        foreach (self::SET as $key => [$icon, $color, $essential]) {
            $category = new Category([
                'kind' => 'expense',
                'name' => __('planning.default_categories.'.$key, [], $locale),
                'icon' => $icon,
                'color' => $color,
                'is_essential' => $essential,
                'sort' => $sort++,
                'system_key' => $key,
            ]);
            $category->workspace_id = $workspaceId;
            $category->save();
        }
    }
}
