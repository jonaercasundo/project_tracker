<?php

namespace App\Models;

use Database\Factories\PplFactoryCostLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PplFactoryCostLine extends Model
{
    /** @use HasFactory<PplFactoryCostLineFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id', 'ppl_form_id', 'catalog_item_id', 'project_item_id', 'keystage_id', 'implementation_item_id', 'implementation_package_id', 'implementation_keystage_id', 'project_code', 'project_title', 'lot_number', 'region', 'item_code', 'description', 'unit',
        'supplier_name', 'quantity', 'unit_cost', 'currency', 'exchange_rate_php', 'cost_type',
        'source_reference', 'source_allocation_key',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'exchange_rate_php' => 'decimal:6',
        ];
    }

    public function pplForm(): BelongsTo
    {
        return $this->belongsTo(PplForm::class);
    }

    public function projectItem(): BelongsTo
    {
        return $this->belongsTo(ProjectItem::class, 'project_item_id');
    }

    public function keyStage(): BelongsTo
    {
        return $this->belongsTo(BiddingKeyStage::class, 'keystage_id');
    }
}
