<?php

namespace App\Domains\Crm\Models;

use App\Domains\Crm\Enums\GreetingOccasion;
use App\Domains\Crm\Enums\GreetingStatus;
use App\Models\User;
use App\Support\Concerns\BelongsToClient;
use App\Support\Concerns\BelongsToOrganization;
use Database\Factories\Crm\ClientGreetingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class ClientGreeting extends Model
{
    use BelongsToClient;
    use BelongsToOrganization;

    /** @use HasFactory<ClientGreetingFactory> */
    use HasFactory;

    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'client_id',
        'contact_id',
        'created_by',
        'token',
        'occasion',
        'year',
        'headline',
        'personal_message',
        'signature',
        'status',
        'expires_at',
        'hide_message_after_open',
        'show_year_together',
        'first_opened_at',
        'last_opened_at',
        'open_count',
        'message_consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'occasion' => GreetingOccasion::class,
            'status' => GreetingStatus::class,
            'year' => 'integer',
            'expires_at' => 'datetime',
            'hide_message_after_open' => 'boolean',
            'show_year_together' => 'boolean',
            'first_opened_at' => 'datetime',
            'last_opened_at' => 'datetime',
            'open_count' => 'integer',
            'message_consumed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ClientGreetingFactory
    {
        return ClientGreetingFactory::new();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publicUrl(): string
    {
        return url('/g/'.$this->token);
    }

    public function isExpired(): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return Carbon::parse($this->expires_at)->isPast();
    }

    public function isPubliclyOpen(): bool
    {
        return $this->statusValue() === GreetingStatus::Published->value && ! $this->isExpired();
    }

    public function statusValue(): string
    {
        return (string) ($this->getAttributes()['status'] ?? GreetingStatus::Draft->value);
    }

    public function occasionValue(): string
    {
        return (string) ($this->getAttributes()['occasion'] ?? GreetingOccasion::NewYear->value);
    }

    public function expiresOn(): ?string
    {
        return $this->expires_at ? Carbon::parse($this->expires_at)->toDateString() : null;
    }

    public function shouldHidePersonalMessage(): bool
    {
        return $this->hide_message_after_open && $this->message_consumed_at !== null;
    }
}
