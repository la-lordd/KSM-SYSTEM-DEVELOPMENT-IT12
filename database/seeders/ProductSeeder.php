<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Inventory;
use App\Models\Pricing;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['sku' => 'KSM-SND-001', 'name' => 'Washed Sand', 'category' => 'Sand', 'unit' => 'Cubic Meter', 'price' => 1500, 'stock' => 30, 'reorder' => 10],
            ['sku' => 'KSM-SND-002', 'name' => 'Ordinary Sand', 'category' => 'Sand', 'unit' => 'Cubic Meter', 'price' => 1200, 'stock' => 25, 'reorder' => 8],
            ['sku' => 'KSM-GRV-001', 'name' => 'Gravel 3/4', 'category' => 'Gravel', 'unit' => 'Cubic Meter', 'price' => 1800, 'stock' => 20, 'reorder' => 8],
            ['sku' => 'KSM-GRV-002', 'name' => 'Gravel 3/8', 'category' => 'Gravel', 'unit' => 'Cubic Meter', 'price' => 1700, 'stock' => 15, 'reorder' => 5],
            ['sku' => 'KSM-CEM-001', 'name' => 'Portland Cement', 'category' => 'Cement', 'unit' => 'Sack', 'price' => 280, 'stock' => 50, 'reorder' => 15],
            ['sku' => 'KSM-MAS-001', 'name' => 'Hollow Blocks 4-inch', 'category' => 'Masonry', 'unit' => 'Piece', 'price' => 18, 'stock' => 200, 'reorder' => 50],
            ['sku' => 'KSM-MAS-002', 'name' => 'Hollow Blocks 6-inch', 'category' => 'Masonry', 'unit' => 'Piece', 'price' => 23, 'stock' => 150, 'reorder' => 40],
            ['sku' => 'KSM-STL-001', 'name' => 'Deformed Steel Bar 10mm', 'category' => 'Steel', 'unit' => 'Piece', 'price' => 180, 'stock' => 80, 'reorder' => 20],
            ['sku' => 'KSM-STL-002', 'name' => 'Deformed Steel Bar 12mm', 'category' => 'Steel', 'unit' => 'Piece', 'price' => 250, 'stock' => 60, 'reorder' => 15],
            ['sku' => 'KSM-STL-003', 'name' => 'Deformed Steel Bar 16mm', 'category' => 'Steel', 'unit' => 'Piece', 'price' => 420, 'stock' => 40, 'reorder' => 10],
            ['sku' => 'KSM-LUM-001', 'name' => 'Plywood 1/4-inch', 'category' => 'Lumber', 'unit' => 'Sheet', 'price' => 350, 'stock' => 30, 'reorder' => 10],
            ['sku' => 'KSM-LUM-002', 'name' => 'Plywood 1/2-inch', 'category' => 'Lumber', 'unit' => 'Sheet', 'price' => 550, 'stock' => 25, 'reorder' => 8],
            ['sku' => 'KSM-HDW-001', 'name' => 'GI Wire', 'category' => 'Hardware', 'unit' => 'Kilogram', 'price' => 90, 'stock' => 40, 'reorder' => 10],
            ['sku' => 'KSM-HDW-002', 'name' => 'Common Nails', 'category' => 'Hardware', 'unit' => 'Kilogram', 'price' => 100, 'stock' => 35, 'reorder' => 10],
            ['sku' => 'KSM-PLB-001', 'name' => 'PVC Pipe 2-inch', 'category' => 'Plumbing', 'unit' => 'Piece', 'price' => 180, 'stock' => 25, 'reorder' => 8],
            ['sku' => 'KSM-PLB-002', 'name' => 'PVC Elbow 2-inch', 'category' => 'Plumbing', 'unit' => 'Piece', 'price' => 35, 'stock' => 50, 'reorder' => 15],
            ['sku' => 'KSM-PNT-001', 'name' => 'Paint Latex', 'category' => 'Paint', 'unit' => 'Gallon', 'price' => 650, 'stock' => 20, 'reorder' => 5],
            ['sku' => 'KSM-ELC-001', 'name' => 'Electrical Wire', 'category' => 'Electrical', 'unit' => 'Roll', 'price' => 850, 'stock' => 15, 'reorder' => 5],
            ['sku' => 'KSM-GRV-003', 'name' => 'Crusher Run', 'category' => 'Gravel', 'unit' => 'Cubic Meter', 'price' => 1650, 'stock' => 3, 'reorder' => 8],
        ];

        DB::transaction(function () use ($products): void {
            $supplier = Supplier::firstOrCreate(
                ['email' => 'demo-supplier@ksm-pos.test'],
                [
                    'company_name' => 'KSM Demonstration Supplier',
                    'contact_number' => '09123456789',
                    'street' => 'Demonstration Avenue',
                    'city' => 'Manila',
                    'province' => 'Metro Manila',
                    'prod_type' => 'Construction materials',
                ]
            );

            foreach ($products as $item) {
                $alreadyExists = Product::query()
                    ->where(function ($query) use ($item) {
                        $query->where('sku', $item['sku'])
                            ->orWhere('name', $item['name']);
                    })
                    ->exists();

                if ($alreadyExists) {
                    continue;
                }

                $product = Product::create([
                    'sku' => $item['sku'],
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'unit' => $item['unit'],
                    'status' => 'Active',
                    'supp_id' => $supplier->supp_id,
                    'min_stock_level' => $item['reorder'],
                ]);

                Pricing::create([
                    'prod_id' => $product->prod_id,
                    'original_price' => $item['price'],
                    'markup' => 0,
                    'selling_price' => $item['price'],
                    'start_date' => now()->toDateString(),
                    'end_date' => null,
                ]);

                Inventory::create([
                    'prod_id' => $product->prod_id,
                    'move_type' => 'Stock_in',
                    'move_date' => now()->toDateString(),
                    'stock_in' => $item['stock'],
                    'stock_out' => 0,
                    'curr_stock' => $item['stock'],
                ]);
            }
        });
    }
}
