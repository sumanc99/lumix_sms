<?php

namespace App\Filament\Lumix\Resources\Permissions\Pages;

use App\Filament\Lumix\Resources\Permissions\PermissionResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePermission extends CreateRecord
{
    protected static string $resource = PermissionResource::class;
}
