<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An extra person to reach at a lead's company: owner, manager and so on. */
class LeadContact extends Model
{
    public const ROLES = [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'purchase' => 'Purchase',
        'accounts' => 'Accounts',
        'other' => 'Other',
    ];

    protected $fillable = ['role', 'name', 'phone'];

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? (string) $this->role;
    }
}
