<?php

namespace Database\Factories;

use App\Models\SavedFile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SavedFile>
 */
class SavedFileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $storedName = Str::uuid().'.csv';

        return [
            'original_name' => fake()->word().'.csv',
            'stored_name' => $storedName,
            'path' => 'uploads/'.$storedName,
            'size' => fake()->numberBetween(1_000, 500_000),
            'extension' => 'csv',
            'mime_type' => 'text/csv',
        ];
    }
}
