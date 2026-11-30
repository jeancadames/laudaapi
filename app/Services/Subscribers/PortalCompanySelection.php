<?php

namespace App\Services\Subscribers;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class PortalCompanySelection
{
    public static function sessionKey(User $user): string
    {
        return 'portal.company.'.$user->getKey();
    }

    public static function companies(User $user): Builder
    {
        return Company::query()->where('companies.active', true)
            ->join('subscribers', 'subscribers.id', '=', 'companies.subscriber_id')
            ->join('subscriber_user', 'subscriber_user.subscriber_id', '=', 'subscribers.id')
            ->where('subscribers.active', true)->where('subscriber_user.active', true)
            ->where('subscriber_user.user_id', $user->id)
            ->select(['companies.id', 'companies.subscriber_id', 'companies.name', 'subscriber_user.role']);
    }

    public static function options(User $user): array
    {
        return self::companies($user)->orderBy('companies.name')->orderBy('companies.id')->get()
            ->map(fn (Company $company) => $company->only(['id', 'name', 'role']))->all();
    }
}
