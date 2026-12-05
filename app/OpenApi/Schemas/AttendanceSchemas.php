<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: 'AttendanceSite', properties: [
    new OA\Property(property: 'id', type: 'string', format: 'uuid'),
    new OA\Property(property: 'name', type: 'string', example: 'المكتب الرئيسي'),
    new OA\Property(property: 'latitude', type: 'number', example: 30.0444),
    new OA\Property(property: 'longitude', type: 'number', example: 31.2357),
    new OA\Property(property: 'radius_meters', type: 'integer', example: 15),
    new OA\Property(property: 'timezone', type: 'string', example: 'Africa/Cairo'),
], type: 'object')]
#[OA\Schema(schema: 'AttendanceDay', properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-17'),
    new OA\Property(property: 'day_name', type: 'string', example: 'الخميس'),
    new OA\Property(property: 'status', type: 'string', enum: ['regular', 'late', 'absent', 'on_leave', 'holiday', 'mission', 'weekend', 'no_record']),
    new OA\Property(property: 'status_label', type: 'string', example: 'منتظم'),
    new OA\Property(property: 'check_in', type: 'string', example: '08:52', nullable: true),
    new OA\Property(property: 'check_out', type: 'string', example: '17:05', nullable: true),
    new OA\Property(property: 'check_in_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'check_out_at', type: 'string', format: 'date-time', nullable: true),
    new OA\Property(property: 'check_in_site', type: 'string', nullable: true),
    new OA\Property(property: 'check_out_site', type: 'string', nullable: true),
    new OA\Property(property: 'check_in_method', type: 'string', enum: ['barcode', 'manual', 'correction'], nullable: true),
    new OA\Property(property: 'check_out_method', type: 'string', enum: ['barcode', 'manual', 'correction'], nullable: true),
    new OA\Property(property: 'late_minutes', type: 'integer', example: 0),
    new OA\Property(property: 'early_leave_minutes', type: 'integer', example: 0),
    new OA\Property(property: 'worked_minutes', type: 'integer', example: 493),
    new OA\Property(property: 'overtime_minutes', type: 'integer', example: 5),
    new OA\Property(property: 'leave_type', type: 'string', nullable: true),
], type: 'object')]
#[OA\Schema(schema: 'ScanResult', properties: [
    new OA\Property(property: 'type', type: 'string', enum: ['check_in', 'check_out']),
    new OA\Property(property: 'recorded_at', type: 'string', format: 'date-time', example: '2026-12-05T08:52:10+02:00'),
    new OA\Property(property: 'site', properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
        new OA\Property(property: 'name', type: 'string', example: 'المكتب الرئيسي'),
    ], type: 'object'),
    new OA\Property(property: 'shift', properties: [
        new OA\Property(property: 'start', type: 'string', example: '09:00'),
        new OA\Property(property: 'end', type: 'string', example: '17:00'),
    ], type: 'object', nullable: true),
    new OA\Property(property: 'early_minutes', description: 'Minutes before the shift start (check-in)', type: 'integer', example: 8),
    new OA\Property(property: 'late_minutes', type: 'integer', example: 0),
    new OA\Property(property: 'early_leave_minutes', type: 'integer', example: 0),
    new OA\Property(property: 'overtime_minutes', type: 'integer', example: 0),
    new OA\Property(property: 'method', type: 'string', example: 'barcode'),
    new OA\Property(property: 'ignored', description: 'True when a scan within 1 minute of the previous one was ignored', type: 'boolean'),
    new OA\Property(property: 'record', ref: '#/components/schemas/AttendanceDay'),
], type: 'object')]
class AttendanceSchemas {}
