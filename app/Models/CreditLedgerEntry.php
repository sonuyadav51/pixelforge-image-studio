<?php

namespace App\Models;

use App\Enums\LedgerType;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $generation_id
 * @property LedgerType $type
 * @property int $amount
 * @property string $description
 */
#[Guarded(['id'])]
#[Table('credit_ledger')]
class CreditLedgerEntry extends Model
{
    protected function casts(): array
    {
        return [
            'type' => LedgerType::class,
            'amount' => 'integer',
        ];
    }
}
