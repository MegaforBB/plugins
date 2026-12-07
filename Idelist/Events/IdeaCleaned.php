<?php

declare(strict_types=1);

namespace Plugins\Idelist\Events;

use Plugins\Idelist\Models\Idea;
use Symfony\Contracts\EventDispatcher\Event;

class IdeaCleaned extends Event
{
    public const NAME = 'idelist.idea_cleaned';

    public function __construct(public Idea $idea)
    {
    }
}
