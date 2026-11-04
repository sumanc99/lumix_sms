<?php

namespace App\Filament\Resources\ProgressionPaths\Schemas;

use App\Models\Level;
use App\Models\ProgressionPath;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ProgressionPathForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('Degree – 5 years')
                    // paths are unique per school (school_id + name), not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    ),
                Select::make('programme_type')
                    ->label('Programme type')
                    ->options(Level::PROGRAMME_TYPES)
                    ->required()
                    ->live()
                    // its levels and departments are all of this type, so it is fixed once either exists
                    ->disabled(fn (?ProgressionPath $record): bool => $record !== null && ($record->levels()->exists() || $record->departments()->exists()))
                    ->helperText(fn (?ProgressionPath $record): string => $record !== null && ($record->levels()->exists() || $record->departments()->exists())
                        ? ProgressionPath::PROGRAMME_TYPE_LOCKED_MESSAGE
                        : 'Only levels of this programme can be added to the path.'),
                Repeater::make('level_codes')
                    ->label('Levels, first to last')
                    ->simple(
                        Select::make('level_code')
                            // read from the page's form data: relative paths inside a simple repeater are ambiguous
                            ->options(fn (HasSchemas $livewire): array => Level::query()
                                ->where('school_id', auth()->user()->school_id)
                                ->where('programme_type', data_get($livewire, 'data.programme_type'))
                                ->orderBy('sort_order')
                                ->pluck('name', 'code')
                                ->all())
                            ->required()
                            ->distinct(),
                    )
                    ->reorderable()
                    ->addActionLabel('Add level')
                    ->helperText('Students move through these levels in this order. The last one is the final level, the one students graduate from.')
                    ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $problems = ProgressionPath::levelProblems(
                            (int) auth()->user()->school_id,
                            $get('programme_type'),
                            // while validating, each simple-repeater item is still ['level_code' => ...]
                            array_values(array_filter(array_map(
                                fn (mixed $item): mixed => is_array($item) ? ($item['level_code'] ?? null) : $item,
                                (array) $value,
                            ), 'filled')),
                        );

                        foreach ($problems as $problem) {
                            $fail($problem);
                        }
                    }])
                    ->columnSpanFull(),
            ]);
    }
}
