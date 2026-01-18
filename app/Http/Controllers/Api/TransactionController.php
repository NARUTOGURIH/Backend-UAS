<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TransactionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $transactions = Transaction::with(['user'])
            ->latest()
            ->get()
            ->map(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'user_id' => $transaction->user_id,
                    'total_harga' => $transaction->total_harga,
                    'created_at' => $transaction->created_at->toIso8601String(),
                    'updated_at' => $transaction->updated_at->toIso8601String(),
                    'user' => [
                        'id' => $transaction->user->id,
                        'name' => $transaction->user->name,
                        'email' => $transaction->user->email,
                    ],
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $transactions
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.jumlah' => 'required|integer|min:1',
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
            $totalHarga = 0;
            $itemsData = [];

            // Validate stock and calculate total
            foreach ($request->items as $item) {
                $product = Product::find($item['product_id']);

                if ($product->stok < $item['jumlah']) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Insufficient stock for product: {$product->nama_produk}. Available: {$product->stok}"
                    ], 400);
                }

                $subtotal = $product->harga_jual * $item['jumlah'];
                $totalHarga += $subtotal;

                $itemsData[] = [
                    'product' => $product,
                    'jumlah' => $item['jumlah'],
                    'harga' => $product->harga_jual, // Simpan harga saat transaksi
                    'subtotal' => $subtotal
                ];
            }

            // Create transaction
            $transaction = Transaction::create([
                'user_id' => $request->user_id,
                'total_harga' => $totalHarga,
            ]);

            // Create transaction details and update stock
            foreach ($itemsData as $itemData) {
                TransactionDetail::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $itemData['product']->id,
                    'jumlah' => $itemData['jumlah'],
                    'harga' => $itemData['harga'], // Simpan harga
                    'subtotal' => $itemData['subtotal'],
                ]);

                // Reduce product stock
                $itemData['product']->decrement('stok', $itemData['jumlah']);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Transaction created successfully',
                'data' => $transaction->load('transactionDetails.product')
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create transaction',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $transaction = Transaction::with(['user', 'transactionDetails.product'])
            ->find($id);

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction not found'
            ], 404);
        }

        // Format response
        $formattedTransaction = [
            'id' => $transaction->id,
            'user_id' => $transaction->user_id,
            'total_harga' => $transaction->total_harga,
            'created_at' => $transaction->created_at->toIso8601String(),
            'updated_at' => $transaction->updated_at->toIso8601String(),
            'user' => [
                'id' => $transaction->user->id,
                'name' => $transaction->user->name,
                'email' => $transaction->user->email,
            ],
            'transaction_details' => $transaction->transactionDetails->map(function ($detail) {
                return [
                    'id' => $detail->id,
                    'transaction_id' => $detail->transaction_id,
                    'product_id' => $detail->product_id,
                    'jumlah' => $detail->jumlah,
                    'harga' => $detail->product->harga_jual, // Ambil harga dari produk
                    'subtotal' => $detail->subtotal,
                    'product' => [
                        'id' => $detail->product->id,
                        'nama_produk' => $detail->product->nama_produk,
                    ],
                ];
            }),
        ];

        return response()->json([
            'success' => true,
            'data' => $formattedTransaction
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $transaction = Transaction::with('transactionDetails')->find($id);

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'user_id' => 'nullable|exists:users,id',
            'items' => 'nullable|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.jumlah' => 'required|integer|min:1',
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
            // Restore old stock
            foreach ($transaction->transactionDetails as $detail) {
                $product = Product::find($detail->product_id);
                $product->increment('stok', $detail->jumlah);
            }

            // Delete old transaction details
            $transaction->transactionDetails()->delete();

            if ($request->has('items')) {
                $totalHarga = 0;
                $itemsData = [];

                // Validate stock and calculate total
                foreach ($request->items as $item) {
                    $product = Product::find($item['product_id']);

                    if ($product->stok < $item['jumlah']) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => "Insufficient stock for product: {$product->nama_produk}. Available: {$product->stok}"
                        ], 400);
                    }

                    $subtotal = $product->harga_jual * $item['jumlah'];
                    $totalHarga += $subtotal;

                    $itemsData[] = [
                        'product' => $product,
                        'jumlah' => $item['jumlah'],
                        'subtotal' => $subtotal
                    ];
                }

                // Update transaction
                $transaction->update([
                    'user_id' => $request->user_id ?? $transaction->user_id,
                    'total_harga' => $totalHarga,
                ]);

                // Create new transaction details and update stock
                foreach ($itemsData as $itemData) {
                    TransactionDetail::create([
                        'transaction_id' => $transaction->id,
                        'product_id' => $itemData['product']->id,
                        'jumlah' => $itemData['jumlah'],
                        'subtotal' => $itemData['subtotal'],
                    ]);

                    // Reduce product stock
                    $itemData['product']->decrement('stok', $itemData['jumlah']);
                }
            } else {
                // Just update user_id if provided
                if ($request->has('user_id')) {
                    $transaction->update(['user_id' => $request->user_id]);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Transaction updated successfully',
                'data' => $transaction->load(['user', 'transactionDetails.product'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update transaction',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $transaction = Transaction::with('transactionDetails')->find($id);

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction not found'
            ], 404);
        }

        DB::beginTransaction();
        try {
            // Restore product stock
            foreach ($transaction->transactionDetails as $detail) {
                $product = Product::find($detail->product_id);
                $product->increment('stok', $detail->jumlah);
            }

            // Delete transaction (will cascade delete transaction details)
            $transaction->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Transaction deleted successfully'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete transaction',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
