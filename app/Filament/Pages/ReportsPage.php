<?php

namespace App\Filament\Pages;

use App\Models\Business;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $navigationLabel = 'Reports & Analytics';
    protected static ?string $navigationGroup = 'Overview';
    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.reports-page';

    public string $search = '';

    public string $selectedMonth = '';

    public function getHeading(): string
    {
        return 'Executive Reports & Analytics';
    }

    public function getSubheading(): string
    {
        return 'Comprehensive metrics on platform registrations, subscription lifecycles, revenue streams, and FBR DI API fiscalization.';
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->selectedMonth = '';
    }

    /**
     * Build available months list (last 12 months + any months existing in invoices table), newest first.
     *
     * @return array<string, string>
     */
    protected function getAvailableMonths(): array
    {
        $monthKeys = [];
        $now = Carbon::now('Asia/Karachi')->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $dt = $now->copy()->subMonths($i);
            $monthKeys[$dt->format('Y-m')] = $dt->format('F Y');
        }

        $invoiceDates = Invoice::withoutGlobalScopes()
            ->whereNotNull('invoice_date')
            ->pluck('invoice_date');

        foreach ($invoiceDates as $date) {
            try {
                $dt = Carbon::parse($date)->startOfMonth();
                $key = $dt->format('Y-m');
                $monthKeys[$key] = $dt->format('F Y');
            } catch (\Throwable) {
                // Skip unparseable dates
            }
        }

        krsort($monthKeys);

        return $monthKeys;
    }

    /**
     * Resolve start/end date bounds when a valid YYYY-MM month is selected.
     *
     * @return array{0: string, 1: string}|null
     */
    protected function getSelectedMonthBounds(): ?array
    {
        $month = trim($this->selectedMonth);
        if ($month === '' || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return null;
        }

        try {
            $start = Carbon::createFromFormat('Y-m', $month, 'Asia/Karachi')->startOfMonth();
            $end = $start->copy()->endOfMonth();

            return [$start->toDateString(), $end->toDateString()];
        } catch (\Throwable) {
            return null;
        }
    }

    protected function buildBusinessReportsQuery()
    {
        $monthBounds = $this->getSelectedMonthBounds();

        $applyMonthScope = function ($q) use ($monthBounds) {
            $q->withoutGlobalScopes();
            if ($monthBounds !== null) {
                $q->whereDate('invoice_date', '>=', $monthBounds[0])
                    ->whereDate('invoice_date', '<=', $monthBounds[1]);
            }
        };

        $query = Business::query()
            ->withCount(['invoices as total_invoices' => $applyMonthScope])
            ->withCount([
                'invoices as accepted_invoices' => function ($q) use ($applyMonthScope) {
                    $applyMonthScope($q);
                    $q->where('status', 'accepted');
                },
            ])
            ->withCount([
                'invoices as failed_invoices' => function ($q) use ($applyMonthScope) {
                    $applyMonthScope($q);
                    $q->where('status', 'failed');
                },
            ])
            ->withSum(['invoices as total_sales' => $applyMonthScope], 'total_invoice_value');

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('ntn_cnic', 'like', $like)
                    ->orWhere('province', 'like', $like)
                    ->orWhere('sector', 'like', $like);
            });
        }

        return $query->orderBy('id');
    }

    public function getViewData(): array
    {
        $todayRegistrations = User::clients()->whereDate('created_at', Carbon::today())->count();
        $weekRegistrations = User::clients()->where('created_at', '>=', Carbon::now()->subDays(7))->count();
        $monthRegistrations = User::clients()->whereMonth('created_at', Carbon::now()->month)->whereYear('created_at', Carbon::now()->year)->count();

        $activeSubscriptions = Subscription::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', Carbon::now()))
            ->count();

        $expiredSubscriptions = Subscription::where('status', 'expired')
            ->orWhere(fn ($q) => $q->where('expires_at', '<', Carbon::now()))
            ->count();

        $monthlyRevenue = Payment::where('status', 'successful')
            ->whereMonth('created_at', Carbon::now()->month)
            ->whereYear('created_at', Carbon::now()->year)
            ->sum('amount');

        $totalRevenue = Payment::where('status', 'successful')->sum('amount');

        $acceptedInvoices = Invoice::withoutGlobalScopes()->where('status', 'accepted')->count();
        $failedInvoices = Invoice::withoutGlobalScopes()->where('status', 'failed')->count();
        $pendingInvoices = Invoice::withoutGlobalScopes()->whereIn('status', ['pending', 'draft', 'needs_reconciliation'])->count();
        $totalInvoices = Invoice::withoutGlobalScopes()->count();
        $successRate = $totalInvoices > 0 ? round(($acceptedInvoices / $totalInvoices) * 100, 1) : 100;

        $availableMonths = $this->getAvailableMonths();
        $totalBusinessesAll = Business::count();
        $businessReports = $this->buildBusinessReportsQuery()->get();
        $selectedMonthLabel = ($this->selectedMonth !== '' && isset($availableMonths[$this->selectedMonth]))
            ? $availableMonths[$this->selectedMonth]
            : 'All Time';

        return [
            'todayRegistrations' => $todayRegistrations,
            'weekRegistrations' => $weekRegistrations,
            'monthRegistrations' => $monthRegistrations,
            'activeSubscriptions' => $activeSubscriptions,
            'expiredSubscriptions' => $expiredSubscriptions,
            'monthlyRevenue' => $monthlyRevenue,
            'totalRevenue' => $totalRevenue,
            'acceptedInvoices' => $acceptedInvoices,
            'failedInvoices' => $failedInvoices,
            'pendingInvoices' => $pendingInvoices,
            'totalInvoices' => $totalInvoices,
            'successRate' => $successRate,
            'businessReports' => $businessReports,
            'totalBusinessesAll' => $totalBusinessesAll,
            'availableMonths' => $availableMonths,
            'selectedMonthLabel' => $selectedMonthLabel,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_csv')
                ->label('Export User Report (CSV)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        $businesses = $this->buildBusinessReportsQuery()->get();
        $availableMonths = $this->getAvailableMonths();
        $periodLabel = ($this->selectedMonth !== '' && isset($availableMonths[$this->selectedMonth]))
            ? $availableMonths[$this->selectedMonth]
            : 'All Time';
        $fileSuffix = $this->selectedMonth !== '' ? $this->selectedMonth : date('Y-m-d');

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="invoicego_user_reports_' . $fileSuffix . '.csv"',
        ];

        $sanitizeCsv = static function ($value): string {
            $str = (string) ($value ?? '');
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $str;
            }

            return $str;
        };

        return response()->stream(function () use ($businesses, $periodLabel, $sanitizeCsv) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Period', 'Business Name', 'NTN/CNIC', 'Province', 'Sector', 'Total Invoices', 'FBR Accepted', 'FBR Failed', 'Total Sales (PKR)', 'Status']);

            foreach ($businesses as $b) {
                fputcsv($handle, [
                    $periodLabel,
                    $sanitizeCsv($b->name),
                    $sanitizeCsv($b->ntn_cnic),
                    $sanitizeCsv($b->province),
                    $sanitizeCsv($b->sector),
                    $b->total_invoices ?? 0,
                    $b->accepted_invoices ?? 0,
                    $b->failed_invoices ?? 0,
                    number_format((float) ($b->total_sales ?? 0), 2),
                    $sanitizeCsv($b->status),
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }
}

