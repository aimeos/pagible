<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Models;

use Aimeos\Cms\Concerns\Connection;
use Aimeos\Cms\Concerns\Tenancy as HasTenancy;
use Illuminate\Database\Eloquent\Model;


/**
 * Tenant value of a registered setting, overwriting the configuration value.
 *
 * Use Settings::get() and Settings::save() instead of this model.
 *
 * @property string $tenant_id
 * @property string $key
 * @property mixed $value
 * @property string $editor
 */
class Setting extends Model
{
    use Connection;
    use HasTenancy;

    protected $table = 'cms_settings';
    protected $casts = ['value' => 'json'];
}
