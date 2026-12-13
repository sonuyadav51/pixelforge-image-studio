<?php

namespace App\Http\Requests;

use App\Models\ReferenceUpload;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The same rules Pixelforge applies, so we never send a request it would reject.
 * Sizes and qualities come from the live price list.
 */
class GenerationRequest extends FormRequest
{
    public const MAX_PROMPT_CHARACTERS = 4000;

    public const MAX_REFERENCE_IMAGES = 4;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Each reference image is billed 765 tokens, so the same URL twice would cost twice for nothing.
     * (Prompts are already trimmed by Laravel's TrimStrings middleware; every 4 characters is a token.)
     */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('reference_images'))) {
            $urls = array_map(fn ($url) => is_string($url) ? trim($url) : $url, $this->input('reference_images'));
            $this->merge(['reference_images' => array_values(array_unique($urls, SORT_REGULAR))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pricing = app(PixelforgeClient::class)->pricing();

        return [
            'prompt' => [$this->isEstimate() ? 'nullable' : 'required', 'string', 'max:'.self::MAX_PROMPT_CHARACTERS],
            'size' => ['required', Rule::in($pricing->sizes())],
            'quality' => ['required', Rule::in($pricing->qualities())],
            'reference_images' => ['array', 'max:'.self::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['required', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * Uploaded images live on our own storage domain: only the user who uploaded one may use it.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $base = rtrim(Storage::disk((string) config('pixelforge.reference_uploads.disk'))->url(''), '/').'/';

            foreach ((array) $this->input('reference_images', []) as $index => $url) {
                if (! is_string($url) || ! str_starts_with($url, $base)) {
                    continue;
                }

                $owned = ReferenceUpload::query()
                    ->where('url', $url)
                    ->where('user_id', $this->user()?->id)
                    ->exists();

                if (! $owned) {
                    $validator->errors()->add("reference_images.{$index}", 'This uploaded image was not found in your account. Upload it again.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference_images.max' => 'You can add at most 4 reference images.',
            'reference_images.*.url' => 'Each reference image must be a full http or https link.',
            'reference_images.*.required' => 'Fill in or remove the empty reference image.',
        ];
    }

    public function prompt(): string
    {
        return (string) $this->validated('prompt', '');
    }

    /**
     * @return list<string>
     */
    public function referenceImages(): array
    {
        return array_values($this->validated('reference_images', []));
    }

    private function isEstimate(): bool
    {
        return $this->routeIs('estimate');
    }
}
