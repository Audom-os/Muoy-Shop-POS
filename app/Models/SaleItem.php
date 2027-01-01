<?php

namespace App\Models;

use App\Models\Concerns\HidesCostFromStaff;
use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use HidesCostFromStaff;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_price' => 'float', 'unit_cost' => 'float', 'line_total' => 'float', 'discount' => 'float', 'quantity' => 'integer', 'free_quantity' => 'integer'];
    }
}
