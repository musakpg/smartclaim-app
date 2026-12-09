<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantCategoryRule extends Model
{
    protected $fillable = ['normalized_merchant', 'merchant_label', 'category_id', 'support_count', 'last_confirmed_at'];

    protected $casts = ['last_confirmed_at' => 'datetime'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
