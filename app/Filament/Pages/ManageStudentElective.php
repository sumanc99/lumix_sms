<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Concerns\HasStudentElectiveManagement;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ManageStudentElective extends Page
{
    use HasStudentElectiveManagement;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?int $navigationSort = 12;

    protected string $view = 'filament.pages.manage-student-elective';
}
