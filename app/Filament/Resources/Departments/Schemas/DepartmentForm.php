<?php

namespace App\Filament\Resources\Departments\Schemas;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\ProgressionPath;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class DepartmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('faculty_id')
                    ->relationship(
                        'faculty',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('school_id', auth()->user()->school_id),
                    )
                    // the faculty's label shows its programme, since the
                    // department's programme is no longer picked separately -
                    // it's taken from whichever faculty is chosen here
                    ->getOptionLabelFromRecordUsing(fn (Faculty $record): string => $record->labelWithProgramme())
                    ->required()
                    ->live()
                    ->helperText('The department teaches whichever programme this faculty is for.'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    // departments are unique per school and programme, not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => Department::scopeNameUniqueRule(
                            $rule,
                            auth()->user()->school_id,
                            Faculty::find($get('faculty_id'))?->programme_type,
                        ),
                    )
                    ->validationMessages([
                        'unique' => 'A department with this name already exists for this programme.',
                    ]),
                TextInput::make('code')
                    ->maxLength(255),
                Select::make('progression_path_id')
                    ->label('Progression path')
                    ->options(fn (Get $get): array => ProgressionPath::query()
                        ->where('school_id', auth()->user()->school_id)
                        ->where('programme_type', Faculty::find($get('faculty_id'))?->programme_type)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->helperText('The levels this department\'s students move through, first to final. Only paths of the faculty\'s programme are listed.')
                    ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if (blank($value)) {
                            return;
                        }

                        $pathType = ProgressionPath::query()->where('school_id', auth()->user()->school_id)->whereKey($value)->value('programme_type');

                        if ($pathType === null || $pathType !== Faculty::find($get('faculty_id'))?->programme_type) {
                            $fail(Department::PATH_PROGRAMME_MISMATCH_MESSAGE);
                        }
                    }]),
            ]);
    }
}
