<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['starts_at', 'capacity', 'is_open'])]
class Slot extends Model
{
    /** @use HasFactory<SlotFactory> */
    use HasFactory;

    public const DURATION_MINUTES = 60;

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'is_open' => 'boolean'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function confirmedBookings(): HasMany
    {
        return $this->bookings()->where('status', BookingStatus::Confirmed);
    }

    /** Display filter only. BookSlot repeats these checks under a row lock. */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_open', true)
            ->where('starts_at', '>', now())
            ->whereRaw(
                'capacity > (select count(*) from bookings where bookings.slot_id = slots.id and bookings.status = ?)',
                [BookingStatus::Confirmed->value],
            );
    }

    public function localStart(): CarbonImmutable
    {
        return $this->starts_at->setTimezone($this->business->timezone);
    }
}
