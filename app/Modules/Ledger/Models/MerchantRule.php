<?php

namespace App\Modules\Ledger\Models;

use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Learned "merchant → category" suggestion (replaces the 2025 workbook's
 * merchant columns mapped to categories).
 */
class MerchantRule extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['merchant_key', 'category_id', 'hits'];

    public static function keyFor(string $merchant): string
    {
        return Str::limit(Str::of($merchant)->lower()->ascii()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString(), 80, '');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
