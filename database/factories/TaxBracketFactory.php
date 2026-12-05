<?php

namespace Database\Factories;

use App\Models\TaxBracket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxBracket>
 */
class TaxBracketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_amount' => 0,
            'to_amount' => null,
            'rate' => 0,
            'sort' => 0,
        ];
    }
}
