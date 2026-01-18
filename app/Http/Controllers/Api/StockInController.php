<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockIn;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class StockInController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $stockIns = StockIn::with(['product', 'supplier'])->latest()->get();
        return response()->json([
            'success' => true,
            'data' => $stockIns
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'jumlah' => 'required|integer|min:1',
            'tanggal_masuk' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Create stock in record
            $stockIn = StockIn::create([
                'product_id' => $request->product_id,
                'supplier_id' => $request->supplier_id,
                'jumlah' => $request->jumlah,
                'tanggal_masuk' => $request->tanggal_masuk,
            ]);

            // Update product stock
            $product = Product::find($request->product_id);
            $product->increment('stok', $request->jumlah);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Stock in created successfully',
                'data' => $stockIn->load(['product', 'supplier'])
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create stock in',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $stockIn = StockIn::with(['product', 'supplier'])->find($id);

        if (!$stockIn) {
            return response()->json([
                'success' => false,
                'message' => 'Stock in not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $stockIn
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $stockIn = StockIn::find($id);

        if (!$stockIn) {
            return response()->json([
                'success' => false,
                'message' => 'Stock in not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'product_id' => 'nullable|exists:products,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'jumlah' => 'nullable|integer|min:1',
            'tanggal_masuk' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $oldJumlah = $stockIn->jumlah;
            $oldProductId = $stockIn->product_id;

            // Update stock in record
            $stockIn->update($request->only([
                'product_id',
                'supplier_id',
                'jumlah',
                'tanggal_masuk'
            ]));

            // Adjust product stock
            if ($request->has('jumlah') || $request->has('product_id')) {
                // Revert old stock
                $oldProduct = Product::find($oldProductId);
                $oldProduct->decrement('stok', $oldJumlah);

                // Add new stock
                $newProduct = Product::find($stockIn->product_id);
                $newProduct->increment('stok', $stockIn->jumlah);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Stock in updated successfully',
                'data' => $stockIn->load(['product', 'supplier'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update stock in',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $stockIn = StockIn::find($id);

        if (!$stockIn) {
            return response()->json([
                'success' => false,
                'message' => 'Stock in not found'
            ], 404);
        }

        DB::beginTransaction();
        try {
            // Revert product stock
            $product = Product::find($stockIn->product_id);
            $product->decrement('stok', $stockIn->jumlah);

            // Delete stock in record
            $stockIn->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Stock in deleted successfully'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete stock in',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
