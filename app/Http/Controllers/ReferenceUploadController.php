<?php

namespace App\Http\Controllers;

use App\Actions\StoreReferenceImage;
use App\Http\Requests\ReferenceImageRequest;
use App\Models\ReferenceUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReferenceUploadController extends Controller
{
    public function store(ReferenceImageRequest $request, StoreReferenceImage $store): JsonResponse
    {
        $upload = $store->handle($request->user(), $request->file('file'));

        return response()->json([
            'id' => $upload->uuid,
            'url' => $upload->url,
            'width' => $upload->width,
            'height' => $upload->height,
            'bytes' => $upload->bytes,
        ], 201);
    }

    /**
     * Remove an upload the user no longer wants. One already used in a generation stays (it is
     * part of that generation's record) and is only detached from the form.
     */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $upload = ReferenceUpload::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->firstOrFail();

        if ($upload->used_at === null) {
            Storage::disk($upload->disk)->delete($upload->path);
            $upload->delete();
        }

        return response()->json(['deleted' => $upload->used_at === null]);
    }
}
