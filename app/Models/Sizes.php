<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sizes extends Model
{
    protected $table = 'sizes';

    protected $fillable = [
        'label',
        'image',
        'width',
        'height',
        'price',
        'minimum_floor_price',
        'status',
        'frame_type'
    ];
}
