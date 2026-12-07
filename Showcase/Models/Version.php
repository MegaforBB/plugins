<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use Illuminate\Database\Eloquent\Model;

class Version extends Model
{
    protected $table = 'showcase_versions';
    protected $fillable = ['item_id', 'user_id', 'version', 'changelog', 'file_stored', 'file_orig_name', 'file_ext', 'file_size', 'file_sha256', 'download_url', 'compat_min', 'compat_max', 'status', 'download_count'];
}
