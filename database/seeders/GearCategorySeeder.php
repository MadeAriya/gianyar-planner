<?php

namespace Database\Seeders;

use App\Models\GearCategory;
use Illuminate\Database\Seeder;

class GearCategorySeeder extends Seeder
{
    /**
     * Seed daftar kategori perlengkapan permanen yang selaras dengan seluruh destinasi Gianyar.
     */
    public function run(): void
    {
        GearCategory::ensurePermanentCategories();
    }
}
