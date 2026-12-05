<?php

namespace Database\Factories;

use App\Enums\PolicyTab;
use App\Models\PolicySection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PolicySection>
 */
class PolicySectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tab' => PolicyTab::Internal,
            'title_ar' => 'قسم',
            'title_en' => 'Section',
            'body_ar' => '<p>نص</p>',
            'body_en' => '<p>Text</p>',
            'sort' => 0,
        ];
    }
}
