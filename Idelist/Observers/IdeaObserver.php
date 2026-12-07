<?php

declare(strict_types=1);

namespace Plugins\Idelist\Observers;

use Plugins\Idelist\Events\IdeaCleaned;
use Plugins\Idelist\Events\IdeaCreated;
use Plugins\Idelist\Models\Idea;

class IdeaObserver
{
    public function created(Idea $idea): void
    {
        app()?->event()->dispatch(new IdeaCreated($idea), IdeaCreated::NAME);
    }

    public function updated(Idea $idea): void
    {
        if ($idea->isDirty('status')) {
            app()?->cache()->delete('idelist.enabled');
            app()?->cache()->delete('idelist.counts');
        }
    }

    public function deleted(Idea $idea): void
    {
        app()?->event()->dispatch(new IdeaCleaned($idea), IdeaCleaned::NAME);
    }
}
