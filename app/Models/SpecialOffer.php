<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SpecialOffer extends Model
{
    use HasFactory;

    /**
     * What a whole trip can cost, in shekels.
     */
    public const int MIN_PRICE = 5;

    public const int MAX_PRICE = 5000;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'request_id',
        'driver_id',
        'price_ils',
        'notes',
        'status',
        'client_mutation_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'price_ils' => 'decimal:2',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(SpecialRequest::class, 'request_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'offer_id');
    }

    /**
     * Once the rider chooses an offer, only the rider and that driver can write to each other.
     */
    public function isChatOpen(): bool
    {
        return $this->request->status === 'open' || $this->request->accepted_offer_id === $this->id;
    }

    public function getStatusArabicAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد المراجعة',
            'accepted' => 'تم قبول العرض',
            'rejected' => 'انتهى هذا العرض',
            default => 'غير محدد',
        };
    }

    /**
     * Privacy Policy Enforcement:
     * Rider phone is unlocked for the driver ONLY once this specific offer is accepted.
     */
    public function getRiderPhoneForDriverAttribute(): ?string
    {
        if ($this->status !== 'accepted') {
            return null;
        }

        return $this->request?->rider?->phone;
    }

    /**
     * The same rule the other way round: the rider sees the driver's phone once they accept this offer.
     */
    public function getDriverPhoneForRiderAttribute(): ?string
    {
        if ($this->status !== 'accepted') {
            return null;
        }

        return $this->driver?->phone;
    }
}
