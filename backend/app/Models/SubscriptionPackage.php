<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPackage extends Model
{
    use HasFactory;

    protected $table = 'subscription_packages';

    protected $fillable = [
        'name',
        'badge',
        'description',
        'price_per_delivery',
        'weight_per_delivery',
        'items',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'price_per_delivery'  => 'decimal:2',
        'weight_per_delivery' => 'decimal:2',
        'items'               => 'array',
        'is_active'           => 'boolean',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'subscription_package_id');
    }
}
