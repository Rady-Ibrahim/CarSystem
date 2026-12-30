<?php

namespace Database\Seeders;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Auth\Models\Admin;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) env('ADMIN_EMAIL'));
        $password = (string) env('ADMIN_PASSWORD');
        $name = trim((string) env('ADMIN_NAME', 'Super Admin'));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('ADMIN_EMAIL must be a valid email address.');
        }

        if (strlen($password) < 12) {
            throw new InvalidArgumentException('ADMIN_PASSWORD must be at least 12 characters.');
        }

        Admin::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : 'Super Admin',
                'password' => $password,
                'role' => AdminRole::SuperAdmin,
                'is_active' => true,
            ],
        );
    }
}
