<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Whether the demo cars are on. The table has one row, and only the admin page changes it.
 */
class DemoMode extends Model
{
    public const null CREATED_AT = null;

    protected $table = 'demo_mode';

    /**
     * @var list<string>
     */
    protected $fillable = ['is_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_on' => 'boolean'];
    }
}
