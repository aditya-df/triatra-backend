<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\QuoteProduct;

class PriceCalculationRequestProducts extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_pcr_products'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'pcr_id',
        'quote_product_id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'gp_margin_standard_price',
        'gp_margin_bottom_price',
        'standard_price',
        'cogs',
        'bottom_price',
        'integration_status'
    ];

    // TODO: db connection
    protected $connection = 'crm';

    public function quoteProduct()
    {
        return $this->belongsTo(QuoteProduct::class, 'quote_product_id', 'id');
    }

    public function pcr()
    {
        return $this->belongsTo(PriceCalculationRequest::class, 'pcr_id', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
