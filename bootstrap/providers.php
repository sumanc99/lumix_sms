<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\LumixPanelProvider;
use App\Providers\Filament\StaffPanelProvider;
use App\Providers\Filament\StudentPanelProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    LumixPanelProvider::class,
    StaffPanelProvider::class,
    StudentPanelProvider::class,
    FortifyServiceProvider::class,
];
