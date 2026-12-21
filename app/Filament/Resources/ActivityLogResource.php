<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Models\ActivityLog;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';
    protected static ?string $navigationLabel = 'Security & Audit Logs';
    protected static ?string $navigationGroup = 'System & Support';
    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Audit Trail Record')
                    ->schema([
                        Forms\Components\DateTimePicker::make('created_at')
                            ->label('Timestamp')
                            ->disabled(),

                        Forms\Components\Select::make('user_id')
                            ->label('User / Operator')
                            ->relationship('user', 'name')
                            ->disabled(),

                        Forms\Components\Select::make('business_id')
                            ->label('Associated Business')
                            ->relationship('business', 'name')
                            ->disabled(),

                        Forms\Components\TextInput::make('action')
                            ->label('Action Type')
                            ->disabled(),

                        Forms\Components\TextInput::make('ip_address')
                            ->label('Public IP Address')
                            ->disabled(),

                        Forms\Components\Textarea::make('description')
                            ->label('Event Description')
                            ->rows(3)
                            ->columnSpanFull()
                            ->disabled(),

                        Forms\Components\KeyValue::make('properties')
                            ->label('Context Properties & Request Metadata')
                            ->columnSpanFull()
                            ->disabled(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Timestamp')
                    ->dateTime('d M Y, H:i:s')
                    ->sortable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Actor')
                    ->searchable()
                    ->placeholder('System / Guest')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('business.name')
                    ->label('Business')
                    ->placeholder('N/A'),

                Tables\Columns\TextColumn::make('action')
                    ->label('Event Action')
                    ->badge()
                    ->color(fn (string $state): string => match (strtolower($state)) {
                        'login', 'login_2fa', 'logout', 'auth' => 'info',
                        'fbr_submission', 'sandbox_scenario_run', 'user_activated', 'business_approved', 'two_factor_enabled' => 'success',
                        'user_created', 'invoice_created', 'business_profile_updated', 'account_security_updated', 'email_notifications_updated', 'brand_logo_updated' => 'primary',
                        'warning', 'invoice_limit_updated', 'two_factor_disabled' => 'warning',
                        'error', 'suspension', 'user_suspended', 'failed', 'sandbox_scenario_failed' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('description')
                    ->label('Description')
                    ->searchable()
                    ->limit(45),

                Tables\Columns\TextColumn::make('ip_address')
                    ->label('Public IP Address')
                    ->badge()
                    ->color('gray')
                    ->fontFamily('mono')
                    ->searchable()
                    ->copyable()
                    ->placeholder('127.0.0.1'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('action')
                    ->options([
                        'login' => 'User Login',
                        'logout' => 'User Logout',
                        'business_profile_updated' => 'Business Profile Updated',
                        'account_security_updated' => 'Account & Security Updated',
                        'invoice_created' => 'Invoice Created',
                        'fbr_submission' => 'FBR Submission',
                        'sandbox_scenario_run' => 'Sandbox Scenario Passed',
                        'invoice_limit_updated' => 'Monthly Quota Updated',
                        'brand_logo_updated' => 'Brand Logo Updated',
                        'user_activated' => 'User Activated',
                        'user_suspended' => 'User Suspended',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivityLogs::route('/'),
            'view' => Pages\ViewActivityLog::route('/{record}'),
        ];
    }
}

