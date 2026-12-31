<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** What a new shop needs: one account and the categories. No demo data. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // The code is public, so the first password must not be written in it.
        $password = Str::password(14, symbols: false);
        $owner = User::firstOrCreate(
            ['email' => 'admin@muoyshop.com'],
            ['name' => 'ម្ចាស់ហាង', 'password' => $password, 'role' => 'owner'],
        );
        if ($owner->wasRecentlyCreated) {
            $this->command?->warn("Owner account: {$owner->email} / {$password}");
        }

        $categories = [
            ['ខ្សែក', 'necklace'], ['ខ្សែដៃ', 'bracelet'], ['ចិញ្ចៀន', 'ring'], ['ក្រវិល', 'earrings'],
            ['នាឡិកា', 'watch'], ['វ៉ែនតា', 'glasses'], ['កាបូប', 'bag'], ['មួក', 'hat'],
        ];
        foreach ($categories as $i => [$name, $icon]) {
            Category::firstOrCreate(['name' => $name], ['icon' => $icon, 'sort_order' => $i + 1]);
        }
    }
}
