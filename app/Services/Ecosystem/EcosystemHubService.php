<?php

namespace App\Services\Ecosystem;

use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Services\BusinessIdentity\CentralIdentityService;
use App\Services\BusinessIdentity\CentralMembership;
use App\Services\BusinessIdentity\IdentityToken;
use App\Services\BusinessIdentity\ManagedPilotAccess;
use App\Services\LaudaErp\ServiceAccessResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EcosystemHubService
{
    public function __construct(
        private readonly ServiceAccessResolver $accessResolver,
        private readonly CentralMembership $membership,
    ) {}

    public function groupsFor(
        User $user,
        Company $company
    ): array {
        $groups = collect(
            config('ecosystem_hub.groups', [])
        )->reject(fn (array $group, string $key) => $key === 'people_operations'
            && ! ManagedPilotAccess::includes($company, 'rrhh'));

        $serviceKeys = $groups
            ->flatMap(
                fn (array $group) => collect($group['solutions'] ?? [])
                    ->pluck('service_key')
            )
            ->filter()
            ->unique()
            ->values();

        $services = Service::query()
            ->whereIn('service_key', $serviceKeys)
            ->get()
            ->keyBy('service_key');

        $result = $groups
            ->map(
                fn (array $group, string $groupKey) => $this->buildGroup(
                    $groupKey,
                    $group,
                    $services,
                    $user,
                    $company
                )
            )
            ->sortBy('sort_order')
            ->values()
            ->all();

        $tools = app(FiscalPortalTools::class)->available($user, $company);
        if ($tools) {
            $result[] = [
                'key' => 'herramientas_fiscales', 'title' => 'Herramientas fiscales', 'description' => null,
                'sort_order' => 60, 'solutions' => array_values($tools),
            ];
        }

        return $result;
    }

    private function buildGroup(
        string $groupKey,
        array $group,
        Collection $services,
        User $user,
        Company $company
    ): array {
        $solutions = collect(
            $group['solutions'] ?? []
        )
            ->map(
                fn (array $definition, string $solutionKey) => $this->buildSolution(
                    $solutionKey,
                    $definition,
                    $services->get(
                        $definition['service_key'] ?? null
                    ),
                    $user,
                    $company
                )
            )
            ->sortBy('sort_order')
            ->values()
            ->all();

        return [
            'key' => $groupKey,
            'title' => $group['title'] ?? $groupKey,
            'description' => $group['description'] ?? null,
            'sort_order' => (int) ($group['sort_order'] ?? 0),
            'solutions' => $solutions,
        ];
    }

    private function buildSolution(
        string $solutionKey,
        array $definition,
        ?Service $service,
        User $user,
        Company $company
    ): array {
        $integration = (string) (
            $definition['integration'] ?? 'external'
        );

        $entitled = $service
            ? $this->accessResolver->userCanAccess(
                $user,
                $company,
                $service
            )
            : false;

        $managedService = $service && in_array($service->service_key, ManagedPilotAccess::SERVICES, true);
        $managedPilot = $managedService && ManagedPilotAccess::includes($company, $service->service_key);
        $usesBusinessIdentity = $managedPilot || ($service && ! $managedService
            && config('business_identity.enabled') && in_array($service->service_key, IdentityToken::SERVICES, true));
        $ready = $this->integrationReady($definition, $service, $usesBusinessIdentity);

        if ($managedPilot && $entitled) {
            try {
                app(ManagedPilotAccess::class)->authorize($user, $company, $service->service_key);
            } catch (HttpException) {
                $entitled = false;
            }
        }

        if (
            $integration === 'managed'
            && $service
            && $service->active
        ) {
            $state = $entitled
                ? 'active_managed'
                : 'available';
        } elseif (! $service || ! $ready) {
            $state = 'integration_pending';
        } else {
            $state = $entitled
                ? 'active'
                : 'available';
        }

        $launchUrl = null;
        $connectUrl = null;
        $connectionState = 'not_required';
        $connectionAction = null;

        if (($definition['launchable'] ?? false) && $entitled && $ready && $service) {
            if ($usesBusinessIdentity) {
                $connectionState = $this->businessConnectionState($user, $company, $service);
                $connectionAction = match ($connectionState) {
                    'ready' => 'open',
                    'member_pending' => 'connect_account',
                    'company_pending' => in_array($this->membership->role($user, $company), ['owner', 'admin'], true)
                        ? 'connect_company'
                        : 'ask_admin',
                };

                if ($connectionState === 'ready') {
                    $launchUrl = route('business.identity.launch', ['company' => $company, 'service' => $service->slug], false);
                } else {
                    $connectUrl = route('business.identity.index', ['company' => $company->id], false);
                }
            } else {
                $connectionAction = 'open';
                $launchUrl = route('erp.services.open', ['service' => $service->slug], false);
            }
        }

        return [
            'key' => $solutionKey,
            'title' => $definition['title'] ?? $solutionKey,
            'description' => $definition['description'] ?? null,
            'service_key' => $definition['service_key'] ?? null,
            'service_id' => $service?->id,
            'first_wave' => (bool) (
                $definition['first_wave'] ?? false
            ),
            'integration' => $integration,
            'integration_ready' => $ready,
            'entitled' => $entitled,
            'state' => $state,
            'launch_url' => $launchUrl,
            'connection_state' => $connectionState,
            'connection_action' => $connectionAction,
            'connect_url' => $connectUrl,
            'target_url' => $definition['target_url'] ?? null,
            'sort_order' => (int) (
                $definition['sort_order'] ?? 0
            ),
        ];
    }

    private function businessConnectionState(User $user, Company $company, Service $service): string
    {
        $link = DB::table('business_identity_links as links')
            ->leftJoin('business_identity_members as members', fn ($join) => $join
                ->on('members.link_id', '=', 'links.id')
                ->where('members.central_user_id', $user->id))
            ->where('links.service', $service->service_key)
            ->where('links.central_company_id', $company->id)
            ->where('links.central_subscriber_id', $company->subscriber_id)
            ->where('links.active', true)
            ->where('links.local_company_id', '>', 0)
            ->first(['members.active as member_active', 'members.ready_at']);

        if (! $link) {
            return 'company_pending';
        }

        return $link->member_active && $link->ready_at !== null ? 'ready' : 'member_pending';
    }

    private function integrationReady(
        array $definition,
        ?Service $service,
        bool $usesBusinessIdentity
    ): bool {
        if (! $service || ! $service->active) {
            return false;
        }

        $integration = (string) (
            $definition['integration'] ?? 'external'
        );

        if ($integration === 'managed') {
            return true;
        }

        if (
            $integration !== 'external'
            || (string) $service->launch_mode !== 'external'
        ) {
            return false;
        }

        if ($usesBusinessIdentity) {
            try {
                app(CentralIdentityService::class)->peer($service->service_key);

                return true;
            } catch (HttpException) {
                return false;
            }
        }

        if (in_array($service->service_key, ['crm', 'tesoreria', 'rrhh', 'asistente'], true)) {
            return false;
        }

        $expectedUrl = rtrim(
            (string) ($definition['target_url'] ?? ''),
            '/'
        );

        $actualUrl = rtrim(
            (string) ($service->external_url ?? ''),
            '/'
        );

        if (
            $expectedUrl === ''
            || $actualUrl === ''
            || $expectedUrl !== $actualUrl
        ) {
            return false;
        }

        return (string) $service->launch_path
            === (string) (
                $definition['target_launch_path'] ?? ''
            );
    }
}
