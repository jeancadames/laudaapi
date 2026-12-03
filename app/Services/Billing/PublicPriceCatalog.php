<?php

namespace App\Services\Billing;

use App\Models\ServiceCatalog;
use App\Models\ServiceCatalogVersion;

final class PublicPriceCatalog
{
    public const CODE = 'public-prices';

    // Plan keys identify existing standalone plans. An empty list publishes a
    // reference price without provisioning a plan or changing checkout access.
    public const PRODUCTS = [
        'ecf' => ['e-CF API', [
            ['Básico · 500 comprobantes al mes', 1500, 14400, ['basico']],
            ['Profesional · 5,000 comprobantes al mes', 4500, 43200, ['profesional']],
            ['Empresarial', 12000, 115200, ['empresarial']],
        ]],
        'pos' => ['POS', [
            ['Contado o Servicios', 1500, 15000, ['retail']],
            ['Comercial', 4500, 45000, ['business']],
        ]],
        'cumplimiento' => ['Cumplimiento', [
            ['Básico', 1500, 15000, ['basico', 'cumplimiento-basico']],
            ['Pro', 3000, 30000, ['pro', 'cumplimiento-pro']],
            ['Empresarial', 6000, 60000, ['empresarial', 'cumplimiento-empresarial']],
        ]],
        'bys' => ['Bienes y Servicios', [
            ['Starter', 0, 0, ['starter']],
            ['Profesional', 1800, 18000, ['profesional']],
            ['Business', 5200, 52000, ['business']],
        ]],
        'social' => ['Social', [
            ['Starter', 0, 0, ['starter']],
            ['Growth', 1900, 19000, ['growth']],
            ['Scale · conexión con CRM', 4900, 49000, ['scale']],
        ]],
        'crm' => ['CRM', [
            ['Una empresa, un pipeline y hasta 5 usuarios', 2500, 25000, []],
        ]],
        'tesoreria' => ['Tesorería', [
            ['Hasta 5 usuarios y 2 cuentas bancarias', 3500, 35000, []],
        ]],
        'asistente' => ['Asistente', [
            ['Complemento para un canal y un flujo', 1500, 15000, []],
        ]],
        'rrhh' => ['RRHH', [
            ['Hasta 15 empleados activos', 2500, 25000, []],
            ['Hasta 40 empleados activos', 4500, 45000, []],
            ['Hasta 100 empleados activos', 7900, 79000, []],
        ]],
        'facil' => ['Fácil e-CF', [
            ['Servicios · 1 sucursal y 5 usuarios', 6000, 60000, [], 15000],
            ['Comercial · 1 sucursal y 10 usuarios', 10000, 100000, [], 25000],
            ['Comercial y Servicios · 1 sucursal y 10 usuarios', 12000, 120000, [], 30000],
            ['Complemento de Proyectos', 2500, 25000, [], 10000],
            ['Complemento de Eventos y Catering', 2500, 25000, [], 10000],
            ['Complemento de Producción', 2500, 25000, [], 10000],
        ]],
        'business' => ['Paquetes Business · referencia del nivel Inicial', [
            ['Fiscal · e-CF y Cumplimiento', 2000, null, []],
            ['Comercial · e-CF y POS', 2500, null, []],
            ['Business · e-CF, POS, Cumplimiento y ByS', 3500, null, []],
        ]],
    ];

    public static function payload(): array
    {
        $products = [];
        foreach (self::PRODUCTS as $key => [$name, $tiers]) {
            $products[$key] = [
                'name' => $name,
                'tiers' => array_map(fn (array $tier) => [
                    'name' => $tier[0],
                    'monthly' => $tier[1],
                    'yearly' => $tier[2],
                    'setup' => $tier[4] ?? null,
                ], $tiers),
            ];
        }

        return ['currency' => 'DOP', 'products' => $products];
    }

    public static function current(): ?ServiceCatalogVersion
    {
        $version = ServiceCatalogVersion::query()
            ->where('service_catalog_id', ServiceCatalog::where('code', self::CODE)->select('id'))
            ->whereNotNull('published_at')
            ->where('effective_at', '<=', now('UTC'))
            ->orderByDesc('effective_at')
            ->orderByDesc('version')
            ->first();

        return $version?->status === 'published' ? $version : null;
    }
}
