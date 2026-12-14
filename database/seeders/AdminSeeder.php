<?php

namespace Database\Seeders;

use App\Enums\Papel;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $username = Str::lower(trim((string) config('auth.admin.username')));
        $password = (string) config('auth.admin.password');

        if ($username === '' || $password === '') {
            $this->command?->warn('ADMIN_USERNAME/ADMIN_PASSWORD não definidos: admin não criado.');

            return;
        }

        User::query()->firstOrCreate(
            ['username' => $username],
            [
                'name'     => (string) config('auth.admin.name'),
                'password' => $password,
                'papel'    => Papel::Admin,
            ],
        );
    }
}
