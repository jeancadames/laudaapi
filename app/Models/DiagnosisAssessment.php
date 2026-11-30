<?php

namespace App\Models;

use App\Services\Diagnosis\InitialDiagnosisCommercialService;
use Closure;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

class DiagnosisAssessment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'organization_id',
        'organization_name',
        'business_activity_type',
        'business_sector',
        'business_sector_other',
        'customer_market',
        'sales_channels',
        'sales_channel_other',
        'logistics_operation_types',
        'logistics_operation_other',
        'business_activity_description',
        'business_profile_completed_at',
        'methodology_version',
        'status',
        'current_step',
        'answers',
        'notes',
        'maturity_score',
        'capacity_score',
        'urgency_score',
        'dimension_scores',
        'maturity_level',
        'urgency_level',
        'recommended_modality',
        'recommended_modality_label',
        'review_required',
        'reviewed_by_user_id',
        'review_summary',
        'review_priorities',
        'final_modality',
        'final_modality_label',
        'published_at',
        'started_at',
        'submitted_at',
        'reviewed_at',
        'is_active',
        'inactivated_at',
        'superseded_by_assessment_id',
    ];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'notes' => 'array',
            'sales_channels' => 'array',
            'logistics_operation_types' => 'array',
            'business_profile_completed_at' => 'datetime',
            'dimension_scores' => 'array',
            'adoption_context' => 'array',
            'review_required' => 'boolean',
            'review_priorities' => 'array',
            'published_at' => 'datetime',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'is_active' => 'boolean',
            'inactivated_at' => 'datetime',
            'superseded_by_assessment_id' => 'integer',
        ];
    }

    /** Retry a complete self-service write after a transient database lock has been released. */
    public static function writeTransaction(Closure $operation): mixed
    {
        return retry([75, 250, 750, 1500], fn () => DB::transaction($operation),
            when: fn (Throwable $error) => $error instanceof PDOException && DB::transactionLevel() === 0
                && (new ConcurrencyErrorDetector)->causedByConcurrencyError($error));
    }

    /** Only explicit ownership is eligible for company portals, including historical cycles. */
    public function scopeForCompany(Builder $query, Company $company): Builder
    {
        return $query->where('organization_id', $company->id)
            ->whereNotExists(function ($conflicts) use ($company) {
                $conflicts->selectRaw('1')->from('diagnosis_access_requests')
                    ->whereColumn('diagnosis_assessment_id', 'diagnosis_assessments.id')
                    ->where('meta->source', InitialDiagnosisCommercialService::SOURCE)
                    ->where(fn ($owner) => $owner->where('meta->company_id', '!=', $company->id)
                        ->orWhere('meta->subscriber_id', '!=', $company->subscriber_id));
            });
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(
            self::class,
            'superseded_by_assessment_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function expandedReportOrder(): HasOne
    {
        return $this->hasOne(
            DiagnosisExpandedReportOrder::class,
            'diagnosis_assessment_id'
        );
    }

    public function detailedRoadmapOrder(): HasOne
    {
        return $this->hasOne(
            DiagnosisDetailedRoadmapOrder::class,
            'diagnosis_assessment_id'
        );
    }

    public function detailedRoadmaps(): HasMany
    {
        return $this->hasMany(
            DiagnosisDetailedRoadmap::class,
            'diagnosis_assessment_id'
        );
    }

    public function latestDetailedRoadmap(): HasOne
    {
        return $this->hasOne(
            DiagnosisDetailedRoadmap::class,
            'diagnosis_assessment_id'
        )->latestOfMany('version');
    }

    public function transformationCapabilityActivations(): HasMany
    {
        return $this->hasMany(
            TransformationCapabilityActivation::class,
            'diagnosis_assessment_id'
        );
    }

    public function publishedDetailedRoadmap(): HasOne
    {
        return $this->hasOne(
            DiagnosisDetailedRoadmap::class,
            'diagnosis_assessment_id'
        )->ofMany(
            'version',
            'max',
            fn ($query) => $query
                ->where('status', DiagnosisDetailedRoadmap::STATUS_PUBLISHED)
                ->whereNotNull('published_at')
        );
    }

    public function expandedReports(): HasMany
    {
        return $this->hasMany(
            DiagnosisExpandedReport::class,
            'diagnosis_assessment_id'
        );
    }

    public function latestExpandedReport(): HasOne
    {
        return $this->hasOne(
            DiagnosisExpandedReport::class,
            'diagnosis_assessment_id'
        )->latestOfMany('version');
    }

    public function publishedExpandedReport(): HasOne
    {
        return $this->hasOne(
            DiagnosisExpandedReport::class,
            'diagnosis_assessment_id'
        )
            ->ofMany(
                'version',
                'max',
                fn ($query) => $query
                    ->where(
                        'status',
                        DiagnosisExpandedReport::STATUS_PUBLISHED
                    )
                    ->whereNotNull('published_at')
            );
    }

    public function isEditable(): bool
    {
        return (bool) $this->is_active
            && in_array($this->status, ['draft', 'in_progress'], true);
    }
}
