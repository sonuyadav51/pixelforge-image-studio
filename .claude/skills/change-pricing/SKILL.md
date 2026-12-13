---
name: change-pricing
description: Checklist for any change to how money is calculated or charged, such as a new token type, a new size or quality, a different markup, rounding, credit packs or refunds. Use before editing app/Pricing, app/Billing, ApplyGenerationUpdate or the estimate UI.
---

# Changing pricing or charging

Money must stay exact, charged once, and free on failure. Follow these steps in order.

## 1. Find the right place

| Change | Where |
|---|---|
| New token type | `Pricing/TokenUsage`, `Pricing/Rates` (KEYS), `Pricing/CostCalculator`, `Pricing/Estimator`, migration for a new token column, `GenerationResource`, Generate page breakdown |
| New size or quality | Nothing in code: they come from `GET /v1/pricing`. Add a label in `Generate.vue` (`sizeLabels`, `qualityHints`) |
| Markup percent | `PIXELFORGE_MARKUP_PERCENT` env var, read by `Pricing/Markup` |
| Rounding rule | `Pricing/Markup::userCharge` only, and update README "Decisions" |
| Refunds, credit packs | `Billing/Ledger` (add a `LedgerType`), `CreditController::PACKS` |

## 2. Rules (the money-guard hook enforces the first)

- Integers in nanodollars. Parse decimal strings with `BigDecimal`, never `(float)` or `round()`.
- A finished generation is priced with the `rates` stored on it, never the current price list.
- Charging happens only in `ApplyGenerationUpdate::succeed`, inside the locked transaction.
- A new ledger movement per generation needs its own `LedgerType` so the unique index still
  prevents doubles.

## 3. Tests first

- Unit test in `tests/Unit/Pricing` with exact integers worked out by hand in a comment.
- If charging changes: a webhook test in `tests/Feature/Webhooks` (duplicate, out of order, failed).
- If the estimate changes: `EstimatorTest` and the `/estimate` test in `GeneratePageTest`.

## 4. Before the PR

- `php artisan test --compact`, `vendor/bin/phpstan`, `vendor/bin/pint --dirty`.
- Ask the `money-reviewer` agent to review the diff.
- If production data is affected, run the `reconcile` skill after deploying.
