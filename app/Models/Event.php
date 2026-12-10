<?php

namespace App\Models;

use App\Models\Concerns\SearchesText;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    use HasFactory;
    use SearchesText;

    public const RECURRENCES = ['none', 'daily', 'weekly', 'monthly'];

    /** The colours an event can be shown in (the app's palette). */
    public const COLORS = ['blue', 'purple', 'green', 'orange', 'pink', 'teal', 'brown', 'red'];

    /** Reminder choices: minutes before the start (0 = when it starts; 1440 = a day before). */
    public const REMINDERS = [0, 5, 10, 15, 30, 60, 120, 1440];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'recurrence_until' => 'date',
            'recurrence_interval' => 'integer',
            'all_day' => 'boolean',
            'reminder_minutes' => 'integer',
        ];
    }

    /** Free-text search (scopeSearch) looks at the title and the description. */
    protected function searchColumns(): array
    {
        return ['title', 'description', 'location'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRecurring(): bool
    {
        return $this->recurrence !== 'none';
    }
}
