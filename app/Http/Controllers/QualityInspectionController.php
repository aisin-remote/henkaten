<?php

namespace App\Http\Controllers;

use App\Models\Henkaten;
use App\Models\HenkatenQualityInspection;
use App\Services\DashboardNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QualityInspectionController extends Controller
{
    public function __construct(private DashboardNotifier $dashboardNotifier)
    {
    }

    public function store(Request $request, Henkaten $henkaten): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canApproveQuality(), 403, 'Anda tidak memiliki akses untuk mengisi Quality Inspection.');

        $henkaten->loadMissing('line.origin', 'approval');
        $origin = $henkaten->line?->origin;
        abort_unless($origin && in_array((string) $origin->id, array_map('strval', $user->activeOriginIds()), true), 403);

        $validated = $request->validate([
            'inspection_report' => ['required', 'string', 'in:need,no need'],
            'part' => ['required', 'string', 'max:255'],
            'before_treatment' => ['required', 'string', 'in:ok,ng'],
            'after_treatment' => ['required', 'string', 'in:ok,ng'],
            'pic_quality' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'action' => ['nullable', 'string', 'in:save,approve'],
        ], [
            'inspection_report.required' => 'Pilih status Abnormality Inspection Report!',
            'part.required' => 'Kolom Part wajib diisi!',
            'before_treatment.required' => 'Pilih status Before Treatment!',
            'after_treatment.required' => 'Pilih status After Treatment!',
            'pic_quality.required' => 'Kolom PIC Quality wajib diisi!',
        ]);

        $action = $validated['action'] ?? 'save';
        $now = now();

        if ($action === 'approve') {
            $isNg = $validated['after_treatment'] === 'ng';
            $status = $isNg
                ? HenkatenQualityInspection::STATUS_NG_HOLD
                : HenkatenQualityInspection::STATUS_APPROVED;
            $scope = $isNg
                ? HenkatenQualityInspection::SCOPE_PLANT_ONLY
                : HenkatenQualityInspection::SCOPE_CROSS_PLANT;
        } else {
            $status = HenkatenQualityInspection::STATUS_PENDING;
            $scope = HenkatenQualityInspection::SCOPE_PLANT_ONLY;
        }

        DB::transaction(function () use ($henkaten, $validated, $user, $now, $status, $scope, $action) {
            $existing = HenkatenQualityInspection::where('henkaten_id', $henkaten->id)->lockForUpdate()->first();

            $payload = [
                'inspection_report' => $validated['inspection_report'],
                'part' => $validated['part'],
                'before_treatment' => $validated['before_treatment'],
                'after_treatment' => $validated['after_treatment'],
                'pic_quality' => $validated['pic_quality'],
                'notes' => $validated['notes'] ?? null,
                'status' => $status,
                'judgement_scope' => $scope,
                'inspected_by' => $existing?->inspected_by ?? $user->name,
                'inspected_by_user_id' => $existing?->inspected_by_user_id ?? $user->id,
                'inspected_at' => $existing?->inspected_at ?? $now,
            ];

            if ($action === 'approve') {
                $payload['approved_by'] = $user->name;
                $payload['approved_by_user_id'] = $user->id;
                $payload['approved_at'] = $now;
            } else {
                $payload['approved_by'] = null;
                $payload['approved_by_user_id'] = null;
                $payload['approved_at'] = null;
            }

            HenkatenQualityInspection::updateOrCreate(
                ['henkaten_id' => $henkaten->id],
                $payload
            );

            $this->dashboardNotifier->afterCommit(true);
        });

        $originLabel = mb_strtoupper(trim((string) $origin->name)) ?: 'PLANT';
        $message = match ($status) {
            HenkatenQualityInspection::STATUS_APPROVED => 'Quality Inspection disetujui (OK — boleh Cross-Plant).',
            HenkatenQualityInspection::STATUS_NG_HOLD => "Quality Inspection tercatat NG HOLD (dibatasi INTERNAL {$originLabel} ONLY).",
            default => "Draft Quality Inspection disimpan (masih menunggu approve — INTERNAL {$originLabel} ONLY).",
        };

        return redirect()->back()->with('success', $message);
    }
}
