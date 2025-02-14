<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\QuoteProduct;

class ContractProduct extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_contract_products'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'contract_id',
        'quote_product_id',
        'contract_product_number_crm_id',
        'product_type',
        'material_type',
        'material_group',
        'part_number',
        'product_name',
        'customer_material_number',
        'part_number_component',
        'brand',
        'unit',
        'product_description',
        'storage_location',
        'quantity',
        'quantity_min',
        'quantity_max',
        'working_hours',
        'working_period_per_month',
        'manpower_resource',
        'cogs',
        'bottom_price',
        'standard_price',
        'sales_price',
        'amount_bottom_price',
        'amount_standard_price',
        'amount_sales_price',
        'tax',
        'extended_amount',
        'gp_margin_standard_price',
        'gp_margin_bottom_price',
        "gp_margin_sales_price",
        'discount',
        'pricing_date',
        'integration_status'
    ];

    protected $connection = 'crm';

    public function quoteProduct()
    {
        return $this->belongsTo(QuoteProduct::class, 'quote_product_id', 'id');
    }

    public function contract()
    {
        return $this->belongsTo(Contracts::class, 'contract_id', 'id');
    }

}
