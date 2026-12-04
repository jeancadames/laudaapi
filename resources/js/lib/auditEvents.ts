/**
 * Auditoría en palabras: el servidor guarda cada hecho con un código
 * (`subscriber_payment_method_created`) y el tipo de registro con su clase
 * (`App\Models\PaymentMethod`). Aquí se traducen a lo que pasó y sobre qué.
 * Lo que no esté en la lista se muestra legible, sin guiones ni puntos.
 */
const EVENTS: Record<string, string> = {
    activation_created: 'Pidió activar su cuenta',
    activation_accepted: 'Usó su enlace de activación',
    activation_discarded: 'Solicitud de activación descartada',
    activation_expired_auto: 'Solicitud de activación vencida',
    activation_reminder_sent: 'Recordatorio de activación enviado',
    contact_created: 'Llegó una solicitud de contacto',
    diagnosis_access_status_changed:
        'Estado de una solicitud de diagnóstico cambiado',
    diagnosis_access_request_inactivated: 'Solicitud de diagnóstico inactivada',
    diagnosis_access_request_reactivated: 'Solicitud de diagnóstico reactivada',
    diagnosis_assessment_inactivated: 'Diagnóstico inactivado',
    diagnosis_assessment_reactivated: 'Diagnóstico reactivado',
    diagnosis_new_requests_blocked:
        'Nuevas solicitudes de diagnóstico bloqueadas',
    diagnosis_new_requests_unblocked:
        'Nuevas solicitudes de diagnóstico permitidas',
    diagnosis_access_approved: 'Acceso al diagnóstico aprobado',
    diagnosis_access_rejected: 'Acceso al diagnóstico rechazado',
    diagnosis_access_password_created: 'Contraseña del diagnóstico creada',
    diagnosis_invitation_sent: 'Invitación al diagnóstico enviada',
    diagnosis_invitation_accepted: 'Invitación al diagnóstico aceptada',
    diagnosis_self_service_started: 'Diagnóstico iniciado por el cliente',
    diagnosis_result_review_saved: 'Revisión del diagnóstico guardada',
    diagnosis_result_published: 'Resultado del diagnóstico publicado',
    subscriber_company_profile_updated: 'Datos de la empresa actualizados',
    subscriber_company_obligations_upserted:
        'Obligaciones fiscales de la empresa actualizadas',
    subscriber_company_tax_profile_auto_created:
        'Datos fiscales creados automáticamente',
    subscriber_payment_method_created: 'Forma de pago agregada',
    subscriber_payment_method_updated: 'Forma de pago cambiada',
    subscriber_payment_method_deleted: 'Forma de pago eliminada',
    subscriber_payment_method_create_failed:
        'No se pudo agregar una forma de pago',
    subscriber_payment_method_update_failed:
        'No se pudo cambiar una forma de pago',
    subscriber_payment_method_delete_failed:
        'No se pudo eliminar una forma de pago',
    subscriber_support_ticket_created: 'Consulta de soporte creada',
    subscriber_support_ticket_create_failed:
        'No se pudo crear una consulta de soporte',
    subscriber_support_ticket_message_created:
        'Respuesta en una consulta de soporte',
    subscription_trial_expired: 'Periodo de prueba terminado',
    'business.catalog.initialized': 'Catálogo iniciado',
    'business.catalog.saved': 'Catálogo guardado',
    'business.catalog.revised': 'Nueva revisión del catálogo',
    'business.catalog.published': 'Catálogo publicado',
};

const MODELS: Record<string, string> = {
    ActivationRequest: 'Solicitud de activación',
    ContactRequest: 'Solicitud de contacto',
    DiagnosisAccessRequest: 'Acceso al diagnóstico',
    Company: 'Empresa',
    CompanyTaxProfile: 'Datos fiscales',
    Invoice: 'Factura',
    Payment: 'Pago',
    PaymentMethod: 'Forma de pago',
    ServiceCatalogVersion: 'Catálogo',
    Subscriber: 'Suscriptor',
    Subscription: 'Suscripción',
    SupportTicket: 'Consulta de soporte',
    User: 'Usuario',
};

const readable = (code: string) => {
    const words = code.replace(/[._]+/g, ' ').trim();

    return words ? words.charAt(0).toUpperCase() + words.slice(1) : code;
};

/** `subscriber_payment_method_created` → «Forma de pago agregada». */
export function auditEventLabel(event: string | null | undefined): string {
    const code = String(event ?? '').trim();
    if (!code) return 'Sin nombre';

    return EVENTS[code] ?? readable(code);
}

/** El hecho registra algo que no se pudo completar. */
export const auditEventFailed = (event: string | null | undefined) =>
    /(_|\.)failed$/.test(String(event ?? ''));

/** `App\Models\PaymentMethod` → «Forma de pago». */
export function auditModelLabel(type: string | null | undefined): string {
    const name = String(type ?? '')
        .split('\\')
        .pop()!
        .trim();
    if (!name) return '';

    return MODELS[name] ?? name.replace(/([a-z])([A-Z])/g, '$1 $2');
}
