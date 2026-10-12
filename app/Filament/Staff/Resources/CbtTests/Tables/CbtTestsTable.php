<?php

namespace App\Filament\Staff\Resources\CbtTests\Tables;

use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Models\CbtTest;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CbtTestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount('questions')->withSum('questions', 'marks'))
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('course.code')->label('Course')->searchable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === CbtTest::TYPE_EXAM ? 'Exam' : 'Test / CA'),
                TextColumn::make('questions_count')->label('Questions'),
                TextColumn::make('questions_sum_marks')->label('Total marks')->default(0),
                TextColumn::make('createdBy.name')->label('Written by'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        CbtTest::LIVE => 'success',
                        CbtTest::CLOSED => 'gray',
                        default => 'info',
                    })
                    ->formatStateUsing(fn (string $state): string => str($state)->replace('_', ' ')->ucfirst()->toString()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        CbtTest::DRAFT => 'Draft',
                        CbtTest::LIVE => 'Live',
                        CbtTest::CLOSED => 'Closed',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                CbtTestActions::importQuestions()->color('primary'),
                CbtTestActions::publish(),
                ActionGroup::make([
                    CbtTestActions::managePin(),
                    CbtTestActions::close(),
                    CbtTestActions::retryCleanup(),
                    CbtTestActions::reopen(),
                    CbtTestActions::reschedule(),
                    CbtTestActions::downloadScores('pdf'),
                    CbtTestActions::downloadScores('xlsx'),
                    CbtTestActions::downloadReport(),
                    DeleteAction::make(),
                ]),
            ]);
    }
}
