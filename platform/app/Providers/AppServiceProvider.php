<?php

namespace App\Providers;

use App\Console\Commands\AdoptBaseline;
use App\Models\User;
use App\Support\Auth\Abilities;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use App\Support\View\Format;
use App\Support\View\Shell;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The legacy production database. During B1 Laravel must never use it
     * (CLAUDE.md §6, B1 approval 2026-12-04): Laravel works on umucyo_dev and
     * *_test copies only. Lifting this needs a separate owner approval.
     */
    public const LIVE_DATABASE = 'bar_management_db';

    /**
     * Databases no connection may reach. Checked against the ACTUAL database
     * (SELECT DATABASE()) of every new connection, so DB_URL, runtime config
     * changes and reconnects cannot get around it. Tests may add harmless names
     * to prove the mechanism without touching the live database.
     *
     * @var list<string>
     */
    public static array $forbiddenDatabases = [self::LIVE_DATABASE];

    /**
     * Commands that write schema or data and may only run on a copy.
     */
    private const GUARDED_COMMANDS = [
        'migrate', 'migrate:install', 'migrate:rollback', 'migrate:refresh',
        'migrate:reset', 'migrate:fresh', 'db:seed', 'db:wipe', 'schema:dump',
        'umucyo:adopt-baseline', 'umucyo:reconcile-memberships', 'umucyo:platform-admin:create',
    ];

    /**
     * F8 (D-141): of the guarded commands, only these may also run on the one server database
     * named in DB_SERVER_DATABASE, to build it and give it its first admin. Rollback, seeders and
     * schema dumps stay on the copies; fresh, refresh, reset and wipe are refused everywhere.
     */
    private const SERVER_COMMANDS = [
        'migrate', 'migrate:install', 'umucyo:adopt-baseline', 'umucyo:reconcile-memberships', 'umucyo:platform-admin:create',
    ];

    public function register(): void
    {
        // One organization context per request/job; starts empty (fails closed).
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(CurrentMembership::class);
    }

    public function boot(): void
    {
        // migrate:fresh, migrate:refresh, migrate:reset and db:wipe are refused
        // everywhere, not only in production (CLAUDE.md §6).
        DB::prohibitDestructiveCommands(true);

        // N+1 queries and misspelled attributes fail loudly outside production (CLAUDE.md §13).
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        // First line: the configured name (fails fast, before any connection).
        self::refuseForbidden((string) config('database.connections.'.config('database.default').'.database'));

        // Second line: the database a connection REALLY reached.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            $connection = $event->connection;
            if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
                return;
            }
            $actual = (string) $connection->scalar('SELECT DATABASE()');
            if (self::isForbidden($actual)) {
                // The manager has already cached this connection; drop it so no
                // later query can reuse it, then refuse.
                DB::purge($connection->getName());
                self::refuseForbidden($actual);
            }
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, self::GUARDED_COMMANDS, true)) {
                return;
            }
            $connection = $event->input->getParameterOption('--database') ?: config('database.default');
            $configured = (string) config("database.connections.{$connection}.database");
            $server = in_array($event->command, self::SERVER_COMMANDS, true) ? config('database.server_database') : null;
            if (! self::isSetupDatabase($configured, $server)) {
                throw new RuntimeException(
                    "Refused: '{$event->command}' may only run on umucyo_dev or a *_test database, not '{$configured}'."
                );
            }
            $actual = self::actualDatabase($connection);
            if (! self::isSetupDatabase($actual, $server)) {
                throw new RuntimeException(
                    "Refused: '{$event->command}' would reach '{$actual}', which is not umucyo_dev or a *_test database."
                );
            }
            // Laravel loads database/schema/*.sql into a database where no
            // migration has run. On a database that already holds the business
            // tables that would be an adoption mistake, so refuse it.
            if ($event->command === 'migrate' && ! self::isEmptyOrAdopted($connection, $actual)) {
                throw new RuntimeException(
                    "Refused: '{$actual}' holds existing tables but the baseline is not recorded. Run umucyo:adopt-baseline first."
                );
            }
        });

        // A schema dump must never be able to drop tables when it is loaded.
        Event::listen(CommandFinished::class, function (CommandFinished $event): void {
            if ($event->command === 'schema:dump' && $event->exitCode === 0) {
                self::stripDropStatements(database_path('schema'));
            }
        });

        // F0 display helpers: @money($amount) → "1,500 RWF", @date / @datetime in Africa/Kigali.
        $format = '\\'.Format::class;
        Blade::directive('money', fn (string $e) => "<?php echo e({$format}::money({$e})); ?>");
        Blade::directive('date', fn (string $e) => "<?php echo e({$format}::date({$e})); ?>");
        Blade::directive('datetime', fn (string $e) => "<?php echo e({$format}::dateTime({$e})); ?>");

        // F1: the signed-in member's shell data (user, organization, role, navigation) for the
        // app layout and the member pages; null for guests and the local galleries.
        View::composer(['components.layouts.app', 'components.layouts.print', 'dashboard.*', 'account.*', 'pos.*', 'sales.*', 'tables.*', 'products.*', 'suppliers.*', 'inventory.*', 'purchases.*', 'cash.*', 'expenses.*', 'customers.*', 'reports.*'], fn ($view) => $view->with('shell', Shell::for(request())));

        // /api/v1 rate limit (SECURITY_ARCHITECTURE §2): per user, else per IP.
        // D-020: cookie sessions only. Bearer tokens are not issued (no
        // personal_access_tokens table), so they are never read either.
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);

        // B3 role matrix: the role comes from the CURRENT membership (per
        // organization, re-read every request), never from the users row.
        foreach (array_keys(Abilities::MAP) as $ability) {
            Gate::define($ability, function (User $user) use ($ability): bool {
                $membership = CurrentMembership::current()->get();

                return $membership !== null
                    && (int) $membership->user_id === (int) $user->getKey()
                    && Abilities::allows(CurrentMembership::current()->role(), $ability);
            });
        }

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // B12 P-061 (S9): offline queues sync one item per request plus a snapshot refresh.
        RateLimiter::for('sync', fn (Request $request) => Limit::perMinute(300)
            ->by('sync:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // B13 G1 (D-056): password recovery, 5 requests/minute per IP and e-mail.
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)
            ->by('password-reset:'.$request->ip().'|'.strtolower((string) $request->input('email'))));

        // D-123: self sign-up, per address.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(6)->by('register-m:'.$request->ip()),
            Limit::perDay(40)->by('register-d:'.$request->ip()),
        ]);

        // D-130: the code of a self sign-up (entering it, or asking for a new one), per address.
        RateLimiter::for('register-code', fn (Request $request) => Limit::perMinute(10)->by('register-code:'.$request->ip()));

        // P-017: stricter limit for the SUPER_ADMIN operations (B11), per admin, else per IP.
        RateLimiter::for('platform', fn (Request $request) => Limit::perMinute(30)
            ->by('platform:'.(Auth::guard('platform')->id() ?: $request->ip())));
    }

    /**
     * True for the databases Laravel may write to during B1.
     */
    public static function isCopyDatabase(string $database): bool
    {
        return $database === 'umucyo_dev' || str_ends_with($database, '_test');
    }

    /**
     * True for a copy, or for the one server database the server's settings name (F8, D-141).
     * The live legacy database is never one, whatever the settings say.
     */
    public static function isSetupDatabase(string $database, ?string $server): bool
    {
        return self::isCopyDatabase($database)
            || ($server !== null && $server !== '' && $database === $server && ! self::isForbidden($database));
    }

    public static function isForbidden(string $database): bool
    {
        foreach (self::$forbiddenDatabases as $forbidden) {
            if (strcasecmp($database, $forbidden) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The database the connection actually reaches (not the configured name).
     */
    public static function actualDatabase(string $connection): string
    {
        return (string) DB::connection($connection)->scalar('SELECT DATABASE()');
    }

    private static function refuseForbidden(string $database): void
    {
        if (self::isForbidden($database)) {
            throw new RuntimeException(
                "Refused: Laravel is not approved to use the database '{$database}' (B1)."
            );
        }
    }

    /**
     * True when the database is empty (a fresh *_test DB, where Laravel loads
     * the schema dump) or already adopted (the baseline row is recorded).
     * Laravel loads the dump whenever no migration has run, even when the
     * `migrations` table exists, so the baseline row is what counts.
     */
    private static function isEmptyOrAdopted(string $connection, string $database): bool
    {
        $db = DB::connection($connection);
        $tables = (int) $db->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [$database]
        );
        if ($tables === 0) {
            return true;
        }

        return (bool) $db->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$database, 'migrations']
        ) && $db->table('migrations')->where('migration', AdoptBaseline::BASELINE)->exists();
    }

    /**
     * Remove every DROP TABLE/VIEW statement from the schema dump files, so that
     * loading one into a database with existing tables fails on CREATE TABLE
     * instead of silently replacing the tables.
     */
    public static function stripDropStatements(string $directory): void
    {
        foreach (glob($directory.'/*-schema.sql') ?: [] as $file) {
            $sql = (string) file_get_contents($file);
            $clean = preg_replace('/^DROP (TABLE|VIEW) IF EXISTS [^;]+;\R/mi', '', $sql);
            if ($clean !== null && $clean !== $sql) {
                file_put_contents($file, $clean);
            }
        }
    }
}
