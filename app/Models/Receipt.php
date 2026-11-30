<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Receipt extends Model
{
    protected $fillable = [
        'uuid',
        'receipt_number',
        'type',
        'paper_width',
        'theme_id',
        'store_name',
        'store_address',
        'store_phone',
        'receipt_date',
        'receipt_time',
        'table_number',
        'cashier_name',
        'items',
        'subtotal',
        'tax_amount',
        'grand_total',
    ];

    protected $casts = [
        'items' => 'array',
        'receipt_date' => 'date',
        'subtotal' => 'integer',
        'tax_amount' => 'integer',
        'grand_total' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }
}