<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One company setting (see App\Support\Settings for the list and what each one controls). */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'updated_by'];
}
