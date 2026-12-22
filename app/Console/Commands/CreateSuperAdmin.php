<?php

namespace App\Console\Commands;

use App\Domains\Finance\Actions\SeedDefaultDiscountReasons;
use App\Domains\Identity\Models\Organization;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateSuperAdmin extends Command
{
    protected $signature = 'ark:create-super-admin
        {--email= : Super Admin email}
        {--name=Super Admin : Super Admin name}
        {--org=CypherHost : Organization name (used if no organization exists)}
        {--slug= : Organization slug}
        {--currency=USD : Organization currency}
        {--timezone=UTC : Organization timezone}';

    protected $description = 'Create the single Super Admin user and print the generated password';

    public function handle(SeedDefaultDiscountReasons $seedDiscountReasons): int
    {
        $this->call(RolesAndPermissionsSeeder::class);

        if (User::role('Super Admin')->exists()) {
            $this->error('A Super Admin already exists. Only one Super Admin is allowed.');

            return self::FAILURE;
        }

        $email = $this->option('email') ?: $this->ask('Super Admin email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error("A user with email [{$email}] already exists.");

            return self::FAILURE;
        }

        $organization = Organization::query()->first();

        if (! $organization) {
            $orgName = (string) $this->option('org');
            $orgSlug = $this->option('slug') ?: Str::slug($orgName);

            $organization = Organization::query()->create([
                'name' => $orgName,
                'slug' => $orgSlug,
                'timezone' => (string) $this->option('timezone'),
                'currency' => strtoupper((string) $this->option('currency')),
                'status' => 'active',
            ]);

            $seedDiscountReasons->handle($organization->id);
        }

        $password = Str::password(20);

        $admin = User::query()->create([
            'organization_id' => $organization->id,
            'name' => (string) $this->option('name'),
            'email' => $email,
            'password' => Hash::make($password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $admin->assignRole('Super Admin');

        $this->info('Super Admin created:');
        $this->line("  Email:    {$admin->email}");
        $this->line("  Password: {$password}");
        $this->warn('Store this password now. It will not be shown again.');

        return self::SUCCESS;
    }
}
