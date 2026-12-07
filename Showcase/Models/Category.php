<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'showcase_categories';
    public $timestamps = false;
    protected $fillable = ['slug', 'name', 'type', 'icon', 'sort_order', 'is_active'];
}
