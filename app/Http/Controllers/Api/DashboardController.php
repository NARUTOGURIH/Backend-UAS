<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Mendapatkan statistik dashboard
     */
    public function getStats()
    {
        try {
            // Total produk
            $totalProducts = Product::count();

            // Produk dengan stok rendah (stok < 10)
            $lowStockProducts = Product::where('stok', '<', 10)->count();

            // Total kategori
            $totalCategories = Category::count();

            // Transaksi hari ini (gunakan created_at)
            $todayTransactions = Transaction::whereDate('created_at', Carbon::today())->count();

            // Pendapatan hari ini (gunakan created_at)
            $todayRevenue = Transaction::whereDate('created_at', Carbon::today())
                ->sum('total_harga');

            // Pendapatan bulan ini (gunakan created_at)
            $monthlyRevenue = Transaction::whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->sum('total_harga');

            return response()->json([
                'success' => true,
                'data' => [
                    'total_products' => $totalProducts,
                    'low_stock_products' => $lowStockProducts,
                    'total_categories' => $totalCategories,
                    'today_transactions' => $todayTransactions,
                    'today_revenue' => (float) $todayRevenue,
                    'monthly_revenue' => (float) $monthlyRevenue,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data statistik',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
