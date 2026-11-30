<?php

namespace App\Services\Diagnosis;

use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Services\LaudaErp\ServiceAccessResolver;
use App\Services\Billing\BusinessCatalogService;
use App\Services\Billing\BusinessPackagePricing;
use App\Services\BusinessIdentity\ManagedPilotAccess;
use Illuminate\Support\Facades\Schema;

final class DiagnosisAdoption
{
    public const AREAS = ['erp' => 'Sistema administrativo / ERP', 'fiscal' => 'Facturación electrónica', 'sales' => 'Ventas y POS', 'inventory' => 'Inventarios', 'buy' => 'Compras', 'finance' => 'Contabilidad y finanzas', 'cash' => 'Tesorería', 'hr' => 'Recursos humanos', 'crm' => 'CRM', 'shop' => 'Comercio electrónico', 'support' => 'Atención al cliente', 'social' => 'Canales sociales', 'compliance' => 'Obligaciones fiscales', 'bi' => 'Reportes e inteligencia de negocios', 'sheets' => 'Excel', 'manual' => 'Procesos manuales', 'custom' => 'Aplicaciones propias'];

    public const STATES = ['manual' => 'Gestión manual', 'missing' => 'Sin sistema', 'covered' => 'Sistema satisfactorio', 'limited' => 'Sistema con limitaciones', 'na' => 'No aplica'];

    public const INTENTS = ['keep' => 'Conservar', 'replace' => 'Sustituir o migrar hacia LAUDAAPI', 'integrate' => 'Integrar', 'explore' => 'Evaluar opciones'];

    public const GOALS = ['Incrementar ventas', 'Mejorar rentabilidad', 'Reducir costos', 'Controlar inventarios', 'Mejorar la gestión financiera', 'Mejorar el flujo de efectivo', 'Automatizar procesos', 'Integrar operaciones', 'Mejorar la productividad', 'Mejorar la atención al cliente', 'Cumplir obligaciones fiscales', 'Mejorar el control administrativo', 'Disponer de información oportuna', 'Medir el desempeño empresarial', 'Mejorar la toma de decisiones', 'Migrar desde un sistema existente'];

    private const PRODUCTS = ['fiscal' => 'ecf', 'sales' => 'pos', 'inventory' => 'pos', 'shop' => 'pos', 'buy' => 'bys', 'cash' => 'tesoreria', 'hr' => 'rrhh', 'crm' => 'crm', 'support' => 'asistente', 'social' => 'social', 'compliance' => 'cumplimiento'];

    public function catalog(Company $company, User $actor): array
    {
        $catalog = [];
        $version = config('business_commercial.enabled') && Schema::hasTable('service_catalogs') && Schema::hasTable('service_catalog_versions')
            ? app(BusinessCatalogService::class)->current() : null;
        if ($version) {
            $published = app(BusinessPackagePricing::class)->catalog($version, $company);
            foreach ($published['products'] as $product) {
                $catalog[$product['code']] = ['name' => $product['name'], 'availability' => 'Catálogo Business vigente',
                    'includes' => $product['includes'], 'inclusion_codes' => $product['inclusion_codes'], 'version' => $published['version']];
            }
        }
        foreach (ManagedPilotAccess::SERVICES as $key) {
            if (! config('business_identity.enabled') || ! ManagedPilotAccess::includes($company, $key)) {
                continue;
            }
            $service = Service::active()->where('service_key', $key)->first();
            if ($service && app(ServiceAccessResolver::class)->userCanAccess($actor, $company, $service)) {
                $catalog[$key] = ['name' => $service->title, 'availability' => 'Piloto habilitado para esta empresa', 'includes' => [], 'inclusion_codes' => []];
            }
        }

        return $catalog;
    }

    public function recommendations(array $input, array $catalog, int $urgency, int $capacity): array
    {
        $rows = [];
        foreach ($input['systems'] as $system) {
            $key = self::PRODUCTS[$system['area']] ?? null;
            $product = $catalog[$key] ?? null;
            if (! $product || $system['state'] === 'na' || $system['intent'] === 'keep'
                || ($system['state'] === 'covered' && $system['intent'] !== 'replace')) {
                continue;
            }
            if ($system['area'] === 'shop' && ! in_array('standard_ecommerce', $product['inclusion_codes'], true)) {
                continue;
            }
            $rank = array_search($system['goal'], $input['goals'], true);
            if ($rank === false) {
                continue;
            }
            $area = self::AREAS[$system['area']];
            $need = ($system['need'] ?? null) ?: self::STATES[$system['state']].' en '.$area;
            $priority = $capacity < 40 ? 'Futura' : ($rank === 0 && $urgency >= 50 ? 'Prioritaria' : 'Recomendada');
            $rows[] = ['key' => $key, 'solution' => $product['name'], 'area' => $area, 'need' => $need, 'goal' => $system['goal'],
                'reason' => $area.' · '.self::STATES[$system['state']].'. Preferencia declarada: '.self::INTENTS[$system['intent']].'.',
                'includes' => $product['includes'], 'catalog_version' => $product['version'] ?? null,
                'priority' => $priority, 'availability' => $product['availability'], 'rank' => $rank,
                'prerequisite' => match (true) {
                    $system['intent'] === 'integrate' => 'Confirmar compatibilidad con el sistema actual.',
                    $system['intent'] === 'replace' => 'Validar los datos que deben conservarse antes de migrar.',
                    $capacity < 40 => 'Asignar una persona responsable y tiempo de preparación.',
                    default => null,
                }];
        }
        usort($rows, fn ($a, $b) => [$a['rank'], $a['key'], $a['area']] <=> [$b['rank'], $b['key'], $b['area']]);

        return $rows;
    }
}
