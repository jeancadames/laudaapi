<?php

namespace Tests\Feature\Diagnosis;

use App\Models\Company;
use App\Models\Service;
use App\Models\ServiceCatalog;
use App\Models\ServiceCatalogVersion;
use App\Models\User;
use App\Services\Billing\BusinessCatalogService;
use App\Services\Diagnosis\DiagnosisAdoption;
use Database\Seeders\BusinessCatalogSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait PhaseThreeCatalog
{
    private function withPhaseThreeCatalog(Company $company, User $actor, callable $scenario): void
    {
        $schema = Schema::getFacadeRoot();
        $tables = $schema->hasTable('service_catalogs') && $schema->hasTable('service_catalog_versions');
        $catalogId = $tables ? ServiceCatalog::where('code', 'business')->value('id') : null;
        $current = $catalogId ? app(BusinessCatalogService::class)->current() : null;
        $evidence = [
            'business_enabled' => (bool) config('business_commercial.enabled'), 'pilots_enabled' => (bool) config('business_identity.enabled'),
            'tables_present' => $tables, 'business_catalog_present' => (bool) $catalogId,
            'versions_by_status' => $catalogId ? ServiceCatalogVersion::where('service_catalog_id', $catalogId)
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all() : [],
            'effective_published_version' => $current?->version,
            'eligible_keys' => array_keys(app(DiagnosisAdoption::class)->catalog($company, $actor)),
        ];
        if ($catalogId && ! $current) {
            $versions = ServiceCatalogVersion::where('service_catalog_id', $catalogId)->whereNotNull('published_at');
            $evidence['future_publications'] = (clone $versions)->where('effective_at', '>', now('UTC'))->count();
            $evidence['last_effective_status'] = $versions->where('effective_at', '<=', now('UTC'))
                ->orderByDesc('effective_at')->orderByDesc('version')->value('status');
        }
        if ($current) {
            foreach ($current->payload['products'] as $key => $product) {
                $evidence['products'][$key] = ['available' => $product['available'], 'active_billable_binding' => Service::whereKey($product['service_id'])->where('service_key', $key)->where('active', true)->where('billable', true)->exists()];
            }
            foreach ($current->payload['offers'] as $key => $offer) {
                $evidence['offers'][$key] = ['available' => $offer['available'], 'products' => $offer['products'],
                    'in_guided_catalog' => in_array($key, $current->payload['implementations']['guided']['offers'] ?? [], true),
                    'enabled_levels' => count(array_filter($offer['levels'], fn ($level) => $level['enabled']))];
            }
        }
        fwrite(STDOUT, "\nCATALOGO_OBSERVADO ".json_encode($evidence, JSON_THROW_ON_ERROR)."\n");
        if (array_intersect($evidence['eligible_keys'], ['pos', 'ecf', 'bys', 'cumplimiento'])) {
            $scenario();

            return;
        }

        // Only these three model reads see derived SELECT rows in this PHP process.
        // No catalogue, service, price, entitlement or table is written on DEV.
        $scopes = Model::getAllGlobalScopes();
        $payload = BusinessCatalogSeeder::initialPayload();
        // A fixture-only ID distinguishes the pricing lookup from real Service reads.
        $syntheticServiceId = -1;
        foreach ($payload['products'] as $code => &$product) {
            $product['available'] = $code === 'pos';
            $product['service_id'] = $code === 'pos' ? $syntheticServiceId : null;
        }
        unset($product);
        $rows = [
            ServiceCatalog::class => ['id' => 1, 'code' => 'business'],
            ServiceCatalogVersion::class => ['id' => 1, 'service_catalog_id' => 1, 'version' => 1, 'status' => 'published',
                'effective_at' => '2020-01-01', 'published_at' => '2020-01-01', 'payload' => json_encode($payload, JSON_THROW_ON_ERROR)],
            Service::class => ['id' => $syntheticServiceId, 'service_key' => 'pos', 'active' => 1, 'billable' => 1],
        ];
        $enabled = config('business_commercial.enabled');
        $pilotEnabled = config('business_identity.enabled');
        try {
            config(['business_commercial.enabled' => true, 'business_identity.enabled' => false]);
            foreach ($rows as $model => $row) {
                $source = DB::query();
                foreach ($row as $column => $value) {
                    $source->selectRaw(is_int($value) ? ((int) $value)." as `$column`" : "? as `$column`", is_int($value) ? [] : [$value]);
                }
                $model::addGlobalScope('qa_f3_catalog', function ($query) use ($model, $source, $syntheticServiceId) {
                    if ($model === Service::class) {
                        $pricingLookup = collect($query->getQuery()->wheres)->contains(fn ($where) =>
                            $where['type'] === 'In' && $where['column'] === 'id'
                            && in_array($syntheticServiceId, $where['values'], true));
                        if (! $pricingLookup) {
                            return;
                        }
                    }
                    $query->fromSub($source, $query->getModel()->getTable());
                });
            }
            // Existence checks correspond to the two virtual catalogue sources above.
            if (! $tables) {
                Schema::swap(new class($schema)
                {
                    public function __construct(private $real) {}

                    public function hasTable($table)
                    {
                        return in_array($table, ['service_catalogs', 'service_catalog_versions'], true) || $this->real->hasTable($table);
                    }

                    public function __call($name, $args)
                    {
                        return $this->real->$name(...$args);
                    }
                });
            }
            self::assertSame(['pos'], array_keys(app(DiagnosisAdoption::class)->catalog($company, $actor)));
            fwrite(STDOUT, "CATALOGO_SINTETICO: POS elegible mediante SELECT locales.\n");
            $scenario();
        } finally {
            config(['business_commercial.enabled' => $enabled, 'business_identity.enabled' => $pilotEnabled]);
            Model::setAllGlobalScopes($scopes);
            if (! $tables) {
                Schema::swap($schema);
            }
        }
    }
}
