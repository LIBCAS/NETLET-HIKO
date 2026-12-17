<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FieldHelp extends Model
{
    protected $table = 'field_help';

    protected $fillable = [
        'field_key', 'content_cs', 'content_en', 'updated_by_user_id',
        'updated_by_user_name', 'updated_by_tenant_id', 'updated_by_tenant_name',
    ];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
