<?php

return [
    'enabled' => (bool) env('LAUDA_BUSINESS_IDENTITY_ENABLED', false),
    'issuer' => env('LAUDA_BUSINESS_ISSUER', config('app.url')),
    'social_pilot_company_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('LAUDA_BUSINESS_SOCIAL_PILOT_COMPANIES', ''))))),
    'crm_pilot_company_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('LAUDA_BUSINESS_CRM_PILOT_COMPANIES', ''))))),
    'tesoreria_pilot_company_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('LAUDA_BUSINESS_TESORERIA_PILOT_COMPANIES', ''))))),
    'rrhh_pilot_company_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('LAUDA_BUSINESS_RRHH_PILOT_COMPANIES', ''))))),
    'asistente_pilot_company_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('LAUDA_BUSINESS_ASISTENTE_PILOT_COMPANIES', ''))))),
    // Independent keys per receiver and environment; never fall back to APP_KEY or v1 SSO.
    'peers' => [
        'ecf' => ['url' => env('LAUDA_BUSINESS_ECF_URL'), 'secret' => env('LAUDA_BUSINESS_ECF_SECRET')],
        'pos' => ['url' => env('LAUDA_BUSINESS_POS_URL'), 'secret' => env('LAUDA_BUSINESS_POS_SECRET')],
        'bys' => ['url' => env('LAUDA_BUSINESS_BYS_URL'), 'secret' => env('LAUDA_BUSINESS_BYS_SECRET')],
        'cumplimiento' => ['url' => env('LAUDA_BUSINESS_CUMPLIMIENTO_URL'), 'secret' => env('LAUDA_BUSINESS_CUMPLIMIENTO_SECRET')],
        'social' => ['url' => env('LAUDA_BUSINESS_SOCIAL_URL'), 'secret' => env('LAUDA_BUSINESS_SOCIAL_SECRET')],
        'asistente' => ['url' => env('LAUDA_BUSINESS_ASISTENTE_URL'), 'secret' => env('LAUDA_BUSINESS_ASISTENTE_SECRET')],
        'tesoreria' => ['url' => env('LAUDA_BUSINESS_TESORERIA_URL'), 'secret' => env('LAUDA_BUSINESS_TESORERIA_SECRET')],
        'rrhh' => ['url' => env('LAUDA_BUSINESS_RRHH_URL'), 'secret' => env('LAUDA_BUSINESS_RRHH_SECRET')],
        'crm' => ['url' => env('LAUDA_BUSINESS_CRM_URL'), 'secret' => env('LAUDA_BUSINESS_CRM_SECRET')],
    ],
];
