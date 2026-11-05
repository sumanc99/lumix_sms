<?php

namespace App\Filament\Resources\ResultPolicies\Tables;

use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ResultPoliciesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('versions'))
            ->defaultSort('scope_key')
            ->columns([
                TextColumn::make('scope_key')
                    ->label('Applies to')
                    ->formatStateUsing(fn (ResultPolicy $record): string => $record->scopeLabel()),
                TextColumn::make('in_force')
                    ->label('Active versions')
                    ->state(fn (ResultPolicy $record): string => $record->versions
                        ->where('status', ResultPolicyVersion::ACTIVE)
                        ->sortByDesc('effective_from_year')
                        ->map(fn (ResultPolicyVersion $version): string => "v{$version->version_number} from {$version->effective_from_academic_year}")
                        ->implode('; ') ?: 'None yet'),
                TextColumn::make('drafts')
                    ->label('Drafts')
                    ->state(fn (ResultPolicy $record): int => $record->versions->where('status', ResultPolicyVersion::DRAFT)->count()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
