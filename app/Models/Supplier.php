<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = [
        'nama_supplier',
        'kontak',
        'alamat',
    ];

    /**
     * Get the stock ins for the supplier.
     */
    public function stockIns()
    {
        return $this->hasMany(StockIn::class);
    }
}
