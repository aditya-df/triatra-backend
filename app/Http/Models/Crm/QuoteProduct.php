<?php
namespace App\Http\Models\Crm;

use App\Http\Models\PriceCalculationRequest;
use Illuminate\database\Eloquent\Model;

class QuoteProduct extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_quote_products'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'quote_id',
        'product_name',
        'part_number',
        'material_type',
        'storage_location',
        'customer_material_number',
        'description',
        'quote_product_id_crm',
        'quote_product_reference',
        'sales_price',
        'quantity',
        'amount',
        'tax',
        'extended_amount',
        'standard_prices',
        'discount',
        'cogs',
        'bottom_price',
        'pricing_date',
        'gp_margin_sales_price',
        'gp_margin_standard_price',
        'gp_margin_bottom_price',
        'material_group_product',
        'currency_product',
        'serial_number_product',
        'uom'
    ];

    protected $connection = 'crm';

    public function quote()
    {
        return $this->belongsTo(Quote::class, 'quote_id', 'id');
    }

    public function pcrProduct()
    {
        return $this->hasOne(PriceCalculationRequest::class, 'quote_product_id', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
