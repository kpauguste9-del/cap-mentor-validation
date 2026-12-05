<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedbackImport extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'filename' => 'encrypted'];
    }
}
