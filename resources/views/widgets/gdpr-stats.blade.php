<x-filament-widgets::widget>
    <x-filament::section heading="GDPR requests" description="Data export, erasure and anonymization — Article 12 deadlines">
        @php($stats = $this->getStats())
        @php($recent = $this->getRecentRequests())

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(140px,100%),1fr));gap:1rem;">
            <div style="border:1px solid rgba(128,128,128,.25);border-radius:.75rem;padding:1rem;min-width:0;">
                <div style="font-size:.8rem;opacity:.7;">Open</div>
                <div style="font-size:1.75rem;font-weight:700;line-height:1.2;">{{ $stats['open'] }}</div>
            </div>
            <div style="border:1px solid rgba(220,38,38,.4);border-radius:.75rem;padding:1rem;min-width:0;">
                <div style="font-size:.8rem;opacity:.7;">🚨 Overdue</div>
                <div style="font-size:1.75rem;font-weight:700;line-height:1.2;color:#dc2626;">{{ $stats['overdue'] }}</div>
            </div>
            <div style="border:1px solid rgba(217,119,6,.4);border-radius:.75rem;padding:1rem;min-width:0;">
                <div style="font-size:.8rem;opacity:.7;">⏰ Due soon</div>
                <div style="font-size:1.75rem;font-weight:700;line-height:1.2;color:#d97706;">{{ $stats['due_soon'] }}</div>
            </div>
            <div style="border:1px solid rgba(22,163,74,.4);border-radius:.75rem;padding:1rem;min-width:0;">
                <div style="font-size:.8rem;opacity:.7;">✅ Completed (30d)</div>
                <div style="font-size:1.75rem;font-weight:700;line-height:1.2;color:#16a34a;">{{ $stats['completed_30d'] }}</div>
            </div>
        </div>

        @if ($recent->isNotEmpty())
            <div style="margin-top:1rem;overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.875rem;min-width:0;">
                    <thead>
                        <tr style="text-align:left;opacity:.7;">
                            <th style="padding:.4rem .5rem;">#</th>
                            <th style="padding:.4rem .5rem;">Type</th>
                            <th style="padding:.4rem .5rem;">Email</th>
                            <th style="padding:.4rem .5rem;">Status</th>
                            <th style="padding:.4rem .5rem;">Deadline</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $request)
                            <tr style="border-top:1px solid rgba(128,128,128,.2);">
                                <td style="padding:.4rem .5rem;">{{ $request->id }}</td>
                                <td style="padding:.4rem .5rem;">{{ $request->type }}</td>
                                <td style="padding:.4rem .5rem;word-break:break-all;">{{ $request->email }}</td>
                                <td style="padding:.4rem .5rem;">{{ $request->status }}</td>
                                <td style="padding:.4rem .5rem;white-space:nowrap;{{ $request->isOverdue() ? 'color:#dc2626;font-weight:600;' : '' }}">
                                    {{ $request->deadline_at?->toDateString() ?? '—' }}
                                    @if ($request->isOverdue()) (overdue) @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p style="margin-top:1rem;opacity:.7;font-size:.875rem;">No GDPR requests yet.</p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
