<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\LpjDocument;
use App\Support\PrivateFile;
use App\Services\LpjService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LpjDocumentController extends Controller
{
    public function __construct(private readonly LpjService $lpjService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', LpjDocument::class);

        $filters = $request->validate([
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'status' => ['nullable', 'in:uploaded,extracted,reviewed,verified,rejected'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $documents = LpjDocument::query()
            ->with(['activity:id,title,work_program_id', 'uploader:id,name', 'extraction:id,lpj_document_id,verified_by,verified_at'])
            ->when($filters['activity_id'] ?? null, fn ($q, $activityId) => $q->where('activity_id', $activityId))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('verification_status', $status))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($documents);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', LpjDocument::class);

        $validated = $request->validate([
            'activity_id' => ['required', 'integer', 'exists:activities,id'],
            'document' => ['required', 'file', 'mimes:pdf,doc,docx', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'max:10240'],
        ]);

        $document = $this->lpjService->store($validated['document'], (int) $validated['activity_id'], $request->user());

        return response()->json([
            'message' => 'Dokumen LPJ berhasil diunggah.',
            'data' => $document->load(['activity:id,title', 'uploader:id,name']),
        ], 201);
    }

    public function show(LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('view', $lpjDocument);

        return response()->json([
            'data' => $lpjDocument->load([
                'activity:id,title,work_program_id',
                'uploader:id,name',
                'extraction.committeeMembers',
                'extraction.financialItems',
                'extraction.verifier:id,name',
            ]),
        ]);
    }

    public function download(LpjDocument $lpjDocument): BinaryFileResponse
    {
        $this->authorize('view', $lpjDocument);

        $path = $this->lpjService->downloadPath($lpjDocument);

        return response()->download($path, PrivateFile::downloadName($lpjDocument->original_filename, 'lpj'));
    }

    public function extract(Request $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        try {
            $extraction = $this->lpjService->extract($lpjDocument, $request->user());
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Ekstraksi LPJ gagal.',
                'data' => $lpjDocument->fresh(['extraction']),
            ], 422);
        }

        return response()->json([
            'message' => 'Ekstraksi LPJ berhasil. Silakan tinjau hasil sebelum verifikasi.',
            'data' => $extraction->load(['committeeMembers', 'financialItems']),
        ]);
    }

    public function updateExtraction(Request $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        $validated = $request->validate([
            'activity_title' => ['nullable', 'string', 'max:255'],
            'activity_date' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'responsible_person' => ['nullable', 'string', 'max:150'],
            'implementation_results' => ['nullable', 'string'],
            'obstacles' => ['nullable', 'string'],
            'solutions' => ['nullable', 'string'],
            'evaluation_recommendations' => ['nullable', 'string'],
            'committee_members' => ['nullable', 'array'],
            'committee_members.*.member_name' => ['required_with:committee_members', 'string', 'max:150'],
            'committee_members.*.role_name' => ['nullable', 'string', 'max:100'],
            'financial_items' => ['nullable', 'array'],
            'financial_items.*.type' => ['required_with:financial_items', 'string', 'in:income,expense'],
            'financial_items.*.description' => ['required_with:financial_items', 'string', 'max:255'],
            'financial_items.*.amount' => ['required_with:financial_items', 'numeric', 'min:0'],
        ]);

        try {
            $extraction = $this->lpjService->updateExtraction($lpjDocument, $validated, $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Hasil ekstraksi LPJ berhasil diperbarui.',
            'data' => $extraction,
        ]);
    }

    public function verify(Request $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        try {
            $document = $this->lpjService->verify($lpjDocument, $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Hasil ekstraksi LPJ berhasil diverifikasi.',
            'data' => $document,
        ]);
    }

    public function reject(Request $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $document = $this->lpjService->reject($lpjDocument, $validated['reason'], $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Dokumen LPJ ditolak.',
            'data' => $document,
        ]);
    }

    public function reupload(Request $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,doc,docx', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'max:10240'],
        ]);

        try {
            $document = $this->lpjService->reupload($lpjDocument, $validated['document'], $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Dokumen LPJ berhasil diunggah ulang.',
            'data' => $document,
        ]);
    }

    public function revise(Request $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,doc,docx', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'max:10240'],
        ]);

        try {
            $revision = $this->lpjService->revise($lpjDocument, $validated['document'], $request->user());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Revisi LPJ berhasil dibuat.',
            'data' => $revision,
        ], 201);
    }
}
