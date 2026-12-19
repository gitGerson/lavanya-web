<?php

use App\Http\Controllers\Api\V1\ReadOnlyResourceController;
use App\Http\Controllers\FormController;
use Illuminate\Support\Facades\Route;

Route::get('/hello', function() {
    return response()->json(['hello' => 'world']);
});

Route::prefix('form')->group(function () {
    Route::get('venue-types', [FormController::class, 'getVenueTypes'])->name('form.venue-types');
    Route::get('venues', [FormController::class, 'getVenue'])->name('form.venues');
    Route::get('caterings', [FormController::class, 'getCaterings'])->name('form.caterings');
    Route::get('vendor-categories', [FormController::class, 'getVendorCategories'])->name('form.vendor-categories');
    Route::get('vendors', [FormController::class, 'getVendors'])->name('form.vendors');
    Route::get('discounts', [FormController::class, 'getDiscounts'])->name('form.discounts');
    Route::post('wedding', [FormController::class, 'postWedding'])->name('form.wedding');
});

Route::prefix('v1')->middleware('static.token')->group(function () {
    Route::get('endpoints', [ReadOnlyResourceController::class, 'endpoints'])->name('api.v1.endpoints');
    Route::get('{resource}', [ReadOnlyResourceController::class, 'index'])
        ->whereIn('resource', ReadOnlyResourceController::resourceNames())
        ->name('api.v1.index');
    Route::get('{resource}/{id}', [ReadOnlyResourceController::class, 'show'])
        ->whereIn('resource', ReadOnlyResourceController::resourceNames())
        ->name('api.v1.show');
});
