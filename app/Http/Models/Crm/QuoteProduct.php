<?php
namespace App\Http\Models\Crm;

use Illuminate\database\Eloquent\Model;

class QuoteProduct extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_quote_products'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'quote_id',
        'product_name',
        'material_type',
        'storage_location',
        'customer_material_number',
        'description',
        'quote_product_id',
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
        'pricing_date'
    ];

    protected $connection = 'crm';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
