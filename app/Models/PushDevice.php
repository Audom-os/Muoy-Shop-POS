<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone with the app, or a browser, that is told about new orders (App\Support\Push). */
class PushDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['address'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
