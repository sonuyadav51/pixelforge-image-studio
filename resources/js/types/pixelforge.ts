/** An amount of money: a short display value and the exact 9-decimal value. */
export type Money = {
    display: string;
    exact: string;
};

export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type TokenCounts = {
    input_text: number;
    input_image: number;
    output: number;
    reasoning: number;
};

export type Generation = {
    id: number;
    status: GenerationStatus;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimated_min: Money;
    estimated_max: Money;
    charged: Money | null;
    provider_cost: Money | null;
    tokens: TokenCounts | null;
    error_code: string | null;
    error_message: string | null;
    retry_reason: string | null;
    next_retry_at: string | null;
    image_url: string | null;
    download_url: string | null;
    image_stored: boolean;
    image_expired: boolean;
    pixelforge_id: string | null;
    created_at: string;
    started_at: string | null;
    completed_at: string | null;
};

export type Pricing = {
    sizes: string[];
    qualities: string[];
    rates: Record<
        | 'input_text_tokens'
        | 'input_image_tokens'
        | 'output_tokens'
        | 'reasoning_tokens',
        string
    >;
    output_tokens: Record<string, Record<string, number>>;
    reasoning_tokens: Record<string, { min: number; max: number }>;
    markup_percent: number;
    limits: {
        max_prompt_characters: number;
        max_reference_images: number;
        characters_per_text_token: number;
        tokens_per_reference_image: number;
        default_size: string;
        default_quality: string;
        upload_max_kilobytes: number;
        uploads_base_url: string;
    };
};

type EstimateTokens = {
    inputText: number;
    inputImage: number;
    output: number;
    reasoning: number;
};

export type Estimate = {
    min: Money;
    max: Money;
    tokens: { min: EstimateTokens; max: EstimateTokens };
    max_by_quality: Record<string, Money>;
    line_costs: Record<
        'inputText' | 'inputImage' | 'output' | 'reasoning',
        { min: Money; max: Money }
    >;
    can_afford: boolean;
    short_by: Money;
};
