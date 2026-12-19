<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\GenerateReportRequest;
use App\Http\Requests\Report\UpdateReportRequest;
use App\Models\Report;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reportService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Report::class);

        $filters = $request->validate([
            'report_type' => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:date_to'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->reportService->list([
            'report_type' => $filters['report_type'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'search' => $filters['search'] ?? null,
            'per_page' => $filters['per_page'] ?? 15,
        ]));
    }

    public function show(Report $report): JsonResponse
    {
        $this->authorize('view', $report);

        return response()->json([
            'data' => $this->reportService->loadRelations($report),
        ]);
    }

    public function generate(GenerateReportRequest $request): JsonResponse
    {
        $this->authorize('create', Report::class);

        $data = $request->safe()->all();
        $data['sources'] = $data['sources'] ?? ReportService::SOURCES;

        try {
            $report = $this->reportService->generate($data, $request->user());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Laporan gagal dibuat. Silakan coba lagi.'], 500);
        }

        return response()->json([
            'message' => 'Laporan berhasil dibuat dan diarsipkan.',
            'data' => $report,
        ], 201);
    }

    public function update(UpdateReportRequest $request, Report $report): JsonResponse
    {
        $this->authorize('update', $report);

        $report = $this->reportService->update($report, $request->safe()->all(), $request->user());

        return response()->json([
            'message' => 'Metadata laporan berhasil diperbarui.',
            'data' => $report,
        ]);
    }

    public function destroy(Request $request, Report $report): JsonResponse
    {
        $this->authorize('delete', $report);

        $this->reportService->delete($report, $request->user());

        return response()->json(['message' => 'Laporan dihapus.']);
    }

    public function download(Report $report): BinaryFileResponse
    {
        $this->authorize('view', $report);

        $path = $this->reportService->downloadPath($report);

        return response()->download($path, $this->reportService->downloadName($report));
    }
}
