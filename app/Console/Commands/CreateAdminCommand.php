<?php

namespace App\Console\Commands;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Auth\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
        {email : Admin email address}
        {--name= : Admin display name}
        {--password= : Admin password (generated when omitted)}
        {--role=super_admin : moderator or super_admin}
        {--force : Update an existing admin instead of failing}';

    protected $description = 'Create (or update) a dashboard admin account';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $role = AdminRole::tryFrom((string) $this->option('role'));

        if ($role === null) {
            $this->error('Role must be moderator or super_admin.');

            return self::FAILURE;
        }

        $existing = Admin::query()->where('email', $email)->first();

        if ($existing !== null && ! $this->option('force')) {
            $this->error('Admin already exists. Use --force to update it.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: ($existing?->name ?? 'Admin')));

        if ($name === '') {
            $name = 'Admin';
        }

        $password = $this->option('password');
        $generated = false;

        if (! is_string($password) || $password === '') {
            $entered = $existing !== null ? $this->secret('New password (leave empty to keep current)') : null;
            $password = is_string($entered) && $entered !== '' ? $entered : null;

            if ($password === null) {
                if ($existing !== null) {
                    $password = null;
                } else {
                    $password = Str::password(16);
                    $generated = true;
                }
            }
        }

        if ($password !== null && strlen($password) < 8) {
            $this->error('Password must be at least 8 characters.');

            return self::FAILURE;
        }

        $admin = $existing ?? new Admin();
        $attributes = [
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'is_active' => true,
        ];

        if ($password !== null) {
            $attributes['password'] = $password;
        }

        $admin->forceFill($attributes)->save();

        $this->info(($existing ? 'Admin updated: ' : 'Admin created: ').$email.' ('.$role->value.')');

        if ($generated) {
            $this->line('Password: '.$password);
        }

        return self::SUCCESS;
    }
}
