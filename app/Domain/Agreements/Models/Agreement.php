<?php

namespace App\Domain\Agreements\Models;

use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A customer agreement sent to a business's owner (owner 2026-12-13). `terms` is the exact Markdown sent and
 * `terms_hash` its SHA-256, so what was signed never changes when the terms page does. Opened by a link holding a
 * random token (only its hash is stored). Not tenant-scoped on purpose: the signing page has no signed-in business.
 *
 * @property string $id
 * @property string $company_id
 * @property int|null $user_id
 * @property string $email
 * @property string $name
 * @property string $terms
 * @property string $terms_hash
 * @property list<array{label: string, value: string}> $details
 * @property string $token_hash
 * @property Carbon $sent_at
 * @property int $reminders_sent
 * @property Carbon|null $last_reminded_at
 * @property Carbon|null $signed_at
 * @property string|null $signed_name
 * @property string|null $signed_ip
 * @property string|null $signed_user_agent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Company|null $company
 */
class Agreement extends Model
{
    use HasUlids;

    protected $table = 'agreements';

    /** @var list<string> */
    protected $fillable = ['company_id', 'user_id', 'email', 'name', 'terms', 'terms_hash', 'details', 'token_hash', 'sent_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'sent_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'signed_at' => 'datetime',
            'reminders_sent' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        return $token === '' || strlen($token) > 128 ? null : self::query()->where('token_hash', self::hashToken($token))->first();
    }

    /** @param  Builder<self>  $query */
    public function scopeUnsigned(Builder $query): void
    {
        $query->whereNull('signed_at');
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    /** One of the business details by its label, e.g. "Business". */
    public function detail(string $label): ?string
    {
        foreach ($this->details as $row) {
            if ($row['label'] === $label) {
                return $row['value'];
            }
        }

        return null;
    }

    /** The public link that opens it. */
    public static function url(string $token): string
    {
        return rtrim((string) config('sspos.portal_url'), '/').'/agreement/'.$token;
    }
}
