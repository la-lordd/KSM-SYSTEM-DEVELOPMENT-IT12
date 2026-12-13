<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Pricing;
use App\Models\Inventory;
use App\Models\Supplier;
use App\Support\RoleAccess;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminProductController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $canManageCatalog = in_array($user->role, [RoleAccess::OWNER, RoleAccess::STORE_MANAGER], true);
        $showArchived = $canManageCatalog && $request->boolean('archived');

        $products = Product::with(['pricing' => function ($query) {
            $query->whereNull('end_date')->orWhere('end_date', '>=', now());
        }, 'inventories' => function ($query) {
            $query->latest('inv_id')->limit(1);
        }]);

        if ($showArchived) {
            $products->whereNotNull('archived_at');
        } else {
            $products->whereNull('archived_at');
        }

        if ($user->role === RoleAccess::CASHIER) {
            $products->where('status', 'Active');
        }

        if ($user->canAccessAdminRoute('admin.suppliers.index')) {
            $products->with('supplier');
        }

        if ($request->has('category') && !empty($request->category)) {
            $products->where('category', $request->category);
        }

        if ($request->has('status') && !empty($request->status)) {
            $products->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $products->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $categoryQuery = Product::query();
        $categoryQuery = $showArchived
            ? $categoryQuery->whereNotNull('archived_at')
            : $categoryQuery->whereNull('archived_at');
        $categories = $categoryQuery->distinct()->orderBy('category')->pluck('category');
        $activeProductCount = Product::whereNull('archived_at')->where('status', 'Active')->count();
        $products = $products->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.products.index', compact('products', 'categories', 'activeProductCount', 'showArchived'));
    }

    public function create()
    {
        $suppliers = Supplier::all();
        return view('admin.products.create', compact('suppliers'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'unit' => 'required|string|max:50',
            'status' => 'required|in:Active,Inactive',
            'supp_id' => 'required|exists:suppliers,supp_id',
            'min_stock_level' => 'required|numeric|min:0',
            'original_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|max:2048',
        ]);

        DB::beginTransaction();
        
        try {
            // Create product with direct supplier relationship
            $product = Product::create([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'status' => $validated['status'],
                'supp_id' => $validated['supp_id'],
                'min_stock_level' => $validated['min_stock_level'],
            ]);
            
            // Calculate markup
            $markup = $validated['selling_price'] - $validated['original_price'];
            
            // Create pricing record
            Pricing::create([
                'prod_id' => $product->prod_id,
                'original_price' => $validated['original_price'],
                'selling_price' => $validated['selling_price'],
                'markup' => $markup,
                'start_date' => now(),
            ]);
            
            // Create initial inventory record with zero stock
            Inventory::create([
                'prod_id' => $product->prod_id,
                'curr_stock' => 0,
                'move_type' => 'Stock_in',
                'stock_in' => 0,
                'stock_out' => 0,
                'move_date' => now(),
            ]);
            
            // Handle image upload if needed
            if ($request->hasFile('image')) {
                $path = $request->file('image')->store('products', 'public');
                $product->image = $path;
                $product->save();
            }

            AuditLogger::record(
                'product.created',
                'Product',
                $product->prod_id,
                "Product {$product->name} ({$product->sku}) created."
            );
            
            DB::commit();
            
            return redirect()->route('admin.products.index')
                ->with('success', 'Product created successfully.');
                
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', 'Failed to create product: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function show(Product $product)
    {
        if (
            $product->archived_at
            && ! in_array(request()->user()->role, [RoleAccess::OWNER, RoleAccess::STORE_MANAGER], true)
        ) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'You are not authorized to view archived products.');
        }

        if (
            request()->user()->role === RoleAccess::CASHIER
            && $product->status !== 'Active'
        ) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'You are not authorized to view that product.');
        }

        $product->load([
            'pricing' => function($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            }, 
            'inventories' => function($query) {
                $query->latest('inv_id')->limit(1);
            }
        ]);

        if (request()->user()->canAccessAdminRoute('admin.suppliers.index')) {
            $product->load('supplier');
        }
        
        return view('admin.products.show', compact('product'));
    }

    public function edit(Product $product)
    {
        if ($product->archived_at) {
            return redirect()->route('admin.products.index', ['archived' => 1])
                ->with('error', 'Restore this product before editing it.');
        }

        $product->load([
            'pricing' => function($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            },
            'supplier'
        ]);
        
        $suppliers = Supplier::all();
        
        return view('admin.products.edit', compact('product', 'suppliers'));
    }

    public function update(Request $request, Product $product)
    {
        if ($product->archived_at) {
            return redirect()->route('admin.products.index', ['archived' => 1])
                ->with('error', 'Restore this product before editing it.');
        }
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'unit' => 'required|string|max:50',
            'status' => 'required|in:Active,Inactive',
            'supp_id' => 'required|exists:suppliers,supp_id',
            'min_stock_level' => 'required|numeric|min:0',
            'original_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|max:2048',
        ]);

        DB::beginTransaction();
        
        try {
            // Update product with direct supplier relationship
            $product->update([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'status' => $validated['status'],
                'supp_id' => $validated['supp_id'],
                'min_stock_level' => $validated['min_stock_level'],
            ]);

            // Calculate markup
            $markup = $validated['selling_price'] - $validated['original_price'];
            
            // Get current active pricing record
            $currentPricing = $product->pricing()->whereNull('end_date')->orWhere('end_date', '>=', now())->first();
            
            if ($currentPricing) {
                // Simply update the existing pricing record
                $currentPricing->update([
                    'original_price' => $validated['original_price'],
                    'selling_price' => $validated['selling_price'],
                    'markup' => $markup
                ]);
            } else {
                // Create new pricing if none exists
                Pricing::create([
                    'prod_id' => $product->prod_id,
                    'original_price' => $validated['original_price'],
                    'selling_price' => $validated['selling_price'],
                    'markup' => $markup,
                    'start_date' => now(),
                ]);
            }
            
            // Handle image upload if needed
            if ($request->hasFile('image')) {
                // Remove old image if exists
                if ($product->image && Storage::disk('public')->exists($product->image)) {
                    Storage::disk('public')->delete($product->image);
                }
                
                $path = $request->file('image')->store('products', 'public');
                $product->image = $path;
                $product->save();
            }

            AuditLogger::record(
                'product.updated',
                'Product',
                $product->prod_id,
                "Product {$product->name} ({$product->sku}) updated."
            );
            
            DB::commit();
            
            return redirect()->route('admin.products.index')
                ->with('success', 'Product updated successfully.');
                
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', 'Failed to update product: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function destroy(Product $product)
    {
        if ($product->archived_at) {
            return redirect()->route('admin.products.index', ['archived' => 1])
                ->with('error', 'This product is already archived.');
        }

        $product->forceFill(['archived_at' => now()])->save();
        AuditLogger::record(
            'product.archived',
            'Product',
            $product->prod_id,
            "Product {$product->name} ({$product->sku}) archived."
        );

        return redirect()->route('admin.products.index')
            ->with('success', 'Product archived. Existing sales records were preserved.');
    }

    public function restore(Product $product)
    {
        if (! $product->archived_at) {
            return redirect()->route('admin.products.index')
                ->with('error', 'This product is not archived.');
        }

        $product->forceFill(['archived_at' => null])->save();
        AuditLogger::record(
            'product.restored',
            'Product',
            $product->prod_id,
            "Product {$product->name} ({$product->sku}) restored to the active catalog."
        );

        return redirect()->route('admin.products.index', ['archived' => 1])
            ->with('success', 'Product restored to the active catalog.');
    }

    public function addStock(Request $request, Product $product)
    {
        $request->validate([
            'quantity' => 'required|numeric|min:0.01',
            'note' => 'nullable|string',
        ]);

        DB::beginTransaction();
        
        try {
            // Get current stock from the latest inventory record
            $latestInventory = $product->inventories()->latest('inv_id')->first();
            $currentStock = $latestInventory ? $latestInventory->curr_stock : 0;
            
            // Create new inventory record
            Inventory::create([
                'prod_id' => $product->prod_id,
                'curr_stock' => $currentStock + $request->quantity,
                'move_type' => 'Stock_in',
                'stock_in' => $request->quantity,
                'stock_out' => 0,
                'move_date' => now(),
            ]);

            AuditLogger::record(
                'inventory.movement_recorded',
                'Product',
                $product->prod_id,
                "{$request->quantity} units added to {$product->name} stock.",
                ['move_type' => 'Stock_in', 'quantity' => (float) $request->quantity]
            );
            
            DB::commit();
            
            return redirect()->route('admin.products.show', $product)
                ->with('success', 'Stock added successfully.');
                
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->with('error', 'Failed to add stock: ' . $e->getMessage())
                ->withInput();
        }
    }
}
