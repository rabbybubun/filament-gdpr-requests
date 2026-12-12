<?php

namespace Rabbybubun\FilamentGdprRequests\Console\Commands;

use Illuminate\Console\Command;
use Rabbybubun\FilamentGdprRequests\Services\SlaReminderService;

/**
 * Send SLA reminders for overdue / due-soon GDPR requests.
 *
 * Schedule it daily, e.g. in routes/console.php:
 *   Schedule::command('gdpr:send-sla-reminders')->dailyAt('09:00');
 */
class SendSlaRemindersCommand extends Command
{
    protected $signature = 'gdpr:send-sla-reminders
        {--dry-run : List reminders that would be sent, without sending}
        {--force : Send even if this level was already reminded}';

    protected $description = 'Send SLA reminders for overdue and due-soon GDPR requests';

    public function handle(SlaReminderService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $service->send(dryRun: $dryRun, force: (bool) $this->option('force'));

        if ($result['reminders'] === []) {
            $this->info('No SLA reminders due. ✅');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Level', 'Email'],
            array_map(fn (array $r) => [$r['id'], $r['level'], $r['email']], $result['reminders'])
        );

        if ($dryRun) {
            $this->info('Dry run: '.count($result['reminders']).' reminder(s) would be sent.');
        } elseif ($result['skipped_no_recipients'] > 0) {
            $this->warn('No recipients configured (filament-gdpr-requests.sla.notify_emails) — '
                .$result['skipped_no_recipients'].' reminder(s) not sent.');
        } else {
            $this->info("Sent {$result['sent']} SLA reminder(s).");
        }

        return self::SUCCESS;
    }
}
