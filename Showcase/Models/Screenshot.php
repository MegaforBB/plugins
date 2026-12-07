<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use Illuminate\Database\Eloquent\Model;

class Screenshot extends Model
{
    protected $table = 'showcase_screenshots';
    public $timestamps = false;
    protected $fillable = ['item_id', 'path', 'sort_order'];
}
