<?php

namespace App\Services\Requests;

use App\Enums\NotificationCategory;
use App\Enums\RequestStatus;
use App\Enums\RequestStepName;
use App\Enums\RequestType;
use App\Enums\StepStatus;
use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\RequestStep;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Submits requests and moves them through their approval steps (spec 4.5).
 */
class RequestService
{
    public function __construct(
        private RequestRules $rules,
        private RequestEffects $effects,
        private RequestPresenter $presenter,
        private NotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  Validated payload fields of the type
     * @param  list<UploadedFile>  $files
     */
    public function submit(Employee $employee, RequestType $type, array $payload, array $files = []): EmployeeRequest
    {
        $payload = $this->rules->check($employee, $type, $payload, $files !== []);
        $isConfidential = $type === RequestType::Complaint && (bool) ($payload['is_confidential'] ?? false);

        return DB::transaction(function () use ($employee, $type, $payload, $files, $isConfidential): EmployeeRequest {
            $request = new EmployeeRequest([
                'employee_id' => $employee->id,
                'type' => $type,
                'status' => RequestStatus::Pending,
                'payload' => $payload,
                'is_confidential' => $isConfidential,
            ]);
            $request->setRelation('employee', $employee);
            $request->title = $this->presenter->title($request, $employee->language);
            $request->summary = $this->presenter->summary($request, $employee->language);
            $request->attachments = $this->storeFiles($employee, $files);
            $request->save();

            $sort = 0;
            foreach ($type->steps($isConfidential) as $step) {
                $skip = $step === RequestStepName::Manager && $employee->manager_id === null;

                $request->steps()->create([
                    'step' => $step,
                    'sort' => $sort++,
                    'status' => $skip ? StepStatus::Skipped : StepStatus::Pending,
                ]);
            }

            $request->current_step = $request->steps()->where('status', StepStatus::Pending)->value('step');
            $request->save();

            return $request->load('steps');
        });
    }

    /**
     * Whether a dashboard user may decide the current step of a request.
     */
    public function canAct(User $user, EmployeeRequest $request): bool
    {
        if ($request->status !== RequestStatus::Pending || $request->current_step === null || ! $user->is_active) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($request->is_confidential && ! $user->can('requests.view_confidential')) {
            return false;
        }

        return match ($request->current_step) {
            RequestStepName::Manager => ($user->employee_id !== null && $user->employee_id === $request->employee?->manager_id)
                || $user->can('requests.approve_hr'),
            RequestStepName::Hr => $user->can('requests.approve_hr'),
            RequestStepName::Finance => $user->can('requests.approve_finance'),
        };
    }

    public function approve(EmployeeRequest $request, User $user, ?string $note = null, ?string $resultFile = null): EmployeeRequest
    {
        $this->ensureCanAct($user, $request);

        $isFinal = DB::transaction(function () use ($request, $user, $note, $resultFile): bool {
            $step = $this->currentStep($request);
            $step->fill(['status' => StepStatus::Approved, 'user_id' => $user->id, 'note' => $note, 'decided_at' => now()])->save();

            $next = $request->steps()->where('status', StepStatus::Pending)->orderBy('sort')->first();

            if ($next !== null) {
                $request->forceFill(['current_step' => $next->step])->save();

                return false;
            }

            $request->forceFill([
                'status' => RequestStatus::Approved,
                'current_step' => null,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
                'result_file' => $resultFile ?? $request->result_file,
            ])->save();

            $this->effects->apply($request->fresh(['employee']));

            return true;
        });

        $request->refresh();

        if ($isFinal) {
            $this->notifyDecision($request);
        }

        return $request;
    }

    public function reject(EmployeeRequest $request, User $user, string $note): EmployeeRequest
    {
        $this->ensureCanAct($user, $request);

        DB::transaction(function () use ($request, $user, $note): void {
            $this->currentStep($request)->fill([
                'status' => StepStatus::Rejected,
                'user_id' => $user->id,
                'note' => $note,
                'decided_at' => now(),
            ])->save();

            $request->steps()->where('status', StepStatus::Pending)->update(['status' => StepStatus::Skipped]);

            $request->forceFill([
                'status' => RequestStatus::Rejected,
                'current_step' => null,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();
        });

        $request->refresh();
        $this->notifyDecision($request);

        return $request;
    }

    /**
     * The employee cancels a request that is still pending.
     */
    public function cancel(EmployeeRequest $request): EmployeeRequest
    {
        if ($request->status !== RequestStatus::Pending) {
            throw new ApiException('request_not_pending');
        }

        DB::transaction(function () use ($request): void {
            $request->steps()->where('status', StepStatus::Pending)->update(['status' => StepStatus::Skipped]);
            $request->forceFill(['status' => RequestStatus::Cancelled, 'current_step' => null])->save();
        });

        return $request->refresh();
    }

    /**
     * Certificate delivered: HR uploaded (or generated) the file, or the stamped copy is ready.
     */
    public function complete(EmployeeRequest $request, ?string $resultFile = null): EmployeeRequest
    {
        $request->forceFill([
            'status' => RequestStatus::Completed,
            'result_file' => $resultFile ?? $request->result_file,
        ])->save();

        $this->notifications->notify($request->employee, NotificationCategory::Requests, 'request_completed', [
            'type' => $this->typeLabels($request->type),
        ], ['request_id' => $request->id]);

        return $request;
    }

    private function ensureCanAct(User $user, EmployeeRequest $request): void
    {
        if (! $this->canAct($user, $request)) {
            throw new RuntimeException(__('backoffice.requests.cannot_act'));
        }
    }

    private function currentStep(EmployeeRequest $request): RequestStep
    {
        return $request->steps()->where('status', StepStatus::Pending)->orderBy('sort')->firstOrFail();
    }

    private function notifyDecision(EmployeeRequest $request): void
    {
        $approved = in_array($request->status, [RequestStatus::Approved, RequestStatus::Completed], true);

        $this->notifications->notify($request->employee, NotificationCategory::Requests, $approved ? 'request_approved' : 'request_rejected', [
            'type' => $this->typeLabels($request->type),
            'note' => (string) $request->decision_note,
        ], ['request_id' => $request->id, 'request_type' => $request->type->value]);
    }

    /**
     * @return array{ar: string, en: string}
     */
    private function typeLabels(RequestType $type): array
    {
        return [
            'ar' => __('enums.request_type.'.$type->value, [], 'ar'),
            'en' => __('enums.request_type.'.$type->value, [], 'en'),
        ];
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, name: string, mime: string|null, size: int|false}>
     */
    private function storeFiles(Employee $employee, array $files): array
    {
        return array_map(fn (UploadedFile $file): array => [
            'path' => $file->store("requests/{$employee->id}", 'local'),
            'name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
        ], $files);
    }
}
