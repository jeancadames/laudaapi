<?php

namespace App\Http\Controllers\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SupportFaqItem;
use App\Models\SupportFaqVote;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\AuditService;
use App\Services\BusinessIdentity\CentralMembership;
use App\Services\Subscribers\CompanyContextResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SubscriberSupportController extends Controller
{
    public function index(Request $request)
    {
        $company = $this->company($request);

        // Tickets del subscriber/company
        $tickets = SupportTicket::query()
            ->where('company_id', $company->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get([
                'id',
                'number',
                'subject',
                'status',
                'priority',
                'channel',
                'last_reply_at',
                'created_at',
            ]);

        // FAQ público + publicado
        $faq = SupportFaqItem::query()
            ->with(['category:id,title,slug'])
            ->where('is_public', true)
            ->where('is_published', true)
            ->orderByDesc('view_count')
            ->limit(50)
            ->get([
                'id',
                'category_id',
                'slug',
                'question',
                'answer',
                'tags',
                'view_count',
                'helpful_up',
                'helpful_down',
            ]);

        return Inertia::render('Subscriber/Support/Index', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'currency' => $company->currency,
                'timezone' => $company->timezone,
            ],
            'tickets' => $tickets,
            'faq' => $faq,
        ]);
    }

    public function storeTicket(Request $request)
    {
        $company = $this->company($request);
        $user = $request->user();

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:20000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'channel' => ['nullable', 'in:web,email,whatsapp,other'],
        ]);

        $subject = trim($data['subject']);
        $message = trim($data['message']);
        $priority = $data['priority'] ?? 'normal';
        $channel = $data['channel'] ?? 'web';

        try {
            DB::transaction(function () use ($company, $user, $subject, $message, $priority, $channel) {
                $ticket = SupportTicket::create([
                    'company_id' => $company->id,
                    'user_id' => $user->id,
                    'assigned_to_user_id' => null,

                    'number' => $this->nextTicketNumber(),
                    'subject' => $subject,

                    'status' => 'open',
                    'priority' => $priority,
                    'channel' => $channel,

                    'last_reply_at' => now(),
                    'first_response_at' => null,
                    'resolved_at' => null,

                    'meta' => null,
                ]);

                SupportTicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $user->id,
                    'is_staff' => false,
                    'body' => $message,
                    'attachments' => null,
                    'meta' => null,
                ]);

                AuditService::log('subscriber_support_ticket_created', $ticket, [
                    'company_id' => $company->id,
                    'user_id' => $user->id,
                    'ticket_id' => $ticket->id,
                    'ticket_number' => $ticket->number,
                ], ['user_id' => $user->id]);
            });

            return redirect()->route('app.support.index', status: 303)->with('success', 'Ticket creado. Te responderemos lo antes posible.');
        } catch (\Throwable $e) {
            report($e);
            AuditService::log('subscriber_support_ticket_create_failed', null, [
                'company_id' => $company->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ], ['user_id' => $user->id]);

            return redirect()->route('app.support.index', status: 303)->with('error', 'No se pudo crear el ticket. Puedes reintentar.');
        }
    }

    public function showTicket(Request $request, string $ticket)
    {
        $company = $this->company($request);

        $ticket = SupportTicket::where('company_id', $company->id)->findOrFail($ticket);

        $messages = SupportTicketMessage::query()
            ->where('ticket_id', $ticket->id)
            ->orderBy('id')
            ->get(['id', 'user_id', 'is_staff', 'body', 'created_at']);

        return Inertia::render('Subscriber/Support/Show', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'currency' => $company->currency,
                'timezone' => $company->timezone,
            ],
            'ticket' => $ticket->only(['id', 'number', 'subject', 'status', 'priority', 'channel', 'created_at', 'last_reply_at']),
            'messages' => $messages,
        ]);
    }

    public function storeMessage(Request $request, string $ticket)
    {
        $company = $this->company($request);
        $user = $request->user();

        return DB::transaction(function () use ($request, $company, $user, $ticket) {
            $ticket = SupportTicket::where('company_id', $company->id)->lockForUpdate()->findOrFail($ticket);

            $data = $request->validate([
                'body' => ['required', 'string', 'max:20000'],
            ]);

            if ($ticket->status === 'closed') {
                return redirect()->route('app.support.tickets.show', $ticket, 303)->with('error', 'Este ticket está cerrado.');
            }

            SupportTicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => $user->id,
                'is_staff' => false,
                'body' => trim($data['body']),
                'attachments' => null,
                'meta' => null,
            ]);

            $ticket->last_reply_at = now();
            $ticket->status = 'pending';
            $ticket->save();

            AuditService::log('subscriber_support_ticket_message_created', $ticket, [
                'company_id' => $company->id,
                'user_id' => $user->id,
                'ticket_id' => $ticket->id,
            ], ['user_id' => $user->id]);

            return redirect()->route('app.support.tickets.show', $ticket, 303)->with('success', 'Mensaje enviado.');
        });
    }

    public function voteFaq(Request $request, SupportFaqItem $faqItem)
    {
        $this->company($request);
        abort_unless($faqItem->is_public && $faqItem->is_published, 404);
        $user = $request->user();

        $data = $request->validate([
            'is_helpful' => ['required', 'boolean'],
        ]);

        SupportFaqVote::updateOrCreate(
            [
                'faq_item_id' => $faqItem->id,
                'user_id' => $user->id,
            ],
            [
                'is_helpful' => (bool) $data['is_helpful'],
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]
        );

        // refrescar counters (simple y consistente en dev)
        $up = SupportFaqVote::where('faq_item_id', $faqItem->id)->where('is_helpful', true)->count();
        $down = SupportFaqVote::where('faq_item_id', $faqItem->id)->where('is_helpful', false)->count();

        $faqItem->helpful_up = $up;
        $faqItem->helpful_down = $down;
        $faqItem->save();

        return redirect()->route('app.support.index', status: 303)->with('success', 'Gracias por tu feedback.');
    }

    private function nextTicketNumber(): string
    {
        // Simple y estable (para dev). Si luego quieres secuencia real, lo movemos a tabla counter.
        // Ej: SUP-2026-000001
        $year = now()->format('Y');
        $last = SupportTicket::query()
            ->whereYear('created_at', now()->year)
            ->orderByDesc('id')
            ->value('number');

        $n = 1;
        if (is_string($last) && preg_match('/SUP-\d{4}-(\d+)/', $last, $m)) {
            $n = ((int) $m[1]) + 1;
        }

        return sprintf('SUP-%s-%06d', $year, $n);
    }

    private function company(Request $request): Company
    {
        $user = $request->user();
        abort_unless($user, 403);
        $company = app(CompanyContextResolver::class)->resolve($user);

        if (! $company) {
            abort_unless($user->activeSubscribers()->where('subscribers.active', true)->exists(), 403);
            abort(409);
        }

        app(CentralMembership::class)->authorize($user, $company);

        return $company;
    }
}
