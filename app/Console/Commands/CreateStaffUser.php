<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

class CreateStaffUser extends Command
{
    protected $signature = 'staff:create {role : admin ou operador} {name} {phone} {email}';

    protected $description = 'Cria a conta de um administrador ou operador (para entrar em /admin). A palavra-passe é pedida no terminal e nunca fica em logs.';

    public function handle(): int
    {
        $role = RoleName::tryFrom((string) $this->argument('role'));

        if ($role === null || ! in_array($role, [RoleName::Admin, RoleName::Operador], true)) {
            $this->error('O papel tem de ser "admin" ou "operador".');

            return self::FAILURE;
        }

        $phone = PhoneNumber::normalize((string) $this->argument('phone'));
        $email = (string) $this->argument('email');

        if ($phone === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Indique um telefone de Moçambique e um e-mail válidos.');

            return self::FAILURE;
        }

        if (User::query()->where('phone', $phone)->orWhere('email', $email)->exists()) {
            $this->error('Já existe uma conta com esse telefone ou e-mail.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Palavra-passe (mínimo 12 caracteres)');

        if (mb_strlen($password) < 12) {
            $this->error('A palavra-passe tem de ter pelo menos 12 caracteres.');

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Repita a palavra-passe')) {
            $this->error('As palavras-passe não são iguais.');

            return self::FAILURE;
        }

        $user = new User([
            'name' => (string) $this->argument('name'),
            'phone' => $phone,
            'email' => $email,
            'password' => $password,
        ]);
        $user->forceFill(['phone_verified_at' => now(), 'status' => 'active'])->save();
        $user->assignRole($role->value);

        $this->info("Conta de {$role->value} criada. Pode entrar em /admin com o e-mail indicado.");

        return self::SUCCESS;
    }
}
