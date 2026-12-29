<?php

namespace App\Filament;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

class Login extends \Filament\Auth\Pages\Login
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')->label('Correo electrónico o usuario')->required()->maxLength(255)->autocomplete('username')->autofocus();
    }

    protected function getCredentialsFromFormData(#[\SensitiveParameter] array $data): array
    {
        $key = str_contains($data['email'], '@') ? 'email' : 'username';

        return [$key => $data['email'], 'password' => $data['password'], 'active' => true];
    }
}
