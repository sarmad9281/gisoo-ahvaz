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

    /** @return array<string, mixed> */
    public static function blank(): array
    {
        return [
            'format' => 1,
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
        return $state;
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
        if (($status === self::STATUS_DEPLOYING || $status === self::STATUS_ACTIVATING) && !$lockHeld) {
            return 'interrupted';
        }
        return $status;
    }

    public static function isServing(string $status): bool
    {
        return $status === self::STATUS_ACTIVE;
    }
}
