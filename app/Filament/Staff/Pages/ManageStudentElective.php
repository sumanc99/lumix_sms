<?php

namespace App\Filament\Staff\Pages;

use App\Filament\Resources\Concerns\HasStudentElectiveManagement;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageStudentElective extends Page
{
    use HasStudentElectiveManagement;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Registration';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.manage-student-elective';
}
