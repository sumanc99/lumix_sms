<?php

namespace App\Filament\Staff\Pages;

use App\Filament\Resources\Concerns\HasClosedCbtManagement;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use UnitEnum;

class ManageClosedCbts extends Page implements HasTable
{
    use HasClosedCbtManagement, InteractsWithTable {
        HasClosedCbtManagement::table insteadof InteractsWithTable;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'CBT';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.manage-cbts';
}
