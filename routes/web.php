<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| NoteIt API service
|--------------------------------------------------------------------------
| This app serves JSON only (see routes/api.php). The React client lives in the NoteIt repo
| and signs in with Sanctum: GET /sanctum/csrf-cookie, then POST /api/v1/auth/login.
*/

Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api/v1'),
    'health' => url('/health'),
]));
