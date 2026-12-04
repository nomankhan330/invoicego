<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Business;
use App\Models\User;
use App\Services\Contracts\TenantServiceInterface;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(
        protected TenantServiceInterface $tenantService
    ) {}

    public function showLogin()
    {
        if (Auth::check()) {
            $user = Auth::user();

            if ($user->is_super_admin || in_array($user->admin_role, ['super_admin', 'admin', 'support_staff'], true)) {
                return redirect('/admin');
            }

            if ($this->tenantService->getActiveBusiness()) {
                return redirect()->route('tenant.dashboard');
            }

            // User is authenticated but has no linked business; avoid /login -> /dashboard -> /register loop
            Auth::logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $user = Auth::user();

            if ($user->status === 'suspended') {
                Auth::logout();
                return back()->withErrors(['email' => 'Your user account has been suspended by administration.']);
            }

            if ($user->status === 'inactive') {
                Auth::logout();
                return back()->withErrors(['email' => 'Your account is currently inactive. Please contact administrator to activate your account.']);
            }

            // If Two-Factor Authentication is enabled, hold login in session until TOTP/recovery code is verified
            if ($user->hasTwoFactorEnabled()) {
                Auth::logout();
                $request->session()->put('two_factor:login_id', $user->id);
                $request->session()->put('two_factor:remember', $request->boolean('remember'));

                return redirect()->route('two-factor.challenge');
            }

            return $this->completeAuthenticatedRedirect($user);
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function showTwoFactorChallenge(Request $request)
    {
        if (!$request->session()->has('two_factor:login_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verifyTwoFactorChallenge(Request $request, TwoFactorService $twoFactor)
    {
        $userId = $request->session()->get('two_factor:login_id');
        if (!$userId) {
            return redirect()->route('login')->withErrors([
                'email' => 'Your two-factor sign-in session expired. Please sign in again.',
            ]);
        }

        $user = User::find($userId);
        if (!$user || !$user->hasTwoFactorEnabled()) {
            $request->session()->forget(['two_factor:login_id', 'two_factor:remember']);
            return redirect()->route('login');
        }

        $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $inputCode = trim((string) $request->input('code'));
        $verifiedVia = null;

        if ($twoFactor->verifyCode((string) $user->two_factor_secret, $inputCode)) {
            $verifiedVia = 'totp';
        } else {
            // Check single-use recovery codes (case-insensitive)
            $normalizedRecovery = strtoupper(preg_replace('/\s+/', '', $inputCode));
            $recoveryCodes = is_array($user->two_factor_recovery_codes) ? $user->two_factor_recovery_codes : [];
            $matchedIndex = null;

            foreach ($recoveryCodes as $idx => $storedCode) {
                if (hash_equals(strtoupper($storedCode), $normalizedRecovery)) {
                    $matchedIndex = $idx;
                    break;
                }
            }

            if ($matchedIndex !== null) {
                unset($recoveryCodes[$matchedIndex]);
                $user->forceFill([
                    'two_factor_recovery_codes' => array_values($recoveryCodes),
                ])->save();
                $verifiedVia = 'recovery_code';
            }
        }

        if ($verifiedVia === null) {
            return back()->withErrors([
                'code' => 'The authentication code or recovery code is invalid. Please try again.',
            ]);
        }

        $remember = (bool) $request->session()->pull('two_factor:remember', false);
        $request->session()->forget('two_factor:login_id');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return $this->completeAuthenticatedRedirect($user, $verifiedVia);
    }

    protected function completeAuthenticatedRedirect(User $user, ?string $twoFactorMethod = null)
    {
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $action = $twoFactorMethod ? 'login_2fa' : 'login';
        $methodSuffix = $twoFactorMethod === 'recovery_code'
            ? ' (2FA Recovery Code)'
            : ($twoFactorMethod === 'totp' ? ' (2FA Verified)' : '');

        // If user has Admin Panel role (Super Admin / Admin / Support Staff), redirect to Admin Panel
        if ($user->is_super_admin || in_array($user->admin_role, ['super_admin', 'admin', 'support_staff'], true)) {
            ActivityLog::record($action, "Admin ({$user->email} - {$user->effectiveAdminRole()}) logged into InvoiceGO{$methodSuffix}.", [
                'email' => $user->email,
                'admin_role' => $user->effectiveAdminRole(),
                'two_factor_method' => $twoFactorMethod,
            ], null, $user->id);

            return redirect()->intended('/admin');
        }

        $business = $this->tenantService->getActiveBusiness();

        ActivityLog::record($action, "User {$user->email} logged in successfully{$methodSuffix}.", [
            'email' => $user->email,
            'business_id' => $business?->id,
            'two_factor_method' => $twoFactorMethod,
        ], $business?->id, $user->id);

        if ($business && $business->isPending()) {
            return redirect()->route('tenant.pending');
        }

        return redirect()->intended(route('tenant.dashboard'));
    }

    public function showRegister()
    {
        if (!\App\Models\SystemSetting::get('enable_public_registration', false) && !app()->environment('testing')) {
            return redirect()->route('login')->with('status', 'Public registration is currently disabled by administrator. Please enter your credentials provided by admin.');
        }

        return view('auth.register');
    }

    public function register(Request $request)
    {
        if (!\App\Models\SystemSetting::get('enable_public_registration', false) && !app()->environment('testing')) {
            return redirect()->route('login')->withErrors(['email' => 'Public registration is currently disabled by administrator.']);
        }

        $validated = $request->validate([
            // Owner details
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255', Auth::guest() ? 'unique:users,email' : 'nullable'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],

            // Business details
            'business_name' => ['required', 'string', 'max:255'],
            'ntn_cnic' => [
                'required',
                'string',
                'max:20',
                function ($attribute, $value, $fail) {
                    if (!\App\Services\FbrValidationService::isValidNtnCnic((string) $value)) {
                        $fail('The NTN / CNIC must be a 7-character NTN (e.g. 1234567 or A1234567) or 13-digit CNIC.');
                    }
                },
            ],
            'strn' => ['nullable', 'string', 'max:50'],
            'business_address' => ['required', 'string'],
            'province' => ['required', 'string', 'max:100'],
            'sector' => ['required', 'string', 'max:150'],
            'business_natures' => ['required', 'array', 'min:1'],
            'is_retailer_registered' => ['nullable', 'boolean'],
        ], [
            'password.min' => 'Password must be at least 10 characters with letters and numbers.',
            'business_natures.required' => 'Please select at least one business nature checkbox.',
        ]);

        $userData = [
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        $businessData = [
            'name' => $validated['business_name'],
            'ntn_cnic' => \App\Services\FbrValidationService::normalizeNtnCnic($validated['ntn_cnic']),
            'strn' => $validated['strn'] ?? null,
            'address' => $validated['business_address'],
            'province' => $validated['province'],
            'sector' => $validated['sector'],
            'business_natures' => $validated['business_natures'],
            'is_retailer_registered' => $request->boolean('is_retailer_registered'),
        ];

        $business = $this->tenantService->registerBusiness($userData, $businessData);

        ActivityLog::record('register', "New business registration submitted: {$business->name} (NTN: {$business->ntn_cnic}) by {$userData['email']}.", [
            'business_name' => $business->name,
            'ntn_cnic' => $business->ntn_cnic,
            'email' => $userData['email'],
        ], $business->id);

        // Auto login owner
        if (!Auth::check()) {
            Auth::attempt([
                'email' => $userData['email'],
                'password' => $userData['password'],
            ]);
            $request->session()->regenerate();
        }

        return redirect()->route('tenant.pending')->with('success', 'Business registered successfully! Super Admin approval is pending.');
    }

    public function logout(Request $request)
    {
        if ($user = Auth::user()) {
            ActivityLog::record('logout', "User {$user->email} logged out.", null, null, $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function switchBusiness(string $uuid)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        $business = Business::where('uuid', $uuid)->firstOrFail();

        if (!$this->tenantService->canAccessBusiness($user, $business->id)) {
            abort(403, 'Unauthorized access to this business tenant.');
        }

        $this->tenantService->setActiveBusiness($business);

        if ($business->isPending()) {
            return redirect()->route('tenant.pending');
        }

        return redirect()->route('tenant.dashboard')->with('success', "Switched to '{$business->name}'");
    }

    public function pending()
    {
        $business = $this->tenantService->getActiveBusiness();
        if (!$business) {
            return redirect()->route('register');
        }

        if ($business->isApproved()) {
            return redirect()->route('tenant.dashboard');
        }

        return view('tenant.pending', compact('business'));
    }

    public function demoApprove()
    {
        if (!app()->environment(['local', 'testing']) && !Auth::user()?->isSuperAdmin()) {
            abort(403, 'Business approval requires Super Admin authorization.');
        }

        $business = $this->tenantService->getActiveBusiness();
        if ($business && $business->isPending()) {
            $business->update([
                'status' => 'approved',
                'approved_at' => now(),
            ]);

            ActivityLog::record('business_approved', "Business '{$business->name}' (NTN: {$business->ntn_cnic}) was approved by administrator.", [
                'business_name' => $business->name,
                'status' => 'approved',
            ], $business->id);

            return redirect()->route('tenant.dashboard')->with('success', "Business '{$business->name}' has been approved! Welcome to your InvoiceGO Dashboard.");
        }

        return redirect()->route('tenant.dashboard');
    }

    public function rejected()
    {
        $business = $this->tenantService->getActiveBusiness();
        return view('tenant.rejected', compact('business'));
    }

    public function suspended()
    {
        $business = $this->tenantService->getActiveBusiness();
        return view('tenant.suspended', compact('business'));
    }
}

