<?php

namespace Database\Seeders;

use App\Models\ProductionEntry;
use App\Models\Shift;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Packaging;
use App\Support\Production;
use App\Support\Stock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Test data for Production → Quality Check → Packaging, made through the same code the screens use, so every
 * stock movement is real: raw material is issued on the production sheet, semi-rejected pieces go into reusable
 * stock at QC, packing material comes out and packed pieces go into finished stock at packing.
 *
 * Run: php artisan db:seed --class=DemoProductionSeeder   (runs once; marked "Test data")
 */
class DemoProductionSeeder extends Seeder
{
    private const TAG = 'Test data';

    public function run(): void
    {
        if (ProductionEntry::where('remarks', self::TAG)->exists()) {
            $this->command?->warn('Production test data is already there; nothing added.');

            return;
        }

        DB::transaction(function () {
            $by = User::where('is_super_admin', true)->orderBy('id')->first() ?? User::orderBy('id')->first();
            $shift = fn (string $name) => Shift::where('name', $name)->value('id');
            $machine = fn (string $code) => DB::table('machines')->where('code', $code)->value('id');
            $product = fn (string $code) => DB::table('products')->where('code', $code)->value('id');
            $mould = fn (string $code) => DB::table('moulds')->where('code', $code)->value('id');
            $raw = fn (string $material) => StockItem::where('kind', 'raw_material')->where('material', $material)->value('id');

            // ---- Opening stock: packing material, and PP granules for caps.
            $stockIn = function (string $name, string $kind, string $unit, float $qty, ?string $material = null) use ($by) {
                $item = StockItem::firstOrCreate(['name' => $name, 'kind' => $kind], ['unit' => $unit, 'material' => $material, 'status' => 'active', 'reorder_level' => 0]);
                Stock::move($item, 'purchase_in', $qty, $by, ['moved_on' => today()->subDays(3), 'reference' => 'TEST-OPENING', 'note' => self::TAG]);

                return $item->id;
            };
            $carton = $stockIn('Carton Box 5-ply (Large)', 'packing', 'carton', 500);
            $liner = $stockIn('LDPE Poly Bag (Carton Liner)', 'packing', 'pcs', 1000);
            $tape = $stockIn('BOPP Tape Roll 2"', 'packing', 'nos', 100);
            $woven = $stockIn('HDPE Woven Bag (Preform / Caps)', 'packing', 'nos', 300);
            $stockIn('PP Granules', 'raw_material', 'kg', 500, 'PP');

            // ---- Production: three shift sheets over the last two days.
            $line = fn (string $p, int $qty, float $hours, string $material, float $grams) => [
                'source' => 'product:'.$product($p), 'quantity' => $qty, 'hours' => $hours,
                'materials' => [['item' => $raw($material), 'qty' => round($qty * $grams / 1000, 3)]],
            ];
            $sheets = [
                [today()->subDays(2), 'Night', [
                    'MCH-0001' => ['lines' => [$line('PRD-0001', 6000, 8, 'PET', 18), $line('PRD-0002', 2500, 3, 'PET', 32)], 'kwh' => 180, 'moulds' => ['MLD-0004', 'MLD-0005']],
                    'MCH-0005' => ['lines' => [$line('PRD-0007', 12000, 11, 'PET', 18)], 'kwh' => 220, 'moulds' => ['MLD-0001']],
                ]],
                [today()->subDay(), 'Day', [
                    'MCH-0001' => ['lines' => [$line('PRD-0003', 4000, 10, 'PET', 32)], 'kwh' => 150, 'moulds' => ['MLD-0005']],
                    'MCH-0002' => ['lines' => [$line('PRD-0005', 3000, 11, 'PET', 55)], 'kwh' => 200, 'moulds' => ['MLD-0007']],
                ]],
                [today()->subDay(), 'Night', [
                    'MCH-0005' => ['lines' => [$line('PRD-0008', 40000, 11, 'PP', 2.5)], 'kwh' => 120, 'moulds' => ['MLD-0009']],
                ]],
            ];
            foreach ($sheets as [$date, $shiftName, $machines]) {
                $sid = $shift($shiftName);
                $rows = [];
                foreach ($machines as $code => $m) {
                    $rows[$sid][$machine($code)] = [
                        'lines' => $m['lines'], 'electricity_kwh' => $m['kwh'], 'remarks' => self::TAG,
                        'moulds' => array_map($mould, $m['moulds']), 'moulds_sent' => 1,
                    ];
                }
                Production::saveSheet($date, $rows, $by);
            }

            // ---- Quality Check: approved / semi-rejected (reusable) / rejected. The 1 L jar is left waiting for QC.
            $qcs = [];
            foreach ([
                'PRD-0001' => [5800, 120, 80, 'Thin wall, black spots'],
                'PRD-0002' => [2450, 30, 20, 'Neck flash'],
                'PRD-0007' => [11900, 0, 100, 'Short shots'],
                'PRD-0003' => [3920, 50, 30, 'Colour streaks'],
                'PRD-0008' => [39500, 300, 200, 'Flash on thread'],
            ] as $code => [$ok, $semi, $rej, $reason]) {
                $entry = ProductionEntry::where('remarks', self::TAG)->where('product_id', $product($code))->firstOrFail();
                $qcs[$code] = Production::check($entry, $ok, $rej, $reason, $by, $entry->produced_on->copy()->addDay(), $semi);
            }

            // ---- Packaging: packed pieces go into finished stock; packing material comes out. Some approved pieces are left to pack.
            $pack = fn (string $code, int $qty, int $ppp, string $place, array $materials, $on) => Packaging::pack([
                'product_id' => $product($code), 'quantity' => $qty, 'pieces_per_pack' => $ppp, 'packs' => (int) ceil($qty / $ppp),
                'storage_place' => $place, 'packed_on' => $on->toDateString(), 'remarks' => self::TAG,
                'materials' => array_map(fn ($id, $q) => ['item' => $id, 'qty' => $q], array_keys($materials), $materials),
            ], $by);
            $pack('PRD-0001', 5000, 200, 'Godown A – Rack 1', [$carton => 25, $liner => 25, $tape => 2], today()->subDay());
            $pack('PRD-0002', 2400, 100, 'Godown A – Rack 2', [$carton => 24, $liner => 24, $tape => 2], today()->subDay());
            $pack('PRD-0007', 9000, 3000, 'Godown B – Preform Bay', [$woven => 3], today());
            $pack('PRD-0008', 35000, 5000, 'Godown B – Rack 5', [$woven => 7], today());
        });

        $this->command?->info('Production, Quality Check and Packaging test data added; stock updated.');
    }
}
