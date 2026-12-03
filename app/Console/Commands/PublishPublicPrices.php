<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceCatalog;
use App\Models\ServiceCatalogVersion;
use App\Models\ServicePlan;
use App\Services\Billing\PublicPriceCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PublishPublicPrices extends Command
{
    protected $signature = 'lauda:publish-prices
        {--apply : Publicar el tarifario y actualizar los planes identificados}';

    protected $description = 'Muestra o publica el tarifario de LAUDA en pesos dominicanos';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && ! app()->isProduction()) {
            $this->error('La publicación del tarifario requiere el entorno production.');

            return self::FAILURE;
        }

        $this->line(sprintf('%s · %s · %s', $apply ? 'Publicación' : 'Vista previa', app()->environment(), DB::connection()->getDatabaseName()));
        $payload = PublicPriceCatalog::payload();

        try {
            [$rows, $version] = DB::transaction(function () use ($apply, $payload): array {
                $catalog = $apply ? ServiceCatalog::firstOrCreate(['code' => PublicPriceCatalog::CODE]) : null;
                if ($catalog) {
                    ServiceCatalog::whereKey($catalog->id)->lockForUpdate()->firstOrFail();
                }

                $rows = $this->syncPlans($apply);
                $current = PublicPriceCatalog::current();

                if (! $apply || $current?->payload == $payload) {
                    return [$rows, $current?->version];
                }

                $now = now('UTC');
                $version = ServiceCatalogVersion::create([
                    'service_catalog_id' => $catalog->id,
                    'version' => ServiceCatalogVersion::where('service_catalog_id', $catalog->id)->max('version') + 1,
                    'status' => 'published',
                    'payload' => $payload,
                    'published_at' => $now,
                    'effective_at' => $now,
                ]);

                AuditLog::create([
                    'event' => 'public-prices.published',
                    'model_type' => ServiceCatalogVersion::class,
                    'model_id' => $version->id,
                    'data' => ['previous_version' => $current?->version, 'version' => $version->version],
                ]);

                return [$rows, $version->version];
            }, 3);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Producto', 'Plan', 'Mensual DOP', 'Anual DOP', 'Tienda'], $rows);
        if ($apply) {
            $this->info("Tarifario público vigente v{$version}. Los planes de compra requieren una coincidencia exacta.");
        }

        return self::SUCCESS;
    }

    private function syncPlans(bool $apply): array
    {
        $services = Service::whereIn('service_key', array_keys(PublicPriceCatalog::PRODUCTS))
            ->where('active', true)->orderBy('id')->when($apply, fn ($query) => $query->lockForUpdate())->get()->groupBy('service_key');
        $plans = ServicePlan::whereIn('service_id', $services->flatten(1)->pluck('id'))
            ->where('active', true)->orderBy('id')->when($apply, fn ($query) => $query->lockForUpdate())->get()->groupBy('service_id');

        $rows = [];
        $matched = [];
        foreach (PublicPriceCatalog::PRODUCTS as $key => [$name, $tiers]) {
            $candidates = $services->get($key, collect());
            $service = $candidates->count() === 1 ? $candidates->first() : null;
            foreach ($tiers as [$label, $monthly, $yearly, $keys]) {
                $status = 'Solo tarifario';
                if ($keys !== [] && $candidates->count() > 1) {
                    throw new RuntimeException("Hay más de un servicio activo para {$key}.");
                }
                $matches = $plans->get($service?->id ?? 0, collect())
                    ->filter(fn (ServicePlan $plan) => in_array($plan->source_plan_key, $keys, true) || in_array($plan->code, $keys, true));
                if ($matches->count() > 1 || ($matches->count() === 1 && isset($matched[$matches->first()->id]))) {
                    throw new RuntimeException("Hay más de una correspondencia para {$key} · {$label}.");
                }
                if ($matches->count() === 1) {
                    $plan = $matches->first();
                    $matched[$plan->id] = true;
                    $status = $this->syncPlan($plan, $monthly, $yearly, $apply);
                }
                $rows[] = [$name, $label, $monthly, $yearly ?? '—', $status];
            }
        }

        return $rows;
    }

    private function syncPlan(ServicePlan $plan, int $monthly, int $yearly, bool $apply): string
    {
        $label = "#{$plan->id} {$plan->code}";
        if ($plan->currency !== 'DOP' || $plan->billing_model !== 'flat') {
            return "{$label} · requiere revisión de moneda o modalidad";
        }
        if ($monthly === 0) {
            return (string) $plan->monthly_price === '0.00' ? "{$label} · gratis" : "{$label} · revisar precio de Starter";
        }

        $before = $plan->only(['monthly_price', 'yearly_price']);
        $plan->monthly_price = $monthly;
        $plan->yearly_price = $yearly;
        if (! $plan->isDirty(['monthly_price', 'yearly_price'])) {
            return "{$label} · vigente";
        }

        if ($apply) {
            $plan->save();
            AuditLog::create([
                'event' => 'public-prices.plan-updated',
                'model_type' => ServicePlan::class,
                'model_id' => $plan->id,
                'data' => ['before' => $before, 'after' => $plan->only(['monthly_price', 'yearly_price'])],
            ]);
        }

        return "{$label} · {$before['monthly_price']}/{$before['yearly_price']} → {$monthly}/{$yearly}";
    }
}
