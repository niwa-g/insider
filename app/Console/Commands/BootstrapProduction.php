<?php

namespace App\Console\Commands;

use App\Domains\Finance\Actions\SeedDefaultDiscountReasons;
use App\Domains\Identity\Models\Organization;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BootstrapProduction extends Command
{
    protected $signature = 'ark:bootstrap
        {--org= : Organization name}
        {--slug= : Organization slug}
        {--currency=USD : Organization currency}
        {--timezone=UTC : Organization timezone}
        {--name=Super Admin : Admin user name}
        {--email= : Admin user email}';

    protected $description = 'Bootstrap roles, organization, default discount reasons, and the initial Super Admin user';

    public function handle(SeedDefaultDiscountReasons $seedDiscountReasons): int
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $orgName = $this->option('org') ?: $this->ask('Organization name', 'CypherHost');
        $orgSlug = $this->option('slug') ?: Str::slug($orgName);
        $email = $this->option('email') ?: $this->ask('Admin email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid admin email address.');

            return self::FAILURE;
        }

        $organization = Organization::query()->firstOrCreate(
            ['slug' => $orgSlug],
            [
                'name' => $orgName,
                'timezone' => $this->option('timezone'),
                'currency' => strtoupper((string) $this->option('currency')),
                'status' => 'active',
            ]
        );

        $seedDiscountReasons->handle($organization->id);

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            $existing->assignRole('Super Admin');
            $this->info("Organization [{$organization->slug}] ready. Existing user [{$email}] ensured as Super Admin.");

            return self::SUCCESS;
        }

        $password = $this->secret('Admin password (min 12 characters)');
        if (! is_string($password) || strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }

        $confirm = $this->secret('Confirm admin password');
        if ($password !== $confirm) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        $admin = User::query()->create([
            'organization_id' => $organization->id,
            'name' => (string) $this->option('name'),
            'email' => $email,
            'password' => Hash::make($password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $admin->assignRole('Super Admin');

        $this->info("Bootstrapped organization [{$organization->slug}] and Super Admin [{$email}].");

        return self::SUCCESS;
    }
}
