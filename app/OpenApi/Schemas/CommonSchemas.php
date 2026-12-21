<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Envelope', required: ['success', 'message', 'error_code', 'data'], properties: [
    new OA\Property(property: 'success', type: 'boolean', example: true),
    new OA\Property(property: 'message', type: 'string', example: 'تم'),
    new OA\Property(property: 'error_code', type: 'string', example: null, nullable: true),
    new OA\Property(property: 'data', nullable: true),
], type: 'object')]
#[OA\Schema(schema: 'ErrorEnvelope', properties: [
    new OA\Property(property: 'success', type: 'boolean', example: false),
    new OA\Property(property: 'message', type: 'string', example: 'هذا الرمز قديم، امسح الرمز المعروض على الشاشة مرة أخرى'),
    new OA\Property(property: 'error_code', type: 'string', example: 'invalid_code', enum: [
        'validation_error', 'invalid_credentials', 'account_suspended', 'unauthenticated', 'forbidden', 'not_found',
        'too_many_requests', 'server_error', 'invalid_code', 'fake_location',
        'insufficient_balance', 'notice_too_short', 'no_working_days',
        'overlapping_request', 'attachment_required', 'permission_limit_reached', 'permission_too_long',
        'deadline_passed', 'loan_not_found', 'amount_exceeds_remaining', 'not_appealable', 'duplicate_appeal',
        'request_not_pending', 'no_payslip',
    ]),
    new OA\Property(property: 'data', type: 'object', example: null, nullable: true),
], type: 'object')]
#[OA\Schema(schema: 'ValidationErrorEnvelope', properties: [
    new OA\Property(property: 'success', type: 'boolean', example: false),
    new OA\Property(property: 'message', type: 'string', example: 'كلمة المرور مطلوبة.'),
    new OA\Property(property: 'error_code', type: 'string', example: 'validation_error'),
    new OA\Property(property: 'data', properties: [
        new OA\Property(property: 'errors', type: 'object', example: ['password' => ['كلمة المرور مطلوبة.']], additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
    ], type: 'object'),
], type: 'object')]
#[OA\Schema(schema: 'PaginationMeta', properties: [
    new OA\Property(property: 'current_page', type: 'integer', example: 1),
    new OA\Property(property: 'last_page', type: 'integer', example: 3),
    new OA\Property(property: 'per_page', type: 'integer', example: 20),
    new OA\Property(property: 'total', type: 'integer', example: 47),
], type: 'object')]
#[OA\Schema(schema: 'Shift', properties: [
    new OA\Property(property: 'name', type: 'string', example: 'Morning'),
    new OA\Property(property: 'period', type: 'string', enum: ['morning', 'evening'], example: 'morning'),
    new OA\Property(property: 'period_label', type: 'string', example: 'دوام صباحي'),
    new OA\Property(property: 'start_time', type: 'string', example: '09:00'),
    new OA\Property(property: 'end_time', type: 'string', example: '17:00'),
    new OA\Property(property: 'grace_minutes', type: 'integer', example: 0),
    new OA\Property(property: 'work_days', description: '0 = Sunday … 6 = Saturday', type: 'array', items: new OA\Items(type: 'integer'), example: [0, 1, 2, 3, 4]),
], type: 'object')]
#[OA\Schema(schema: 'Employee', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 1),
    new OA\Property(property: 'employee_code', type: 'string', example: 'EMP-1024'),
    new OA\Property(property: 'first_name', type: 'string', example: 'أحمد'),
    new OA\Property(property: 'last_name', type: 'string', example: 'محمود'),
    new OA\Property(property: 'full_name', type: 'string', example: 'أحمد محمود'),
    new OA\Property(property: 'initials', type: 'string', example: 'أ م'),
    new OA\Property(property: 'avatar_url', type: 'string', nullable: true),
    new OA\Property(property: 'email', type: 'string', example: 'ahmed@whiba.test', nullable: true),
    new OA\Property(property: 'phone', type: 'string', example: '+201000000001', nullable: true),
    new OA\Property(property: 'job_title', type: 'string', example: 'محاسب أول'),
    new OA\Property(property: 'department', type: 'string', example: 'الإدارة المالية'),
    new OA\Property(property: 'hire_date', type: 'string', format: 'date', example: '2021-03-01'),
    new OA\Property(property: 'company', description: 'The company (attendance site) the employee works at; falls back to the company name in the settings', properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid', nullable: true),
        new OA\Property(property: 'name', type: 'string', example: 'وهيبة'),
    ], type: 'object'),
    new OA\Property(property: 'direct_manager', properties: [
        new OA\Property(property: 'id', type: 'integer', example: 2),
        new OA\Property(property: 'name', type: 'string', example: 'خالد سمير'),
        new OA\Property(property: 'job_title', type: 'string', example: 'مدير الإدارة المالية'),
    ], type: 'object', nullable: true),
    new OA\Property(property: 'shift', ref: '#/components/schemas/Shift', nullable: true),
    new OA\Property(property: 'language', type: 'string', enum: ['ar', 'en']),
    new OA\Property(property: 'notifications_enabled', type: 'boolean'),
], type: 'object')]
#[OA\Schema(schema: 'CustodyItem', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 1),
    new OA\Property(property: 'name', type: 'string', example: 'لابتوب Dell Latitude 5420'),
    new OA\Property(property: 'category', type: 'string', enum: ['laptop', 'phone', 'vehicle', 'access_card', 'other']),
    new OA\Property(property: 'category_label', type: 'string', example: 'لابتوب'),
    new OA\Property(property: 'serial_number', type: 'string', example: 'DL-5420-88731', nullable: true),
    new OA\Property(property: 'received_at', type: 'string', format: 'date', example: '2024-03-10'),
    new OA\Property(property: 'condition', type: 'string', enum: ['good', 'needs_maintenance']),
    new OA\Property(property: 'condition_label', type: 'string', example: 'سليمة'),
], type: 'object')]
#[OA\Schema(schema: 'AuthToken', properties: [
    new OA\Property(property: 'token', type: 'string', example: '1|abcdef…'),
    new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
    new OA\Property(property: 'employee', ref: '#/components/schemas/Employee'),
], type: 'object')]
#[OA\Schema(schema: 'Notification', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'category', type: 'string', enum: ['requests', 'pay', 'attendance', 'leaves', 'general']),
    new OA\Property(property: 'category_label', type: 'string'),
    new OA\Property(property: 'title', type: 'string', example: 'تم اعتماد طلبك'),
    new OA\Property(property: 'body', type: 'string', nullable: true),
    new OA\Property(property: 'data', type: 'object', example: ['request_id' => 12]),
    new OA\Property(property: 'is_read', type: 'boolean'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
    new OA\Property(property: 'time_ago', type: 'string', example: 'منذ ساعتين'),
], type: 'object')]
#[OA\Schema(schema: 'Document', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'category', type: 'string', enum: ['contract', 'insurance', 'certificate', 'personal']),
    new OA\Property(property: 'category_label', type: 'string'),
    new OA\Property(property: 'title', type: 'string', example: 'صورة البطاقة الشخصية'),
    new OA\Property(property: 'type', type: 'string', enum: ['PDF', 'Image', 'File']),
    new OA\Property(property: 'mime', type: 'string', example: 'application/pdf'),
    new OA\Property(property: 'size', type: 'integer', example: 245760),
    new OA\Property(property: 'size_label', type: 'string', example: '240 KB'),
    new OA\Property(property: 'date', type: 'string', format: 'date'),
    new OA\Property(property: 'expires_at', type: 'string', format: 'date', nullable: true),
    new OA\Property(property: 'uploaded_by', type: 'string', enum: ['admin', 'employee']),
    new OA\Property(property: 'download_url', type: 'string', format: 'uri'),
], type: 'object')]
#[OA\Schema(schema: 'Holiday', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'name', type: 'string', example: 'عيد الميلاد المجيد'),
    new OA\Property(property: 'date', description: 'First day of the holiday', type: 'string', format: 'date', example: '2027-01-07'),
    new OA\Property(property: 'day_name', type: 'string', example: 'الخميس'),
    new OA\Property(property: 'end_date', description: 'Last day, null for a one-day holiday', type: 'string', format: 'date', example: null, nullable: true),
    new OA\Property(property: 'end_day_name', type: 'string', example: null, nullable: true),
    new OA\Property(property: 'days', type: 'integer', example: 1),
    new OA\Property(property: 'is_paid', description: 'An unpaid holiday is deducted from the salary', type: 'boolean', example: true),
    new OA\Property(property: 'note', type: 'string', example: 'لا تُخصم من رصيدك'),
], type: 'object')]
class CommonSchemas {}
