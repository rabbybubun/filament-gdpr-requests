<?php

namespace Rabbybubun\FilamentGdprRequests\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Notifications\GdprSlaReminderNotification;
use Rabbybubun\FilamentGdprRequests\Support\SlaReminderPolicy;

/**
 * Finds open requests at an SLA reminder level (overdue / due in
 * 7, 3, 1 days by default) and notifies the configured recipients.
 * Each request remembers its last reminder in metadata, so running
 * the command/job hourly never spams: one reminder per level, with
 * overdue repeating on the configured cadence.
 */
class SlaReminderService
{
    /**
     * Requests that should be reminded right now.
     *
     * @return Collection<int, array{request: GdprRequest, level: string}>
     */
    public function dueReminders(bool $force = false): Collection
    {
        $reminderDays = (array) config('filament-gdpr-requests.sla.reminder_days', [7, 3, 1]);
        $repeatOverdueDays = (int) config('filament-gdpr-requests.sla.repeat_overdue_days', 1);
        $maxWindow = max(array_merge([0], array_map('intval', $reminderDays)));

        return GdprRequest::open()
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<=', now()->addDays($maxWindow))
            ->orderBy('deadline_at')
            ->get()
            ->map(function (GdprRequest $request) use ($reminderDays, $repeatOverdueDays, $force) {
                $level = SlaReminderPolicy::levelFor(
                    $request->deadline_at, now(), $reminderDays, $request->isOpen()
                );

                if ($level === null) {
                    return null;
                }

                $last = $request->metadata['sla_last_reminder'] ?? null;
                if (! $force && ! SlaReminderPolicy::shouldRemind($level, $last, now(), $repeatOverdueDays)) {
                    return null;
                }

                return ['request' => $request, 'level' => $level];
            })
            ->filter()
            ->values();
    }

    /**
     * Send reminders (or only report them with $dryRun).
     *
     * @return array{sent: int, skipped_no_recipients: int, reminders: list<array{id: int, level: string, email: string}>}
     */
    public function send(bool $dryRun = false, bool $force = false): array
    {
        $recipients = array_values(array_filter(
            (array) config('filament-gdpr-requests.sla.notify_emails', [])
        ));

        $sent = 0;
        $skipped = 0;
        $summary = [];

        foreach ($this->dueReminders($force) as $item) {
            /** @var GdprRequest $request */
            $request = $item['request'];
            $summary[] = ['id' => $request->id, 'level' => $item['level'], 'email' => $request->email];

            if ($dryRun) {
                continue;
            }

            if ($recipients === []) {
                $skipped++;
                continue;
            }

            Notification::route('mail', $recipients)
                ->notify(new GdprSlaReminderNotification($request, $item['level']));

            $metadata = (array) $request->metadata;
            $metadata['sla_last_reminder'] = ['level' => $item['level'], 'at' => now()->toIso8601String()];
            $request->metadata = $metadata;
            $request->save();
            $request->recordAudit('sla_reminder_sent', ['level' => $item['level']]);
            $sent++;
        }

        return ['sent' => $sent, 'skipped_no_recipients' => $skipped, 'reminders' => $summary];
    }
}
