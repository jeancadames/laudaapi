<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactRequest;
use App\Mail\ContactConfirmationMail;
use App\Mail\ContactInternalNotificationMail;
use App\Models\ContactRequest;
use App\Services\AuditService;
use App\Services\Diagnosis\PublicDiagnosisIntakeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ContactRequestController extends Controller
{
    public function store(
        StoreContactRequest $request,
        PublicDiagnosisIntakeService $diagnosisIntake
    ) {
        $data = $request->validated();

        if ($request->isDiagnosisRequest()) {
            try {
                $result = $diagnosisIntake->submit($data);

                return response()->json([
                    'success' => true,
                    'message' => $result['message'],
                ]);
            } catch (ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo procesar la solicitud.',
                    'errors' => $e->errors(),
                ], 422);
            } catch (\Throwable $e) {
                Log::error(
                    'Error procesando intake público Diagnosis 360: '
                    .$e->getMessage(),
                    ['exception' => $e]
                );

                return response()->json([
                    'success' => false,
                    'message' => 'Ocurrió un error al procesar la solicitud.',
                ], 500);
            }
        }

        try {
            /** @var ContactRequest $contact */
            $contact = DB::transaction(function () use ($request, $data) {
                // Asegura boolean real
                $data['terms'] = $request->boolean('terms');

                $contact = ContactRequest::create($data);

                AuditService::log('contact_created', $contact, [
                    'email' => $contact->email,
                    'name' => $contact->name,
                    'company' => $contact->company,
                ]);

                return $contact;
            });
        } catch (\Throwable $e) {
            Log::error('Error creando contact request: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            if ($request->header('X-Inertia')) {
                return back()->withErrors(['message' => 'Ocurrió un error al procesar la solicitud.']);
            }

            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar la solicitud.',
            ], 500);
        }

        // Correos fuera de transacción (DB ya consistente)
        // Enviar cada correo por separado y manejar fallos individualmente.
        try {
            try {
                Mail::to('contacto@laudaapi.com')
                    ->send(new ContactInternalNotificationMail($contact));
            } catch (\Throwable $e) {
                Log::warning('Falló envío de correo interno (contact notification): '.$e->getMessage(), [
                    'contact_request_id' => $contact->id,
                    'mailer' => config('mail.default'),
                    'exception' => $e,
                ]);
            }

            // Pequeña pausa para evitar throttling en proveedores SMTP como Hostinger
            usleep(300000); // 300 ms

            try {
                Mail::to($contact->email)
                    ->send(new ContactConfirmationMail($contact));
            } catch (\Throwable $e) {
                Log::warning('Falló envío de correo al usuario (contact confirmation): '.$e->getMessage(), [
                    'contact_request_id' => $contact->id,
                    'mailer' => config('mail.default'),
                    'exception' => $e,
                ]);
            }
        } catch (\Throwable $e) {
            // Catch global por si algo inesperado ocurre en la lógica de envío
            Log::warning('ContactRequest creada pero ocurrió un error inesperado en el flujo de correos: '.$e->getMessage(), [
                'contact_request_id' => $contact->id,
                'exception' => $e,
            ]);
        }

        if ($request->header('X-Inertia')) {
            return back()->with('success', 'Formulario enviado correctamente.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Formulario enviado correctamente.',
        ]);
    }
}
