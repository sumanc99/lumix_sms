<?php

namespace App\Filament\Lumix\Resources\Users\Pages;

use App\Filament\Lumix\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}
