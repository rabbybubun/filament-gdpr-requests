<?php

namespace Rabbybubun\FilamentGdprRequests\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Rabbybubun\FilamentGdprRequests\Services\SlaReminderService;

/**
 * Queued SLA reminders. Dispatch from the scheduler, e.g.:
 *
 *   Schedule::job(new SendGdprSlaReminders)->dailyAt('09:00');
 */
class SendGdprSlaReminders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public bool $force = false) {}

    public function handle(SlaReminderService $service): void
    {
        $service->send(force: $this->force);
    }
}
