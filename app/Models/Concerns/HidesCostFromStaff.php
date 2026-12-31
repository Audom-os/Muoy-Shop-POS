<?php

namespace App\Models\Concerns;

/** Leaves what the shop paid, and so its profit, out of JSON answers to accounts without the «cost» permission. */
trait HidesCostFromStaff
{
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        return auth()->user()?->allows('cost') === false
            ? array_diff_key($attributes, array_flip(['cost', 'cost_total', 'unit_cost', 'profit']))
            : $attributes;
    }
}
