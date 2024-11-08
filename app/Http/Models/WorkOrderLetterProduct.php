<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\QuoteProduct;

class WorkOrderLetterProduct extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_spk_products'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'spk_id',
        'spk_product_crm_id',
        'quote_product_id',
        'quantity'
    ];

    protected $connection = 'crm';

    public function spk()
    {
        return $this->belongsTo(WorkOrderLetter::class, 'spk_id', 'id');
    }

    public function quoteProduct()
    {
        return $this->belongsTo(QuoteProduct::class, 'quote_product_id', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
