<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class LocationEmployee extends Pivot
{
    protected $table = 'location_employees';

    public $incrementing = false;
}
