<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DocumentCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CategoryRequest;
use App\Http\Requests\Api\UploadDocumentRequest;
use App\Http\Resources\Api\DocumentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\OpenApi\EnvelopeResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\LangHeader;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    #[OA\Get(
        path: '/documents',
        operationId: 'documents',
        description: 'Plus alerts for documents that expire soon ("Your national ID photo expires in January 2027").',
        summary: 'My documents',
        security: [['bearerAuth' => []]],
        tags: ['Documents'],
        parameters: [new LangHeader, new OA\Parameter(name: 'category', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['contract', 'insurance', 'certificate', 'personal']))],
        responses: [
            new EnvelopeResponse(properties: [
                new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/Document')),
                new OA\Property(property: 'alerts', type: 'array', items: new OA\Items(type: 'string')),
            ]),
            new ErrorResponse('Unauthenticated'),
        ],
    )]
    public function index(CategoryRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();

        $documents = $employee->documents()
            ->when(DocumentCategory::tryFrom((string) $request->input('category')), fn ($query, $category) => $query->where('category', $category))
            ->latest()
            ->get();

        $alertDays = (int) config('hr.documents_expiry_alert_days');
        $alerts = $employee->documents()
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', now()->addDays($alertDays)->toDateString())
            ->get()
            ->map(fn (EmployeeDocument $document): string => __('api.document_expiring', [
                'title' => $document->translated('title'),
                'month' => Format::monthName($document->expires_at),
            ]))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => DocumentResource::collection($documents)->resolve($request),
            'alerts' => $alerts,
        ]);
    }

    #[OA\Post(
        path: '/documents',
        operationId: 'uploadDocument',
        summary: 'Upload a personal document (national ID photo, qualification…)',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['title', 'file'], properties: [
            new OA\Property(property: 'title', type: 'string', example: 'صورة البطاقة الشخصية'),
            new OA\Property(property: 'file', description: 'PDF or image, max 10 MB', type: 'string', format: 'binary'),
            new OA\Property(property: 'issued_at', type: 'string', format: 'date'),
            new OA\Property(property: 'expires_at', type: 'string', format: 'date'),
        ]))),
        tags: ['Documents'],
        parameters: [new LangHeader],
        responses: [new EnvelopeResponse('Document', description: 'Created', status: 201), new ErrorResponse('Unauthenticated'), new ErrorResponse('ValidationError')],
    )]
    public function store(UploadDocumentRequest $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $file = $request->file('file');

        $document = $employee->documents()->create([
            'category' => DocumentCategory::Personal,
            'title_ar' => $request->input('title'),
            'title_en' => $request->input('title'),
            'file' => $file->store("documents/{$employee->id}", EmployeeDocument::Disk),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'issued_at' => $request->input('issued_at'),
            'expires_at' => $request->input('expires_at'),
            'uploaded_by_type' => EmployeeDocument::UploadedByEmployee,
        ]);

        return ApiResponse::success(new DocumentResource($document), __('api.messages.document_uploaded'), 201);
    }

    #[OA\Get(
        path: '/documents/{id}/download',
        operationId: 'downloadDocument',
        summary: 'Download a document',
        security: [['bearerAuth' => []]],
        tags: ['Documents'],
        parameters: [new LangHeader, new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'The file', content: new OA\MediaType(mediaType: 'application/octet-stream')),
            new ErrorResponse('Unauthenticated'),
            new ErrorResponse('Forbidden'),
            new ErrorResponse('NotFound'),
        ],
    )]
    public function download(EmployeeDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);
        abort_unless(Storage::disk(EmployeeDocument::Disk)->exists($document->file), 404);

        $extension = pathinfo($document->file, PATHINFO_EXTENSION);

        return Storage::disk(EmployeeDocument::Disk)->download($document->file, $document->translated('title').($extension ? ".{$extension}" : ''));
    }
}
