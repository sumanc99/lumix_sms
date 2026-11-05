<?php

namespace App\Filament\Resources\ResultPolicies\Schemas;

use App\Models\ResultPolicy;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ResultPolicyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('scope_key')
                    ->label('Applies to')
                    ->options(ResultPolicy::scopeOptions())
                    ->required()
                    ->disabledOn('view')
                    ->unique(
                        table: 'result_policies',
                        column: 'scope_key',
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    )
                    ->validationMessages(['unique' => 'This school already has a policy for that.'])
                    ->helperText('A Degree or Diploma policy is used for that programme; the school default for any programme without one in force.'),
            ]);
    }
}
