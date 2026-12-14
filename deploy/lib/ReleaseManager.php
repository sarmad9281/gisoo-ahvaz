<?php

declare(strict_types=1);

namespace GisooRelease;

final class ReleaseManager
{
    private Layout $layout;

    public function __construct(Layout $layout)
    {
        $this->layout = $layout;
    }

    /**
     * One-time migration: create the release layout, move real config and
     * user uploads out of the legacy web-visible locations, back up the legacy
     * web root, and install the stable gate. Leaves the site "closed".
     *
     * @return array<string, mixed>
     */
    public function init(): array
    {
        $layout = $this->layout;
        $problems = Capabilities::problems($layout, false);
        if ($problems !== []) {
            throw new ReleaseException('Host capabilities insufficient: ' . implode(' | ', $problems));
        }

        $lock = State::acquireLock($layout, 'init');
        try {
            if (is_file($layout->stateFile())) {
                throw new ReleaseException('Release layout is already initialized (state file exists).');
            }

            Util::ensureDir($layout->stateDir(), 0755);
            Util::ensureDir($layout->releasesDir(), 0755);
            Util::ensureDir($layout->sharedDir(), 0755);
            Util::ensureDir($layout->sharedUploads(), 0755);
            Util::ensureDir($layout->stagingDir(), 0755);
            Util::ensureDir($layout->backupDir(), 0755);
            Util::ensureDir($layout->publicHtml(), 0755);

            $report = [
                'config' => 'absent',
                'uploads_moved' => 0,
                'legacy_backup' => null,
            ];

            // 1) Preserve the real config.local.php outside the web root.
            $legacyConfig = $layout->legacyConfig();
            $sharedConfig = $layout->sharedConfig();
            if (is_file($sharedConfig)) {
                if (is_file($legacyConfig) && @file_get_contents($legacyConfig) !== @file_get_contents($sharedConfig)) {
                    throw new ReleaseException(
                        'Both shared/config.local.php and legacy app/config/config.local.php exist with different contents; resolve manually.'
                    );
                }
                $report['config'] = 'kept-shared';
            } elseif (is_file($legacyConfig)) {
                $contents = @file_get_contents($legacyConfig);
                if (!is_string($contents) || trim($contents) === '') {
                    throw new ReleaseException('Legacy config.local.php is unreadable or empty.');
                }
                Util::writeFileAtomic($sharedConfig, $contents, 0640);
                if (@file_get_contents($sharedConfig) !== $contents) {
                    throw new ReleaseException('Failed to copy config.local.php to the shared location.');
                }
                @unlink($legacyConfig);
                $report['config'] = 'migrated';
            }

            // 2) Preserve real uploads under shared/uploads (outside the web root).
            $legacyUploads = $layout->legacyUploads();
            if (is_dir($legacyUploads)) {
                foreach ($this->walkLegacyUploads($legacyUploads) as $relative) {
                    $from = $legacyUploads . '/' . $relative;
                    $to = $layout->sharedUploads() . '/' . $relative;
                    if (is_link($from)) {
                        throw new ReleaseException('Refusing to move symlink from uploads: ' . $relative);
                    }
                    if (!is_file($from)) {
                        continue;
                    }
                    if (is_file($to)) {
                        if (@hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                            throw new ReleaseException('Upload conflict between legacy and shared uploads: ' . $relative);
                        }
                        @unlink($from);
                        continue;
                    }
                    Util::ensureDir(dirname($to), 0755);
                    if (!@rename($from, $to)) {
                        if (!@copy($from, $to) || @hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                            throw new ReleaseException('Cannot move upload to shared storage: ' . $relative);
                        }
                        @unlink($from);
                    }
                    @chmod($to, 0644);
                    $report['uploads_moved']++;
                }
            }

            // 3) Replace the legacy web root with the gate, keeping a backup snapshot.
            $entries = [];
            if (is_dir($layout->publicHtml())) {
                foreach (scandir($layout->publicHtml()) ?: [] as $item) {
                    if ($item === '.' || $item === '..') {
                        continue;
                    }
                    if ($item === 'index.php' && $layout->gateInstalled()) {
                        continue;
                    }
                    $entries[] = $item;
                }
            }
            if ($entries !== []) {
                $stamp = gmdate('Ymd\THis\Z');
                $backup = $layout->backupDir() . '/legacy-public_html-' . $stamp;
                Util::ensureDir($backup, 0755);
                foreach ($entries as $item) {
                    $from = $layout->publicHtml() . '/' . $item;
                    $to = $backup . '/' . $item;
                    if (!@rename($from, $to)) {
                        if (is_dir($from) && !is_link($from)) {
                            Util::copyTree($from, $to);
                            Util::rrmdir($from);
                        } else {
                            if (!@copy($from, $to)) {
                                throw new ReleaseException('Cannot back up legacy web root entry: ' . $item);
                            }
                            @unlink($from);
                        }
                    }
                }
                $report['legacy_backup'] = $backup;
            }

            // 4) Install the stable gate and its rewrite rules.
            $this->installGate();

            // 5) Persist closed initial state (no release is served).
            $state = State::blank();
            $state['stage'] = 'initialized';
            $state['last_deploy'] = [
                'result' => 'init',
                'at' => Util::now(),
                'config' => $report['config'],
                'uploads_moved' => $report['uploads_moved'],
            ];
            State::save($layout, $state);
            $this->event('initialized', $report);

            $report['status'] = $state['status'];
            return $report;
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * Download (or accept a local artifact), verify it, and install it as an
     * immutable release under releases/<sha> without changing serving state.
     * Can be run while a release is active.
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function prepare(array $opts): array
    {
        $sha = $this->normalizeSha($opts);
        $layout = $this->layout;
        $lock = State::acquireLock($layout, 'prepare');
        try {
            $state = State::load($layout);
            if ($state === null || !$layout->gateInstalled()) {
                throw new ReleaseException('Release layout is not initialized. Run init first.');
            }
            $existed = is_dir($layout->release($sha));
            if ($existed) {
                Artifact::verifyRelease($layout->release($sha), $sha);
                return [
                    'result' => 'already-prepared',
                    'sha' => $sha,
                    'status' => State::effectiveStatus($state['status'], true),
                ];
            }
            $problems = Capabilities::problems($layout, !isset($opts['artifact']) && !isset($opts['url']));
            if ($problems !== []) {
                throw new ReleaseException('Host capabilities insufficient: ' . implode(' | ', $problems));
            }
            $manifest = $this->prepareLocked($sha, $opts, $state, false);
            $this->event('prepared', ['sha' => $sha, 'tree_hash' => $manifest['tree_hash'] ?? null]);
            return [
                'result' => 'prepared',
                'sha' => $sha,
                'tree_hash' => $manifest['tree_hash'] ?? null,
                'file_count' => $manifest['file_count'] ?? null,
                'status' => State::effectiveStatus($state['status'], true),
            ];
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * Full deploy: close, prepare, verify, activate — all under one lock.
     * Any failure from closing onward leaves the site closed; it is never
     * reopened automatically.
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function deploy(array $opts): array
    {
        $sha = $this->normalizeSha($opts);
        $layout = $this->layout;
        $startedAt = Util::now();

        $entered = false;
        $lock = State::acquireLock($layout, 'deploy');
        try {
            $state = State::load($layout);
            if ($state === null || !$layout->gateInstalled()) {
                throw new ReleaseException('Release layout is not initialized. Run init first.');
            }
            if ($state['status'] === State::STATUS_ACTIVE && $state['active_sha'] === $sha) {
                throw new ReleaseException('Release ' . $sha . ' is already active.');
            }

            $previousActive = State::isServing($state['status']) ? $state['active_sha'] : null;

            // Close first: a deploy is a maintenance window. From here on,
            // failures leave the state failed/closed; never auto-reopen.
            if (State::isServing($state['status'])) {
                $state['last_active_sha'] = $previousActive;
                $state['active_sha'] = null;
                $state['closed_at'] = Util::now();
            }
            $state['status'] = State::STATUS_CLOSED;
            $state['stage'] = 'closing';
            State::save($layout, $state);
            $this->event('closed_for_deploy', ['sha' => $sha, 'previous_active' => $previousActive]);

            $state['status'] = State::STATUS_DEPLOYING;
            $state['stage'] = 'preparing';
            $state['pending_sha'] = $sha;
            $state['last_error'] = null;
            if ($previousActive !== null && $previousActive !== $sha) {
                $state['previous_sha'] = $previousActive;
            }
            State::save($layout, $state);
            $entered = true;
            $this->event('deploy_started', ['sha' => $sha]);
            Util::testHold('deploy_started');

            $problems = Capabilities::problems($layout, !isset($opts['artifact']) && !isset($opts['url']));
            if ($problems !== []) {
                throw new ReleaseException('Host capabilities insufficient: ' . implode(' | ', $problems));
            }

            // Reuse an already verified release with the same SHA if present.
            $alreadyInstalled = false;
            if (is_dir($layout->release($sha))) {
                try {
                    Artifact::verifyRelease($layout->release($sha), $sha);
                    $alreadyInstalled = true;
                } catch (\Throwable $e) {
                    // Invalid leftover; rebuild via normal path below.
                }
            }
            $manifest = [];
            if (!$alreadyInstalled) {
                $manifest = $this->prepareLocked($sha, $opts, $state, true);
            }
            testFailpointThrow('before_activate');

            $state['status'] = State::STATUS_ACTIVATING;
            $state['stage'] = 'activating';
            $state['staged_sha'] = $sha;
            State::save($layout, $state);
            Util::testHold('activating');
            if (Util::testFailpoint('during_activate')) {
                throw new ReleaseException('Simulated failure during activation (test failpoint).');
            }
            if (Util::testFailpoint('crash_during_activate')) {
                exit(87);
            }

            // Final integrity check of the installed release before the switch.
            $manifest = Artifact::verifyRelease($layout->release($sha), $sha);

            $state = $this->activateState($state, $sha, $previousActive);
            $state['last_deploy'] = [
                'result' => 'success',
                'sha' => $sha,
                'previous_sha' => $previousActive,
                'started_at' => $startedAt,
                'finished_at' => Util::now(),
            ];
            State::save($layout, $state);
            $this->event('deployed', ['sha' => $sha, 'previous_sha' => $previousActive]);

            return [
                'result' => 'deployed',
                'sha' => $sha,
                'previous_sha' => $previousActive,
                'status' => $state['status'],
                'stage' => $state['stage'],
                'tree_hash' => $manifest['tree_hash'] ?? null,
                'file_count' => $manifest['file_count'] ?? null,
            ];
        } catch (\Throwable $e) {
            if ($entered) {
                $this->recordFailure($layout, $e, 'deploy');
            }
            throw $e;
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * Verify an installed release and make it active. Verifies the target
     * before touching state: an invalid target never disturbs a running site.
     *
     * @return array<string, mixed>
     */
    public function activate(string $sha, bool $isRollback = false): array
    {
        $layout = $this->layout;
        if (!Util::isValidSha($sha)) {
            throw new UsageException('Invalid SHA.');
        }
        $lock = State::acquireLock($layout, $isRollback ? 'rollback' : 'activate');
        try {
            $state = State::load($layout);
            if ($state === null || !$layout->gateInstalled()) {
                throw new ReleaseException('Release layout is not initialized.');
            }
            $problems = Capabilities::problems($layout, false);
            if ($problems !== []) {
                throw new ReleaseException('Host capabilities insufficient: ' . implode(' | ', $problems));
            }
            try {
                Artifact::verifyRelease($layout->release($sha), $sha);
            } catch (\Throwable $e) {
                throw new VerificationException('Target release failed verification: ' . $e->getMessage());
            }

            if (State::isServing($state['status']) && $state['active_sha'] === $sha) {
                throw new ReleaseException('Release ' . $sha . ' is already active.');
            }

            // Atomic activation: the whole switch is a single atomic state-file
            // replacement. The gate reads the state file once per request and pins
            // the request to whatever SHA it read, so requests see either the old
            // release or the new one — never a closed window or a mix of both.
            // If the write fails, the previous state file is untouched.
            $old = $state['active_sha'];
            $state = $this->activateState($state, $sha, State::isServing($state['status']) ? $old : null);
            if ($isRollback) {
                $state['last_rollback'] = ['to' => $sha, 'from' => $old, 'at' => Util::now()];
            } else {
                $state['last_deploy'] = [
                    'result' => 'activated',
                    'sha' => $sha,
                    'previous_sha' => $old,
                    'finished_at' => Util::now(),
                ];
            }
            State::save($layout, $state);
            $this->event($isRollback ? 'rolled_back' : 'activated', ['sha' => $sha, 'from' => $old]);

            return [
                'result' => $isRollback ? 'rolled_back' : 'activated',
                'sha' => $sha,
                'from' => $old,
                'status' => $state['status'],
                'stage' => $state['stage'],
            ];
        } finally {
            State::releaseLock($lock);
        }
    }

    /** @return array<string, mixed> */
    public function rollback(string $sha): array
    {
        return $this->activate($sha, true);
    }

    /** @return array<string, mixed> */
    public function close(): array
    {
        $layout = $this->layout;
        $lock = State::acquireLock($layout, 'close');
        try {
            $state = State::load($layout);
            if ($state === null || !$layout->gateInstalled()) {
                throw new ReleaseException('Release layout is not initialized.');
            }
            $old = $state['active_sha'];
            if (State::isServing($state['status'])) {
                $state['last_active_sha'] = $old;
                $state['active_sha'] = null;
            }
            $state['status'] = State::STATUS_CLOSED;
            $state['stage'] = 'closed_by_operator';
            $state['closed_at'] = Util::now();
            State::save($layout, $state);
            $this->event('closed', ['from' => $old]);
            return ['result' => 'closed', 'from' => $old, 'status' => $state['status']];
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * Recover from an interrupted deploy/activation and clean staging leftovers.
     * Never activates anything automatically.
     *
     * @return array<string, mixed>
     */
    public function recover(bool $cleanup = true): array
    {
        $layout = $this->layout;
        $lock = State::acquireLock($layout, 'recover');
        try {
            $state = State::load($layout);
            if ($state === null || !$layout->gateInstalled()) {
                throw new ReleaseException('Release layout is not initialized.');
            }
            $actions = [];
            if ($state['status'] === State::STATUS_DEPLOYING || $state['status'] === State::STATUS_ACTIVATING) {
                // We hold the lock now, so the previous deploy process is gone.
                $interruptedStage = $state['stage'];
                $state['status'] = State::STATUS_FAILED;
                $state['stage'] = 'recovered_from_interruption';
                $state['active_sha'] = null;
                $state['last_error'] = [
                    'message' => 'Operation was interrupted before completion; site remains closed.',
                    'stage' => $interruptedStage,
                    'operation' => 'recover',
                    'at' => Util::now(),
                ];
                $state['last_deploy'] = [
                    'result' => 'interrupted',
                    'sha' => $state['pending_sha'],
                    'finished_at' => Util::now(),
                ];
                State::save($layout, $state);
                $this->event('recovered_interrupted_operation', ['pending_sha' => $state['pending_sha']]);
                $actions[] = 'marked interrupted operation as failed (site stays closed)';
            }
            if ($cleanup && is_dir($layout->stagingDir())) {
                $removed = 0;
                foreach (scandir($layout->stagingDir()) ?: [] as $item) {
                    if ($item === '.' || $item === '..') {
                        continue;
                    }
                    try {
                        Util::rrmdir($layout->stagingDir() . '/' . $item);
                        $removed++;
                    } catch (\Throwable $ignored) {
                    }
                }
                if ($removed > 0) {
                    $actions[] = 'removed ' . $removed . ' staging item(s)';
                }
            }
            return [
                'result' => 'recovered',
                'status' => $state['status'],
                'stage' => $state['stage'],
                'active_sha' => $state['active_sha'],
                'actions' => $actions,
            ];
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * Undo `init` and return the domain directory to the legacy layout
     * (public_html/ + app/config/config.local.php + uploads). Only allowed
     * while no release is being served. Used as the checked restore path for
     * the first transition; requires the operator to have stopped any serving
     * process first (this tool cannot prove old workers have ended).
     *
     * @return array<string, mixed>
     */
    public function restoreLegacy(): array
    {
        $layout = $this->layout;
        $lock = State::acquireLock($layout, 'restore-legacy');
        $cleanupState = false;
        try {
            $state = State::load($layout);
            if ($state === null) {
                throw new ReleaseException('Release layout is not initialized.');
            }
            if (State::isServing($state['status'])) {
                throw new ReleaseException('A release is active. Run `close` first so the site is in maintenance mode.');
            }
            $actions = [];

            // 1) Put config.local.php back where the legacy app expects it.
            if (is_file($layout->sharedConfig())) {
                $legacyConfig = $layout->legacyConfig();
                Util::ensureDir(dirname($legacyConfig), 0755);
                if (is_file($legacyConfig) && @file_get_contents($legacyConfig) !== @file_get_contents($layout->sharedConfig())) {
                    throw new ReleaseException('Legacy config.local.php already exists with different contents; resolve manually.');
                }
                if (!@rename($layout->sharedConfig(), $legacyConfig)) {
                    if (!@copy($layout->sharedConfig(), $legacyConfig)) {
                        throw new ReleaseException('Cannot restore legacy config.local.php.');
                    }
                    @unlink($layout->sharedConfig());
                }
                @chmod($legacyConfig, 0640);
                $actions[] = 'restored app/config/config.local.php';
            }

            // 2) Put uploads back under public_html/uploads.
            $legacyUploads = $layout->legacyUploads();
            if (is_dir($layout->sharedUploads())) {
                Util::ensureDir($legacyUploads, 0755);
                $moved = 0;
                foreach ($this->walkAllFiles($layout->sharedUploads()) as $relative) {
                    $from = $layout->sharedUploads() . '/' . $relative;
                    $to = $legacyUploads . '/' . $relative;
                    Util::ensureDir(dirname($to), 0755);
                    if (is_file($to)) {
                        if (@hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                            throw new ReleaseException('Upload conflict while restoring: ' . $relative);
                        }
                        @unlink($from);
                        continue;
                    }
                    if (!@rename($from, $to)) {
                        if (!@copy($from, $to) || @hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                            throw new ReleaseException('Cannot restore upload: ' . $relative);
                        }
                        @unlink($from);
                    }
                    @chmod($to, 0644);
                    $moved++;
                }
                if ($moved > 0) {
                    $actions[] = 'restored ' . $moved . ' upload file(s)';
                }
            }

            // 3) Remove the gate and restore the most recent legacy web-root backup.
            $gateFiles = ['index.php', '.htaccess'];
            $backupDir = null;
            $backups = [];
            if (is_dir($layout->backupDir())) {
                foreach (scandir($layout->backupDir()) ?: [] as $item) {
                    if (str_starts_with($item, 'legacy-public_html-') && is_dir($layout->backupDir() . '/' . $item)) {
                        $backups[] = $item;
                    }
                }
                sort($backups, SORT_STRING);
                $backupDir = $backups === [] ? null : $layout->backupDir() . '/' . end($backups);
            }
            foreach ($gateFiles as $file) {
                $path = $layout->publicHtml() . '/' . $file;
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            if ($backupDir !== null && is_dir($backupDir)) {
                foreach (scandir($backupDir) ?: [] as $item) {
                    if ($item === '.' || $item === '..') {
                        continue;
                    }
                    $from = $backupDir . '/' . $item;
                    $to = $layout->publicHtml() . '/' . $item;
                    if (is_dir($from) && !is_link($from)) {
                        Util::copyTree($from, $to);
                    } elseif (!@copy($from, $to)) {
                        throw new ReleaseException('Cannot restore legacy web root entry: ' . $item);
                    }
                }
                Util::rrmdir($backupDir);
                $actions[] = 'restored legacy public_html from backup';
            }

            // 4) Remove release layout directories; the state file and lock are
            //    removed after the lock is released (never unlink an open lock).
            foreach ([$layout->releasesDir(), $layout->stagingDir(), $layout->sharedDir(), $layout->backupDir()] as $dir) {
                if (is_dir($dir)) {
                    Util::rrmdir($dir);
                }
            }
            if (is_dir($layout->stateDir())) {
                @unlink($layout->stateDir() . '/events.log');
                @unlink($layout->stateFile());
                $cleanupState = true;
            }
            $actions[] = 'removed release layout state';

            return [
                'result' => 'restored-legacy',
                'actions' => $actions,
            ];
        } finally {
            State::releaseLock($lock);
            if ($cleanupState) {
                @unlink($layout->lockFile());
                @rmdir($layout->stateDir());
            }
        }
    }

    /**
     * Honest inspection of state, lock and active release integrity.
     *
     * @return array<string, mixed>
     */
    public function status(bool $verifyActive = true): array
    {
        $layout = $this->layout;
        $stateExists = is_file($layout->stateFile());
        $state = $stateExists ? State::load($layout) : null;
        $lockHeld = State::isLockHeld($layout);
        $gateInstalled = $layout->gateInstalled();

        if ($state === null) {
            return [
                'initialized' => false,
                'gate_installed' => $gateInstalled,
                'status' => 'uninitialized',
                'stage' => 'uninitialized',
                'active_sha' => null,
                'last_active_sha' => null,
                'previous_sha' => null,
                'pending_sha' => null,
                'staged_sha' => null,
                'lock_held' => $lockHeld,
                'active_release_verified' => null,
                'active_release_error' => null,
                'last_error' => null,
                'revision' => 0,
            ];
        }

        $status = $state['status'];
        $stage = $state['stage'];
        if (($status === State::STATUS_DEPLOYING || $status === State::STATUS_ACTIVATING) && !$lockHeld) {
            $status = 'interrupted';
            $stage = 'interrupted';
        }

        $verified = null;
        $verifyError = null;
        if ($verifyActive) {
            if ($state['active_sha'] !== null) {
                try {
                    Artifact::verifyRelease($layout->release($state['active_sha']), $state['active_sha']);
                    $verified = true;
                } catch (\Throwable $e) {
                    $verified = false;
                    $verifyError = Util::sanitizeError($e->getMessage());
                }
            }
        }

        return [
            'initialized' => true,
            'gate_installed' => $gateInstalled,
            'status' => $status,
            'stage' => $stage,
            'active_sha' => $state['active_sha'],
            'last_active_sha' => $state['last_active_sha'],
            'previous_sha' => $state['previous_sha'],
            'pending_sha' => $state['pending_sha'],
            'staged_sha' => $state['staged_sha'] ?? null,
            'lock_held' => $lockHeld,
            'active_release_verified' => $verified,
            'active_release_error' => $verifyError,
            'last_error' => $state['last_error'],
            'last_deploy' => $state['last_deploy'],
            'last_rollback' => $state['last_rollback'] ?? null,
            'revision' => $state['revision'],
            'updated_at' => $state['updated_at'],
            'activated_at' => $state['activated_at'],
            'closed_at' => $state['closed_at'],
            'releases' => $this->listReleases(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listReleases(): array
    {
        $layout = $this->layout;
        $dir = $layout->releasesDir();
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..' || !Util::isValidSha($item)) {
                continue;
            }
            $releaseDir = $dir . '/' . $item;
            $valid = false;
            $treeHash = null;
            $fileCount = null;
            try {
                $manifest = Artifact::verifyRelease($releaseDir, $item);
                $valid = true;
                $treeHash = $manifest['tree_hash'];
                $fileCount = $manifest['file_count'];
            } catch (\Throwable $e) {
                $valid = false;
            }
            $out[] = [
                'sha' => $item,
                'valid' => $valid,
                'tree_hash' => $treeHash,
                'file_count' => $fileCount,
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['sha'], $b['sha']));
        return $out;
    }

    /** @return array<string, mixed> */
    public function verify(string $sha): array
    {
        if (!Util::isValidSha($sha)) {
            throw new UsageException('Invalid SHA.');
        }
        $manifest = Artifact::verifyRelease($this->layout->release($sha), $sha);
        return [
            'result' => 'verified',
            'sha' => $sha,
            'tree_hash' => $manifest['tree_hash'],
            'file_count' => $manifest['file_count'],
        ];
    }

    /**
     * CLI-driven HTTP smoke check (loopback or real domain). Not exposed as a
     * public endpoint: it compares /deploy-status.json with local state and
     * checks that the site behaves as the honest status promises.
     *
     * @return array<string, mixed>
     */
    public function smoke(string $baseUrl): array
    {
        $baseUrl = rtrim($baseUrl, '/');
        if (preg_match('#\Ahttps?://#i', $baseUrl) !== 1) {
            throw new UsageException('Base URL must start with http:// or https://.');
        }
        $state = State::load($this->layout);
        if ($state === null) {
            throw new ReleaseException('Release layout is not initialized.');
        }
        $effective = State::effectiveStatus($state['status'], State::isLockHeld($this->layout));
        $problems = [];

        $fetch = $this->httpGet($baseUrl . '/deploy-status.json');
        if ($fetch['status'] !== 200) {
            $problems[] = 'deploy-status.json returned HTTP ' . $fetch['status'];
        }
        $payload = json_decode($fetch['body'], true);
        if (!is_array($payload)) {
            $problems[] = 'deploy-status.json is not valid JSON';
        } else {
            if (($payload['status'] ?? null) !== $effective) {
                $problems[] = 'public status (' . (string) ($payload['status'] ?? '?') . ') does not match local status (' . $effective . ')';
            }
            if (($payload['active_sha'] ?? null) !== $state['active_sha']) {
                $problems[] = 'public active_sha does not match local state';
            }
        }

        $home = $this->httpGet($baseUrl . '/');
        if ($effective === State::STATUS_ACTIVE) {
            if ($home['status'] !== 200) {
                $problems[] = 'home page returned HTTP ' . $home['status'] . ' while active';
            }
        } else {
            if ($home['status'] !== 503) {
                $problems[] = 'home page returned HTTP ' . $home['status'] . ' while status is ' . $effective . ' (expected 503)';
            }
        }

        return [
            'result' => $problems === [] ? 'ok' : 'failed',
            'local_status' => $effective,
            'public_status' => is_array($payload) ? ($payload['status'] ?? null) : null,
            'active_sha' => $state['active_sha'],
            'home_http_status' => $home['status'],
            'problems' => $problems,
        ];
    }

    /**
     * Download/verify/install a release while the caller already holds the lock
     * and manages state stages. Uses/reports $state['stage'] transitions.
     *
     * @param array<string, mixed> $opts
     * @param array<string, mixed> $state
     * @return array<string, mixed> manifest
     */
    private function prepareLocked(string $sha, array $opts, array &$state, bool $touchState): array
    {
        $layout = $this->layout;
        $workDir = $layout->stagingDir() . '/deploy-' . $sha . '-' . bin2hex(random_bytes(4));
        Util::ensureDir($workDir, 0755);
        try {
            $zipPath = $workDir . '/artifact.zip';
            $hasState = $touchState;

            if ($hasState) {
                $state['stage'] = 'downloading';
                State::save($layout, $state);
            }
            Util::testHold('downloading');

            if (isset($opts['artifact']) && is_string($opts['artifact']) && $opts['artifact'] !== '') {
                $artifact = $opts['artifact'];
                if (!is_file($artifact) || !is_readable($artifact)) {
                    throw new VerificationException('Local artifact file is not readable.');
                }
                if (!@copy($artifact, $zipPath)) {
                    throw new ReleaseException('Cannot copy local artifact into staging.');
                }
            } else {
                $url = isset($opts['url']) && is_string($opts['url']) && $opts['url'] !== ''
                    ? $opts['url']
                    : Artifact::defaultUrl($sha);
                Artifact::download($url, $zipPath);
            }
            testFailpointThrow('after_download');
            Util::testHold('downloaded');

            if ($hasState) {
                $state['stage'] = 'extracting';
                State::save($layout, $state);
            }
            $buildDir = $workDir . '/build';
            $manifest = Artifact::buildRelease($zipPath, $sha, $buildDir, function (string $stage) use ($layout, &$state, $hasState): void {
                if ($hasState) {
                    $state['stage'] = $stage;
                    State::save($layout, $state);
                }
                Util::testHold('extracting');
                if (Util::testFailpoint('during_extract')) {
                    throw new ReleaseException('Simulated failure during extraction (test failpoint).');
                }
            });
            Util::testHold('preparing');

            // Re-verify the staged tree from disk before installing.
            Artifact::verifyRelease($buildDir, $sha);
            testFailpointThrow('after_verify');

            if ($hasState) {
                $state['stage'] = 'installing';
                State::save($layout, $state);
            }
            $this->installReleaseDirectory($buildDir, $sha, $manifest);
            testFailpointThrow('after_install');

            // Final verification of the installed immutable release.
            $installed = Artifact::verifyRelease($layout->release($sha), $sha);
            return $installed;
        } finally {
            try {
                Util::rrmdir($workDir);
            } catch (\Throwable $ignored) {
            }
        }
    }

    private function normalizeSha(array $opts): string
    {
        $sha = isset($opts['sha']) ? trim((string) $opts['sha']) : '';
        if (Util::isValidSha($sha)) {
            return $sha;
        }
        if ($sha !== '' && preg_match('/\A[A-Za-z0-9._\/-]{1,200}\z/', $sha) === 1) {
            return $this->resolveRef($sha);
        }
        throw new UsageException('A full 40-character commit SHA (or ref) is required.');
    }

    /** @return array{status: int, body: string} */
    private function httpGet(string $url): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                curl_setopt($ch, CURLOPT_USERAGENT, 'gisoo-release-smoke/1.0');
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);
                if ($body === false) {
                    throw new ReleaseException('SMOKE request failed: ' . Util::sanitizeError($err));
                }
                return ['status' => $code, 'body' => (string) $body];
            }
        }
        if (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 30,
                    'follow_location' => 1,
                    'max_redirects' => 5,
                    'ignore_errors' => true,
                    'header' => "User-Agent: gisoo-release-smoke/1.0\r\n",
                ],
                'https' => [
                    'timeout' => 30,
                    'follow_location' => 1,
                    'max_redirects' => 5,
                    'ignore_errors' => true,
                    'header' => "User-Agent: gisoo-release-smoke/1.0\r\n",
                ],
            ]);
            $body = @file_get_contents($url, false, $ctx);
            $statusLine = $http_response_header[0] ?? '';
            if (preg_match('#HTTP/\S+\s+(\d{3})#', (string) $statusLine, $m) !== 1) {
                throw new ReleaseException('SMOKE request failed: no HTTP status line.');
            }
            return ['status' => (int) $m[1], 'body' => is_string($body) ? $body : ''];
        }
        throw new ReleaseException('No HTTP client available for smoke check.');
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function activateState(array $state, string $sha, ?string $oldActive): array
    {
        $state['status'] = State::STATUS_ACTIVE;
        $state['stage'] = 'active';
        $state['active_sha'] = $sha;
        $state['last_active_sha'] = $sha;
        if ($oldActive !== null && $oldActive !== $sha) {
            $state['previous_sha'] = $oldActive;
        }
        $state['pending_sha'] = null;
        $state['staged_sha'] = null;
        $state['last_error'] = null;
        $state['activated_at'] = Util::now();
        $state['closed_at'] = null;
        return $state;
    }

    /**
     * Move a verified build directory into releases/<sha>.
     *
     * @param array<string, mixed> $manifest
     */
    private function installReleaseDirectory(string $buildDir, string $sha, array $manifest): void
    {
        $layout = $this->layout;
        $target = $layout->release($sha);
        if (is_dir($target)) {
            try {
                $existing = Artifact::verifyRelease($target, $sha);
                if (($existing['tree_hash'] ?? null) === ($manifest['tree_hash'] ?? null)) {
                    // Identical immutable release already installed; keep it.
                    return;
                }
                $message = 'An existing verified release with different contents already exists for ' . $sha . '.';
            } catch (\Throwable $e) {
                $message = 'An existing invalid release directory exists for ' . $sha . '.';
            }
            throw new ReleaseException($message . ' Refusing to overwrite an installed release.');
        }
        if (!@rename($buildDir, $target)) {
            // Fallback if staging and releases are on different filesystems.
            $tmpTarget = $layout->releasesDir() . '/.' . $sha . '.incoming-' . bin2hex(random_bytes(4));
            try {
                Util::copyTree($buildDir, $tmpTarget);
                Artifact::verifyRelease($tmpTarget, $sha);
                if (!@rename($tmpTarget, $target)) {
                    throw new ReleaseException('Cannot install release directory into releases/.');
                }
            } finally {
                if (is_dir($tmpTarget)) {
                    try {
                        Util::rrmdir($tmpTarget);
                    } catch (\Throwable $ignored) {
                    }
                }
            }
        }
        @chmod($target, 0755);
    }

    private function installGate(): void
    {
        $layout = $this->layout;
        $gateSource = dirname(__DIR__) . '/gate/index.php';
        $htaccessSource = dirname(__DIR__) . '/gate/.htaccess';
        if (!is_file($gateSource) || !is_file($htaccessSource)) {
            throw new ReleaseException('Gate source files are missing from the deploy toolkit.');
        }
        $gate = @file_get_contents($gateSource);
        if (!is_string($gate) || $gate === '') {
            throw new ReleaseException('Cannot read gate source.');
        }
        Util::writeFileAtomic($layout->gateFile(), $gate, 0644);
        $htaccess = @file_get_contents($htaccessSource);
        if (!is_string($htaccess) || $htaccess === '') {
            throw new ReleaseException('Cannot read gate .htaccess source.');
        }
        Util::writeFileAtomic($layout->publicHtaccess(), $htaccess, 0644);
    }

    /** @return array<int, string> relative paths of all regular files under $dir */
    private function walkAllFiles(string $dir, string $prefix = ''): array
    {
        $out = [];
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            $rel = $prefix === '' ? $item : $prefix . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $out = array_merge($out, $this->walkAllFiles($path, $rel));
            } elseif (is_file($path) && !is_link($path)) {
                $out[] = $rel;
            }
        }
        sort($out, SORT_STRING);
        return $out;
    }

    /** @return array<int, string> relative paths of files under legacy uploads */
    private function walkLegacyUploads(string $dir, string $prefix = ''): array
    {
        $out = [];
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            $rel = $prefix === '' ? $item : $prefix . '/' . $item;
            if ($item === '.htaccess' || $item === '.gitkeep') {
                continue;
            }
            if (is_link($path)) {
                $out[] = $rel;
                continue;
            }
            if (is_dir($path)) {
                $out = array_merge($out, $this->walkLegacyUploads($path, $rel));
                continue;
            }
            $out[] = $rel;
        }
        sort($out, SORT_STRING);
        return $out;
    }

    private function resolveRef(string $ref): string
    {
        $slug = getenv('GISOO_RELEASE_REPO_SLUG');
        if (!is_string($slug) || preg_match('#\A[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\z#', $slug) !== 1) {
            $slug = Artifact::REPO_SLUG_DEFAULT;
        }
        $url = 'https://api.github.com/repos/' . $slug . '/commits/' . rawurlencode($ref);
        $response = $this->httpGetGithub($url);
        $sha = strtolower(trim($response['body']));
        if (!Util::isValidSha($sha)) {
            // Fall back to JSON parsing if we did not receive the raw SHA media type.
            $data = json_decode($response['body'], true);
            $sha = is_array($data) && is_string($data['sha'] ?? null) ? strtolower($data['sha']) : '';
        }
        if (!Util::isValidSha($sha)) {
            throw new ReleaseException('Cannot resolve ref to a commit SHA: ' . $ref . ' (HTTP ' . $response['status'] . ').');
        }
        return $sha;
    }

    /** @return array{status: int, body: string} */
    private function httpGetGithub(string $url): array
    {
        $headers = ['Accept: application/vnd.github.sha', 'User-Agent: gisoo-release/1.0'];
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                curl_setopt($ch, CURLOPT_FAILONERROR, false);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);
                if ($body === false) {
                    throw new ReleaseException('Cannot resolve ref: ' . Util::sanitizeError($err));
                }
                return ['status' => $code, 'body' => (string) $body];
            }
        }
        if (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            $ctx = stream_context_create([
                'http' => ['timeout' => 30, 'follow_location' => 1, 'ignore_errors' => true, 'header' => implode("\r\n", $headers) . "\r\n"],
                'https' => ['timeout' => 30, 'follow_location' => 1, 'ignore_errors' => true, 'header' => implode("\r\n", $headers) . "\r\n"],
            ]);
            $body = @file_get_contents($url, false, $ctx);
            $statusLine = $http_response_header[0] ?? '';
            $code = preg_match('#HTTP/\S+\s+(\d{3})#', (string) $statusLine, $m) === 1 ? (int) $m[1] : 0;
            if (!is_string($body)) {
                throw new ReleaseException('Cannot resolve ref: request failed.');
            }
            return ['status' => $code, 'body' => $body];
        }
        throw new ReleaseException('No HTTP client available to resolve refs.');
    }

    private function recordFailure(Layout $layout, \Throwable $e, string $operation): void
    {
        try {
            $state = State::load($layout);
            if ($state === null) {
                return;
            }
            $stage = $state['stage'];
            if ($e instanceof VerificationException) {
                $stage = 'verification_failed';
            }
            $state['status'] = State::STATUS_FAILED;
            $state['stage'] = $stage;
            $state['active_sha'] = null;
            $state['last_error'] = [
                'message' => Util::sanitizeError($e->getMessage()),
                'stage' => $stage,
                'operation' => $operation,
                'at' => Util::now(),
            ];
            if ($operation === 'deploy') {
                $state['last_deploy'] = [
                    'result' => 'failed',
                    'sha' => $state['pending_sha'],
                    'finished_at' => Util::now(),
                    'error' => Util::sanitizeError($e->getMessage()),
                ];
            }
            State::save($layout, $state);
            $this->event('failed', [
                'operation' => $operation,
                'stage' => $stage,
                'error' => Util::sanitizeError($e->getMessage()),
            ]);
        } catch (\Throwable $ignored) {
            // Never mask the original failure.
        }
    }

    /** @param array<string, mixed> $data */
    private function event(string $type, array $data = []): void
    {
        try {
            $file = $this->layout->stateDir() . '/events.log';
            $line = json_encode(['at' => Util::now(), 'event' => $type] + $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($line)) {
                @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
            }
        } catch (\Throwable $ignored) {
        }
    }
}

/** @internal keeps failpoint throwing in one readable helper */
function testFailpointThrow(string $name): void
{
    if (Util::testFailpoint($name)) {
        throw new ReleaseException('Simulated failure (test failpoint: ' . $name . ').');
    }
}
