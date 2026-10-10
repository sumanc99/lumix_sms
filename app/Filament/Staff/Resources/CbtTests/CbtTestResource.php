<?php

namespace App\Filament\Staff\Resources\CbtTests;

use App\Filament\Staff\Resources\CbtTests\Pages\CreateCbtTest;
use App\Filament\Staff\Resources\CbtTests\Pages\EditCbtTest;
use App\Filament\Staff\Resources\CbtTests\Pages\ListCbtTests;
use App\Filament\Staff\Resources\CbtTests\Pages\SelectCourse;
use App\Filament\Staff\Resources\CbtTests\Pages\SelectDepartment;
use App\Filament\Staff\Resources\CbtTests\Pages\SelectLevel;
use App\Filament\Staff\Resources\CbtTests\Pages\ViewCbtTest;
use App\Filament\Staff\Resources\CbtTests\RelationManagers\AttemptsRelationManager;
use App\Filament\Staff\Resources\CbtTests\Schemas\CbtTestForm;
use App\Filament\Staff\Resources\CbtTests\Schemas\CbtTestInfolist;
use App\Filament\Staff\Resources\CbtTests\Tables\CbtTestsTable;
use App\Models\CbtTest;
use App\Models\Course;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CbtTestResource extends Resource
{
    protected static ?string $model = CbtTest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static ?string $navigationLabel = 'CBT Tests';

    protected static ?string $modelLabel = 'CBT';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return CbtTestForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CbtTestInfolist::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            AttemptsRelationManager::class,
        ];
    }

    public static function table(Table $table): Table
    {
        return CbtTestsTable::configure($table);
    }

    /**
     * An Admin or Exam Officer sees every CBT of their own school, drafts included.
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->with('course')
            ->whereHas('course', fn (Builder $courses) => $courses->where('school_id', $user->school_id));
    }

    /**
     * The courses this user can reach CBTs through: every course of their school.
     *
     * @return Builder<Course>
     */
    public static function getVisibleCoursesQuery(): Builder
    {
        return Course::query()->where('school_id', auth()->user()->school_id);
    }

    public static function getDrillDown(): CbtDrillDown
    {
        return new CbtDrillDown(static::getVisibleCoursesQuery(), static::getEloquentQuery());
    }

    public static function getPages(): array
    {
        return [
            'index' => SelectDepartment::route('/'),
            'levels' => SelectLevel::route('/department/{department}'),
            'courses' => SelectCourse::route('/department/{department}/level/{level}'),
            'list' => ListCbtTests::route('/course/{course}'),
            'create' => CreateCbtTest::route('/create'),
            'view' => ViewCbtTest::route('/{record}'),
            'edit' => EditCbtTest::route('/{record}/edit'),
        ];
    }
}
