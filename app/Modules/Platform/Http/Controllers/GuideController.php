<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Guide;
use Illuminate\View\View;

/** The user guide, readable without an account. */
class GuideController extends Controller
{
    public function index(Guide $guide): View
    {
        return view('guide.index', ['groups' => $guide->groups()]);
    }

    public function show(Guide $guide, string $topic): View
    {
        $page = $guide->topic($topic);
        abort_if($page === null, 404);
        $all = collect($guide->groups())->collapse();
        $keys = $all->keys()->all();
        $at = array_search($topic, $keys, true);

        return view('guide.show', [
            'topic' => $topic,
            'page' => $page,
            'previous' => $at > 0 ? ['key' => $keys[$at - 1]] + $all[$keys[$at - 1]] : null,
            'next' => isset($keys[$at + 1]) ? ['key' => $keys[$at + 1]] + $all[$keys[$at + 1]] : null,
        ]);
    }
}
