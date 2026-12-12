<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource\Pages;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Services\GdprAnonymizer;
use Rabbybubun\FilamentGdprRequests\Services\GdprEraser;
use Rabbybubun\FilamentGdprRequests\Services\GdprExporter;
use Rabbybubun\FilamentGdprRequests\Support\TenantResolver;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Filament admin resource for GDPR requests.
 *
 * Only loaded when filament/filament is installed — see
 * GdprRequests::resourceClass() and the service provider's class_exists
 * guard. The core package works without Filament.
 */
class GdprRequestResource extends Resource
{
    protected static ?string $model = GdprRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationLabel = 'GDPR Requests';

    protected static ?string $modelLabel = 'GDPR request';

    public static function getNavigationGroup(): ?string
    {
        return config('filament-gdpr-requests.filament.navigation_group', 'Privacy');
    }

    public static function getNavigationSort(): ?int
    {
        return (int) config('filament-gdpr-requests.filament.navigation_sort', 90);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (($tenantId = TenantResolver::currentId()) !== null
            && (bool) config('filament-gdpr-requests.tenancy.enabled', false)) {
            $query->where('tenant_id', (string) $tenantId);
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $overdue = static::getEloquentQuery()->overdue()->count();

        return $overdue > 0 ? (string) $overdue : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Request')
                ->schema([
                    Forms\Components\Select::make('type')
                        ->options([
                            GdprRequest::TYPE_EXPORT => 'Data export',
                            GdprRequest::TYPE_ERASURE => 'Erasure (right to be forgotten)',
                            GdprRequest::TYPE_ANONYMIZATION => 'Anonymization',
                        ])
                        ->required(),
                    Forms\Components\TextInput::make('email')
                        ->email()
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('tenant_id')
                        ->label('Tenant ID')
                        ->maxLength(255)
                        ->helperText('Leave empty for non-tenant requests.'),
                    Forms\Components\Select::make('status')
                        ->options([
                            GdprRequest::STATUS_PENDING => 'Pending',
                            GdprRequest::STATUS_IN_PROGRESS => 'In progress',
                            GdprRequest::STATUS_COMPLETED => 'Completed',
                            GdprRequest::STATUS_REJECTED => 'Rejected',
                            GdprRequest::STATUS_FAILED => 'Failed',
                        ])
                        ->default(GdprRequest::STATUS_PENDING)
                        ->required(),
                    Forms\Components\DateTimePicker::make('deadline_at')
                        ->helperText('Defaults to the configured deadline (30 days) when left empty.'),
                    Forms\Components\Textarea::make('notes')
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        GdprRequest::TYPE_ERASURE => 'danger',
                        GdprRequest::TYPE_ANONYMIZATION => 'warning',
                        default => 'info',
                    }),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('tenant_id')->label('Tenant')->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        GdprRequest::STATUS_COMPLETED => 'success',
                        GdprRequest::STATUS_REJECTED, GdprRequest::STATUS_FAILED => 'danger',
                        GdprRequest::STATUS_IN_PROGRESS => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('deadline_at')
                    ->dateTime()
                    ->sortable()
                    ->color(fn (GdprRequest $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (GdprRequest $record): ?string => $record->isOverdue()
                        ? 'Overdue'
                        : ($record->daysRemaining() !== null ? $record->daysRemaining().' day(s) left' : null)),
                Tables\Columns\TextColumn::make('requested_at')->dateTime()->toggleable(),
                Tables\Columns\TextColumn::make('completed_at')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('deadline_at')
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        GdprRequest::TYPE_EXPORT => 'Data export',
                        GdprRequest::TYPE_ERASURE => 'Erasure',
                        GdprRequest::TYPE_ANONYMIZATION => 'Anonymization',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        GdprRequest::STATUS_PENDING => 'Pending',
                        GdprRequest::STATUS_IN_PROGRESS => 'In progress',
                        GdprRequest::STATUS_COMPLETED => 'Completed',
                        GdprRequest::STATUS_REJECTED => 'Rejected',
                        GdprRequest::STATUS_FAILED => 'Failed',
                    ]),
                Tables\Filters\Filter::make('overdue')
                    ->label('Overdue only')
                    ->query(fn (Builder $query): Builder => $query->overdue()),
                Tables\Filters\Filter::make('due_soon')
                    ->label('Due soon')
                    ->query(fn (Builder $query): Builder => $query->dueSoon()),
            ])
            ->actions([
                static::exportAction(),
                static::erasureAction(),
                static::anonymizeAction(),
                Tables\Actions\Action::make('mark_in_progress')
                    ->label('Start')
                    ->icon('heroicon-o-play')
                    ->visible(fn (GdprRequest $record): bool => $record->status === GdprRequest::STATUS_PENDING)
                    ->action(fn (GdprRequest $record) => $record->markInProgress(static::actor())),
                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (GdprRequest $record): bool => $record->canTransitionTo(GdprRequest::STATUS_REJECTED)
                        && $record->status !== GdprRequest::STATUS_REJECTED)
                    ->action(fn (GdprRequest $record) => $record->markRejected(static::actor())),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Generate + download the export, store it, and complete the request. */
    public static function exportAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('export_data')
            ->label('Export data')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('info')
            ->visible(fn (GdprRequest $record): bool => $record->isExport() && $record->isOpen())
            ->form([
                Forms\Components\Select::make('format')
                    ->options(['json' => 'JSON', 'zip' => 'ZIP (one JSON per section)'])
                    ->default(config('filament-gdpr-requests.export.format', 'json'))
                    ->required(),
            ])
            ->action(function (GdprRequest $record, array $data): StreamedResponse {
                $exporter = app(GdprExporter::class);
                // Generate once (callbacks run once), then store + download the same bytes.
                $export = $exporter->generate($record, $data['format'] ?? null);
                $stored = $exporter->store($record, $export['format'], static::actor(), $export);

                Notification::make()
                    ->title('Export generated')
                    ->body('Stored at '.$stored['path'].' and downloaded.')
                    ->success()
                    ->send();

                return response()->streamDownload(
                    fn () => print($export['contents']),
                    $export['filename'],
                    ['Content-Type' => $export['mime']]
                );
            });
    }

    /** Run the configured erasure callback, with confirmation. */
    public static function erasureAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('erase_data')
            ->label('Erase data')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Erase this subject\'s data?')
            ->modalDescription('This runs your configured erasure callback. This cannot be undone.')
            ->visible(fn (GdprRequest $record): bool => $record->isErasure() && $record->isOpen())
            ->action(function (GdprRequest $record): void {
                try {
                    $ok = app(GdprEraser::class)->erase($record, static::actor());

                    Notification::make()
                        ->title($ok ? 'Erasure completed' : 'Erasure failed')
                        ->body($ok ? null : 'The erasure callback returned false. See the audit trail.')
                        ->{$ok ? 'success' : 'danger'}()
                        ->send();
                } catch (Throwable $e) {
                    Notification::make()
                        ->title('Erasure failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    /**
     * Anonymize the subject: confirmation + type-the-email check,
     * then the anonymize callback + scrubbing of package records.
     * Every outcome is written to the audit trail.
     */
    public static function anonymizeAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('anonymize_data')
            ->label('Anonymize')
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Anonymize this subject?')
            ->modalDescription('Runs your anonymize callback, then scrubs the email/IP from this package\'s request and consent records. This cannot be undone.')
            ->form([
                Forms\Components\TextInput::make('confirm_email')
                    ->label('Type the subject email to confirm')
                    ->required()
                    ->rule(fn (GdprRequest $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                        if (strtolower(trim((string) $value)) !== strtolower($record->email)) {
                            $fail('The confirmation email does not match the subject email.');
                        }
                    }),
            ])
            ->visible(fn (GdprRequest $record): bool => $record->isOpen()
                && ($record->isAnonymization() || $record->isErasure()))
            ->action(function (GdprRequest $record): void {
                try {
                    $ok = app(GdprAnonymizer::class)->anonymize($record, static::actor());

                    Notification::make()
                        ->title($ok ? 'Anonymization completed' : 'Anonymization failed')
                        ->body($ok ? 'Subject data anonymized; see the audit trail.' : 'The anonymize callback returned false. See the audit trail.')
                        ->{$ok ? 'success' : 'danger'}()
                        ->send();
                } catch (Throwable $e) {
                    Notification::make()
                        ->title('Anonymization failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    protected static function actor(): ?string
    {
        $user = auth()->user();

        return $user ? (string) ($user->email ?? $user->getAuthIdentifier()) : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGdprRequests::route('/'),
            'create' => Pages\CreateGdprRequest::route('/create'),
            'edit' => Pages\EditGdprRequest::route('/{record}/edit'),
        ];
    }
}
