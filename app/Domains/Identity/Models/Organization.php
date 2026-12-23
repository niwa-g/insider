<?php

namespace App\Domains\Identity\Models;

use App\Models\User;
use Database\Factories\Identity\OrganizationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'legal_name',
        'tagline',
        'slug',
        'logo_path',
        'website',
        'email',
        'phone',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country',
        'tax_id',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'bank_branch',
        'primary_color',
        'timezone',
        'currency',
        'usd_lkr_rate',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'usd_lkr_rate' => 'decimal:6',
        ];
    }

    protected $appends = [
        'logo_url',
    ];

    protected static function newFactory(): OrganizationFactory
    {
        return OrganizationFactory::new();
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        $url = Storage::disk('public')->url($this->logo_path);
        $version = $this->updated_at?->timestamp;

        return $version ? $url.'?v='.$version : $url;
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
