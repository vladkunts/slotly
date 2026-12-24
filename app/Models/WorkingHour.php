<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Minutes are counted from local midnight in the business timezone. */
#[Fillable(['weekday', 'start_minute', 'end_minute'])]
class WorkingHour extends Model {}
