<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChangeAslaasNoRequest extends Model
{
    protected $fillable = [
        'company_id',
        'agent_id',
        'account_id',
        'account_no',
        'old_aslaas_no',
        'new_aslaas_no',
        'status',
        'synced_at',
    ];
}
