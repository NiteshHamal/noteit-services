<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /** ?per_page= clamped to [1, max]; max defaults to config('noteit.max_page_size'). */
    protected function perPage(Request $request, int $default, ?int $max = null): int
    {
        $max ??= (int) config('noteit.max_page_size', 500);

        return min(max($request->integer('per_page', $default), 1), $max);
    }
}
