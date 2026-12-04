<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivationRequest;
use App\Models\Company;
use App\Models\ContactRequest;
use App\Models\DiagnosisAccessRequest;
use App\Models\DiagnosisAssessment;
use App\Models\ErrorLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BusinessTransferProofs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'admin') {
            abort(403);
        }

        return Inertia::render('Admin/Dashboard', [
            'stats' => $this->getStats(),
            'recentRequests' => $this->recentRequests(),
            'overview' => $this->overview(),
        ]);
    }

    /**
     * Pendientes y resumen de la operación para la pantalla de Inicio.
     *
     * Puente del rediseño de paneles (Claude), pendiente de revisión de Codex:
     * solo conteos y sumas de lectura. Los textos y enlaces los pone la
     * interfaz; los montos nunca mezclan monedas.
     */
    protected function overview(): array
    {
        $today = now()->startOfDay();
        $openInvoices = Invoice::query()->whereIn('status', ['issued', 'overdue']);
        $byCurrency = fn ($query, string $sum) => $query
            ->selectRaw("COALESCE(currency, 'DOP') as currency, COUNT(*) as count, SUM({$sum}) as total")
            ->groupByRaw("COALESCE(currency, 'DOP')")
            ->orderBy('currency')
            ->get()
            ->map(fn ($row): array => [
                'currency' => (string) $row->currency,
                'count' => (int) $row->count,
                'total' => (string) ($row->total ?? 0),
            ])
            ->all();

        return [
            'attention' => [
                'transfer_proofs' => BusinessTransferProofs::available()
                    ? DB::table('business_transfer_proofs')->where('status', 'pending')->count()
                    : 0,
                'activation_requests' => ActivationRequest::query()
                    ->where('status', ActivationRequest::STATUS_PENDING)
                    ->count(),
                'unread_contacts' => ContactRequest::query()
                    ->whereNull('read_at')
                    ->whereNotIn('id', $this->diagnosisContactsQuery()->select('id'))
                    ->count(),
                'overdue_invoices' => (clone $openInvoices)->whereDate('due_on', '<', $today)->count(),
                'errors_today' => ErrorLog::query()->where('last_seen_at', '>=', $today)->count(),
            ],
            'summary' => [
                'active_companies' => Company::query()->where('active', true)->count(),
                'receivable' => $byCurrency(clone $openInvoices, 'total - COALESCE(amount_paid, 0)'),
                'collected_month' => $byCurrency(
                    Payment::query()->where('paid_at', '>=', now()->startOfMonth()),
                    'amount'
                ),
            ],
        ];
    }

    /**
     * Pendientes por página del menú, para las insignias del panel.
     *
     * Puente del rediseño de paneles (Claude), pendiente de revisión de Codex:
     * cada clave es la dirección de la página donde se atiende y el número es
     * el que esa lista muestra como pendiente. Solo conteos de lectura; si
     * uno falla, el panel sigue funcionando sin insignias.
     *
     * @return array<string, int>
     */
    public function menuPending(): array
    {
        try {
            return array_filter([
                '/admin/payments' => BusinessTransferProofs::available()
                    ? DB::table('business_transfer_proofs')->where('status', 'pending')->count()
                    : 0,
                '/admin/requests' => ActivationRequest::query()
                    ->where('status', ActivationRequest::STATUS_PENDING)
                    ->count(),
                '/admin/contacts' => ContactRequest::query()->whereNull('read_at')->count(),
                '/admin/diagnosis-requests' => $this->pendingDiagnosisRequests(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * Solicitudes de diagnóstico que nadie ha revisado todavía.
     */
    protected function pendingDiagnosisRequests(): int
    {
        return (int) $this->diagnosisContactsQuery()
            ->leftJoin(
                'diagnosis_access_requests as dar',
                'dar.contact_request_id',
                '=',
                'contact_requests.id'
            )
            ->where(function ($query): void {
                $query
                    ->whereNull('dar.id')
                    ->orWhere('dar.status', DiagnosisAccessRequest::STATUS_PENDING);
            })
            ->count('contact_requests.id');
    }

    protected function getStats(): array
    {
        $contactBase = $this->diagnosisContactsQuery();

        $requestsTotal = (clone $contactBase)->count();

        $pending = $this->pendingDiagnosisRequests();

        $workflowByStatus = DiagnosisAccessRequest::query()
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value)
            ->all();

        $assessmentByStatus = DiagnosisAssessment::query()
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($value): int => (int) $value)
            ->all();

        $underReview = (int) ($workflowByStatus[DiagnosisAccessRequest::STATUS_UNDER_REVIEW] ?? 0);
        $moreInfo = (int) ($workflowByStatus[DiagnosisAccessRequest::STATUS_MORE_INFO_REQUIRED] ?? 0);
        $approved = (int) ($workflowByStatus[DiagnosisAccessRequest::STATUS_APPROVED] ?? 0);
        $invited = (int) ($workflowByStatus[DiagnosisAccessRequest::STATUS_INVITED] ?? 0);
        $active = (int) ($workflowByStatus[DiagnosisAccessRequest::STATUS_ACTIVE] ?? 0);
        $rejected = (int) ($workflowByStatus[DiagnosisAccessRequest::STATUS_REJECTED] ?? 0);

        $draft = (int) ($assessmentByStatus['draft'] ?? 0);
        $inProgress = (int) ($assessmentByStatus['in_progress'] ?? 0);
        $submitted = (int) ($assessmentByStatus['submitted'] ?? 0);
        $reviewed = (int) ($assessmentByStatus['reviewed'] ?? 0);

        return [
            'requests' => [
                'total' => (int) $requestsTotal,
                'pending' => (int) $pending,
                'under_review' => $underReview,
                'more_info_required' => $moreInfo,
                'rejected' => $rejected,
                'review_queue' => (int) $pending + $underReview + $moreInfo,
            ],

            'access' => [
                'approved' => $approved,
                'invited' => $invited,
                'active' => $active,
                'invitation_pipeline' => $approved + $invited,
            ],

            'assessments' => [
                'draft' => $draft,
                'in_progress' => $inProgress,
                'submitted' => $submitted,
                'reviewed' => $reviewed,
                'completed' => $submitted + $reviewed,
                'results_to_review' => $submitted,
            ],
        ];
    }

    protected function recentRequests(): array
    {
        return DB::table('contact_requests as c')
            ->leftJoin(
                'diagnosis_access_requests as dar',
                'dar.contact_request_id',
                '=',
                'c.id'
            )
            ->leftJoin(
                'diagnosis_assessments as da',
                'da.id',
                '=',
                'dar.diagnosis_assessment_id'
            )
            ->where(function ($query): void {
                $query
                    ->whereIn('c.topic', [
                        'Solicitud de acceso al Diagnóstico LAUDA 360',
                        'Solicitud de Diagnóstico Digital 360',
                    ])
                    ->orWhereIn('c.metadata->request_type', [
                        'digital_diagnosis_access_request',
                        'digital_transformation_diagnosis',
                    ]);
            })
            ->orderByDesc('c.id')
            ->limit(8)
            ->get([
                'c.id',
                'c.name',
                'c.company',
                'c.email',
                'c.created_at',
                'dar.status as workflow_status',
                'da.status as assessment_status',
                'da.maturity_score',
            ])
            ->map(function ($row): array {
                return [
                    'id' => (int) $row->id,
                    'name' => (string) ($row->name ?? ''),
                    'company' => (string) ($row->company ?? ''),
                    'email' => (string) ($row->email ?? ''),
                    'status' => (string) (
                        $row->workflow_status
                        ?: DiagnosisAccessRequest::STATUS_PENDING
                    ),
                    'assessment_status' => $row->assessment_status
                        ? (string) $row->assessment_status
                        : null,
                    'maturity_score' => $row->maturity_score !== null
                        ? (float) $row->maturity_score
                        : null,
                    'created_at' => $row->created_at
                        ? (string) $row->created_at
                        : null,
                    'href' => route(
                        'admin.diagnosis_requests.show',
                        ['contact' => $row->id],
                        false
                    ),
                ];
            })
            ->values()
            ->all();
    }

    protected function diagnosisContactsQuery(): Builder
    {
        return ContactRequest::query()
            ->where(function ($query): void {
                $query
                    ->whereIn('topic', [
                        'Solicitud de acceso al Diagnóstico LAUDA 360',
                        'Solicitud de Diagnóstico Digital 360',
                    ])
                    ->orWhereIn('metadata->request_type', [
                        'digital_diagnosis_access_request',
                        'digital_transformation_diagnosis',
                    ]);
            });
    }
}
