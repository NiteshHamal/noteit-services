<?php

namespace App\Providers;

use App\Contracts\Repositories\EventRepositoryInterface;
use App\Contracts\Repositories\NoteRepositoryInterface;
use App\Contracts\Repositories\TodoRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Repositories\Eloquent\EventRepository;
use App\Repositories\Eloquent\NoteRepository;
use App\Repositories\Eloquent\TodoRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Binds each repository contract to its implementation. This is the only place that knows
 * the repositories are Eloquent.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        UserRepositoryInterface::class => UserRepository::class,
        NoteRepositoryInterface::class => NoteRepository::class,
        TodoRepositoryInterface::class => TodoRepository::class,
        EventRepositoryInterface::class => EventRepository::class,
    ];
}
