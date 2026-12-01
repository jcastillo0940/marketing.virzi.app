<?php

namespace App\Jobs;

use App\Domain\Automations\AutomationEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessAutomationExecution implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $executionId)
    {
        $this->onQueue('campaigns');
    }

    public function handle(AutomationEngine $automations): void
    {
        $automations->process($this->executionId);
    }
}
