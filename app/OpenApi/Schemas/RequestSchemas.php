<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'Request', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 12),
    new OA\Property(property: 'type', type: 'string', enum: ['leave', 'permission', 'mission', 'correction', 'certificate', 'advance', 'early_payment', 'complaint', 'deduction_appeal']),
    new OA\Property(property: 'type_label', type: 'string', example: 'إجازة'),
    new OA\Property(property: 'category', type: 'string', enum: ['attendance_leaves', 'financial', 'complaints', 'documents']),
    new OA\Property(property: 'category_label', type: 'string', example: 'حضور وإجازات'),
    new OA\Property(property: 'title', type: 'string', example: 'إجازة سنوية'),
    new OA\Property(property: 'summary', type: 'string', example: '3 يوم · 12 أكتوبر 2026 – 14 أكتوبر 2026'),
    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'approved', 'rejected', 'completed', 'cancelled']),
    new OA\Property(property: 'status_label', type: 'string', example: 'قيد المراجعة'),
    new OA\Property(property: 'current_step', type: 'string', enum: ['manager', 'hr', 'finance'], nullable: true),
    new OA\Property(property: 'current_step_label', type: 'string', example: 'بانتظار المدير المباشر', nullable: true),
    new OA\Property(property: 'is_confidential', type: 'boolean'),
    new OA\Property(property: 'is_seen', description: 'HR opened the request in the dashboard', type: 'boolean'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
], type: 'object')]
#[OA\Schema(schema: 'RequestDetail', allOf: [
    new OA\Schema(ref: '#/components/schemas/Request'),
    new OA\Schema(properties: [
        new OA\Property(property: 'payload', description: 'The fields sent for this type (see the *Payload schemas) plus values computed by the server', type: 'object'),
        new OA\Property(property: 'steps', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'step', type: 'string', enum: ['manager', 'hr', 'finance']),
            new OA\Property(property: 'step_label', type: 'string'),
            new OA\Property(property: 'status', type: 'string', enum: ['pending', 'approved', 'rejected', 'skipped']),
            new OA\Property(property: 'status_label', type: 'string'),
            new OA\Property(property: 'note', type: 'string', nullable: true),
            new OA\Property(property: 'decided_at', type: 'string', format: 'date-time', nullable: true),
        ], type: 'object')),
        new OA\Property(property: 'decision_note', type: 'string', nullable: true),
        new OA\Property(property: 'decided_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'files', type: 'array', items: new OA\Items(properties: [
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'mime', type: 'string'),
            new OA\Property(property: 'size', type: 'integer'),
            new OA\Property(property: 'download_url', type: 'string', format: 'uri'),
        ], type: 'object')),
        new OA\Property(property: 'result_file_url', description: 'Certificate PDF when ready', type: 'string', format: 'uri', nullable: true),
    ], type: 'object'),
])]
#[OA\Schema(schema: 'LeavePayload', required: ['type', 'leave_type', 'from_date', 'to_date'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'leave'),
    new OA\Property(property: 'leave_type', type: 'string', enum: ['annual', 'casual', 'sick', 'unpaid']),
    new OA\Property(property: 'from_date', type: 'string', format: 'date', example: '2026-12-20'),
    new OA\Property(property: 'to_date', type: 'string', format: 'date', example: '2026-12-22'),
    new OA\Property(property: 'half_day', type: 'boolean', example: false),
    new OA\Property(property: 'substitute_employee_id', type: 'integer', nullable: true),
    new OA\Property(property: 'notes', type: 'string', nullable: true),
    new OA\Property(property: 'attachment', description: 'Medical report (sick leave), multipart', type: 'string', format: 'binary'),
], type: 'object')]
#[OA\Schema(schema: 'PermissionPayload', required: ['type', 'permission_type', 'date', 'from_time', 'to_time', 'reason'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'permission'),
    new OA\Property(property: 'permission_type', type: 'string', enum: ['late_morning', 'early_leave', 'during_shift']),
    new OA\Property(property: 'date', type: 'string', format: 'date'),
    new OA\Property(property: 'from_time', type: 'string', example: '09:00'),
    new OA\Property(property: 'to_time', type: 'string', example: '11:00'),
    new OA\Property(property: 'reason', type: 'string'),
], type: 'object')]
#[OA\Schema(schema: 'MissionPayload', required: ['type', 'mission_type', 'date', 'client', 'transport', 'purpose'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'mission'),
    new OA\Property(property: 'mission_type', type: 'string', enum: ['internal', 'external']),
    new OA\Property(property: 'date', type: 'string', format: 'date'),
    new OA\Property(property: 'end_date', description: 'external only', type: 'string', format: 'date', nullable: true),
    new OA\Property(property: 'from_time', description: 'internal only', type: 'string', example: '10:00', nullable: true),
    new OA\Property(property: 'to_time', description: 'internal only', type: 'string', example: '13:00', nullable: true),
    new OA\Property(property: 'client', type: 'string', example: 'شركة النور'),
    new OA\Property(property: 'transport', type: 'string', enum: ['company_car', 'public_transport', 'private_car']),
    new OA\Property(property: 'purpose', type: 'string'),
], type: 'object')]
#[OA\Schema(schema: 'CorrectionPayload', required: ['type', 'date', 'missing_punch', 'actual_time', 'reason'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'correction'),
    new OA\Property(property: 'date', type: 'string', format: 'date'),
    new OA\Property(property: 'missing_punch', type: 'string', enum: ['check_in', 'check_out']),
    new OA\Property(property: 'actual_time', type: 'string', example: '17:10'),
    new OA\Property(property: 'reason', type: 'string', enum: ['forgot', 'camera', 'mission', 'other']),
    new OA\Property(property: 'notes', type: 'string', nullable: true),
], type: 'object')]
#[OA\Schema(schema: 'CertificatePayload', required: ['type', 'addressed_to', 'language', 'copies', 'period', 'show_details', 'delivery'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'certificate'),
    new OA\Property(property: 'addressed_to', type: 'string', enum: ['bank', 'embassy', 'government', 'to_whom_it_may_concern']),
    new OA\Property(property: 'entity_name', type: 'string', nullable: true),
    new OA\Property(property: 'language', type: 'string', enum: ['ar', 'en']),
    new OA\Property(property: 'copies', type: 'integer', maximum: 5, minimum: 1),
    new OA\Property(property: 'period', type: 'string', enum: ['current_month', 'last_3_months', 'last_6_months', 'last_year']),
    new OA\Property(property: 'show_details', type: 'boolean'),
    new OA\Property(property: 'delivery', type: 'string', enum: ['pdf', 'stamped']),
], type: 'object')]
#[OA\Schema(schema: 'AdvancePayload', required: ['type', 'amount', 'installments', 'reason', 'agree'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'advance'),
    new OA\Property(property: 'amount', description: '≤ advance_max from /requests/form-data', type: 'number', example: 5000),
    new OA\Property(property: 'installments', description: 'One of installment_choices from /requests/form-data', type: 'integer', example: 10),
    new OA\Property(property: 'reason', type: 'string', enum: ['family', 'medical', 'education', 'housing', 'other']),
    new OA\Property(property: 'notes', type: 'string', nullable: true),
    new OA\Property(property: 'agree', type: 'boolean', example: true),
], type: 'object')]
#[OA\Schema(schema: 'EarlyPaymentPayload', required: ['type', 'loan_id', 'mode', 'method'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'early_payment'),
    new OA\Property(property: 'loan_id', type: 'integer'),
    new OA\Property(property: 'mode', type: 'string', enum: ['full', 'partial']),
    new OA\Property(property: 'amount', description: 'partial only', type: 'number', nullable: true),
    new OA\Property(property: 'method', type: 'string', enum: ['next_pay', 'bank_transfer', 'cash']),
], type: 'object')]
#[OA\Schema(schema: 'ComplaintPayload', required: ['type', 'kind', 'title', 'details'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'complaint'),
    new OA\Property(property: 'kind', type: 'string', enum: ['grievance', 'complaint']),
    new OA\Property(property: 'subject', description: 'grievance only', type: 'string', enum: ['deduction', 'performance', 'rejected_request', 'administrative'], nullable: true),
    new OA\Property(property: 'title', type: 'string'),
    new OA\Property(property: 'details', type: 'string'),
    new OA\Property(property: 'is_confidential', description: 'Confidential complaints go to HR only (manager step skipped)', type: 'boolean'),
    new OA\Property(property: 'attachment', type: 'string', format: 'binary'),
], type: 'object')]
#[OA\Schema(schema: 'DeductionAppealPayload', required: ['type', 'payslip_item_id', 'reason', 'details'], properties: [
    new OA\Property(property: 'type', type: 'string', example: 'deduction_appeal'),
    new OA\Property(property: 'payslip_item_id', description: 'An appealable item (legal deductions are refused)', type: 'integer'),
    new OA\Property(property: 'reason', type: 'string', enum: ['mission', 'permission', 'qr_problem', 'calculation_error', 'other']),
    new OA\Property(property: 'details', type: 'string'),
    new OA\Property(property: 'attachment', type: 'string', format: 'binary'),
], type: 'object')]
class RequestSchemas {}
