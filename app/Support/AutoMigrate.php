<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs `php artisan migrate --force` once after each deploy that ships new migration files,
 * on the first request that notices them, so a host without a release command (Wasmer, a
 * plain PHP server) never serves new code against an old database.
 *
 * Cheap on every other request: one directory listing and one file check, no database query.
 * Turn it off with AUTO_MIGRATE=false (then run migrations yourself on deploy).
 */
final class AutoMigrate
{
    private const LOCK_SECONDS = 300;

    private const RETRY_AFTER_FAILURE_SECONDS = 60;

    public static function runIfNeeded(): void
    {
        if (! config('app.auto_migrate')) {
            return;
        }

        $marker = self::markerPath(self::fingerprint());
        if (is_file($marker) || Cache::has('auto-migrate:failed')) {
            return;
        }

        // Only one request migrates; the others carry on (Laravel's migrate is safe to repeat).
        Cache::lock('auto-migrate', self::LOCK_SECONDS)->get(function () use ($marker) {
            if (is_file($marker)) {
                return;
            }

            try {
                $exit = Artisan::call('migrate', ['--force' => true]);
                if ($exit !== 0) {
                    throw new \RuntimeException(trim(Artisan::output()));
                }
                Log::info('Auto-migrate: database is up to date.', ['output' => trim(Artisan::output())]);

                foreach (File::glob(dirname($marker).'/migrated-*') as $old) {
                    @unlink($old);
                }
                File::ensureDirectoryExists(dirname($marker));
                File::put($marker, now()->toIso8601String());
                Cache::forget('auto-migrate:last-error');
            } catch (Throwable $e) {
                Cache::put('auto-migrate:failed', true, self::RETRY_AFTER_FAILURE_SECONDS);
                // A short code only (SQLSTATE or exception class) for /api/v1/health — never the message.
                Cache::put('auto-migrate:last-error', self::errorCode($e), now()->addDay());
                Log::error('Auto-migrate failed — run `php artisan migrate --force` by hand.', ['error' => $e->getMessage()]);
            }
        });
    }

    /** Migrations on disk that the database hasn't run, or null if that can't be read. */
    public static function pendingCount(): ?int
    {
        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) {
                return null;
            }
            $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));

            return count(array_diff($files, $migrator->getRepository()->getRan()));
        } catch (Throwable) {
            return null;
        }
    }

    public static function status(): array
    {
        return [
            'auto' => (bool) config('app.auto_migrate'),
            'pending' => self::pendingCount(),
            'last_error' => Cache::get('auto-migrate:last-error'),
        ];
    }

    private static function errorCode(Throwable $e): string
    {
        $previous = $e instanceof QueryException ? $e : $e->getPrevious();
        if ($previous instanceof QueryException || $previous instanceof \PDOException) {
            return 'SQLSTATE '.$previous->getCode();
        }

        return class_basename($e);
    }

    /** Changes whenever a migration file is added, removed or renamed. */
    public static function fingerprint(): string
    {
        $files = array_map('basename', File::glob(database_path('migrations/*.php')));
        sort($files);

        return md5(implode('|', $files));
    }

    public static function markerPath(string $fingerprint): string
    {
        return storage_path("framework/auto-migrate/migrated-{$fingerprint}");
    }
}
