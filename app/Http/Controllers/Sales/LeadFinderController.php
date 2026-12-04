<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\FoundLead;
use App\Models\Lead;
use App\Models\LeadSearch;
use App\Support\GooglePlaces;
use App\Support\IndiaPlaces;
use App\Support\LeadFinder;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sales & CRM → Lead Finder: find businesses on Google Maps and add them to Leads. */
class LeadFinderController extends Controller
{
    public function index(Request $request)
    {
        $found = $this->filtered($request)->paginate(50)->withQueryString();

        return view('sales.lead-finder.index', [
            'found' => $found,
            'known' => LeadFinder::knownPhones($found->getCollection()),
            'searches' => LeadSearch::with('creator:id,name')->latest('id')->limit(8)->get(),
            'counts' => FoundLead::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'cities' => FoundLead::whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            'states' => IndiaPlaces::STATES,
            'usedToday' => LeadFinder::foundToday(),
            'limit' => LeadFinder::dailyLimit(),
            'configured' => GooglePlaces::configured(),
            'search' => null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'business_types' => ['nullable', 'array'],
            'business_types.*' => [Rule::in(array_keys(Lead::INDUSTRIES))],
            'keywords' => ['nullable', 'array', 'max:15'],
            'keywords.*' => ['string', 'max:80'],
            'state' => ['required', Rule::in(array_keys(IndiaPlaces::STATES))],
            'cities' => ['required', 'array', 'min:1', 'max:30'],
            'cities.*' => ['string', 'max:80'],
        ], ['cities.required' => 'Pick at least one city.']);

        $clean = fn ($list) => collect($list ?? [])->map(fn ($v) => trim(preg_replace('/\s+/', ' ', $v)))->filter()->unique(fn ($v) => mb_strtolower($v))->values()->all();

        try {
            $search = LeadFinder::start($data['business_types'] ?? [], $clean($data['keywords'] ?? []), $data['state'], $clean($data['cities']), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('sales.lead-finder.show', $search);
    }

    public function show(Request $request, LeadSearch $search)
    {
        $found = $this->filtered($request, $search)->paginate(50)->withQueryString();

        return view('sales.lead-finder.show', [
            'search' => $search, 'found' => $found, 'known' => LeadFinder::knownPhones($found->getCollection()),
            'usedToday' => LeadFinder::foundToday(), 'limit' => LeadFinder::dailyLimit(),
        ]);
    }

    /** Runs the next Google query of a search; the search page calls this until the search stops. */
    public function step(LeadSearch $search)
    {
        $search = LeadFinder::step($search);
        $query = $search->queries[$search->next_query] ?? null;

        return response()->json([
            'status' => $search->status,
            'label' => LeadSearch::STATUSES[$search->status] ?? $search->status,
            'running' => $search->isRunning(),
            'found' => $search->found_count,
            'duplicates' => $search->duplicate_count,
            'progress' => $search->progress(),
            'done' => min($search->next_query, count($search->queries)),
            'total' => count($search->queries),
            'query' => $query['text'] ?? null,
            'error' => $search->error,
            'usedToday' => LeadFinder::foundToday(),
            'limit' => LeadFinder::dailyLimit(),
        ]);
    }

    public function stop(LeadSearch $search)
    {
        if ($search->isRunning()) {
            $search->forceFill(['status' => 'stopped'])->save();
        }

        return redirect()->route('sales.lead-finder.show', $search)->with('success', 'Search stopped.');
    }

    /** Resumes a search stopped by the daily limit, by hand or by an error. */
    public function resume(LeadSearch $search)
    {
        if (in_array($search->status, ['limit', 'stopped', 'failed'], true) && $search->next_query < count($search->queries)) {
            if (LeadFinder::remainingToday() <= 0) {
                return back()->with('error', "Today's limit of ".LeadFinder::dailyLimit().' leads is used up. Resume it tomorrow.');
            }
            $search->forceFill(['status' => 'running', 'error' => null])->save();
        }

        return redirect()->route('sales.lead-finder.show', $search);
    }

    /** Add the ticked businesses to Leads, ignore them, or bring ignored ones back. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['add', 'ignore', 'restore'])],
        ], ['ids.required' => 'Tick at least one business.']);

        $found = FoundLead::whereIn('id', $data['ids'])->get();

        if ($data['action'] === 'add') {
            $leads = LeadFinder::addToLeads($found, $request->user());

            return back()->with('success', $leads->count() === 1
                ? "Added to Leads as {$leads->first()->code}."
                : $leads->count().' businesses added to Leads'.($leads->count() ? ' ('.$leads->first()->code.' – '.$leads->last()->code.')' : '').'.');
        }

        $from = $data['action'] === 'ignore' ? 'new' : 'ignored';
        $n = FoundLead::whereIn('id', $data['ids'])->where('status', $from)->update(['status' => $data['action'] === 'ignore' ? 'ignored' : 'new']);

        return back()->with('success', $data['action'] === 'ignore' ? "$n ignored." : "$n brought back.");
    }

    protected function filtered(Request $request, ?LeadSearch $search = null)
    {
        $status = $request->query('status', $search ? 'all' : 'new');

        return FoundLead::query()
            ->with('lead:id,code')
            ->when($search, fn ($q) => $q->where('lead_search_id', $search->id))
            ->when(array_key_exists($status, FoundLead::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($request->query('type'), fn ($q, $t) => $q->where('business_type', $t))
            ->when($request->query('city'), fn ($q, $c) => $q->where('city', $c))
            ->when($request->boolean('phone'), fn ($q) => $q->whereNotNull('phone'))
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('address', 'like', $like)->orWhere('category', 'like', $like));
            })
            ->latest('id');
    }
}
