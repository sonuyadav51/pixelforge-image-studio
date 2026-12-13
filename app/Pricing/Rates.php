<?php

namespace App\Pricing;

use InvalidArgumentException;

/**
 * Prices in US dollars per 1M tokens, kept as the exact strings Pixelforge sends ("12.50").
 *
 * A generation is billed at the rates in force when Pixelforge created it, so we store the
 * `rates` from the generation object and always price a finished generation with those.
 */
final readonly class Rates
{
    public const KEYS = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    public function __construct(
        public string $inputText,
        public string $inputImage,
        public string $output,
        public string $reasoning,
    ) {}

    /**
     * @param  array<string, string>  $rates
     */
    public static function fromApi(array $rates): self
    {
        foreach (self::KEYS as $key) {
            if (! isset($rates[$key]) || ! is_numeric($rates[$key])) {
                throw new InvalidArgumentException("Missing or invalid rate: {$key}");
            }
        }

        return new self(
            inputText: (string) $rates['input_text_tokens'],
            inputImage: (string) $rates['input_image_tokens'],
            output: (string) $rates['output_tokens'],
            reasoning: (string) $rates['reasoning_tokens'],
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputText,
            'input_image_tokens' => $this->inputImage,
            'output_tokens' => $this->output,
            'reasoning_tokens' => $this->reasoning,
        ];
    }
}
