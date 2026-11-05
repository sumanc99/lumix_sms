<?php

namespace App\Filament\Resources\ResultPolicies\Pages;

use App\Filament\Resources\ResultPolicies\ResultPolicyResource;
use App\Models\ResultPolicy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateResultPolicy extends CreateRecord
{
    protected static string $resource = ResultPolicyResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return ResultPolicy::create([
            'school_id' => auth()->user()->school_id,
            'programme_type' => $data['scope_key'] === ResultPolicy::DEFAULT_SCOPE ? null : $data['scope_key'],
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return ResultPolicyResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
