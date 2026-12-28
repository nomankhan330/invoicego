<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\ImpersonationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function __construct(
        protected ImpersonationService $impersonationService
    ) {}

    public function startForBusiness(Request $request, string $uuid)
    {
        $admin = Auth::user();
        if (!$admin || !$admin->canImpersonateBusinesses()) {
            abort(403, 'Support impersonation is not authorized for your account.');
        }

        $business = Business::where('uuid', $uuid)->firstOrFail();
        $targetUser = $this->impersonationService->start($admin, $business);

        if (!$targetUser) {
            return back()->with('error', 'No active non-admin business user is linked to this business.');
        }

        return redirect()->route('tenant.dashboard');
    }

    public function leave(Request $request)
    {
        $admin = $this->impersonationService->leave();

        if (!$admin) {
            return redirect('/admin');
        }

        return redirect('/admin/businesses');
    }
}
