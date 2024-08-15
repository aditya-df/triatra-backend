<?php
namespace App\Http\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $table = 'ms_customers';
    protected $fillable = ['created_by', 'created_at', 'updated_by', 'updated_at', 'code', 'company_name'];
    protected $connection = 'customer';

    public function customerStorage()
    {
        return $this->hasMany(CustomerStorage::class, 'customer_id', 'id');
    }
}
