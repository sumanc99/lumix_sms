<?php

namespace App\Filament\Staff\Pages;

use App\Filament\Resources\Concerns\HasLiveCbtManagement;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use UnitEnum;

class ManageLiveCbts extends Page implements HasTable
{
    use HasLiveCbtManagement, InteractsWithTable {
        HasLiveCbtManagement::table insteadof InteractsWithTable;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|UnitEnum|null $navigationGroup = 'CBT';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.manage-cbts';
}
