<?php

namespace App\Pixelforge;

use RuntimeException;

/**
 * GET /v1/pricing failed and nothing is cached: we cannot price, so we must not send anything.
 */
final class PricingUnavailable extends RuntimeException {}
