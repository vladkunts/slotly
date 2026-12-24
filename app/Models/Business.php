<?php

namespace App\Models;

use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'timezone', 'capacity'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    protected $attributes = ['capacity' => 1];

    protected static function booted(): void
    {
        static::creating(function (Business $business) {
            $business->slug ??= Str::lower(Str::random(12));
            $business->timezone ??= config('slotly.default_timezone');
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(Slot::class);
    }

    public function displayName(): string
    {
        return $this->name ?: $this->owner->fullName();
    }

    public function calendarUrl(): string
    {
        return route('calendar', $this->slug);
    }
}
