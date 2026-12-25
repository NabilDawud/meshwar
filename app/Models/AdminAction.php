<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One line in the admin's log: what changed, from what to what, and when. Lines are only ever added.
 */
class AdminAction extends Model
{
    /**
     * @var array<string, string>
     */
    public const array LABELS = [
        'stop_status' => 'تغيير حالة محطة',
        'account_suspended' => 'إيقاف حساب',
        'account_restored' => 'إعادة حساب',
        'demo_switch' => 'تشغيل السيارات التجريبية أو إيقافها',
        'admin_granted' => 'منح صلاحية الإدارة من الخادم',
        'admin_removed' => 'سحب صلاحية الإدارة من الخادم',
    ];

    public const null UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['admin_id', 'action', 'subject', 'before', 'after'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The admin log cannot be changed.'));
        static::deleting(fn () => throw new LogicException('The admin log cannot be deleted.'));
    }

    /**
     * How the log names an account. The number stays the same when the person changes their name.
     */
    public static function nameOf(User $account): string
    {
        return "{$account->name} (#{$account->id})";
    }

    /**
     * @return Attribute<string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => self::LABELS[$this->action] ?? $this->action);
    }
}
