<?php

namespace App\Observers;

use App\Domain\Teams\TeamLogoStorage;
use App\Models\Team;

class TeamObserver
{
    public function __construct(private TeamLogoStorage $logos) {}

    /**
     * Clear the badge file once the row is gone, so deleting a team never
     * strands its upload on disk. Lives on the observer rather than the
     * controller so a cascade or a console delete is covered too.
     */
    public function deleted(Team $team): void
    {
        $this->logos->discard($team->logo);
    }
}
