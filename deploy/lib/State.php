<?php

declare(strict_types=1);

namespace GisooRelease;

final class StateRefusedException extends ReleaseException
{
}

final class State
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_STAGED = 'staged';
    public const STATUS_DEPLOYING = 'deploying';
    public const STATUS_ACTIVATING = 'activating';
    public const STATUS_FAILED = 'failed';
    public const STATUS_INITIALIZING = 'initializing';

    /**
     * Per-deployment random identifier (32 hex chars). The release gate emits
     * it in the X-Gisoo-Instance response header on every response it
     * produces, so deploy/release.php can positively tell "the gate in THIS
     * node's public_html answered" from any other endpoint or web root.
     */
    public static function newInstanceId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** @return array<string, mixed> */
    public static function blank(): array
    {
        return [
            'format' => 1,
            'instance_id' => self::newInstanceId(),
            'initialized_at' => Util::now(),
            'revision' => 0,
            'status' => self::STATUS_CLOSED,
            'stage' => 'init',
            'active_sha' => null,
            'last_active_sha' => null,
            'previous_sha' => null,
            'pending_sha' => null,
            'staged_sha' => null,
            'last_error' => null,
            'last_deploy' => null,
            'last_rollback' => null,
            'init' => null,
            'health' => null,
            'switch' => null,
            'created_at' => Util::now(),
            'updated_at' => Util::now(),
            'activated_at' => null,
            'closed_at' => Util::now(),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function load(Layout $layout): ?array
    {
        $file = $layout->stateFile();
        if (!is_file($file)) {
            return null;
        }
        $state = Util::readJsonFile($file);
        if (($state['format'] ?? null) !== 1) {
            throw new ReleaseException('Unsupported state format.');
        }
        $allowed = [
            self::STATUS_ACTIVE,
            self::STATUS_CLOSED,
            self::STATUS_STAGED,
            self::STATUS_DEPLOYING,
            self::STATUS_ACTIVATING,
            self::STATUS_FAILED,
            self::STATUS_INITIALIZING,
        ];
        if (!in_array($state['status'] ?? null, $allowed, true)) {
            throw new ReleaseException('State contains an unknown status.');
        }
        if (!is_string($state['stage'] ?? null) || $state['stage'] === '') {
            throw new ReleaseException('State contains an invalid stage.');
        }
        foreach (['active_sha', 'last_active_sha', 'previous_sha', 'pending_sha', 'staged_sha'] as $key) {
            $value = $state[$key] ?? null;
            if ($value !== null && (!is_string($value) || !Util::isValidSha($value))) {
                throw new ReleaseException('State contains an invalid ' . $key . '.');
            }
        }
        if (isset($state['instance_id'])
            && (!is_string($state['instance_id']) || preg_match('/\A[0-9a-f]{32}\z/', $state['instance_id']) !== 1)) {
            throw new ReleaseException('State contains an invalid instance_id.');
        }
        if (isset($state['init']) && !is_array($state['init'])) {
            throw new ReleaseException('State contains an invalid init record.');
        }
        foreach (['health', 'switch'] as $nullableObject) {
            if (isset($state[$nullableObject]) && !is_array($state[$nullableObject])) {
                throw new ReleaseException('State contains an invalid ' . $nullableObject . ' record.');
            }
        }
        return $state;
    }

    /**
     * True when the state describes a verified-healthy active release for the
     * given SHA. The gate refuses to serve otherwise.
     *
     * @param array<string, mixed> $state
     */
    public static function healthMatches(array $state, ?string $sha): bool
    {
        $health = $state['health'] ?? null;
        if (!is_array($health) || $sha === null) {
            return false;
        }
        return ($health['ok'] ?? false) === true && ($health['sha'] ?? null) === $sha;
    }

    /**
     * True when the one-time init migration has completed (barrier installed,
     * config/uploads migrated, legacy leftovers snapshotted and removed).
     *
     * @param array<string, mixed> $state
     */
    public static function initComplete(array $state): bool
    {
        $init = $state['init'] ?? null;
        if (is_array($init)) {
            return ($init['complete'] ?? false) === true;
        }
        // State written by a build without init tracking: an initialized
        // closed/active state with the gate installed is treated as complete.
        return $state['status'] !== self::STATUS_INITIALIZING && $state['stage'] !== 'init';
    }

    /** @param array<string, mixed> $state */
    public static function save(Layout $layout, array &$state): void
    {
        $state['revision'] = ((int) ($state['revision'] ?? 0)) + 1;
        $state['updated_at'] = Util::now();
        Util::writeFileAtomic($layout->stateFile(), Util::jsonPretty($state), 0644);
    }

    /** @return resource */
    public static function acquireLock(Layout $layout, string $owner = 'release')
    {
        Util::ensureDir($layout->stateDir(), 0755);
        $file = $layout->lockFile();
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            throw new ReleaseException('Cannot open deploy lock file: ' . $file);
        }
        if (!@flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            throw new LockBusyException('Another release operation holds the deploy lock.');
        }
        @ftruncate($fp, 0);
        @fwrite($fp, json_encode(['pid' => getmypid(), 'owner' => $owner, 'at' => Util::now()]) . "\n");
        @fflush($fp);
        return $fp;
    }

    /** @param resource|null $fp */
    public static function releaseLock($fp): void
    {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    public static function isLockHeld(Layout $layout): bool
    {
        $file = $layout->lockFile();
        if (!is_file($file)) {
            return false;
        }
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return true;
        }
        $got = @flock($fp, LOCK_EX | LOCK_NB);
        if ($got) {
            @flock($fp, LOCK_UN);
        }
        fclose($fp);
        return !$got;
    }

    public static function effectiveStatus(string $status, bool $lockHeld): string
    {
        if (in_array($status, [self::STATUS_DEPLOYING, self::STATUS_ACTIVATING, self::STATUS_INITIALIZING], true) && !$lockHeld) {
            return 'interrupted';
        }
        return $status;
    }

    public static function isServing(string $status): bool
    {
        return $status === self::STATUS_ACTIVE;
    }
}
