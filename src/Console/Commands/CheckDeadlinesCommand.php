<?php

namespace Rabbybubun\FilamentGdprRequests\Console\Commands;

use Illuminate\Console\Command;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;

/**
 * Report overdue and due-soon GDPR requests.
 *
 * Schedule it daily, e.g. in routes/console.php:
 *   Schedule::command('gdpr:check-deadlines --fail-on-overdue')->daily();
 */
class CheckDeadlinesCommand extends Command
{
    protected $signature = 'gdpr:check-deadlines
        {--days= : "Due soon" window in days (default: config due_soon_days)}
        {--fail-on-overdue : Exit with a failure code when overdue requests exist}';

    protected $description = 'List overdue and due-soon GDPR export/erasure requests';

    public function handle(): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('filament-gdpr-requests.due_soon_days', 7);

        $overdue = GdprRequest::overdue()->orderBy('deadline_at')->get();
        $dueSoon = GdprRequest::dueSoon($days)->orderBy('deadline_at')->get();

        $this->info("GDPR requests: {$overdue->count()} overdue, {$dueSoon->count()} due within {$days} day(s).");

        if ($overdue->isNotEmpty()) {
            $this->error('Overdue:');
            $this->table(
                ['ID', 'Type', 'Email', 'Tenant', 'Status', 'Deadline', 'Days overdue'],
                $overdue->map(fn (GdprRequest $r) => [
                    $r->id,
                    $r->type,
                    $r->email,
                    $r->tenant_id ?? '-',
                    $r->status,
                    $r->deadline_at?->toDateString(),
                    abs((int) $r->daysRemaining()),
                ])->all()
            );
        }

        if ($dueSoon->isNotEmpty()) {
            $this->warn("Due within {$days} day(s):");
            $this->table(
                ['ID', 'Type', 'Email', 'Tenant', 'Status', 'Deadline', 'Days left'],
                $dueSoon->map(fn (GdprRequest $r) => [
                    $r->id,
                    $r->type,
                    $r->email,
                    $r->tenant_id ?? '-',
                    $r->status,
                    $r->deadline_at?->toDateString(),
                    $r->daysRemaining(),
                ])->all()
            );
        }

        if ($overdue->isEmpty() && $dueSoon->isEmpty()) {
            $this->info('Nothing overdue or due soon. ✅');
        }

        return ($this->option('fail-on-overdue') && $overdue->isNotEmpty())
            ? self::FAILURE
            : self::SUCCESS;
    }
}
