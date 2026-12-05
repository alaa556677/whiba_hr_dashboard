<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'PayslipItem', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'kind', type: 'string', enum: ['earning', 'deduction']),
    new OA\Property(property: 'category', type: 'string', enum: ['salary', 'allowance', 'incentive', 'bonus', 'overtime', 'legal', 'installment', 'penalty', 'unpaid_leave']),
    new OA\Property(property: 'category_label', type: 'string'),
    new OA\Property(property: 'code', type: 'string', example: 'transport'),
    new OA\Property(property: 'title', type: 'string', example: 'بدل انتقال'),
    new OA\Property(property: 'description', type: 'string', nullable: true),
    new OA\Property(property: 'amount', type: 'number', example: 1000),
    new OA\Property(property: 'quantity', type: 'number', nullable: true),
    new OA\Property(property: 'rate', type: 'number', nullable: true),
    new OA\Property(property: 'is_appealable', type: 'boolean'),
    new OA\Property(property: 'status', type: 'string', enum: ['active', 'cancelled']),
    new OA\Property(property: 'approved_at', type: 'string', format: 'date', nullable: true),
], type: 'object')]
#[OA\Schema(schema: 'Payslip', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'year', type: 'integer', example: 2026),
    new OA\Property(property: 'month', type: 'integer', example: 9),
    new OA\Property(property: 'month_name', type: 'string', example: 'سبتمبر 2026'),
    new OA\Property(property: 'net', type: 'number', example: 14350),
    new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
    new OA\Property(property: 'status', type: 'string', enum: ['in_preparation', 'approved', 'paid']),
    new OA\Property(property: 'status_label', type: 'string', example: 'تم الصرف'),
    new OA\Property(property: 'pay_date', type: 'string', format: 'date'),
], type: 'object')]
#[OA\Schema(schema: 'PayslipDetail', allOf: [
    new OA\Schema(ref: '#/components/schemas/Payslip'),
    new OA\Schema(properties: [
        new OA\Property(property: 'payment_method', type: 'string', enum: ['bank_transfer', 'cash']),
        new OA\Property(property: 'payment_method_label', type: 'string'),
        new OA\Property(property: 'bank_account_last4', type: 'string', example: '4821', nullable: true),
        new OA\Property(property: 'earnings_total', type: 'number', example: 15550),
        new OA\Property(property: 'deductions_total', type: 'number', example: 1200),
        new OA\Property(property: 'breakdown', properties: [
            new OA\Property(property: 'basic_salary', type: 'number', example: 12000),
            new OA\Property(property: 'allowances', type: 'number', example: 1600),
            new OA\Property(property: 'incentives_and_bonuses', type: 'number', example: 1500),
            new OA\Property(property: 'overtime', type: 'number', example: 450),
            new OA\Property(property: 'social_insurance', type: 'number', example: 440),
            new OA\Property(property: 'income_tax', type: 'number', example: 200),
            new OA\Property(property: 'loan_installment', type: 'number', example: 500),
            new OA\Property(property: 'late_deduction', type: 'number', example: 60),
        ], type: 'object'),
        new OA\Property(property: 'earnings', type: 'array', items: new OA\Items(ref: '#/components/schemas/PayslipItem')),
        new OA\Property(property: 'deductions', type: 'array', items: new OA\Items(ref: '#/components/schemas/PayslipItem')),
        new OA\Property(property: 'pdf_url', type: 'string', format: 'uri'),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'Installment', properties: [
    new OA\Property(property: 'number', type: 'integer', example: 3),
    new OA\Property(property: 'month', type: 'string', example: '2026-11'),
    new OA\Property(property: 'month_name', type: 'string', example: 'نوفمبر 2026'),
    new OA\Property(property: 'amount', type: 'number', example: 500),
    new OA\Property(property: 'status', type: 'string', enum: ['paid', 'current', 'upcoming']),
    new OA\Property(property: 'status_label', type: 'string'),
], type: 'object')]
#[OA\Schema(schema: 'Loan', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'amount', type: 'number', example: 5000),
    new OA\Property(property: 'currency', type: 'string', example: 'EGP'),
    new OA\Property(property: 'installments_count', type: 'integer', example: 10),
    new OA\Property(property: 'monthly_installment', type: 'number', example: 500),
    new OA\Property(property: 'paid_amount', type: 'number', example: 1500),
    new OA\Property(property: 'paid_count', type: 'integer', example: 3),
    new OA\Property(property: 'remaining_amount', type: 'number', example: 3500),
    new OA\Property(property: 'remaining_installments', type: 'integer', example: 7),
    new OA\Property(property: 'start_month', type: 'string', example: '2026-07'),
    new OA\Property(property: 'last_installment_month', type: 'string', example: '2027-04'),
    new OA\Property(property: 'last_installment_month_name', type: 'string'),
    new OA\Property(property: 'reason', type: 'string', nullable: true),
    new OA\Property(property: 'reason_label', type: 'string', nullable: true),
    new OA\Property(property: 'status', type: 'string', enum: ['active', 'closed', 'cancelled']),
    new OA\Property(property: 'status_label', type: 'string'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date'),
    new OA\Property(property: 'schedule', type: 'array', items: new OA\Items(ref: '#/components/schemas/Installment')),
], type: 'object')]
class SalarySchemas {}
