<?php

namespace Init\VectorIndexing\Models;

use Illuminate\Database\Eloquent\Model;

class VectorIndexSync extends Model
{
    protected $table = 'vector_index_syncs';

    public $incrementing = false;

    protected $keyType = 'string';
}
