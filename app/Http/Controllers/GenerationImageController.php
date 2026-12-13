<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a generation's image to its owner: our stored copy when we have it, otherwise a redirect
 * to Pixelforge's signed link while that still works. ?download=1 saves it as a file.
 */
class GenerationImageController extends Controller
{
    public function __invoke(Request $request, Generation $generation): Response|RedirectResponse
    {
        abort_unless($generation->user_id === $request->user()->id, 404);

        $filename = 'pixelforge-'.$generation->id.'.png';

        if ($generation->image_path !== null && Storage::disk('local')->exists($generation->image_path)) {
            $headers = ['Cache-Control' => 'private, max-age=86400'];

            return $request->boolean('download')
                ? Storage::disk('local')->download($generation->image_path, $filename, $headers)
                : Storage::disk('local')->response($generation->image_path, $filename, $headers);
        }

        abort_unless($generation->hasViewableImage(), 404);

        return redirect()->away((string) $generation->image_url);
    }
}
