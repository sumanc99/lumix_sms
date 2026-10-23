<?php

namespace App\Filament\Staff\Resources\CbtTests\RelationManagers;

use App\Models\CbtAccessCode;
use App\Models\CbtTest;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Who has an access code for this CBT and what state it is in. Generating
 * the codes themselves happens in bulk from the CBT's own "Generate access
 * codes" action (it produces the printable sheet); this list is for
 * exceptions once that sheet is out in the hall - a lost or compromised
 * code needs revoking or regenerating for just that one student.
 */
class AccessCodesRelationManager extends RelationManager
{
    protected static string $relationship = 'accessCodes';

    protected static ?string $title = 'Access Codes';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->status === CbtTest::LIVE;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('student')->orderBy('id'))
            ->emptyStateHeading('No access codes generated yet')
            ->emptyStateDescription('Use "Generate access codes" on this CBT to issue one to every eligible student.')
            ->columns([
                TextColumn::make('student.name')->label('Student')->searchable(),
                TextColumn::make('student.matric_number')->label('Matric number')->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        CbtAccessCode::ISSUED => 'info',
                        CbtAccessCode::ACTIVATED => 'warning',
                        CbtAccessCode::USED => 'success',
                        CbtAccessCode::REVOKED => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
                TextColumn::make('issued_at')->dateTime('j M Y, H:i')->placeholder('—'),
                TextColumn::make('activated_at')->label('Started with it')->dateTime('j M Y, H:i')->placeholder('—'),
                TextColumn::make('fail_count')->label('Wrong entries')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('regenerateCode')
                    ->label('Regenerate')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Gives this student a brand new code; their old one stops working immediately. Only available before the student has started with it.')
                    ->visible(fn (CbtAccessCode $record): bool => in_array($record->status, [CbtAccessCode::ISSUED, CbtAccessCode::REVOKED], true)
                        && auth()->user()->can('manageAccessCodes', $record->cbtTest))
                    ->action(function (CbtAccessCode $record): void {
                        try {
                            $plaintext = $record->regenerate();
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->persistent()->title('This could not be done')->body($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->persistent()
                            ->title('New code generated')
                            ->body("{$record->student->name}'s new code: {$plaintext}")
                            ->send();
                    }),
                Action::make('revokeCode')
                    ->label('Revoke')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Invalidates this code before it has been used. The student will need a new one (regenerate it here) to start.')
                    ->schema([
                        Textarea::make('reason')->label('Why is it being revoked?')->required()->maxLength(1000),
                    ])
                    ->visible(fn (CbtAccessCode $record): bool => $record->status === CbtAccessCode::ISSUED
                        && auth()->user()->can('manageAccessCodes', $record->cbtTest))
                    ->action(function (CbtAccessCode $record, array $data): void {
                        try {
                            $record->revoke(auth()->user(), $data['reason']);
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->persistent()->title('This could not be done')->body($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->title('Code revoked')->success()->send();
                    }),
            ]);
    }
}
