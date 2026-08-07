<?php

namespace Init\VectorIndexing\Models;

use Illuminate\Database\Eloquent\Model;

class VectorIndexState extends Model
{
    protected $table = 'vector_index_states';

    public $incrementing = false;

    protected $keyType = 'string';
}
