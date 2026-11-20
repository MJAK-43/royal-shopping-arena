<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email?} {--name=}';

    protected $description = 'Create or update a Royal Shopping Arena administrator';

    public function handle(): int
    {
        $email = (string) ($this->argument('email') ?: $this->ask('Adresse e-mail'));
        $name = (string) ($this->option('name') ?: $this->ask('Nom', 'Administrateur'));
        $password = (string) $this->secret('Mot de passe (12 caractères minimum)');

        $validator = Validator::make(compact('email', 'name', 'password'), [
            'email' => ['required', 'email'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', Password::min(12)->letters()->numbers()],
        ]);

        if ($validator->fails()) {
            $this->components->error($validator->errors()->first());

            return self::FAILURE;
        }

        User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'role' => UserRole::Admin,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ],
        );

        $this->components->info('Administrateur prêt.');

        return self::SUCCESS;
    }
}
