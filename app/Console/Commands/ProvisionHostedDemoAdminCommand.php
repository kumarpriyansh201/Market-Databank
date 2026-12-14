<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class ProvisionHostedDemoAdminCommand extends Command
{
    protected $signature = 'hosted-demo:provision-admin';

    protected $description = 'Interactively provision a first hosted-demo administrator without a shared credential';

    public function handle(): int
    {
        if (!config('hosted_demo.enabled') || !app()->environment('production')) {
            $this->error('This command is available only when HOSTED_DEMO_MODE=true in production.');

            return self::FAILURE;
        }

        if (User::query()->where('role', 'admin')->exists()) {
            $this->error('An administrator already exists; refusing to create another through this bootstrap command.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->ask('Administrator email')));
        $validated = Validator::make(['email' => $email], [
            'email' => 'required|email|max:255|unique:users,email',
        ]);

        if ($validated->fails()) {
            $this->error('The email is invalid or already in use.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Choose a unique strong password');
        $confirmation = (string) $this->secret('Confirm the password');

        if (strlen($password) < 14 || !hash_equals($password, $confirmation)) {
            $this->error('Passwords must match and be at least 14 characters. No account was created.');

            return self::FAILURE;
        }

        User::create([
            'name' => 'Hosted Demo Administrator',
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'admin',
            'is_active' => true,
            'has_local_password' => true,
            'email_verified_at' => now(),
        ]);

        $this->info('Administrator provisioned. The password was not displayed or logged.');

        return self::SUCCESS;
    }
}
