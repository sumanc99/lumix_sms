<?php

namespace App\Filament\Resources\CourseEquivalenceGroups;

use App\Filament\Resources\CourseEquivalenceGroups\Pages\CreateCourseEquivalenceGroup;
use App\Filament\Resources\CourseEquivalenceGroups\Pages\ListCourseEquivalenceGroups;
use App\Filament\Resources\CourseEquivalenceGroups\Pages\ViewCourseEquivalenceGroup;
use App\Filament\Resources\CourseEquivalenceGroups\Tables\CourseEquivalenceGroupsTable;
use App\Models\Course;
use App\Models\CourseEquivalenceChange;
use App\Models\CourseEquivalenceGroup;
use App\Models\Department;
use BackedEnum;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CourseEquivalenceGroupResource extends Resource
{
    protected static ?string $model = CourseEquivalenceGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|UnitEnum|null $navigationGroup = 'Academic Structure';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Course equivalences';

    protected static ?string $recordTitleAttribute = 'name';

    public static function table(Table $table): Table
    {
        return CourseEquivalenceGroupsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Group')
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        TextEntry::make('programme_type')
                            ->label('Programme')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => Department::PROGRAMME_TYPES[$state] ?? $state)
                            ->color(fn (string $state): string => $state === 'degree' ? 'info' : 'warning'),
                        TextEntry::make('creator.name')->label('Created by')->placeholder('A former user'),
                        TextEntry::make('created_at')->label('Created')->dateTime('j M Y'),
                        TextEntry::make('reason')->label('Why these courses count as the same')->columnSpanFull(),
                    ]),
                Section::make('Courses')
                    ->description('A student who took any of these is treated as having taken the same course: a later one is a repeat of an earlier one.')
                    ->schema([
                        RepeatableEntry::make('courses')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Code'),
                                TableColumn::make('Title'),
                                TableColumn::make('Department'),
                                TableColumn::make('Level'),
                                TableColumn::make('Units'),
                            ])
                            ->schema([
                                TextEntry::make('code')->weight('bold'),
                                TextEntry::make('title'),
                                TextEntry::make('department.name')->placeholder('Faculty elective'),
                                TextEntry::make('level_code')->placeholder('—'),
                                TextEntry::make('credit_units'),
                            ]),
                    ]),
                Section::make('History')
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('changes')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('When'),
                                TableColumn::make('Change'),
                                TableColumn::make('Course'),
                                TableColumn::make('Reason'),
                                TableColumn::make('By'),
                            ])
                            ->schema([
                                TextEntry::make('changed_at')->dateTime('j M Y, H:i'),
                                TextEntry::make('action')
                                    ->badge()
                                    ->formatStateUsing(fn (string $state): string => CourseEquivalenceChange::ACTIONS[$state] ?? $state)
                                    ->color(fn (string $state): string => match ($state) {
                                        'added', 'created' => 'success',
                                        'removed', 'deleted' => 'danger',
                                        default => 'gray',
                                    }),
                                TextEntry::make('course_code')->placeholder(fn ($record): string => $record?->detail ?? '—'),
                                TextEntry::make('reason'),
                                TextEntry::make('changed_by'),
                            ]),
                    ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    /**
     * "GST101 — Use of English (Computer Science)", to tell same-coded
     * courses of different departments apart.
     */
    public static function courseLabel(Course $course): string
    {
        return "{$course->code} — {$course->title} (".($course->department?->name ?? 'faculty elective').')';
    }

    /**
     * The school's courses of a programme that are in no group yet.
     *
     * @return array<int, string>
     */
    public static function availableCourses(?string $programmeType): array
    {
        if (blank($programmeType)) {
            return [];
        }

        return Course::query()
            ->where('school_id', auth()->user()->school_id)
            ->where('programme_type', $programmeType)
            ->whereDoesntHave('equivalenceGroups')
            ->with('department')
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Course $course): array => [$course->id => self::courseLabel($course)])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourseEquivalenceGroups::route('/'),
            'create' => CreateCourseEquivalenceGroup::route('/create'),
            'view' => ViewCourseEquivalenceGroup::route('/{record}'),
        ];
    }
}
