<?php

namespace App\Console\Commands;

use App\Repositories\UserRepository;
use Illuminate\Console\Command;

class CreateAdminCommand extends Command
{
    protected $signature = 'app:create-admin
                            {name : Username for the admin account}
                            {email : Email for the admin account}
                            {password : Password for the admin account}';

    protected $description = 'Create a new admin account or promote an existing account to admin';

    public function handle(UserRepository $users): int
    {
        $name = (string) $this->argument('name');
        $email = (string) $this->argument('email');
        $password = (string) $this->argument('password');

        $user = $users->findUserByEmail($email);

        if ($user) {
            if ($user->username !== $name && $users->validateUsernameExists($name)) {
                $this->error("Username \"{$name}\" is already used by another account.");

                return self::FAILURE;
            }

            $user->username = $name;
            $user->password = $users->hashingPassword($password);
            $user->role = 'admin';
            $user->save();

            $this->info("Account \"{$email}\" promoted to admin.");

            return self::SUCCESS;
        }

        if ($users->validateUsernameExists($name)) {
            $this->error("Username \"{$name}\" is already used by another account.");

            return self::FAILURE;
        }

        $users->create([
            'username' => $name,
            'email' => $email,
            'password' => $users->hashingPassword($password),
            'role' => 'admin',
            'token' => null,
            'expiresIn' => null,
            'token_expires_at' => null,
        ]);

        $this->info("Admin account \"{$email}\" created.");

        return self::SUCCESS;
    }
}
