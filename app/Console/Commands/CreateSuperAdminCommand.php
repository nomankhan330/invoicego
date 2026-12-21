<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'invoicego:create-super-admin
        {--name= : Full name of the Super Admin}
        {--email= : Unique email address}
        {--password= : Login password (min 10 characters)}';

    protected $description = 'Provision a separate, visible, protected Super Admin account for co-owners/partners.';

    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Full Name')));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email Address'))));
        $password = (string) ($this->option('password') ?: $this->secret('Password (min 10 chars)'));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            $this->error('Valid name, email address, and password (at least 10 characters) are required.');
            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error("A user with email {$email} already exists.");
            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_super_admin' => true,
            'admin_role' => 'super_admin',
            'status' => 'active',
        ]);

        ActivityLog::record(
            'super_admin_provisioned',
            "Visible protected Super Admin account provisioned via CLI: {$user->name} ({$user->email}).",
            ['provisioned_user_id' => $user->id],
            null,
            $user->id
        );

        $this->info("Super Admin created: {$user->name} ({$user->email}) [{$user->user_code}]");
        $this->line('This account is visible in Admin & Staff, fully audited, and locked against peer deletion or password reset.');

        return self::SUCCESS;
    }
}
