<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use HasFactory;

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'student_id', 'type', 'description', 'amount', 'due_date', 'status', 'source_type', 'source_id',
        'created_by', 'creation_key', 'creation_fingerprint', 'cancelled_at', 'cancelled_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_date' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(MealSubscription::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(InvoicePayment::class);
    }

    public function isSourceLinked(): bool
    {
        if ($this->type !== 'tuition' || $this->source_type !== null || $this->source_id !== null) {
            return true;
        }

        return array_key_exists('subscription_exists', $this->getAttributes())
            ? (bool) $this->getAttribute('subscription_exists') : $this->subscription()->exists();
    }

    public function isManageable(): bool
    {
        return $this->status === self::STATUS_UNPAID && ! $this->isSourceLinked();
    }
}
