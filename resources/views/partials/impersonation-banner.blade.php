@if (session()->has('impersonator_id'))
    <div class="alert mb-3 py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2 shadow-sm"
         style="background: #EFF6FF; border: 1px solid #BFDBFE; border-left: 4px solid #1E50FF; border-radius: 10px; color: #1E3A8A;">
        <div class="d-flex align-items-center gap-2 small">
            <i class="bi bi-headset fs-5" style="color: #1E50FF;"></i>
            <span>
                <strong>Support Mode:</strong> Viewing portal as
                <strong>{{ Auth::user()?->email }}</strong>
                <span class="text-muted">(authorized via {{ session('impersonator_email') }})</span>
            </span>
        </div>
        <form method="POST" action="{{ route('impersonate.leave') }}" class="m-0">
            @csrf
            <button type="submit" class="btn btn-sm fw-semibold text-white px-3 py-1" style="background: #1E50FF; border-radius: 8px;">
                <i class="bi bi-box-arrow-left me-1"></i> Return to Admin Panel
            </button>
        </form>
    </div>
@endif
