<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Masters\Concerns\HandlesMasterForms;
use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Machine;
use App\Models\Mould;
use App\Models\MouldPlate;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MouldController extends Controller
{
    use HandlesMasterForms;

    public function index(Request $request)
    {
        $moulds = Mould::withCount(['machines', 'products'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(fn ($q) => $q->where('code', 'like', $term)->orWhere('name', 'like', $term)->orWhere('neck_type', 'like', $term)->orWhere('location', 'like', $term));
            })
            ->when($request->filled('type'), fn ($q) => $q->where('mould_type', $request->type))
            ->when($request->filled('shape'), fn ($q) => $q->where('shape', $request->shape))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('owner'), fn ($q) => $q->where('owner_type', $request->owner))
            ->with(['ownerCustomer:id,company_name', 'ownerVendor:id,name', 'plate:id,name'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('masters.moulds.index', ['moulds' => $moulds]);
    }

    public function show(Mould $mould)
    {
        $mould->load([
            'machines' => fn ($q) => $q->orderBy('code'),
            'products' => fn ($q) => $q->orderBy('code'),
            'creator:id,name',
            'neck',
            'ownerCustomer',
            'ownerVendor',
            'plate',
            'plateChanges.changer:id,name',
        ]);

        return view('masters.moulds.show', ['mould' => $mould]);
    }

    public function create()
    {
        return view('masters.moulds.form', [
            'mould' => new Mould(['cavities' => 1, 'status' => 'active', 'owner_type' => 'company']),
            'nextCode' => Mould::nextCode(),
            'machines' => $this->machineOptions(),
            'selected' => [],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $mould = DB::transaction(function () use ($request, $data) {
            $mould = new Mould($data);
            $mould->created_by = $request->user()->id;
            $machineIds = $this->compatibleMachineIds($request, $mould);
            $this->syncImage($request, $mould, 'moulds');
            $mould->plate_id = $this->plateFromRequest($request, $mould)?->id;
            $mould->save();
            $mould->machines()->sync($machineIds);

            return $mould;
        });

        return redirect()->route('masters.moulds.show', $mould)->with('success', "Mould \"{$mould->code} – {$mould->name}\" created.");
    }

    public function edit(Mould $mould)
    {
        $mould->load(['ownerCustomer', 'ownerVendor']);

        return view('masters.moulds.form', [
            'mould' => $mould,
            'nextCode' => null,
            'machines' => $this->machineOptions(),
            'selected' => $mould->machines()->pluck('machines.id')->all(),
        ]);
    }

    public function update(Request $request, Mould $mould)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($request, $mould, $data) {
            $before = $this->plateSnapshot($mould);
            $mould->fill($data);
            $machineIds = $this->compatibleMachineIds($request, $mould);
            $this->guardLinkedProducts($mould);
            $this->syncImage($request, $mould, 'moulds');
            $mould->plate_id = $this->plateFromRequest($request, $mould)?->id;
            $mould->save();
            $mould->machines()->sync($machineIds);

            // Fitting another plate from the edit form is logged like "Change plate".
            if ($before['plate_id'] !== $mould->plate_id) {
                $this->logPlateChange($mould, $before, now()->toDateString(), null, $request->user()->id);
            }
        });

        return redirect()->route('masters.moulds.show', $mould)->with('success', "Mould \"{$mould->code}\" updated.");
    }

    public function destroy(Mould $mould)
    {
        $linked = $mould->products()->count();
        $mould->delete();

        return redirect()->route('masters.moulds.index')->with('success', "Mould \"{$mould->code}\" deleted."
            .($linked ? " It was removed from {$linked} product(s)." : ''));
    }

    /**
     * Fit another plate. The popup on the page has already asked whether the weight and cavities
     * stay or take the plate's values; the mould's name follows them, and the change is logged.
     */
    public function changePlate(Request $request, Mould $mould)
    {
        $request->validate([
            ...$this->plateRules(),
            'changed_on' => ['required', 'date', 'before_or_equal:today'],
            'weight_grams' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'cavities' => ['required', 'integer', 'min:1', 'max:1000'],
            'plate_remarks' => ['nullable', 'string', 'max:1000'],
        ], $this->plateMessages(), $this->plateAttributes() + ['changed_on' => 'date of change', 'weight_grams' => 'weight']);

        DB::transaction(function () use ($request, $mould) {
            $before = $this->plateSnapshot($mould);
            $mould->weight_grams = $request->input('weight_grams') ?: null;
            $mould->cavities = (int) $request->input('cavities');
            $mould->plate_id = $this->plateFromRequest($request, $mould)?->id;

            if ($mould->plate_id === $before['plate_id']) {
                $this->fail('plate_id', 'This plate is already fitted. Choose another plate, or enter a new plate name.');
            }

            $mould->save();
            $this->logPlateChange($mould, $before, $request->input('changed_on'), $request->input('plate_remarks'), $request->user()->id);
        });

        return redirect()->route('masters.moulds.show', $mould)->with('success', "Plate changed to \"{$mould->plateLabel()}\" on mould {$mould->code}.");
    }

    protected function plateRules(): array
    {
        return [
            'plate_id' => ['nullable', function ($attribute, $value, $fail) {
                if ($value !== MouldPlate::NEW && ! MouldPlate::whereKey($value)->exists()) {
                    $fail('Choose a plate from the list.');
                }
            }],
            'new_plate_name' => ['nullable', 'required_if:plate_id,'.MouldPlate::NEW, 'string', 'max:100'],
        ];
    }

    protected function plateMessages(): array
    {
        return ['new_plate_name.required_if' => 'Type the name of the new plate.'];
    }

    protected function plateAttributes(): array
    {
        return ['plate_id' => 'plate', 'new_plate_name' => 'new plate name'];
    }

    /**
     * The chosen plate (null = default plate). A typed name that matches a saved plate uses that plate;
     * otherwise the plate is saved with the weight and cavities it gives on this mould.
     */
    protected function plateFromRequest(Request $request, Mould $mould): ?MouldPlate
    {
        $value = $request->input('plate_id');
        if (! $value) {
            return null;
        }

        $plate = $value === MouldPlate::NEW
            ? (MouldPlate::where('name', $name = preg_replace('/\s+/', ' ', trim($request->input('new_plate_name'))))->first()
                ?? new MouldPlate(['name' => $name, 'mould_type' => $mould->mould_type]))
            : MouldPlate::findOrFail($value);

        // A plate's own weight / cavities are recorded the first time they are known.
        $plate->weight_grams ??= $mould->weight_grams;
        $plate->cavities ??= $mould->cavities;
        $plate->save();

        return $plate;
    }

    protected function plateSnapshot(Mould $mould): array
    {
        return [
            'plate_id' => $mould->plate_id,
            'plate' => $mould->plate_id ? MouldPlate::find($mould->plate_id)?->name : null,
            'weight' => $mould->getOriginal('weight_grams'),
            'cavities' => $mould->getOriginal('cavities'),
        ];
    }

    protected function logPlateChange(Mould $mould, array $before, string $date, ?string $remarks, int $userId): void
    {
        $change = $mould->plateChanges()->make([
            'old_plate' => $before['plate'],
            'new_plate' => $mould->plate_id ? MouldPlate::find($mould->plate_id)?->name : null,
            'old_weight_grams' => $before['weight'],
            'new_weight_grams' => $mould->weight_grams,
            'old_cavities' => $before['cavities'],
            'new_cavities' => $mould->cavities,
            'changed_on' => $date,
            'remarks' => $remarks,
        ]);
        $change->changed_by = $userId;
        $change->save();
    }

    /** Owner picker on the mould form: clients by mobile / email / name, or supplier ledgers to rent from. */
    public function ownerSearch(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canModule('mould_master', 'create') || $user->canModule('mould_master', 'edit'), 403);

        $term = trim((string) $request->query('q', ''));
        $like = '%'.$term.'%';

        if ($request->query('type') === 'vendor') {
            $results = Ledger::where('ledger_group', Mould::VENDOR_LEDGER_GROUP)
                ->where('status', 'active')
                ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)->orWhere('contact_person', 'like', $like)->orWhere('gstin', 'like', $like)))
                ->orderBy('name')
                ->limit(15)
                ->get(['id', 'code', 'name', 'contact_person', 'phone', 'email'])
                ->map(fn (Ledger $l) => [
                    'id' => $l->id,
                    'title' => $l->name,
                    'meta' => collect([$l->code, $l->contact_person, $l->phone, $l->email])->filter()->join(' · '),
                ]);
        } else {
            $results = Customer::where('status', 'active')
                ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('phone', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhere('company_name', 'like', $like)->orWhere('contact_person', 'like', $like)))
                ->orderBy('company_name')
                ->limit(15)
                ->get(['id', 'code', 'company_name', 'contact_person', 'phone', 'email'])
                ->map(fn (Customer $c) => [
                    'id' => $c->id,
                    'title' => $c->company_name,
                    'meta' => collect([$c->code, $c->contact_person, $c->phone, $c->email])->filter()->join(' · '),
                ]);
        }

        return response()->json($results->values());
    }

    protected function machineOptions()
    {
        return Machine::orderBy('machine_type')->orderBy('code')->get();
    }

    /** Selected machines, rejecting any this type of mould can't be fitted on. */
    protected function compatibleMachineIds(Request $request, Mould $mould): array
    {
        $machines = Machine::whereIn('id', $this->ids($request, 'machine_ids'))->get();

        $wrong = $machines->reject(fn (Machine $m) => $mould->fitsMachine($m));
        if ($wrong->isNotEmpty()) {
            $this->fail('machine_ids', 'A '.strtolower($mould->typeLabel()).' cannot be fitted on: '.$wrong->pluck('code')->join(', ')
                .'. Preform moulds go on preform machines, blow moulds on blow moulding machines.');
        }

        return $machines->modelKeys();
    }

    /** Changing a mould's type must not leave it linked to products that can't use it. */
    protected function guardLinkedProducts(Mould $mould): void
    {
        if (! $mould->isDirty('mould_type')) {
            return;
        }

        $clash = $mould->products()->get()
            ->reject(fn (Product $p) => in_array($mould->mould_type, Product::MOULD_TYPES_FOR[$p->product_type] ?? [], true));

        if ($clash->isNotEmpty()) {
            $this->fail('mould_type', 'This mould is used by '.$clash->pluck('code')->join(', ')
                .', which cannot use a '.strtolower($mould->typeLabel()).'. Remove it from those products first.');
        }
    }

    protected function validated(Request $request): array
    {
        $request->validate([
            'mould_type' => ['required', Rule::in(array_keys(Mould::TYPES))],
            ...$this->shapeRules(),
            ...$this->capacityRules('capacity'),
            'weight_grams' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'height_mm' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'cavities' => ['required', 'integer', 'min:1', 'max:1000'],
            'location' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(array_keys(Mould::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:2000'],
            ...$this->plateRules(),
            'owner_type' => ['required', Rule::in(array_keys(Mould::OWNER_TYPES))],
            'owner_customer_id' => ['nullable', 'required_if:owner_type,client', 'integer', 'exists:customers,id'],
            'owner_ledger_id' => ['nullable', 'required_if:owner_type,vendor', 'integer',
                Rule::exists('ledgers', 'id')->where('ledger_group', Mould::VENDOR_LEDGER_GROUP)],
            'machine_ids' => ['nullable', 'array'],
            'machine_ids.*' => ['integer', 'exists:machines,id'],
            ...$this->imageRules(),
        ], [
            'owner_customer_id.required_if' => 'Search and select the client who owns this mould.',
            'owner_ledger_id.required_if' => 'Search and select the vendor this mould is rented from.',
        ] + $this->plateMessages(), [
            'mould_type' => 'mould type',
            'capacity_value' => 'bottle / jar volume',
            'weight_grams' => 'weight',
            'height_mm' => 'height',
            'new_shape' => 'new shape',
            'owner_type' => 'mould owner',
            'owner_customer_id' => 'client',
            'owner_ledger_id' => 'vendor',
        ] + $this->plateAttributes());

        $owner = $request->input('owner_type');

        // The name isn't entered: Mould generates it from these specs when saved.
        return $request->only(['mould_type', 'cavities', 'location', 'status', 'remarks', 'owner_type'])
            + [
                'owner_customer_id' => $owner === 'client' ? (int) $request->input('owner_customer_id') : null,
                'owner_ledger_id' => $owner === 'vendor' ? (int) $request->input('owner_ledger_id') : null,
                'capacity_ml' => $this->capacityFromRequest($request, 'capacity'),
                'shape' => $this->shapeFromRequest($request),
                'neck_id' => $this->neckFromRequest($request),
                'neck_size_mm' => null,
                'neck_height_mm' => null,
                'neck_type' => null,
                'weight_grams' => $request->input('weight_grams') ?: null,
                'height_mm' => $request->input('height_mm') ?: null,
            ];
    }
}
