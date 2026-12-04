<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Machine;
use App\Models\Mould;
use App\Models\MouldPlate;
use App\Models\Neck;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the Neck, Machine, Mould and Product masters (PET bottles, jars, preforms, caps, handles).
 *
 * WARNING: deletes ALL existing necks, plates, machines, moulds and products first. Sales lines that
 * pointed at deleted products / moulds keep their text but lose the link.
 * Not called by DatabaseSeeder — run it on purpose:
 *     php artisan db:seed --class=DemoMastersSeeder
 */
class DemoMastersSeeder extends Seeder
{
    protected ?int $by = null;

    public function run(): void
    {
        DB::transaction(function () {
            $this->wipe();
            $this->by = User::where('is_super_admin', true)->value('id');

            // ---- Necks ----------------------------------------------------
            $n20 = $this->neck(20, 'Short Neck', 10);
            $n28s = $this->neck(28, 'Short Neck', 17);
            $n28l = $this->neck(28, 'Long Neck', 21);
            $n38 = $this->neck(38, 'Pet Cap', 12);
            $n53 = $this->neck(53, 'Short Neck', 15);
            $n55 = $this->neck(55, 'Long Neck', 25);

            // ---- Plates (each gives a weight and number of cavities) ------
            $pl18 = MouldPlate::create(['name' => 'PF-28 18 g 16-cav', 'mould_type' => 'preform', 'weight_grams' => 18, 'cavities' => 16]);
            MouldPlate::create(['name' => 'PF-28 24 g 16-cav', 'mould_type' => 'preform', 'weight_grams' => 24, 'cavities' => 16]);
            $pl1l = MouldPlate::create(['name' => 'BM-1L Round 2-cav', 'mould_type' => 'blow', 'weight_grams' => 32, 'cavities' => 2]);
            $plCap = MouldPlate::create(['name' => 'CAP-28 24-cav', 'mould_type' => 'injection', 'weight_grams' => 2.5, 'cavities' => 24]);

            // ---- Machines -------------------------------------------------
            $pfA = $this->machine(['machine_type' => 'preform', 'machine_category' => 'automatic', 'make' => 'Haitian', 'model_no' => 'MA2500/1000',
                'tonnage' => 250, 'cavities' => 16, 'location' => 'Injection Shop – Bay 1', 'status' => 'active', 'remarks' => 'Main line for 28 mm preforms.']);
            $pfB = $this->machine(['machine_type' => 'preform', 'machine_category' => 'automatic', 'make' => 'Husky', 'model_no' => 'HyPET 90',
                'tonnage' => 160, 'cavities' => 8, 'location' => 'Injection Shop – Bay 2', 'status' => 'active', 'remarks' => 'Heavy preforms for wide-neck and 20 L jars.']);
            $inj = $this->machine(['machine_type' => 'injection', 'machine_category' => 'automatic', 'make' => 'Haitian', 'model_no' => 'MA900',
                'tonnage' => 90, 'cavities' => 24, 'location' => 'Injection Shop – Bay 3', 'status' => 'active', 'remarks' => 'Caps and handles.']);
            $blA = $this->machine(['machine_type' => 'blow', 'machine_category' => 'automatic', 'make' => 'Chumpower', 'model_no' => 'CPSB-LS2',
                'cavities' => 2, 'min_capacity_ml' => 200, 'max_capacity_ml' => 2000, 'location' => 'Blow Shop – Line A', 'status' => 'active']);
            $blB = $this->machine(['machine_type' => 'blow', 'machine_category' => 'semi_automatic', 'make' => 'Shree Krishna Engg.', 'model_no' => 'SA-5L',
                'cavities' => 1, 'min_capacity_ml' => 500, 'max_capacity_ml' => 5000, 'location' => 'Blow Shop – Line B', 'status' => 'active']);
            $blC = $this->machine(['machine_type' => 'blow', 'machine_category' => 'manual', 'make' => 'Shree Krishna Engg.', 'model_no' => 'SM-20L',
                'cavities' => 1, 'min_capacity_ml' => 5000, 'max_capacity_ml' => 20000, 'location' => 'Blow Shop – Line C', 'status' => 'maintenance',
                'remarks' => 'Heater bank replacement in progress.']);
            $this->machine(['machine_type' => 'other', 'machine_category' => 'manual', 'make' => 'Local', 'model_no' => 'Neck Trimmer',
                'location' => 'Finishing Area', 'status' => 'inactive', 'remarks' => 'Spare; not in regular use.']);

            // ---- Owners: a client and a vendor moulds are rented from -----
            $client = Customer::orderBy('id')->first();
            $vendor = Ledger::firstOrCreate(
                ['name' => 'Shree Mould Rentals', 'ledger_group' => Mould::VENDOR_LEDGER_GROUP],
                ['contact_person' => 'Ramesh Patel', 'phone' => '9876500011', 'email' => 'rentals@shreemoulds.example', 'state' => 'Gujarat',
                    'opening_balance' => 0, 'opening_type' => 'cr', 'status' => 'active', 'remarks' => 'Rents blow moulds to us.'],
            );
            $clientOwned = $client ? ['owner_type' => 'client', 'owner_customer_id' => $client->id] : [];

            // ---- Moulds ---------------------------------------------------
            $pf28 = $this->mould(['mould_type' => 'preform', 'neck_id' => $n28s->id, 'plate_id' => $pl18->id, 'weight_grams' => 18, 'cavities' => 16,
                'height_mm' => 95, 'location' => 'Mould Rack A-1', 'status' => 'active']);
            $pf38 = $this->mould($clientOwned + ['mould_type' => 'preform', 'neck_id' => $n38->id, 'weight_grams' => 26, 'cavities' => 8,
                'height_mm' => 110, 'location' => 'Mould Rack A-2', 'status' => 'active', 'remarks' => "Client's own mould, run for them only."]);
            $pf55 = $this->mould(['mould_type' => 'preform', 'neck_id' => $n55->id, 'weight_grams' => 700, 'cavities' => 1,
                'height_mm' => 300, 'location' => 'Mould Rack A-3', 'status' => 'active']);

            $bm500 = $this->mould(['mould_type' => 'blow', 'shape' => 'round', 'capacity_ml' => 500, 'neck_id' => $n28s->id, 'weight_grams' => 18, 'cavities' => 2,
                'height_mm' => 210, 'location' => 'Mould Rack C-1', 'status' => 'active']);
            $bm1r = $this->mould(['mould_type' => 'blow', 'shape' => 'round', 'capacity_ml' => 1000, 'neck_id' => $n28s->id, 'plate_id' => $pl1l->id, 'weight_grams' => 32, 'cavities' => 2,
                'height_mm' => 285, 'location' => 'Mould Rack C-2', 'status' => 'active']);
            $bm1s = $this->mould(['mould_type' => 'blow', 'shape' => 'square', 'capacity_ml' => 1000, 'neck_id' => $n28l->id, 'weight_grams' => 32, 'cavities' => 2,
                'height_mm' => 270, 'location' => 'Mould Rack C-3', 'status' => 'active']);
            $bmJar = $this->mould(['owner_type' => 'vendor', 'owner_ledger_id' => $vendor->id, 'mould_type' => 'blow', 'shape' => 'square', 'capacity_ml' => 1000,
                'neck_id' => $n53->id, 'weight_grams' => 55, 'cavities' => 1, 'height_mm' => 180, 'location' => 'Mould Rack D-1', 'status' => 'active',
                'remarks' => 'Rented from Shree Mould Rentals.']);
            $bm20 = $this->mould(['mould_type' => 'blow', 'shape' => 'round', 'capacity_ml' => 20000, 'neck_id' => $n55->id, 'weight_grams' => 700, 'cavities' => 1,
                'height_mm' => 490, 'location' => 'Mould Rack D-2', 'status' => 'maintenance', 'remarks' => 'Vent cleaning due.']);

            $imCap = $this->mould(['mould_type' => 'injection', 'shape' => 'round', 'neck_id' => $n28s->id, 'plate_id' => $plCap->id, 'weight_grams' => 2.5, 'cavities' => 24,
                'height_mm' => 16, 'location' => 'Mould Rack E-1', 'status' => 'active', 'remarks' => '28 mm screw cap.']);
            $imHandle = $this->mould(['mould_type' => 'injection', 'weight_grams' => 12, 'cavities' => 4,
                'height_mm' => 90, 'location' => 'Mould Rack E-2', 'status' => 'active', 'remarks' => 'Snap-on handle for 5 L and 20 L jars.']);

            // ---- Machine ↔ mould compatibility ----------------------------
            $pfA->moulds()->sync([$pf28->id, $pf38->id]);
            $pfB->moulds()->sync([$pf38->id, $pf55->id]);
            $inj->moulds()->sync([$imCap->id, $imHandle->id]);
            $blA->moulds()->sync([$bm500->id, $bm1r->id, $bm1s->id]);
            $blB->moulds()->sync([$bm1r->id, $bm1s->id, $bmJar->id]);
            $blC->moulds()->sync([$bm20->id]);

            // ---- Products -------------------------------------------------
            $pet = ['material' => 'PET', 'status' => 'active'];
            $this->product($bm500, $pet + ['product_type' => 'bottle', 'bill_name' => '500 ml PET Round Bottle – Clear', 'colour' => 'Clear', 'unit' => 'carton', 'pieces_per_pack' => 200]);
            $this->product($bm1r, $pet + ['product_type' => 'bottle', 'bill_name' => '1 L PET Round Bottle – Clear', 'colour' => 'Clear', 'unit' => 'carton', 'pieces_per_pack' => 100]);
            $this->product($bm1r, $pet + ['product_type' => 'bottle', 'bill_name' => '1 L PET Round Bottle – Amber', 'colour' => 'Amber', 'unit' => 'carton', 'pieces_per_pack' => 100,
                'remarks' => 'Colour variant of the clear 1 L round bottle.']);
            $this->product($bm1s, $pet + ['product_type' => 'bottle', 'bill_name' => '1 L PET Square Bottle – Clear', 'colour' => 'Clear', 'unit' => 'carton', 'pieces_per_pack' => 100]);
            $this->product($bmJar, $pet + ['product_type' => 'jar', 'bill_name' => '1 L PET Square Jar 53 mm – Clear', 'colour' => 'Clear', 'unit' => 'carton', 'pieces_per_pack' => 80]);
            $this->product($bm20, $pet + ['product_type' => 'jar', 'bill_name' => '20 L PET Water Jar – Blue Tint', 'colour' => 'Blue tint', 'unit' => 'pcs']);
            $this->product($pf28, $pet + ['product_type' => 'preform', 'bill_name' => '28 mm 18 g Preform – Clear', 'colour' => 'Clear', 'unit' => 'carton', 'pieces_per_pack' => 3000]);
            $this->product($imCap, ['material' => 'PP', 'status' => 'active', 'product_type' => 'cap', 'bill_name' => '28 mm PP Screw Cap – White', 'colour' => 'White', 'unit' => 'carton', 'pieces_per_pack' => 5000]);
            $this->product($imHandle, ['material' => 'PP', 'status' => 'active', 'product_type' => 'handle', 'bill_name' => 'Jar Handle – Black', 'colour' => 'Black', 'unit' => 'carton', 'pieces_per_pack' => 1000]);
            // Bought in finished and resold: no mould, so its specs are entered here.
            $this->product(null, ['product_type' => 'other', 'bill_name' => '5 L HDPE Jerry Can – White', 'capacity_ml' => 5000, 'shape' => 'rectangular', 'height_mm' => 300,
                'neck_id' => $this->neck(50, 'Short Neck', null)->id, 'weight_grams' => 180, 'material' => 'HDPE', 'colour' => 'White', 'unit' => 'pcs', 'status' => 'active',
                'remarks' => 'Purchased from supplier and resold.']);
        });
    }

    protected function neck(float $size, ?string $type, ?float $height): Neck
    {
        return Neck::findOrCreateBySpec(['neck_size_mm' => $size, 'neck_type' => $type, 'neck_height_mm' => $height], $this->by);
    }

    protected function machine(array $attrs): Machine
    {
        return tap(new Machine($attrs), fn (Machine $m) => $m->forceFill(['created_by' => $this->by])->save());
    }

    protected function mould(array $attrs): Mould
    {
        return tap(new Mould($attrs + ['owner_type' => 'company']), fn (Mould $m) => $m->forceFill(['created_by' => $this->by])->save());
    }

    /** As the Product form does: the mould's specs, neck and weight, the HSN for the type, and business type from the mould. */
    protected function product(?Mould $mould, array $attrs): Product
    {
        $product = new Product($attrs + [
            'mould_id' => $mould?->id,
            'owner_type' => 'company',
            'hsn_code' => Product::DEFAULT_HSN[$attrs['product_type']] ?? '39233090',
        ]);
        if ($mould) {
            $product->applyMouldSpecs($mould);
        }
        $product->deriveBusinessType();
        $product->forceFill(['created_by' => $this->by])->save();

        return $product;
    }

    /** Removes all master records (through the models, so uploaded images are deleted too). */
    protected function wipe(): void
    {
        Product::all()->each->delete();
        Mould::all()->each->delete();
        Machine::all()->each->delete();
        Neck::query()->delete();
        MouldPlate::query()->delete();
    }
}
