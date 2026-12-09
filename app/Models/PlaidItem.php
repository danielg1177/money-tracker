<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlaidItem extends Model
{
    /**
     * Resolved label for lists and bank pills.
     *
     * @var list<string>
     */
    protected $appends = [
        'display_name',
    ];

    protected $fillable = [
        'user_id',
        'item_id',
        'access_token',
        'institution_id',
        'institution_name',
        'custom_name',
        'account_type',
        'transactions_cursor',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pendingImports(): HasMany
    {
        return $this->hasMany(PlaidPendingImport::class, 'plaid_item_id');
    }

    /**
     * Name shown in the bank list and on pills. Custom name wins; otherwise the Plaid institution.
     */
    public function displayLabel(): string
    {
        $custom = trim((string) $this->custom_name);

        if ($custom !== '') {
            return $custom;
        }

        return trim((string) $this->institution_name);
    }

    #[Attribute]
    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->displayLabel(),
        );
    }

    /**
     * Scope Link model binding to the authenticated user.
     *
     * @param  mixed  $value
     */
    public function resolveRouteBinding($value, $field = null): ?static
    {
        $field ??= $this->getRouteKeyName();

        return self::query()
            ->where($field, $value)
            ->where('user_id', auth()->id())
            ->firstOrFail();
    }
}
