<?php

namespace App\Filament\Lumix\Resources\Schools\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SchoolForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('short_name'),
                TextInput::make('slug')
                    ->required(),
                TextInput::make('address'),
                TextInput::make('email')
                    ->label('Email address')
                    ->email(),
                TextInput::make('phone')
                    ->tel(),
                // TextInput::make('logo_path'),
                 FileUpload::make('logo_path')
                    ->label('School Logo')
                    ->image()
                    ->directory('school-logos')
                    ->disk('public')
                    ->visibility('public'),
                    // ->imageEditor(),
                Toggle::make('is_active')
                    ->required(),
            ]);
    }
}
