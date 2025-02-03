<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\QuoteProduct;

class PriceCalculationRequestProduct extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_pcr_products'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'contract_id',
        'quote_product_id',
        'contract_product_number_crm_id',
        'storage_location',
        'material_group',
        'product',
        'brand',
        'unit',
        'customer_material_number',
        'part_number_component',
        'decription',
        'quantity',
        'quantity_min',
        'quantity_max',
        'product_type',
        'working_hours',
        'working_period_per_month',
        'manpower_resource',
        'cogs',
        'bottom_price',
        'standard_price',
        'amount_bottom_price',
        'amount_standard_price',
        'amount_sales_price',
        'tax',
        'extended_amount',
        'gp_margin_standadard_price',
        'gp_margin_bottom_price',
        "gp_margin_sales_price",
        'dicount',
        'pricing_date'
    ];

    protected $connection = 'crm';

    public function quoteProduct()
    {
        return $this->belongsTo(QuoteProduct::class, 'quote_product_id', 'id');
    }

    public function contract()
    {
        return $this->belongsTo(Contracts::class, 'pcr_id', 'id');
    }

}
