<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\Quote;

class PriceCalculationRequest extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_pcrs'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'quote_id',
        'contract_id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'pcr_header_id_crm',
        'pcr_description',
        'attachment_pcr',
        'need_support_ho',
        'latest_status',
        'approval_id',
        'total_gp_margin_standard_price',
        'total_gp_margin_bottom_price',
        'total_standard_price',
        'total_cogs',
        'total_bottom_price',
        'valid_through',
        'leadtime',
        'leadtime_detail',
        'delivery_term',
        'delivery_term_detail',
        'warranty',
        'specification',
        'specification_detail',
        'detail_component_data',
        'scope_resp_company',
        'scope_resp_customer',
        'illustration',
        'calculation_price_file',
        'stripe_down_report_file',
        'integration_status',
        'attachment_quote_lembar_2'
    ];

    protected $connection = 'crm';

    public function quote()
    {
        return $this->belongsTo(Quote::class, 'quote_id', 'id');
    }

    public function approval()
    {
        return $this->belongsTo(Approval::class, 'approval_id', 'id');
    }

    public function contract()
    {
        return $this->belongsTo(Contracts::class, 'contract_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(PriceCalculationRequestProduct::class, 'pcr_id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}