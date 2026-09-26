<?php

namespace App\Filament\Student\Pages;

use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * A student may change their own password from the account menu; nothing
 * else here. Name, email and matric number are administrative records, not
 * something a student edits themselves. Changing it still asks for the
 * current password first (Filament's own "current password" component,
 * verified against the student guard).
 */
class ChangePassword extends EditProfile
{
    public static function getLabel(): string
    {
        return 'Change password';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return parent::getCurrentPasswordFormComponent()
            ->visible(fn (Get $get): bool => filled($get('password')));
    }
}
