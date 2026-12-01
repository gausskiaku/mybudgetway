<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Services\ErrorReporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Errors seen by the browser: always answered 204, whatever is received. */
class ClientErrorController extends Controller
{
    public function __invoke(Request $request, ErrorReporter $reporter): Response
    {
        $data = [];
        foreach (['kind' => 20, 'message' => 400, 'place' => 300, 'page' => 300] as $key => $max) {
            $value = $request->input($key);
            $data[$key] = is_string($value) ? mb_substr($value, 0, $max) : '';
        }
        if ($data['message'] !== '' && $data['page'] !== '') {
            $reporter->handleClient(['place' => $data['place'] ?: null] + $data);
        }

        return response()->noContent();
    }
}
