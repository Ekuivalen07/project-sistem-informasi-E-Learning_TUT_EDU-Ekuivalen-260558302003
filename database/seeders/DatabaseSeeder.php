<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'admin@tut.edu'],
            [
                'name' => 'Administrator TUT.EDU',
                'username' => 'admin_tutedu',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'status' => 'active',
            ]
        );

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'username' => 'test_user',
                'password' => Hash::make('password'),
                'role' => 'user',
                'status' => 'active',
            ]
        );

        $categories = [
            ['name' => 'Web Development', 'slug' => 'web-development', 'description' => 'Pengembangan aplikasi web modern frontend dan backend.'],
            ['name' => 'Mobile Development', 'slug' => 'mobile-development', 'description' => 'Pengembangan aplikasi Android, iOS, dan lintas platform.'],
            ['name' => 'Data Science & AI', 'slug' => 'data-science-ai', 'description' => 'Analisis data, machine learning, dan kecerdasan buatan.'],
            ['name' => 'Cloud & DevOps', 'slug' => 'cloud-devops', 'description' => 'Infrastruktur cloud, CI/CD, containerization, dan automasi.'],
            ['name' => 'UI/UX Design', 'slug' => 'ui-ux-design', 'description' => 'Desain antarmuka, riset pengguna, dan prototipe produk digital.'],
            ['name' => 'Cyber Security', 'slug' => 'cyber-security', 'description' => 'Keamanan jaringan, aplikasi, dan audit sistem informasi.'],
        ];

        foreach ($categories as $category) {
            Category::query()->firstOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }
}
