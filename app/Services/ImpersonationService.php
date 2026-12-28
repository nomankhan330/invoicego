<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Business;
use App\Models\User;
use App\Services\Contracts\TenantServiceInterface;
use Illuminate\Support\Facades\Auth;

class ImpersonationService
{
    public function __construct(
        protected TenantServiceInterface $tenantService
    ) {}

    /**
     * Start an audited support impersonation session into a business portal.
     * Strictly limited to superadmin2@invoicego.pk.
     */
    public function start(User $admin, Business $business, ?User $targetUser = null): ?User
    {
        if (!$admin->canImpersonateBusinesses()) {
            return null;
        }

        if (!$targetUser) {
            $targetUser = $business->users()
                ->where('users.is_super_admin', false)
                ->where(function ($q) {
                    $q->whereNull('users.admin_role')
                        ->orWhere('users.admin_role', 'user');
                })
                ->orderByRaw("CASE WHEN business_user.role = 'owner' THEN 0 ELSE 1 END")
                ->first();
        }

        if (!$targetUser || $targetUser->isSuperAdmin()) {
            return null;
        }

        ActivityLog::record(
            'support_impersonation_started',
            "Support admin {$admin->email} opened tenant portal for '{$business->name}' ({$targetUser->email}).",
            [
                'impersonator_id' => $admin->id,
                'impersonator_email' => $admin->email,
                'target_user_id' => $targetUser->id,
                'target_user_email' => $targetUser->email,
                'business_id' => $business->id,
            ],
            $business->id,
            $admin->id
        );

        session()->put('impersonator_id', $admin->id);
        session()->put('impersonator_email', $admin->email);
        session()->put('impersonated_business_id', $business->id);

        app()->instance('impersonating_transition', true);
        Auth::login($targetUser);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }
        $this->tenantService->setActiveBusiness($business);

        return $targetUser;
    }

    /**
     * Leave an active impersonation session and restore the original support admin.
     */
    public function leave(): ?User
    {
        $impersonatorId = session('impersonator_id');
        if (!$impersonatorId) {
            return null;
        }

        $impersonator = User::find($impersonatorId);
        $businessId = session('impersonated_business_id');

        session()->forget([
            'impersonator_id',
            'impersonator_email',
            'impersonated_business_id',
            'current_business_id',
        ]);

        if (!$impersonator || !$impersonator->canImpersonateBusinesses()) {
            return null;
        }

        ActivityLog::record(
            'support_impersonation_ended',
            "Support admin {$impersonator->email} returned to Admin Panel from tenant portal.",
            [
                'impersonator_id' => $impersonator->id,
                'business_id' => $businessId,
            ],
            $businessId ? (int) $businessId : null,
            $impersonator->id
        );

        app()->instance('impersonating_transition', true);
        Auth::login($impersonator);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        return $impersonator;
    }
}
