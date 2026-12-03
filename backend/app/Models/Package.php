<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'price', 'credits', 'status'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
