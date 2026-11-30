<?php

namespace App\Http\Controllers;

use App\Services\Subscribers\PortalCompanySelection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PortalCompanyController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['company_id' => ['required', 'integer', 'min:1']]);
        $company = PortalCompanySelection::companies($user)->findOrFail($data['company_id']);
        $request->session()->put(PortalCompanySelection::sessionKey($user), $company->id);

        return redirect()->route('app.gateway', status: 303);
    }
}
