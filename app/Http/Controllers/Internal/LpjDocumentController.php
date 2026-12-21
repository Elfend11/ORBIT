<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lpj\LpjDocumentFileRequest;
use App\Http\Requests\Lpj\LpjDocumentFilterRequest;
use App\Http\Requests\Lpj\RejectLpjDocumentRequest;
use App\Http\Requests\Lpj\StoreLpjDocumentRequest;
use App\Http\Requests\Lpj\UpdateLpjExtractionRequest;
use App\Models\LpjDocument;
use App\Services\LpjService;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LpjDocumentController extends Controller
{
    public function __construct(private readonly LpjService $lpjService)
    {
    }

    public function index(LpjDocumentFilterRequest $request): JsonResponse
    {
        $this->authorize('viewAny', LpjDocument::class);

        return response()->json($this->lpjService->list($request->validated()));
    }

    public function store(StoreLpjDocumentRequest $request): JsonResponse
    {
        $this->authorize('create', LpjDocument::class);

        $validated = $request->validated();

        try {
            $document = $this->lpjService->store($validated['document'], (int) $validated['activity_id'], $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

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

    public function updateExtraction(UpdateLpjExtractionRequest $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        try {
            $extraction = $this->lpjService->updateExtraction($lpjDocument, $request->validated(), $request->user());
        } catch (RuntimeException $e) {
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
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Hasil ekstraksi LPJ berhasil diverifikasi.',
            'data' => $document,
        ]);
    }

    public function reject(RejectLpjDocumentRequest $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        try {
            $document = $this->lpjService->reject($lpjDocument, $request->validated('reason'), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Dokumen LPJ ditolak.',
            'data' => $document,
        ]);
    }

    public function reupload(LpjDocumentFileRequest $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        try {
            $document = $this->lpjService->reupload($lpjDocument, $request->validated('document'), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Dokumen LPJ berhasil diunggah ulang.',
            'data' => $document,
        ]);
    }

    public function revise(LpjDocumentFileRequest $request, LpjDocument $lpjDocument): JsonResponse
    {
        $this->authorize('update', $lpjDocument);

        try {
            $revision = $this->lpjService->revise($lpjDocument, $request->validated('document'), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Revisi LPJ berhasil dibuat.',
            'data' => $revision,
        ], 201);
    }
}
