<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class UserCore extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'users'; // Set the table name if it's different.

    protected $fillable = [
        'created_at',
        'updated_at',
        'name',
        'email_verified_at',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'remember_token',
        'current_team_id',
        'profile_photo_path',
        'ut_site_id',
    ];

    protected $connection = 'core-slave';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
