<?php

namespace App\Filament\Staff\Resources\CbtTests\Schemas;

use App\Models\CbtTest;
use App\Models\CbtTestEvent;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CbtTestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        // one column: "CBT details" on top, "Questions" below it
        return $schema
            ->columns(1)
            ->components([
                Section::make('CBT details')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('title'),
                        TextEntry::make('course.code')->label('Course'),
                        TextEntry::make('type')->badge()->formatStateUsing(fn (string $state): string => $state === 'exam' ? 'Exam' : 'Test / CA'),
                        TextEntry::make('academicSession.name')->label('Session'),
                        TextEntry::make('createdBy.name')->label('Written by'),
                        TextEntry::make('status')->badge()->formatStateUsing(fn (string $state): string => str($state)->replace('_', ' ')->ucfirst()->toString()),
                        TextEntry::make('duration_minutes')->label('Duration (minutes)'),
                        TextEntry::make('max_score')->label('Counts out of')->placeholder('Total marks of the questions'),
                        TextEntry::make('violation_limit')
                            ->label('Times a student may leave the page')
                            ->state(fn (CbtTest $record): int => $record->effectiveViolationLimit()),
                        TextEntry::make('reopen_count')
                            ->label('Times reopened')
                            ->badge()
                            ->color('warning')
                            ->visible(fn ($state): bool => (int) $state > 0),
                        TextEntry::make('pin')
                            ->label('Current PIN')
                            ->placeholder('Not generated yet')
                            ->visible(fn (CbtTest $record): bool => $record->status !== CbtTest::DRAFT && ! $record->isDataPurged()),
                        TextEntry::make('cleanup_status')
                            ->label('Temporary data')
                            ->state(fn (CbtTest $record): string => match (true) {
                                $record->isDataPurged() => 'Deleted - see the exam report',
                                $record->status === CbtTest::CLOSED && $record->report_path === null => 'Cleanup pending (report generation failed) - use "Finish closing"',
                                $record->status === CbtTest::CLOSED => 'Report saved, cleanup pending',
                                default => 'Kept while the CBT is open',
                            })
                            ->visible(fn (CbtTest $record): bool => $record->status !== CbtTest::DRAFT)
                            ->color(fn (CbtTest $record): string => $record->status === CbtTest::CLOSED && ! $record->isDataPurged() ? 'danger' : 'gray'),
                        TextEntry::make('review_note')->label('Reviewer note')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('History')
                    ->description('Every step in this CBT\'s life, who did it, and when.')
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('events')
                            ->hiddenLabel()
                            ->schema([
                                TextEntry::make('event')->label('What happened')->state(fn (CbtTestEvent $record): string => $record->label())->weight('bold'),
                                TextEntry::make('created_at')->label('When')->dateTime('j M Y, H:i'),
                                TextEntry::make('user.name')->label('By')->placeholder('System'),
                                TextEntry::make('from_status')
                                    ->label('Status')
                                    ->state(fn (CbtTestEvent $record): string => $record->from_status === $record->to_status ? (string) $record->to_status : trim(($record->from_status ?? '—').' → '.($record->to_status ?? '—')))
                                    ->formatStateUsing(fn (string $state): string => str($state)->replace('_', ' ')->toString()),
                                TextEntry::make('note')->placeholder('—')->columnSpanFull(),
                            ])
                            ->columns(4),
                    ]),
                Section::make('Questions')
                    ->columnSpanFull()
                    ->visible(fn (CbtTest $record): bool => ! $record->isDataPurged())
                    ->schema([
                        RepeatableEntry::make('questions')
                            ->hiddenLabel()
                            ->schema([
                                TextEntry::make('question_text')->label('Question'),
                                TextEntry::make('type')->badge()->formatStateUsing(fn (string $state): string => $state === 'true_false' ? 'True / False' : 'Multiple choice'),
                                TextEntry::make('marks'),
                                RepeatableEntry::make('options')
                                    ->schema([
                                        TextEntry::make('option_text')->label('Option'),
                                        IconEntry::make('is_correct')->label('Correct')->boolean(),
                                    ])
                                    ->columns(2)
                                    ->columnSpanFull(),
                            ])
                            ->columns(3),
                    ]),
                Section::make('Questions')
                    ->columnSpanFull()
                    ->visible(fn (CbtTest $record): bool => $record->isDataPurged())
                    ->schema([
                        TextEntry::make('report_note')
                            ->hiddenLabel()
                            ->state('This CBT\'s questions and student answers were deleted after it closed. Download the exam report for the full record.'),
                    ]),
            ]);
    }
}
