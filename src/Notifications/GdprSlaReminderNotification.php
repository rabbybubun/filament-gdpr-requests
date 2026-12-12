<?php

namespace Rabbybubun\FilamentGdprRequests\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;

/**
 * SLA reminder for one GDPR request approaching (or past) its deadline.
 * Sent on-demand to the addresses in config `sla.notify_emails`, or to
 * any notifiable you pass to SlaReminderService.
 */
class GdprSlaReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public GdprRequest $request,
        public string $level, // overdue | due_1d | due_3d | due_7d
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return (array) config('filament-gdpr-requests.sla.channels', ['mail']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $overdue = $this->level === 'overdue';
        $days = $this->request->daysRemaining();

        return (new MailMessage)
            ->subject(($overdue ? '🚨 Overdue' : '⏰ Due soon')
                .": GDPR {$this->request->type} request #{$this->request->id}")
            ->line("GDPR {$this->request->type} request #{$this->request->id} for {$this->request->email} "
                .($overdue
                    ? 'is '.abs((int) $days).' day(s) overdue.'
                    : 'is due in '.max(0, (int) $days).' day(s).'))
            ->line('Status: '.$this->request->status)
            ->line('Deadline: '.($this->request->deadline_at?->toDayDateTimeString() ?? '—'))
            ->when($this->request->tenant_id !== null, fn (MailMessage $mail) => $mail->line('Tenant: '.$this->request->tenant_id))
            ->line('Please fulfil or update this request before the Article 12 deadline.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'request_id' => $this->request->id,
            'type' => $this->request->type,
            'email' => $this->request->email,
            'tenant_id' => $this->request->tenant_id,
            'level' => $this->level,
            'deadline_at' => $this->request->deadline_at?->toIso8601String(),
            'days_remaining' => $this->request->daysRemaining(),
        ];
    }
}
