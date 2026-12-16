<?php

declare(strict_types=1);

namespace Phattarachai\MailLogLaravel\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Override;
use Phattarachai\MailLogLaravel\Concerns\UsesMailLogConnection;
use Phattarachai\MailLogLaravel\Database\Factories\MailLogFactory;
use Phattarachai\MailLogLaravel\Enums\MailLogStatus;
use Phattarachai\MailLogLaravel\Support\MailLogDatabase;

/**
 * @property int $id
 * @property int $group_id
 * @property array<int, string> $to
 * @property array<int, string>|null $cc
 * @property array<int, string>|null $bcc
 * @property MailLogStatus $status
 * @property string|null $error_message
 * @property float|null $seconds
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property string|null $message_id
 * @property string|null $resend_payload
 * @property int|null $resent_from_id
 * @property string|null $tracking_token
 * @property int $opens_count
 * @property Carbon|null $first_opened_at
 * @property Carbon|null $last_opened_at
 * @property int $clicks_count
 * @property Carbon|null $first_clicked_at
 * @property Carbon|null $last_clicked_at
 * @property string|null $last_clicked_url
 * @property-read MailLogGroup|null $group
 * @property-read Collection<int, MailLogAssociation> $associations
 */
class MailLog extends Model
{
    use HasFactory;
    use UsesMailLogConnection;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * The encrypted Mailable never leaves the server through toArray()/JSON.
     *
     * @var list<string>
     */
    protected $hidden = ['resend_payload'];

    #[Override]
    public function getTable(): string
    {
        return (string) config('mail-log.tables.events', 'mail_logs');
    }

    /**
     * Append-only outcome records have no updated_at.
     */
    #[Override]
    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }

    /**
     * @return BelongsTo<MailLogGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MailLogGroup::class, 'group_id');
    }

    /**
     * @return HasMany<MailLogAssociation, $this>
     */
    public function associations(): HasMany
    {
        return $this->hasMany(MailLogAssociation::class, 'event_id');
    }

    /**
     * @return BelongsTo<MailLog, $this>
     */
    public function resentFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'resent_from_id');
    }

    public function recordOpen(): void
    {
        $now = now();

        $this->newQuery()->whereKey($this->getKey())->increment('opens_count', 1, ['last_opened_at' => $now]);
        $this->newQuery()->whereKey($this->getKey())->whereNull('first_opened_at')->update(['first_opened_at' => $now]);
    }

    public function recordClick(string $url): void
    {
        $now = now();

        $this->newQuery()->whereKey($this->getKey())->increment('clicks_count', 1, [
            'last_clicked_at' => $now,
            'last_clicked_url' => Str::limit($url, 2000, ''),
        ]);
        $this->newQuery()->whereKey($this->getKey())->whereNull('first_clicked_at')->update(['first_clicked_at' => $now]);

        if ($this->opens_count === 0) {
            $this->recordOpen();
        }
    }

    public function isResendable(): bool
    {
        return $this->resend_payload !== null;
    }

    /**
     * Settle this send as Failed and count it on the group, atomically.
     */
    public function markFailed(string $message): void
    {
        MailLogDatabase::connection()->transaction(function () use ($message): void {
            $this->update([
                'status' => MailLogStatus::Failed,
                'error_message' => Str::limit($message, 500),
            ]);

            $this->group?->recordEvent($this);
        });
    }

    /**
     * Every recipient of this send: to, then cc, then bcc.
     *
     * @return array<int, string>
     */
    public function allRecipients(): array
    {
        return [...$this->to ?? [], ...$this->cc ?? [], ...$this->bcc ?? []];
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'status' => MailLogStatus::class,
            'sent_at' => 'datetime',
            'seconds' => 'float',
            'opens_count' => 'integer',
            'first_opened_at' => 'datetime',
            'last_opened_at' => 'datetime',
            'clicks_count' => 'integer',
            'first_clicked_at' => 'datetime',
            'last_clicked_at' => 'datetime',
        ];
    }

    protected static function newFactory(): Factory
    {
        return MailLogFactory::new();
    }
}
