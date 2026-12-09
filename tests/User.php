<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace App\Models;


class User extends \Illuminate\Foundation\Auth\User
{
    use \Aimeos\Cms\Concerns\CashierAccess;
    use \Aimeos\Cms\Concerns\HasCmsPermissions;

    protected $attributes = [
        'name' => '',
        'email' => '',
        'password' => '',
        'cmsperms' => '[]',
        'cmsdata' => null,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'cmsperms',
        'cmsdata',
    ];

    protected $casts = [
        'cmsperms' => 'array',
        'email_verified_at' => 'datetime',
    ];


    public function getTenantIdAttribute( mixed $value ) : string
    {
        return (string) ( $value ?? 'test' );
    }

}
