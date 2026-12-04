<?php

namespace App\Http\Controllers;

use App\Models\BillUpload;
use App\Models\Customer;
use App\Models\Designation;
use App\Models\Dispatch;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Ledger;
use App\Models\Packing;
use App\Models\ProductionEntry;
use App\Models\ProductionJob;
use App\Models\PurchaseRequest;
use App\Models\QualityCheck;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\StockItem;
use App\Models\User;
use App\Models\UserPermission;
use App\Models\Voucher;
use App\Support\Modules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The dashboard: a period filter on top and one tab per area of the business. A tab, and every
 * figure inside it, only appears for a user who has the "show" right on the module it comes from.
 */
class DashboardController extends Controller
{
    public const PERIODS = [
        'yesterday' => 'Yesterday',
        'today' => 'Today',
        'week' => 'This Week',
        'month' => 'This Month',
        'year' => 'This Year',
        'custom' => 'Custom',
    ];

    /** Tab => [label, icon, modules that unlock it (null = everyone, 'super' = super admin only)]. */
    public const TABS = [
        'finance' => ['Finance', 'banknotes', ['accounts_ledgers', 'accounts_vouchers', 'accounts_trial_balance', 'pos']],
        'modules' => ['All Modules', 'database', null],
        'sales' => ['Sales', 'cart', ['sales_leads', 'sales_qualification', 'sales_quotations', 'sales_followups', 'sales_retention', 'orders_customers', 'orders_sales', 'orders_approval']],
        'factory' => ['Factory', 'cog', ['production', 'quality', 'packaging', 'inventory', 'purchase', 'gate_pass']],
        'users' => ['Users & Roles', 'users', 'super'],
    ];

    public function __invoke(Request $request)
    {
        $user = $request->user();

        // A gateman's login only works the gate (gate passes and / or bill photos), so it opens straight on that screen.
        $gate = array_keys($user->visibleModules());
        if (! $user->isSuperAdmin() && $gate && ! array_diff($gate, ['bill_upload', 'gate_pass']) && ! $user->employee) {
            return redirect()->route(in_array('gate_pass', $gate, true) ? 'gate-pass.index' : 'bill-upload.create');
        }

        [$period, $from, $to] = $this->period($request);

        $tabs = array_filter(self::TABS, fn ($tab) => $this->canSeeTab($user, $tab[2]));
        $tab = array_key_exists($request->query('tab'), $tabs) ? $request->query('tab') : array_key_first($tabs);

        $data = match ($tab) {
            'finance' => $this->finance($user, $from, $to),
            'sales' => $this->sales($user, $from, $to),
            'factory' => $this->factory($user, $from, $to),
            'users' => $this->users($from, $to),
            default => ['sections' => Modules::sections($user->visibleModules())],
        };

        return view('dashboard', [
            'periods' => self::PERIODS,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'tabs' => $tabs,
            'tab' => $tab,
            'data' => $data,
        ]);
    }

    /** [period key, start of first day, end of last day]; defaults to yesterday. */
    protected function period(Request $request): array
    {
        $period = array_key_exists($request->query('period'), self::PERIODS) ? $request->query('period') : 'yesterday';
        $today = now()->startOfDay();

        [$from, $to] = match ($period) {
            'today' => [$today->copy(), $today->copy()],
            'week' => [$today->copy()->startOfWeek(), $today->copy()],
            'month' => [$today->copy()->startOfMonth(), $today->copy()],
            'year' => [$today->copy()->startOfYear(), $today->copy()],
            'custom' => [$this->date($request->query('from')), $this->date($request->query('to'))],
            default => [$today->copy()->subDay(), $today->copy()->subDay()],
        };

        // A custom range with a missing or bad date falls back to yesterday for that end.
        $from ??= $today->copy()->subDay();
        $to ??= $from->copy();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$period, $from->startOfDay(), $to->endOfDay()];
    }

    protected function date(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function canSeeTab(User $user, array|string|null $modules): bool
    {
        if ($modules === null) {
            return true;
        }
        if ($modules === 'super') {
            return $user->isSuperAdmin();
        }

        return collect($modules)->contains(fn ($m) => $user->canModule($m, 'show'));
    }

    /**
     * Sums a column per day (or per month for ranges over two months) for a simple trend chart.
     *
     * @return array<int, array{label: string, value: float}>
     */
    protected function trend(Builder $query, string $dateColumn, string $sumColumn, Carbon $from, Carbon $to): array
    {
        if ($from->diffInDays($to) < 1) {
            return [];
        }

        $monthly = $from->diffInDays($to) > 62;
        $rows = (clone $query)->selectRaw("$dateColumn as d, SUM($sumColumn) as total")->groupBy($dateColumn)->pluck('total', 'd');

        $buckets = [];
        foreach ($rows as $day => $total) {
            $key = Carbon::parse($day)->format($monthly ? 'Y-m' : 'Y-m-d');
            $buckets[$key] = ($buckets[$key] ?? 0) + (float) $total;
        }

        $points = [];
        $cursor = $monthly ? $from->copy()->startOfMonth() : $from->copy()->startOfDay();
        while ($cursor->lte($to)) {
            $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
            $points[] = ['label' => $cursor->format($monthly ? 'M Y' : 'd M'), 'value' => $buckets[$key] ?? 0];
            $monthly ? $cursor->addMonth() : $cursor->addDay();
        }

        return $points;
    }

    protected function finance(User $user, Carbon $from, Carbon $to): array
    {
        $data = [];
        $range = [$from->toDateString(), $to->toDateString()];

        if ($user->canModule('accounts_vouchers', 'show')) {
            $inRange = Voucher::query()->whereBetween('voucher_date', $range);

            $byType = (clone $inRange)->selectRaw('type, COUNT(*) as entries, SUM(amount) as total')->groupBy('type')->get()->keyBy('type');
            $sum = fn (string $type) => (float) ($byType[$type]->total ?? 0);

            $data['vouchers'] = [
                'sales' => $sum('sales'),
                'purchase' => $sum('purchase'),
                'receipt' => $sum('receipt'),
                'payment' => $sum('payment'),
                'by_type' => collect(Voucher::TYPES)->map(fn ($t, $key) => [
                    'label' => $t['label'],
                    'entries' => (int) ($byType[$key]->entries ?? 0),
                    'total' => $sum($key),
                ])->all(),
                'receipt_modes' => (clone $inRange)->where('type', 'receipt')->selectRaw('payment_mode, SUM(amount) as total')
                    ->groupBy('payment_mode')->pluck('total', 'payment_mode')->all(),
                'recent' => (clone $inRange)->with(['mainLedger', 'counterLedger'])->latest('voucher_date')->latest('id')->take(8)->get(),
                'can_open' => $user->canModule('accounts_vouchers', 'view'),
                'trend' => $this->trend((clone $inRange)->where('type', 'sales'), 'voucher_date', 'amount', $from, $to),
            ];

            $data['bills'] = BillUpload::where('status', 'new')->selectRaw('direction, COUNT(*) as c')->groupBy('direction')->pluck('c', 'direction')->all();
        }

        if ($user->canModule('accounts_ledgers', 'show') || $user->canModule('accounts_trial_balance', 'show')) {
            $ledgers = Ledger::withTotals($to->toDateString())->whereIn('ledger_group', ['cash', 'bank', 'bank_od', 'debtors', 'creditors'])->get();
            $closing = fn (array $groups) => $ledgers->whereIn('ledger_group', $groups);

            $data['balances'] = [
                'cash' => $closing(['cash'])->sum(fn ($l) => $l->closing()),
                'bank' => $closing(Ledger::BANK_GROUPS)->sum(fn ($l) => $l->closing()),
                'receivable' => $closing(['debtors'])->sum(fn ($l) => max(0, $l->closing())),
                'payable' => $closing(['creditors'])->sum(fn ($l) => max(0, -$l->closing())),
                'top_debtors' => $closing(['debtors'])->filter(fn ($l) => $l->closing() > 0)->sortByDesc(fn ($l) => $l->closing())->take(5)->values(),
                'can_open' => $user->canModule('accounts_ledgers', 'view'),
            ];
        }

        if ($user->canModule('pos', 'show')) {
            $pos = Voucher::where('source', 'pos')->where('type', 'sales')->whereBetween('voucher_date', $range);
            $data['pos'] = ['bills' => (clone $pos)->count(), 'total' => (float) (clone $pos)->sum('amount')];
        }

        return $data;
    }

    protected function sales(User $user, Carbon $from, Carbon $to): array
    {
        $data = [];
        $range = [$from->toDateString(), $to->toDateString()];

        if ($user->canModule('sales_leads', 'show')) {
            $leads = Lead::whereBetween('enquiry_date', $range);
            $data['leads'] = [
                'new' => (clone $leads)->count(),
                'won' => (clone $leads)->where('status', 'won')->count(),
                'lost' => (clone $leads)->whereIn('status', ['lost', 'disqualified'])->count(),
                'open_total' => Lead::open()->count(),
                'by_status' => (clone $leads)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->all(),
                'by_source' => (clone $leads)->selectRaw('source, COUNT(*) as c')->groupBy('source')->orderByDesc('c')->pluck('c', 'source')->all(),
            ];
        }

        if ($user->canModule('sales_quotations', 'show')) {
            $quotes = Quotation::current()->whereBetween('quote_date', $range);
            $won = Quotation::where('status', 'won')->whereBetween('won_on', $range);
            $data['quotations'] = [
                'count' => (clone $quotes)->count(),
                'value' => (float) (clone $quotes)->sum('total'),
                'won_count' => (clone $won)->count(),
                'won_value' => (float) (clone $won)->sum('total'),
                'open_count' => Quotation::current()->open()->count(),
                'open_value' => (float) Quotation::current()->open()->sum('total'),
            ];
        }

        if ($user->canModule('sales_followups', 'show')) {
            $data['followups'] = [
                'done' => FollowUp::where('status', 'done')->whereBetween('completed_at', [$from, $to])->count(),
                'overdue' => FollowUp::overdue()->count(),
                'today' => FollowUp::dueToday()->count(),
            ];
        }

        if ($user->canModule('orders_sales', 'show') || $user->canModule('orders_approval', 'show')) {
            $orders = SalesOrder::live()->whereBetween('order_date', $range);
            $data['orders'] = [
                'count' => (clone $orders)->count(),
                'value' => (float) (clone $orders)->whereIn('status', ['pending', 'approved'])->sum('total'),
                'approved_value' => (float) (clone $orders)->where('status', 'approved')->sum('total'),
                'pending_approval' => SalesOrder::where('status', 'pending')->count(),
                'by_status' => (clone $orders)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->all(),
                'recent' => (clone $orders)->with('customer')->latest('order_date')->latest('id')->take(8)->get(),
                'can_open' => $user->canModule('orders_sales', 'view'),
                'trend' => $this->trend((clone $orders)->whereIn('status', ['pending', 'approved']), 'order_date', 'total', $from, $to),
            ];
        }

        if ($user->canModule('orders_customers', 'show') || $user->canModule('sales_retention', 'show')) {
            $data['customers'] = [
                'new' => Customer::whereBetween('created_at', [$from, $to])->count(),
                'total' => Customer::where('status', 'active')->count(),
            ];
        }

        return $data;
    }

    protected function factory(User $user, Carbon $from, Carbon $to): array
    {
        $data = [];
        $range = [$from->toDateString(), $to->toDateString()];

        if ($user->canModule('production', 'show')) {
            $entries = ProductionEntry::whereBetween('produced_on', $range);
            $data['production'] = [
                'pieces' => (int) (clone $entries)->sum('quantity'),
                'hours' => (float) (clone $entries)->sum('hours'),
                'raw_kg' => (float) (clone $entries)->sum('raw_kg'),
                'kwh' => (float) (clone $entries)->sum('electricity_kwh'),
                'by_machine' => (clone $entries)->with('machine')->selectRaw('machine_id, SUM(quantity) as pieces, SUM(hours) as hours')
                    ->groupBy('machine_id')->orderByDesc('pieces')->take(8)->get(),
                'jobs' => ProductionJob::whereIn('status', ['queued', 'in_production'])->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->all(),
                'trend' => $this->trend(clone $entries, 'produced_on', 'quantity', $from, $to),
            ];
        }

        if ($user->canModule('quality', 'show')) {
            $checks = QualityCheck::whereBetween('checked_on', $range);
            $data['quality'] = [
                'approved' => (int) (clone $checks)->sum('approved_qty'),
                'semi' => (int) (clone $checks)->sum('semi_rejected_qty'),
                'rejected' => (int) (clone $checks)->sum('rejected_qty'),
                'pending' => ProductionEntry::where('qc_status', 'pending')->count(),
            ];
        }

        if ($user->canModule('packaging', 'show')) {
            $packs = Packing::whereBetween('packed_on', $range);
            $data['packaging'] = [
                'pieces' => (int) (clone $packs)->sum('quantity'),
                'packs' => (int) (clone $packs)->sum('packs'),
            ];
        }

        if ($user->canModule('inventory', 'show')) {
            $data['inventory'] = [
                'low_count' => StockItem::low()->count(),
                'low' => StockItem::low()->orderByRaw('quantity / reorder_level')->take(6)->get(),
            ];
        }

        if ($user->canModule('gate_pass', 'show') || $user->canModule('pos', 'show')) {
            $data['gate'] = [
                'waiting' => Dispatch::waiting()->count(),
                'exited' => Dispatch::where('status', 'exited')->whereBetween('exited_at', [$from, $to])->count(),
                'href' => $user->canModule('gate_pass', 'show') ? route('gate-pass.index') : null,
            ];
        }

        if ($user->canModule('purchase', 'show')) {
            $data['purchase'] = [
                'raised' => PurchaseRequest::whereBetween('created_at', [$from, $to])->count(),
                'open' => PurchaseRequest::where('status', 'open')->count(),
                'ordered' => PurchaseRequest::where('status', 'ordered')->count(),
            ];
        }

        return $data;
    }

    protected function users(Carbon $from, Carbon $to): array
    {
        $moduleUsers = UserPermission::where('can_show', true)->whereHas('user', fn ($q) => $q->subAdmins()->where('is_active', true))
            ->selectRaw('module, COUNT(*) as c')->groupBy('module')->pluck('c', 'module');

        return [
            'stats' => [
                'sub_admins' => User::subAdmins()->count(),
                'active' => User::subAdmins()->where('is_active', true)->count(),
                'inactive' => User::subAdmins()->where('is_active', false)->count(),
                'designations' => Designation::count(),
                'logged_in' => User::whereBetween('last_login_at', [$from, $to])->count(),
                'added' => User::subAdmins()->whereBetween('created_at', [$from, $to])->count(),
            ],
            'recentUsers' => User::subAdmins()->with('designation')->latest()->take(6)->get(),
            'designations' => Designation::withCount('users')->orderByDesc('users_count')->get(),
            'moduleAccess' => collect(config('modules'))->map(fn ($m, $key) => ['label' => $m['label'], 'users' => (int) ($moduleUsers[$key] ?? 0)])->all(),
        ];
    }
}
