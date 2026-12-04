<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One shopper action on the website, such as a page view or an item added to the cart.
 */
#[Fillable(['name', 'session_id', 'locale', 'properties', 'created_at'])]
class AnalyticsEvent extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
