<?php

use App\Http\Controllers\BusinessCommercial\CapacityController;
use App\Http\Controllers\BusinessCommercial\CommercialController;
use App\Services\BusinessIdentity\AssistantInventoryGrant;
use App\Services\BusinessIdentity\ManagedPilotAccess;
use App\Services\BusinessIdentity\SocialLeadDestination;
use App\Services\BusinessIdentity\TreasuryCompanyPair;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/api/business/identity/social/lead-destination', function (Request $request, SocialLeadDestination $destination) {
    $data = $request->validate(['token' => ['required', 'string', 'max:16384']]);

    return response()->json($destination->authorize($data['token']))->header('Cache-Control', 'private, no-store');
});

Route::post('/api/business/identity/tesoreria/company-pair', function (Request $request, TreasuryCompanyPair $pair) {
    $pair->authorize($request->validate(['token' => ['required', 'string', 'max:16384']])['token']);

    return response()->noContent()->header('Cache-Control', 'private, no-store');
});

Route::post('/api/business/identity/asistente/inventory-grant', function (Request $request, AssistantInventoryGrant $grant) {
    return response()->json($grant->issue($request->validate(['token' => ['required', 'string', 'max:16384']])['token']))
        ->header('Cache-Control', 'private, no-store');
});

Route::post('/api/business/identity/{peer}/access', function (Request $request, ManagedPilotAccess $access, string $peer) {
    $access->verify($peer, $request->validate(['token' => ['required', 'string', 'max:16384']])['token']);

    return response()->noContent()->header('Cache-Control', 'private, no-store');
})->whereIn('peer', ['social', 'crm', 'rrhh', 'asistente']);

Route::post('/api/business/commercial/v1/{service}', CommercialController::class)
    ->whereIn('service', ['ecf', 'pos', 'bys', 'cumplimiento'])
    ->middleware('throttle:120,1')->name('business.commercial.exchange');

Route::post('/api/business/capacity/v1/{service}', CapacityController::class)
    ->whereIn('service', ['ecf', 'pos', 'bys', 'cumplimiento'])
    ->middleware('throttle:120,1')->name('business.capacity.exchange');
