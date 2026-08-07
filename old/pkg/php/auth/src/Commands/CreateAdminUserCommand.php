<?php

namespace Init\Auth\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Init\Auth\Helpers\AuthHelper;

class CreateAdminUserCommand extends Command
{
    public const NAME = 'create-admin-user';

    protected $signature = self::NAME;

    protected $description = 'Create or update an admin user and print the generated password.';

    public function handle(): int
    {
        $email = $this->askForEmail();
        $password = base64_encode(random_bytes(16));

        $admin = AuthHelper::userClass()::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Admin',
                'password' => $password,
            ]
        );

        $admin->assignRole('admin');

        $this->info('Admin user saved.');
        $this->line(sprintf('email: %s', $email));
        $this->line(sprintf('password: %s', $password));

        return self::SUCCESS;
    }

    private function askForEmail(): string
    {
        do {
            $email = trim((string) $this->ask('Admin email'));

            $validator = Validator::make(
                ['email' => $email],
                ['email' => ['required', 'email']]
            );

            if ($validator->fails()) {
                $this->error('Enter a valid email address.');
            }
        } while ($validator->fails());

        return $email;
    }
}
