<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'business_id',
        'hs_code_id',
        'hs_code',
        'name',
        'sku',
        'description',
        'uom',
        'sale_type',
        'unit_price',
        'default_tax_rate',
        'tax_rate_label',
        'sro_schedule_no',
        'sro_item_serial',
        'retail_price',
        'is_active',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'default_tax_rate' => 'decimal:2',
        'retail_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function displayTaxRate(): string
    {
        if (!empty($this->tax_rate_label)) {
            return (string) $this->tax_rate_label;
        }

        return number_format((float) ($this->default_tax_rate ?? 18.00), 2) . '%';
    }

    public function hsCode(): BelongsTo
    {
        return $this->belongsTo(HsCode::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}
