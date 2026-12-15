<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ProvisionFirstHostedAdminCommand extends Command
{
    protected $signature = 'hosted-demo:provision-first-admin
        {--confirm-creation : Founder confirmation to create the first hosted administrator}
        {--confirm-email-verification : Founder confirmation to mark the protected email verified}';

    protected $description = 'Create the first hosted administrator through a protected one-time workflow';

    public function handle(): int
    {
        $connection = DB::connection();
        $isIsolatedTest = app()->environment('testing')
            && ($connection->getDriverName() === 'sqlite' || str_contains($connection->getDatabaseName(), 'test'));

        if (! config('hosted_demo.enabled') || (! app()->environment('production') && ! $isIsolatedTest)) {
            return $this->refuse('This command is restricted to the hosted production environment.');
        }

        if (! $this->option('confirm-creation') || ! $this->option('confirm-email-verification')) {
            return $this->refuse('Both explicit creation and email-verification confirmations are required.');
        }

        $email = mb_strtolower(trim((string) getenv('FIRST_ADMIN_EMAIL')));
        $password = (string) getenv('FIRST_ADMIN_PASSWORD');
        $runtimePassword = (string) getenv('DB_PASSWORD');
        $expectedDatabase = (string) getenv('EXPECTED_DATABASE');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            return $this->refuse('Protected first-admin email secret is missing or invalid.');
        }

        if (strlen($password) < 20 || $runtimePassword === '' || hash_equals($runtimePassword, $password)) {
            return $this->refuse('Protected first-admin password is missing, too short, or not distinct from the database credential.');
        }

        try {
            if (! Schema::hasTable('audit_logs')) {
                return $this->refuse('The audit log schema is unavailable; no account was created.');
            }

            if (! $isIsolatedTest) {
                if ($expectedDatabase !== 'postgres' || $connection->getDriverName() !== 'pgsql') {
                    return $this->refuse('The verified PostgreSQL production target is required.');
                }

                $identity = $connection->selectOne('select current_database() as database_name, current_user as role_name');
                $role = $connection->selectOne(
                    'select (rolcanlogin and not rolsuper and not rolcreatedb and not rolcreaterole and not rolreplication and not rolbypassrls)::text as least_privilege from pg_roles where rolname = current_user'
                );
                $memberships = $connection->selectOne(
                    'select count(*) as total from pg_auth_members where member = (select oid from pg_roles where rolname = current_user)'
                );

                if ($identity?->database_name !== $expectedDatabase || $identity?->role_name !== 'market_databank_app'
                    || ! filter_var($role?->least_privilege, FILTER_VALIDATE_BOOLEAN) || (int) ($memberships?->total ?? -1) !== 0) {
                    return $this->refuse('Database target or least-privilege runtime role verification failed.');
                }
            }

            DB::transaction(function () use ($connection, $email, $password): void {
                // Serialize concurrent manual runs without requiring elevated DB privileges.
                if ($connection->getDriverName() === 'pgsql') {
                    $connection->select("select pg_advisory_xact_lock(hashtext('market-databank-first-admin-v1'))");
                }

                if (User::query()->where('role', 'admin')->exists()) {
                    throw new \DomainException('An administrator already exists.');
                }

                if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                    throw new \DomainException('The protected email is already associated with an account.');
                }

                $admin = User::query()->create([
                    'name' => 'Market Databank Administrator',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'has_local_password' => true,
                    'google_id' => null,
                    'role' => 'admin',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);

                AuditLogger::log(
                    action: 'hosted_first_admin_provisioned',
                    description: 'First hosted administrator created through the founder-approved protected workflow.',
                    resourceType: 'user',
                    resourceId: (int) $admin->getKey(),
                    metadata: ['email_verification_founder_authorized' => true, 'provisioning_method' => 'protected_manual_workflow'],
                );

                if (! $admin->isAdmin() || ! $admin->is_active || ! $admin->hasVerifiedEmail() || ! $admin->has_local_password
                    || ! Hash::check($password, (string) $admin->password)
                    || ! AuditLog::query()->where('action', 'hosted_first_admin_provisioned')->where('resource_id', $admin->getKey())->exists()) {
                    throw new \RuntimeException('Post-creation verification failed.');
                }
            }, 1);
        } catch (Throwable) {
            return $this->refuse('Provisioning refused or rolled back. Check the protected target and account preconditions; no credentials were logged.');
        }

        $this->info('First administrator created, verified, and audit-logged. Credentials were not displayed.');

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
