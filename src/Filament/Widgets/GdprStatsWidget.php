<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Support\TenantResolver;

/**
 * Dashboard widget: open / overdue / due-soon counts, completed in
 * the last 30 days, and the most recent requests. Tenant-scoped when
 * tenancy is enabled and a tenant is resolved.
 */
class GdprStatsWidget extends Widget
{
    protected static string $view = 'filament-gdpr-requests::widgets.gdpr-stats';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 90;

    /** @return array{open: int, overdue: int, due_soon: int, completed_30d: int} */
    public function getStats(): array
    {
        return [
            'open' => $this->scoped(GdprRequest::open())->count(),
            'overdue' => $this->scoped(GdprRequest::overdue())->count(),
            'due_soon' => $this->scoped(GdprRequest::dueSoon())->count(),
            'completed_30d' => $this->scoped(GdprRequest::completed()
                ->where('completed_at', '>=', now()->subDays(30)))->count(),
        ];
    }

    /** @return Collection<int, GdprRequest> */
    public function getRecentRequests(int $limit = 5): Collection
    {
        return $this->scoped(GdprRequest::query())
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    protected function scoped($query)
    {
        if (($tenantId = TenantResolver::currentId()) !== null
            && (bool) config('filament-gdpr-requests.tenancy.enabled', false)) {
            $query->where('tenant_id', (string) $tenantId);
        }

        return $query;
    }
}
