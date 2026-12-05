<?php

namespace Database\Factories;

use App\Enums\DocumentCategory;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeDocument>
 */
class EmployeeDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'category' => DocumentCategory::Personal,
            'title_ar' => 'بطاقة الرقم القومي',
            'title_en' => 'National ID',
            'file' => 'documents/test.pdf',
            'mime' => 'application/pdf',
            'size' => 1024,
            'uploaded_by_type' => 'admin',
        ];
    }
}
