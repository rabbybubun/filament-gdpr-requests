<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource\Pages;
use Rabbybubun\FilamentGdprRequests\Models\GdprConsent;
use Rabbybubun\FilamentGdprRequests\Support\ConsentState;
use Rabbybubun\FilamentGdprRequests\Support\TenantResolver;

/**
 * Filament admin resource for the consent registry.
 * Only loaded when filament/filament is installed.
 */
class GdprConsentResource extends Resource
{
    protected static ?string $model = GdprConsent::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static ?string $navigationLabel = 'Consent Registry';

    protected static ?string $modelLabel = 'consent record';

    public static function getNavigationGroup(): ?string
    {
        return config('filament-gdpr-requests.filament.navigation_group', 'Privacy');
    }

    public static function getNavigationSort(): ?int
    {
        return (int) config('filament-gdpr-requests.filament.consent_navigation_sort', 91);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        // Tenant scoping: Filament panel tenant / TenantContext / resolver.
        if (($tenantId = TenantResolver::currentId()) !== null
            && (bool) config('filament-gdpr-requests.tenancy.enabled', false)) {
            $query->where('tenant_id', (string) $tenantId);
        }

        return $query;
    }

    /** @return array<string, string> */
    public static function consentTypeOptions(): array
    {
        return (array) config('filament-gdpr-requests.consent.types', ConsentState::TYPES);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Consent record')
                ->schema([
                    Forms\Components\TextInput::make('email')->email()->required()->maxLength(255),
                    Forms\Components\Select::make('consent_type')
                        ->label('Consent type')
                        ->options(static::consentTypeOptions())
                        ->searchable()
                        ->required(),
                    Forms\Components\TextInput::make('version')
                        ->label('Policy version')
                        ->placeholder('2026-01')
                        ->maxLength(255),
                    Forms\Components\Select::make('status')
                        ->options([
                            GdprConsent::STATUS_GRANTED => 'Granted',
                            GdprConsent::STATUS_WITHDRAWN => 'Withdrawn',
                        ])
                        ->default(GdprConsent::STATUS_GRANTED)
                        ->required(),
                    Forms\Components\TextInput::make('tenant_id')->label('Tenant ID')->maxLength(255),
                    Forms\Components\DateTimePicker::make('granted_at'),
                    Forms\Components\DateTimePicker::make('withdrawn_at'),
                    Forms\Components\TextInput::make('ip_address')->label('IP address')->maxLength(45),
                    Forms\Components\Textarea::make('user_agent')->columnSpanFull(),
                    Forms\Components\KeyValue::make('proof')
                        ->label('Proof (source, url, form, wording_hash…)')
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
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('consent_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::consentTypeOptions()[$state] ?? $state),
                Tables\Columns\TextColumn::make('version')->label('Version')->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === GdprConsent::STATUS_GRANTED ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('granted_at')->dateTime()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('withdrawn_at')->dateTime()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('tenant_id')->label('Tenant')->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('consent_type')->label('Type')->options(static::consentTypeOptions()),
                Tables\Filters\SelectFilter::make('status')->options([
                    GdprConsent::STATUS_GRANTED => 'Granted',
                    GdprConsent::STATUS_WITHDRAWN => 'Withdrawn',
                ]),
            ])
            ->actions([
                Tables\Actions\Action::make('withdraw_consent')
                    ->label('Withdraw')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Withdraw this consent?')
                    ->modalDescription('The record stays in the registry as proof; its status becomes withdrawn.')
                    ->visible(fn (GdprConsent $record): bool => $record->isGranted())
                    ->action(function (GdprConsent $record): void {
                        $record->markWithdrawn(static::actor());
                        Notification::make()->title('Consent withdrawn')->success()->send();
                    }),
                Tables\Actions\Action::make('grant_consent')
                    ->label('Grant')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (GdprConsent $record): bool => $record->isWithdrawn())
                    ->action(function (GdprConsent $record): void {
                        $record->markGranted(static::actor());
                        Notification::make()->title('Consent granted')->success()->send();
                    }),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function actor(): ?string
    {
        $user = auth()->user();

        return $user ? (string) ($user->email ?? $user->getAuthIdentifier()) : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGdprConsents::route('/'),
            'create' => Pages\CreateGdprConsent::route('/create'),
            'edit' => Pages\EditGdprConsent::route('/{record}/edit'),
        ];
    }
}
