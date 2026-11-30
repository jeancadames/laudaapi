<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Services\Billing\BusinessContractPeriods;
use App\Services\Subscribers\CompanyContextResolver;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SubscriberSubscriptionController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        $company = $this->resolveCompany($user);
        if (! $company || ! $company->subscriber_id) {
            return redirect()->route('subscriber')
                ->with('error', 'No tienes compañía/suscriptor asignado.');
        }

        $subscription = Subscription::query()->preferBusinessContract()
            ->where('subscriber_id', $company->subscriber_id)
            ->latest('id')
            ->first();

        $items = collect();
        if ($subscription) {
            $items = SubscriptionItem::query()
                ->where('subscription_id', $subscription->id)
                ->orderByDesc('id')
                ->get(['id', 'service_id', 'status', 'quantity', 'meta', 'created_at']);

            $serviceIds = $items->pluck('service_id')->unique()->values()->all();

            $services = empty($serviceIds)
                ? collect()
                : Service::query()
                    ->whereIn('id', $serviceIds)
                    ->get(['id', 'title', 'slug', 'icon', 'short_description'])
                    ->keyBy('id');

            $items = $items->map(function ($it) use ($services) {
                $s = $services->get($it->service_id);

                return [
                    'id' => $it->id,
                    'service_id' => $it->service_id,
                    'service' => $s ? [
                        'title' => $s->title,
                        'slug' => $s->slug,
                        'icon' => $s->icon,
                        'short_description' => $s->short_description,
                    ] : null,
                    'status' => data_get($it->meta, 'source') === 'business_contract'
                        ? ($it->isActive() ? 'Incluido en Business' : 'Business: revisar cobertura') : $it->status,
                    'quantity' => $it->quantity,
                    'created_at' => optional($it->created_at)->toDateTimeString(),
                ];
            })->values();
        }

        $businessPeriod = BusinessContractPeriods::forSubscription($subscription);

        return Inertia::render('Subscriber/Subscription/Show', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'currency' => $company->currency,
                'timezone' => $company->timezone,
            ],
            'subscription' => $subscription ? [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'billing_cycle' => $subscription->billing_cycle,
                'currency' => $subscription->currency,
                'trial_ends_at_human' => $subscription->trial_ends_at?->format('Y-m-d'),
                'period_start_human' => $businessPeriod['start'] ?? $subscription->current_period_start?->format('Y-m-d'),
                'period_end_human' => $businessPeriod['end'] ?? $subscription->current_period_end?->format('Y-m-d'),
                'ends_at_human' => $subscription->ends_at?->format('Y-m-d'),
                'starts_at_human' => $subscription->starts_at?->format('Y-m-d'),
            ] : null,
            'items' => $items,
        ]);
    }

    private function resolveCompany($user): ?Company
    {
        return app(CompanyContextResolver::class)->resolve($user);
    }
}
