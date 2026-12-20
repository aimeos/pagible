<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

use Aimeos\Cms\Controllers\AssetController;
use Aimeos\Cms\Controllers\LinkController;
use Aimeos\Cms\Http\Middleware\ServeSignedAsset;
use Aimeos\Cms\Utils;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;


Route::group( Utils::routeGroup(), function() {
    Route::match( ['GET', 'HEAD'], 'cmsasset/{page}/{file}/{variant?}', [AssetController::class, 'show'] )
        ->where( 'variant', '[0-9]+' )
        ->middleware( [ServeSignedAsset::class, 'web', 'throttle:cms-asset'] )
        ->name( 'cms.asset' );

    // the signature is checked after the rate limit so invalid links can't be guessed,
    // the grant is stored in a signed cookie, so no session is required
    Route::get( 'cmslink', [LinkController::class, 'show'] )
        ->middleware( ['throttle:cms-link', ValidateSignature::class] )
        ->name( 'cms.link' );
} );
