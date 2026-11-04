<?php

namespace App\Filament\Resources\PromotionRuleSets\Tables;

use App\Actions\Results\PromotionRuleSetTemplates;
use App\Models\PromotionRule;
use App\Models\PromotionRuleSet;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PromotionRuleSetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['rules', 'confirmer']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->description(fn (PromotionRuleSet $record): ?string => $record->template_key ? 'From template: '.(PromotionRuleSetTemplates::options()[$record->template_key] ?? $record->template_key) : null),
                TextColumn::make('rules')
                    ->label('Outcomes, in order')
                    ->state(fn (PromotionRuleSet $record): string => $record->rules->map(fn (PromotionRule $rule): string => PromotionRule::OUTCOMES[$rule->outcome] ?? $rule->outcome)->implode(' → ')),
                TextColumn::make('confirmed_at')
                    ->label('Rules')
                    ->badge()
                    ->state(fn (PromotionRuleSet $record): string => $record->isConfirmed() ? 'Confirmed' : 'Not confirmed')
                    ->color(fn (string $state): string => $state === 'Confirmed' ? 'success' : 'warning')
                    ->tooltip(fn (PromotionRuleSet $record): ?string => $record->isConfirmed() ? 'By '.($record->confirmer?->name ?? 'a former user').' on '.$record->confirmed_at->format('j M Y') : null),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
