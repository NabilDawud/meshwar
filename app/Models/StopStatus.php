<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the admin decided about a stop. It stands above the list in data/gaza-gazetteer.json until that list has a newer check.
 */
class StopStatus extends Model
{
    /**
     * @var array<string, string>
     */
    public const array LABELS = [
        'open' => 'مفتوحة',
        'warning' => 'تحذير',
        'closed' => 'مغلقة',
    ];

    protected $primaryKey = 'stop_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['stop_id', 'status', 'checked_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['checked_on' => 'date'];
    }
}
