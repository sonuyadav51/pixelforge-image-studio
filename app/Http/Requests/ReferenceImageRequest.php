<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * First line of defence for uploads: a real file, at most 5 MB, whose extension AND detected
 * content type are PNG, JPEG or WebP (SVG and everything else refused). StoreReferenceImage then
 * reads the image header itself and re-encodes the pixels.
 */
class ReferenceImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $maxKilobytes = (int) config('pixelforge.reference_uploads.max_kilobytes');

        return [
            'file' => ['required', 'file', "max:{$maxKilobytes}", 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.max' => 'Images can be at most 5 MB.',
            'file.mimes' => 'Upload a PNG, JPEG or WebP image.',
            'file.mimetypes' => 'Upload a PNG, JPEG or WebP image.',
        ];
    }
}
