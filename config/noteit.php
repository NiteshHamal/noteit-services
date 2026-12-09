<?php

/*
|--------------------------------------------------------------------------
| NoteIt settings
|--------------------------------------------------------------------------
| Everything that differs between local, CI and Azure comes from the environment.
*/

return [

    // Largest page size the list endpoints accept (the web client loads whole lists at once).
    'max_page_size' => (int) env('NOTEIT_MAX_PAGE_SIZE', 500),

    // Longest window /api/v1/calendar will expand, in days.
    'calendar_max_days' => (int) env('NOTEIT_CALENDAR_MAX_DAYS', 366),

    // Personal access tokens (API clients) older than this many hours are pruned daily.
    'token_retention_hours' => (int) env('NOTEIT_TOKEN_RETENTION_HOURS', 24 * 30),

];
