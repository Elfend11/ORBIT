<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicContent\PublicContentRequest;
use App\Http\Requests\PublicContent\PublicContentUpdateRequest;
use App\Models\PublicContent;
use App\Services\PublicContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicContentController extends Controller
{
    public function __construct(private readonly PublicContentService $publicContentService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PublicContent::class);

        return response()->json($this->publicContentService->list([
            'status' => $request->string('status')->toString() ?: null,
            'search' => $request->string('search')->toString() ?: null,
            'per_page' => $request->integer('per_page', 15),
        ]));
    }

    public function store(PublicContentRequest $request): JsonResponse
    {
        $this->authorize('create', PublicContent::class);

        $content = $this->publicContentService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Konten publik berhasil dibuat.',
            'data' => $content,
        ], 201);
    }

    public function show(PublicContent $publicContent): JsonResponse
    {
        $this->authorize('view', $publicContent);

        return response()->json([
            'data' => $this->publicContentService->loadRelations($publicContent),
        ]);
    }

    public function update(PublicContentUpdateRequest $request, PublicContent $publicContent): JsonResponse
    {
        $this->authorize('update', $publicContent);

        $content = $this->publicContentService->update($publicContent, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Konten publik berhasil diperbarui.',
            'data' => $content,
        ]);
    }

    public function destroy(Request $request, PublicContent $publicContent): JsonResponse
    {
        $this->authorize('delete', $publicContent);

        $this->publicContentService->delete($publicContent, $request->user());

        return response()->json(['message' => 'Konten publik dihapus.']);
    }
}
