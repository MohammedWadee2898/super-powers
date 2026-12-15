<?php

namespace App\Models;

use App\Enums\BankKind;
use Database\Factories\BankFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'kind', 'is_receiver', 'is_sender', 'is_active'])]
class Bank extends Model
{
    /** @use HasFactory<BankFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['kind' => BankKind::class, 'is_receiver' => 'boolean', 'is_sender' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return list<string> */
    public static function receiverNames(): array
    {
        return static::query()->where('is_active', true)->where('is_receiver', true)->orderBy('id')->pluck('name')->all();
    }

    /** @return list<string> */
    public static function senderNames(): array
    {
        return static::query()->where('is_active', true)->where('is_sender', true)->orderBy('id')->pluck('name')->all();
    }
}
