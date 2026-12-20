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
     * One-time migration: install an effective fail-closed barrier FIRST, prove
     * it through the real web server, then migrate real config and uploads,
     * then move the remaining legacy web root out of public_html, prove the
     * gate again, and only then complete.
     *
     * The barrier is installed in three atomic steps so there is no open
     * window even if the process dies between them:
     *   1. public_html/.htaccess -> barrier rules (503 for everything except
     *      existing ACME files under .well-known; 403 when mod_rewrite is off)
     *   2. public_html/index.php -> the release gate
     *   3. public_html/.htaccess -> gate rules (route to index.php, deny
     *      dotfiles and every PHP/CGI path except the gate itself)
     * A crash after 1 or 2 leaves the site closed (barrier .htaccess); a
     * resumed init re-runs the installation idempotently.
     *
     * The proof is an HTTP request through the real web server of this domain
     * (see WebProbe): the maintenance response on /, an honest
     * /deploy-status.json, a dynamic route rewritten to the gate, an existing
     * static file NOT served directly, a direct PHP path NOT executed, a
     * dotfile and .htaccess denied. If any of that fails, init stops BEFORE
     * moving or deleting any legacy file, and the installed barrier is left in
     * place so the site stays closed.
     *
     * A child-directory .htaccess that turns rewriting off (RewriteEngine Off /
     * RewriteOptions IgnoreInherit) would let the web server serve that
     * directory directly, bypassing the gate; init refuses to start while any
     * such file exists in public_html.
     *
     * After the barrier is in place, every failure or interruption leaves the
     * site closed (503) and `init` resumes idempotently by inspecting the
     * current state. It never reopens the legacy site on its own.
     *
     * Requires either an explicit drain confirmation or a separate explicit
     * acceptance of the unproven-drain risk, each with a note. Risk acceptance
     * is never recorded as proof that old workers have finished.
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function init(array $opts = []): array
    {
        $layout = $this->layout;
        $confirmed = !empty($opts['legacy_drained_confirmed']);
        $riskAccepted = !empty($opts['legacy_drain_risk_accepted']);
        if ($confirmed && $riskAccepted) {
            throw new UsageException('Choose either verified drain or acceptance of unproven drain risk, not both.');
        }
        $confirmationNote = isset($opts['drain_note']) && is_string($opts['drain_note'])
            ? trim(Util::sanitizeError($opts['drain_note']))
            : '';
        if (($confirmed || $riskAccepted) && $confirmationNote === '') {
            throw new UsageException('The selected drain mode requires a non-empty --drain-note.');
        }

        // Refuse before touching the filesystem (the lock file itself creates
        // state/), so a refused init leaves the domain directory unchanged.
        $preState = State::load($layout);
        if (is_file($layout->stateFile()) && $preState === null) {
            throw new ReleaseException('State file exists but is unreadable; refusing to re-run init.');
        }
        if ($preState !== null && State::initComplete($preState)) {
            throw new ReleaseException('Release layout is already initialized (state file exists).');
        }
        if (!$confirmed && !$riskAccepted) {
            if ($preState !== null) {
                throw new ReleaseException(
                    'init is incomplete (status ' . $preState['status'] . ', stage ' . $preState['stage'] . '). '
                    . 'The barrier is already installed and the site is closed. '
                    . 'Confirm the legacy workers are drained and re-run: init --legacy-drained-confirmed --drain-note="...".'
                );
            }
            throw new ReleaseException(
                'init requires explicit confirmation that legacy PHP workers have been drained: '
                . 'new code cannot prove old workers finished, and cron being off or a fixed wait is not evidence of drain. '
                . 'Re-run with: init --legacy-drained-confirmed --drain-note="how drain was verified".'
            );
        }

        // Pre-flight checks that need no lock and touch nothing on disk: a
        // refused init must leave the domain directory exactly as it was.
        // Gate source must be readable before anything is touched.
        $gateSource = dirname(__DIR__) . '/gate/index.php';
        $barrierSource = dirname(__DIR__) . '/gate/barrier.htaccess';
        $htaccessSource = dirname(__DIR__) . '/gate/.htaccess';
        $gateCode = @file_get_contents($gateSource);
        $barrierCode = @file_get_contents($barrierSource);
        $htaccessCode = @file_get_contents($htaccessSource);
        if (!is_string($gateCode) || $gateCode === ''
            || !is_string($barrierCode) || $barrierCode === ''
            || !is_string($htaccessCode) || $htaccessCode === '') {
            throw new ReleaseException('Gate source files are missing from the deploy toolkit; nothing was changed.');
        }

        // Refuse BEFORE writing anything if any child .htaccess under
        // public_html could disable the gate's rewrite rules (RewriteEngine
        // Off / RewriteOptions IgnoreInherit) or re-enable PHP/CGI
        // execution. Such a file lets the web server serve that directory
        // directly, bypassing the gate; it cannot be fixed from the root
        // .htaccess alone.
        $dangerous = $this->scanDangerousChildHtaccess($layout);
        if ($dangerous !== []) {
            throw new ReleaseException(
                'Refusing to run init: child .htaccess file(s) under public_html could bypass the release gate: '
                . implode('; ', $dangerous)
                . '. Remove or fix these files (they are legacy leftovers) and re-run init. Nothing was changed.'
            );
        }

        // Resolve the web server that serves this domain and PROVE that it
        // (a) reaches THIS node's public_html and (b) actually applies
        // .htaccess rules there, BEFORE touching any state or legacy file.
        //
        // Why this is required: the barrier only closes the site if the host
        // web server evaluates public_html/.htaccess (AllowOverride) and has
        // mod_rewrite. Merely "the server answers on /" is not evidence: the
        // answer could come from another vhost/node, or from a server that
        // ignores .htaccess entirely (AllowOverride None). If .htaccess is
        // not applied, a crash between the barrier writes could leave the
        // legacy site open — so init must refuse BEFORE the first write, not
        // discover it afterwards. See proveWebServerPreconditions().
        $webUrl = isset($opts['web_url']) && is_string($opts['web_url']) && trim($opts['web_url']) !== ''
            ? trim($opts['web_url'])
            : null;
        $web = new WebProbe($layout, $webUrl);
        $pre = $this->proveWebServerPreconditions($layout, $web);
        if (!$pre['ok']) {
            throw new ReleaseException(
                'Refusing to run init: the web server could not be proven to serve THIS node\'s public_html and to apply .htaccess rules, '
                . 'so the fail-closed barrier cannot be guaranteed if the process dies mid-install. Nothing was changed. '
                . $pre['error'] . ' (endpoint tried: ' . $web->describe() . '). '
                . 'Fix the web server configuration (AllowOverride / mod_rewrite / correct --web-url) and re-run init.'
            );
        }

        $lock = State::acquireLock($layout, 'init');
        try {
            $state = State::load($layout);
            if (is_file($layout->stateFile()) && $state === null) {
                throw new ReleaseException('State file exists but is unreadable; refusing to re-run init.');
            }
            if ($state !== null && State::initComplete($state)) {
                throw new ReleaseException('Release layout is already initialized (state file exists).');
            }
            $inProgress = $state !== null && !State::initComplete($state);

            if (!$inProgress) {
                $problems = Capabilities::problems($layout, false);
                if ($problems !== []) {
                    throw new ReleaseException('Host capabilities insufficient: ' . implode(' | ', $problems));
                }
            }

            Util::ensureDir($layout->stateDir(), 0755);
            Util::ensureDir($layout->releasesDir(), 0755);
            Util::ensureDir($layout->sharedDir(), 0755);
            Util::ensureDir($layout->sharedUploads(), 0755);
            Util::ensureDir($layout->stagingDir(), 0755);
            Util::ensureDir($layout->backupDir(), 0755);
            Util::ensureDir($layout->publicHtml(), 0755);
            $this->cleanSharedTempFiles();

            if (!$inProgress) {
                $state = State::blank();
                $state['status'] = State::STATUS_INITIALIZING;
                $state['stage'] = 'init_starting';
                $state['closed_at'] = Util::now();
                $state['init'] = [
                    'started_at' => Util::now(),
                    'complete' => false,
                    'drain_confirmed' => $confirmed,
                    'drain_risk_accepted' => $riskAccepted,
                    'drain_note' => $confirmationNote,
                    'uploads_moved' => 0,
                ];
                State::save($layout, $state);
                $this->event('init_started', ['drain_confirmed' => $confirmed, 'drain_risk_accepted' => $riskAccepted, 'drain_note' => $confirmationNote]);
            } else {
                if (!is_string($state['instance_id'] ?? null)
                    || preg_match('/\A[0-9a-f]{32}\z/', (string) ($state['instance_id'] ?? '')) !== 1) {
                    // Resumed from a state written before per-node instance
                    // binding existed: mint one now, before the barrier/gate
                    // are (re)installed, so every gate response carries it.
                    $state['instance_id'] = State::newInstanceId();
                }
                $state['status'] = State::STATUS_INITIALIZING;
                $state['init']['resumed_at'] = Util::now();
                // Preserve whether risk was ever accepted; a later resume must
                // not erase the audit trail or manufacture proof of drain.
                $state['init']['drain_confirmed'] = $confirmed;
                $state['init']['drain_risk_accepted'] = !empty($state['init']['drain_risk_accepted']) || $riskAccepted;
                $state['init']['drain_note'] = $confirmationNote;
                State::save($layout, $state);
                $this->event('init_resumed', ['stage' => $state['stage'], 'drain_confirmed' => $confirmed, 'drain_risk_accepted' => $riskAccepted, 'drain_note' => $confirmationNote]);
            }
            $entered = true;

            try {
                // ---- Step 1: install the barrier (gate + .htaccess) --------------
                // Copy (never delete) the legacy entry files into the backup first,
                // so restore-legacy can bring the original web root back.
                $state['stage'] = 'init_barrier';
                State::save($layout, $state);
                Util::testHold('init_barrier');
                testFailpointThrow('init_before_barrier');
                $this->cleanStaleProbeFiles($layout);
                $this->snapshotLegacyEntryFiles($state);
                State::save($layout, $state);
                $this->installGate();
                if (!$layout->gateInstalled() || !$layout->gateHtaccessInstalled()) {
                    throw new ReleaseException('Gate verification failed: the barrier files are not in place.');
                }
                testFailpointThrow('init_after_barrier');
                Util::testHold('init_barrier_done');
                if (Util::testFailpoint('crash_after_gate_install')) {
                    // Crash AFTER the barrier/gate are written and BEFORE the
                    // first HTTP proof: the site must already be closed through
                    // the web server (that is what the preflight proved).
                    exit(87);
                }

                // ---- Step 1b: PROVE the barrier is effective through the REAL
                //      web server before any legacy file is moved or removed.
                //      Nothing else is touched if this fails.
                $state['stage'] = 'init_barrier_verify';
                State::save($layout, $state);
                Util::testHold('init_barrier_verify');
                $proof = $this->proveThroughWebServer($layout, $web, (string) $state['instance_id']);
                $state['init']['barrier_proof'] = [
                    'at' => Util::now(),
                    'endpoint' => $web->describe(),
                    'instance_id' => $state['instance_id'],
                    'ok' => $proof['ok'],
                    'checks' => $proof['checks'],
                    'error' => $proof['error'] === '' ? null : Util::sanitizeError($proof['error']),
                ];
                State::save($layout, $state);
                $this->event('init_barrier_proved', [
                    'ok' => $proof['ok'],
                    'checks' => count($proof['checks']),
                    'error' => $proof['ok'] ? null : Util::sanitizeError($proof['error']),
                ]);
                if (!$proof['ok']) {
                    throw new ReleaseException(
                        'Barrier verification through the web server failed before migrating any legacy file ('
                        . $proof['error'] . '). No legacy config, upload or web-root file has been moved. '
                        . 'The barrier files are installed in public_html, but they only close the site if the web server actually applies .htaccess and mod_rewrite. '
                        . 'If the server ignores .htaccess (AllowOverride None) or rewrites are unavailable, the legacy web root is still exposed — fix the server configuration and re-run init.'
                    );
                }
                if (Util::testFailpoint('fail_barrier_probe')) {
                    throw new ReleaseException('Simulated barrier probe failure (test failpoint).');
                }
                if (Util::testFailpoint('crash_during_init')) {
                    exit(87);
                }

                // ---- Step 2: preserve the real config.local.php outside the web root
                $state['stage'] = 'init_config';
                State::save($layout, $state);
                Util::testHold('init_config');
                $report = $state['init'];
                $report['config'] = $report['config'] ?? 'absent';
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
                    $report['config'] = 'migrated';
                }
                if (!is_file($sharedConfig) && is_file($legacyConfig)) {
                    throw new ReleaseException('shared/config.local.php is still missing after migration.');
                }
                $state['init'] = $report;
                State::save($layout, $state);
                testFailpointThrow('init_after_config');

                // ---- Step 3: preserve real uploads under shared/uploads -----------
                $state['stage'] = 'init_uploads';
                State::save($layout, $state);
                Util::testHold('init_uploads');
                $legacyUploads = $layout->legacyUploads();
                $movedUploads = 0;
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
                        $movedUploads++;
                    }
                }
                if ($movedUploads > 0 || !isset($state['init']['uploads_moved'])) {
                    $state['init']['uploads_moved'] = (int) ($state['init']['uploads_moved'] ?? 0) + $movedUploads;
                    State::save($layout, $state);
                    $this->event('init_uploads_migrated', ['moved' => $state['init']['uploads_moved']]);
                }
                testFailpointThrow('init_after_uploads');
                testFailpointThrow('init_during_uploads');

                // Catalog assets must survive before the legacy web root is removed.
                if (CatalogImageMigration::hasSources($layout->publicHtml() . '/assets')) {
                    $catalogPdo = SchemaContract::connectFromSharedConfig($layout->sharedConfig());
                    CatalogImageMigration::migrate($layout->publicHtml() . '/assets', $layout->sharedUploads(), $catalogPdo);
                }

                // ---- Step 4: snapshot then remove legacy web-root leftovers --------
                $state['stage'] = 'init_legacy_webroot';
                State::save($layout, $state);
                Util::testHold('init_legacy_webroot');
                $entries = [];
                if (is_dir($layout->publicHtml())) {
                    foreach (scandir($layout->publicHtml()) ?: [] as $item) {
                        if ($item === '.' || $item === '..') {
                            continue;
                        }
                        if ($item === 'index.php' || $item === '.htaccess') {
                            // The barrier is already installed under these names.
                            continue;
                        }
                        if ($item === '.well-known') {
                            // ACME/TLS challenge directory: not legacy app content;
                            // keep it in place so certificate renewal keeps working.
                            continue;
                        }
                        $entries[] = $item;
                    }
                }
                if ($entries !== []) {
                    $backup = $state['init']['legacy_backup'] ?? null;
                    if (!is_string($backup) || $backup === '' || !is_dir($backup)) {
                        $stamp = gmdate('Ymd\THis\Z');
                        $backup = $layout->backupDir() . '/legacy-public_html-' . $stamp;
                        Util::ensureDir($backup, 0755);
                        $state['init']['legacy_backup'] = $backup;
                        State::save($layout, $state);
                    }
                    foreach ($entries as $item) {
                        $from = $layout->publicHtml() . '/' . $item;
                        $to = $backup . '/' . $item;
                        if (is_link($from)) {
                            @unlink($from);
                            $state['init']['leftovers'] = array_merge($state['init']['leftovers'] ?? [], [$item . ' (symlink removed)']);
                            continue;
                        }
                        if (is_dir($from)) {
                            // Copy (resumable: fills in anything a previous
                            // interrupted run did not finish copying) and verify
                            // the backup before deleting the original.
                            Util::copyTree($from, $to);
                            if (!$this->backupCovers($from, $to)) {
                                throw new ReleaseException('Legacy web root backup verification failed for: ' . $item);
                            }
                            Util::rrmdir($from);
                        } else {
                            if (!is_file($to) || @hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                                if (!@copy($from, $to) || @hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                                    throw new ReleaseException('Cannot back up legacy web root entry: ' . $item);
                                }
                            }
                            if (@hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                                throw new ReleaseException('Legacy web root backup verification failed for: ' . $item);
                            }
                            @unlink($from);
                        }
                        $state['init']['leftovers'] = array_merge($state['init']['leftovers'] ?? [], [$item]);
                    }
                    State::save($layout, $state);
                }
                testFailpointThrow('init_after_webroot');
                if (Util::testFailpoint('crash_during_init_late')) {
                    exit(87);
                }

                // ---- Step 5: prove the barrier is effective -----------------------
                $state['stage'] = 'init_verify';
                State::save($layout, $state);
                Util::testHold('init_verify');
                $proof2 = $this->proveThroughWebServer($layout, $web, (string) $state['instance_id']);
                $state['init']['gate_proof'] = [
                    'at' => Util::now(),
                    'endpoint' => $web->describe(),
                    'instance_id' => $state['instance_id'],
                    'ok' => $proof2['ok'],
                    'checks' => $proof2['checks'],
                    'error' => $proof2['error'] === '' ? null : Util::sanitizeError($proof2['error']),
                ];
                State::save($layout, $state);
                $this->event('init_gate_proved', [
                    'ok' => $proof2['ok'],
                    'checks' => count($proof2['checks']),
                    'error' => $proof2['ok'] ? null : Util::sanitizeError($proof2['error']),
                ]);
                if (!$proof2['ok']) {
                    throw new ReleaseException(
                        'Gate verification through the web server failed ('
                        . $proof2['error'] . '). The legacy web root has already been moved into backup/ and the gate files are installed; '
                        . 'the site is closed only if the web server applies .htaccess. Fix the cause and re-run init to finish.'
                    );
                }
                $webroot = array_values(array_diff(scandir($layout->publicHtml()) ?: [], ['.', '..']));
                sort($webroot);
                $allowedWebroot = ['.htaccess', '.well-known', 'index.php'];
                foreach ($webroot as $entry) {
                    if (!in_array($entry, $allowedWebroot, true)) {
                        throw new ReleaseException(
                            'Web root still contains unexpected entries after init: ' . implode(', ', $webroot)
                        );
                    }
                }
                if (!in_array('.htaccess', $webroot, true) || !in_array('index.php', $webroot, true)) {
                    throw new ReleaseException(
                        'Web root is missing the gate files after init: ' . implode(', ', $webroot)
                    );
                }

                // Only now (barrier installed, verified effective, and its backup
                // verified) remove the legacy config copy if an identical copy
                // exists in shared/. The shared copy is the single source of truth.
                $legacyCfg = $layout->legacyConfig();
                $sharedCfg = $layout->sharedConfig();
                if (is_file($legacyCfg) && is_file($sharedCfg)
                    && @hash_file('sha256', $legacyCfg) === @hash_file('sha256', $sharedCfg)) {
                    @unlink($legacyCfg);
                    $state['init']['legacy_config_removed'] = true;
                }

                // ---- Step 6: complete --------------------------------------------
                $state['status'] = State::STATUS_CLOSED;
                $state['stage'] = 'initialized';
                $state['init']['complete'] = true;
                $state['init']['completed_at'] = Util::now();
                $state['last_deploy'] = [
                    'result' => 'init',
                    'at' => Util::now(),
                    'config' => $state['init']['config'] ?? 'absent',
                    'uploads_moved' => $state['init']['uploads_moved'] ?? 0,
                ];
                State::save($layout, $state);
                $this->event('initialized', $state['init']);

                return [
                    'result' => 'initialized',
                    'config' => $state['init']['config'] ?? 'absent',
                    'uploads_moved' => $state['init']['uploads_moved'] ?? 0,
                    'legacy_backup' => $state['init']['legacy_backup'] ?? null,
                    'status' => $state['status'],
                    'resumed' => $inProgress,
                ];
            } catch (\Throwable $e) {
                if ($entered) {
                    $this->recordFailure($layout, $e, 'init');
                }
                throw $e;
            }
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * True when every file currently under $source has an identical copy under
     * $backup (sha256). $backup may be a superset: this is what makes a
     * crash-resumed backup safe after part of $source was already removed.
     */
    private function backupCovers(string $source, string $backup): bool
    {
        if (!is_dir($source) || !is_dir($backup)) {
            return false;
        }
        foreach (Util::listFiles($source) as $relative) {
            $expected = @hash_file('sha256', $source . '/' . $relative);
            $actual = @hash_file('sha256', $backup . '/' . $relative);
            if (!is_string($expected) || !is_string($actual) || $expected !== $actual) {
                return false;
            }
        }
        return true;
    }

    /**
     * Remove probe files left in public_html by a proof run that was killed
     * mid-flight (they must never survive into the initialized web root).
     */
    private function cleanStaleProbeFiles(Layout $layout): void
    {
        $docroot = $layout->publicHtml();
        if (!is_dir($docroot)) {
            return;
        }
        foreach (@scandir($docroot) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $docroot . '/' . $item;
            $isProbe = preg_match('/\A__gisoo-(static|php)-[0-9a-f]+\.(txt|php)\z/', $item) === 1
                || preg_match('/\A__gisoo-executed-[0-9a-f]+\.flag\z/', $item) === 1
                || preg_match('/\A__gisoo-probe-[0-9a-f]+\z/', $item) === 1;
            if (!$isProbe) {
                continue;
            }
            try {
                Util::rrmdir($path);
            } catch (\Throwable $ignored) {
            }
        }
        // Preflight probes live under .well-known/__gisoo-pre-<nonce>/ and are
        // removed by the preflight itself; clean up after an interrupted run.
        $wellKnown = $docroot . '/.well-known';
        if (is_dir($wellKnown)) {
            foreach (@scandir($wellKnown) ?: [] as $item) {
                if (preg_match('/\A__gisoo-pre-[0-9a-f]+\z/', $item) === 1) {
                    try {
                        Util::rrmdir($wellKnown . '/' . $item);
                    } catch (\Throwable $ignored) {
                    }
                }
            }
        }
    }

    /**
     * Remove stale atomic-write temp files left in the shared directory by an
     * interrupted init (they can contain a copy of the shared config).
     */
    private function cleanSharedTempFiles(): void
    {
        $dir = $this->layout->sharedDir();
        if (!is_dir($dir)) {
            return;
        }
        foreach (@scandir($dir) ?: [] as $item) {
            if (preg_match('/\A\.config\.local\.php\.tmp\.[0-9]+\.[0-9a-f]+\z/', $item) === 1) {
                @unlink($dir . '/' . $item);
            }
        }
    }

    /**
     * Copy the existing legacy entry files (index.php / .htaccess) into the
     * init backup before the barrier replaces them. Non-destructive: the
     * originals stay untouched until the gate is written over them.
     *
     * @param array<string, mixed> $state
     */
    private function snapshotLegacyEntryFiles(array &$state): void
    {
        $layout = $this->layout;
        $publicHtml = $layout->publicHtml();
        $candidates = [];
        $gate = @file_get_contents($layout->gateFile());
        if (is_file($layout->gateFile()) && !(is_string($gate) && strpos($gate, 'GISOO_RELEASE_GATE') !== false)) {
            $candidates[] = 'index.php';
        }
        $htaccess = @file_get_contents($layout->publicHtaccess());
        if (is_file($layout->publicHtaccess()) && !(is_string($htaccess) && strpos($htaccess, 'GISOO_RELEASE_GATE_HTACCESS') !== false)) {
            $candidates[] = '.htaccess';
        }
        if ($candidates === []) {
            return;
        }
        $backup = $state['init']['legacy_backup'] ?? null;
        if (!is_string($backup) || $backup === '' || !is_dir($backup)) {
            $stamp = gmdate('Ymd\THis\Z');
            $backup = $layout->backupDir() . '/legacy-public_html-' . $stamp;
            Util::ensureDir($backup, 0755);
            $state['init']['legacy_backup'] = $backup;
        }
        foreach ($candidates as $item) {
            $from = $publicHtml . '/' . $item;
            $to = $backup . '/' . $item;
            if (is_file($to)) {
                if (@hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                    throw new ReleaseException('Legacy backup already holds a different ' . $item . '; refusing to overwrite the snapshot.');
                }
                continue;
            }
            $contents = @file_get_contents($from);
            if (!is_string($contents)) {
                throw new ReleaseException('Cannot read legacy web root entry before installing the barrier: ' . $item);
            }
            Util::writeFileAtomic($to, $contents, 0644);
            if (@hash_file('sha256', $from) !== @hash_file('sha256', $to)) {
                throw new ReleaseException('Cannot snapshot legacy web root entry before installing the barrier: ' . $item);
            }
        }
        $state['init']['snapshotted'] = array_values(array_unique(array_merge($state['init']['snapshotted'] ?? [], $candidates)));
    }

    /**
     * Pre-activation schema preflight (read-only, no state change).
     *
     * Evaluates the TARGET RELEASE'S OWN database schema requirements against
     * the live database: every table/column its database/schema.sql declares
     * must exist with the declared definition (type/UNSIGNED/nullability/
     * default, under the compatibility policy documented in SchemaContract),
     * and every rule of its optional database/schema-contract.json
     * (type/nullability/default) must hold. Version-aware by construction:
     * an older release whose schema.sql predates a column passes without it
     * and is unaffected by extra columns. Never runs DDL.
     *
     * Fail-closed for EVERY failure, including a database that cannot be
     * connected or whose metadata cannot be read: there is no "defer" — the
     * check never lets activation enter the cutover (or close a running
     * release) and then relies on the health probe to catch a database
     * problem. Callers:
     *  - `activate`/`rollback` run this before ANY state write, so a database
     *    outage, unusable config, unreadable metadata or a schema mismatch
     *    leaves the currently active release and its serving state untouched.
     *  - `deploy` additionally runs a pre-close database readiness probe
     *    (preflightDatabaseReadiness) BEFORE it closes the running release, so
     *    a database outage/config problem never opens a maintenance window.
     *    The full target check below runs in the maintenance window (after the
     *    release is installed); a mismatch there fails closed at
     *    schema_check_failed (state failed/closed, previous_sha kept).
     *
     * @return array{fail: bool, state: string, reason: string, record: ?array<string, mixed>}
     */
    private function preflightSchemaContract(string $sha): array
    {
        $releaseDir = $this->layout->release($sha);
        $contract = SchemaContract::loadFromRelease($releaseDir);
        $contractSha = is_array($contract['contract'] ?? null) ? ($contract['contract']['sha256'] ?? null) : null;
        if ($contract['status'] === 'invalid') {
            $reason = 'release schema contract is invalid (' . (string) $contract['error'] . ')';
            return [
                'fail' => true,
                'state' => 'invalid',
                'reason' => $reason,
                'record' => $this->schemaPreflightRecord($sha, $reason, [
                    'schema_contract_status' => 'invalid',
                    'schema_error' => 'contract_' . (string) $contract['error'],
                ]),
            ];
        }
        $rawSchema = @file_get_contents($releaseDir . '/' . SchemaContract::SCHEMA_PATH);
        $parsed = is_string($rawSchema) && $rawSchema !== ''
            ? SchemaContract::parseSchemaSql($rawSchema)
            : ['ok' => false, 'error' => 'schema.sql is missing or unreadable'];
        if (!$parsed['ok']) {
            $reason = 'release schema.sql cannot be parsed into schema requirements: ' . (string) $parsed['error'];
            return [
                'fail' => true,
                'state' => 'schema_sql_invalid',
                'reason' => $reason,
                'record' => $this->schemaPreflightRecord($sha, $reason, [
                    'schema_contract_status' => $contract['status'],
                    'schema_contract_sha256' => $contractSha,
                    'schema_sql_status' => 'invalid',
                    'schema_error' => 'schema_sql_unparseable: ' . (string) $parsed['error'],
                ]),
            ];
        }
        try {
            $pdo = SchemaContract::connectFromSharedConfig($this->layout->sharedConfig());
        } catch (\Throwable $e) {
            // Fail closed: an unreachable database or unusable shared config
            // is NOT deferred to the health probe. Deferring would let the
            // operation close the running release and only discover the outage
            // after the cutover. No state is written here by the caller's
            // ordering; the reason is sanitized (no credentials).
            $detail = SchemaContract::describeConnectionError($e);
            $reason = 'database is not reachable for the schema check: ' . $detail;
            return [
                'fail' => true,
                'state' => 'database_unavailable',
                'reason' => $reason,
                'record' => $this->schemaPreflightRecord($sha, $reason, [
                    'db_connected' => false,
                    'db_query_ok' => false,
                    'db_tables_ok' => false,
                    'schema_contract_status' => $contract['status'],
                    'schema_contract_sha256' => $contractSha,
                    'schema_sql_status' => 'ok',
                    'schema_error' => 'database_unavailable_for_schema_check: ' . $detail,
                ]),
            ];
        }
        $eval = SchemaContract::evaluateRelease($releaseDir, $pdo);
        if ($eval['ok']) {
            return ['fail' => false, 'state' => 'ok', 'reason' => '', 'record' => null];
        }
        $missing = $eval['missing'];
        if ($eval['error'] !== null) {
            $reason = 'schema requirements could not be verified: '
                . $eval['error'] . ($missing === [] ? '' : ' [' . implode('; ', array_slice($missing, 0, 5)) . ']');
        } else {
            $reason = 'release ' . $sha . ' requires database schema objects that are missing or inconsistent: '
                . implode('; ', array_slice($missing, 0, 8));
        }
        return [
            'fail' => true,
            'state' => (string) ($eval['reason'] ?? 'schema_mismatch'),
            'reason' => $reason,
            'record' => $this->schemaPreflightRecord($sha, $reason, [
                'schema_contract_status' => $eval['contract_status'],
                'schema_contract_sha256' => $eval['contract_sha256'],
                'schema_sql_status' => $eval['schema_sql_status'],
                'schema_checked' => (int) $eval['checked'],
                'schema_missing' => $missing,
                'schema_error' => $eval['error'],
            ]),
        ];
    }

    /**
     * Pre-close database readiness probe for `deploy` (read-only, no state
     * change, no DDL).
     *
     * `deploy` stops serving the running release before it downloads/installs
     * the candidate (a maintenance window). This probe runs BEFORE that close
     * step and proves the shared config opens a usable database connection and
     * column metadata can be read (the same information_schema / PRAGMA read
     * the schema evaluation depends on). It deliberately checks INFRASTRUCTURE
     * only, not the running release's schema: a deploy may be exactly how an
     * operator replaces a release whose tables were damaged, and the target's
     * own schema requirements are evaluated by the target preflight.
     *
     * On failure `deploy` stops without touching state: the previously active
     * release stays active and serving (and the state revision does not
     * change); an already-closed site stays closed.
     *
     * @return array{fail: bool, state: string, reason: string}
     */
    private function preflightDatabaseReadiness(): array
    {
        $probe = SchemaContract::probeDatabase($this->layout->sharedConfig());
        if ($probe['ok']) {
            return ['fail' => false, 'state' => 'ok', 'reason' => ''];
        }
        return ['fail' => true, 'state' => $probe['state'], 'reason' => $probe['reason']];
    }

    /**
     * Failed health-style record for a schema preflight failure.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function schemaPreflightRecord(string $sha, string $reason, array $extra = []): array
    {
        return array_merge([
            'ok' => false,
            'sha' => $sha,
            'checked_at' => Util::now(),
            'mode' => 'schema_preflight',
            'reason' => Util::sanitizeError($reason),
            'http_code' => null,
            'has_html' => false,
            'has_sha_assets' => false,
            'config_source_ok' => false,
            'db_connected' => true,
            'db_query_ok' => true,
            'db_tables_ok' => true,
            'schema_contract_status' => 'not_checked',
            'schema_contract_ok' => false,
            'schema_contract_sha256' => null,
            'schema_sql_status' => 'not_checked',
            'schema_checked' => 0,
            'schema_missing' => [],
            'schema_error' => null,
            'elapsed_ms' => null,
        ], $extra);
    }

    /**
     * Run the real application health probe for a candidate release before it
     * is made active (no web server involved, not reachable publicly).
     * Verifies: app renders 200 with no Throwable/fatal, asset URLs pinned to
     * the exact SHA, shared config loaded, DB connected and core tables
     * readable.
     *
     * Preferred mode is an isolated PHP CLI child process (proc_open), so a
     * fatal error or exit() in the candidate application cannot affect the
     * deploy CLI. When proc_open() is disabled on the host (shared hosting) or
     * the child PHP cannot be started, the SAME probe (HealthProbe) runs in
     * the deploy CLI process itself: a shutdown guard turns an exit()/fatal in
     * the candidate app into a recorded health failure and the process exits
     * non-zero, while the state is only switched to active after the probe
     * returns ok. There is no public HTTP path in either mode, and the site
     * stays closed (503) while the probe runs.
     *
     * @return array{ok: bool, record: array<string, mixed>, reason: string}
     */
    private function runHealthCheck(string $sha, string $operation = 'deploy'): array
    {
        $layout = $this->layout;
        $probe = dirname(__DIR__) . '/probe/health.php';
        Util::testHold('health');
        testFailpointThrow('before_health');
        if (!is_file($probe)) {
            $record = $this->healthRecord($sha, false, 'health_probe_missing_from_toolkit');
            return ['ok' => false, 'record' => $record, 'reason' => 'health probe script is missing from the deploy toolkit'];
        }
        $releaseRoot = $layout->release($sha);
        $sharedConfig = $layout->sharedConfig();
        $sharedUploads = $layout->sharedUploads();

        $decoded = null;
        $mode = 'in_process';
        $childNote = null;

        if (function_exists('proc_open')) {
            $run = PhpProcess::runPhp(
                [$probe, 'release', $sha, $releaseRoot, $sharedConfig, $sharedUploads],
                [],
                60
            );
            $fromChild = self::parseProbeResult((string) $run['stdout']);
            if ($run['timed_out']) {
                $reason = 'health probe timed out';
                return ['ok' => false, 'record' => $this->healthRecord($sha, false, $reason), 'reason' => $reason];
            }
            if ($fromChild !== null) {
                // A result line is authoritative even when the child exited
                // non-zero (for example the abort guard in health.php).
                $decoded = $fromChild;
                $mode = 'child';
            } else {
                // No result line and no timeout: the child PHP could not be
                // started (binary missing, exec failure, stub that refuses
                // CLI). Fall back to the in-process probe -- the SAME checks,
                // still shutdown-guarded and fail-closed (health counts as
                // failed unless the probe completes with ok:true). Only a
                // timeout is a hard failure here.
                $detail = trim($run['error'] . ' exit=' . var_export($run['exit'], true) . ' '
                    . substr(trim($run['stderr'] . ' ' . $run['stdout']), 0, 200));
                $childNote = $detail !== '' ? 'child PHP unavailable: ' . $detail : 'child PHP unavailable';
            }
        } else {
            $childNote = 'proc_open() is disabled';
        }

        if ($decoded === null) {
            // In-process probe: register the abort guard BEFORE the candidate
            // application runs. If it calls exit() or dies with a fatal error,
            // the guard persists a failed health record and exits non-zero from
            // the shutdown handler, so the release can never be activated.
            $onAbort = function (array $partial, string $reason) use ($sha, $operation): void {
                $this->recordHealthAbort($sha, $partial, $reason, $operation);
            };
            $decoded = HealthProbe::runInProcess($sha, $releaseRoot, $sharedConfig, $sharedUploads, $onAbort);
            $mode = 'in_process';
        }

        // Guard against a probe reporting results for a different SHA.
        if (($decoded['sha'] ?? null) !== $sha) {
            $reason = 'health probe reported a different release SHA';
            return ['ok' => false, 'record' => $this->healthRecord($sha, false, $reason), 'reason' => $reason];
        }
        $ok = ($decoded['ok'] ?? false) === true;
        $schemaMissing = is_array($decoded['schema_missing'] ?? null)
            ? array_values(array_filter($decoded['schema_missing'], 'is_string'))
            : [];
        $record = [
            'ok' => $ok,
            'sha' => $sha,
            'checked_at' => Util::now(),
            'mode' => $mode,
            'reason' => $ok ? null : Util::sanitizeError(
                (string) ($decoded['error'] ?? 'health_checks_failed')
                . ($decoded['throwable'] ? ' throwable=' . $decoded['throwable'] : '')
                . ($decoded['fatal'] ? ' fatal=' . $decoded['fatal'] : '')
                . ($schemaMissing !== [] ? ' [' . implode('; ', array_slice($schemaMissing, 0, 5)) . ']' : '')
                . (is_string($decoded['schema_error'] ?? null) && $decoded['schema_error'] !== ''
                    ? ' [schema: ' . $decoded['schema_error'] . ']'
                    : '')
            ),
            'http_code' => isset($decoded['http_code']) ? (int) $decoded['http_code'] : null,
            'has_html' => (bool) ($decoded['has_html'] ?? false),
            'has_sha_assets' => (bool) ($decoded['has_sha_assets'] ?? false),
            'config_source_ok' => (bool) ($decoded['config_source_ok'] ?? false),
            'db_connected' => (bool) ($decoded['db_connected'] ?? false),
            'db_query_ok' => (bool) ($decoded['db_query_ok'] ?? false),
            'db_tables_ok' => (bool) ($decoded['db_tables_ok'] ?? false),
            'schema_contract_status' => is_string($decoded['schema_contract_status'] ?? null)
                ? $decoded['schema_contract_status']
                : 'not_checked',
            'schema_contract_ok' => (bool) ($decoded['schema_contract_ok'] ?? false),
            'schema_sql_status' => is_string($decoded['schema_sql_status'] ?? null)
                ? $decoded['schema_sql_status']
                : 'not_checked',
            'schema_checked' => isset($decoded['schema_checked']) ? (int) $decoded['schema_checked'] : 0,
            'schema_missing' => array_slice($schemaMissing, 0, 20),
            'schema_error' => is_string($decoded['schema_error'] ?? null) ? Util::sanitizeError($decoded['schema_error']) : null,
            'schema_contract_sha256' => is_string($decoded['schema_contract_sha256'] ?? null)
                ? $decoded['schema_contract_sha256']
                : null,
            'elapsed_ms' => isset($decoded['elapsed_ms']) ? (int) $decoded['elapsed_ms'] : null,
        ];
        if ($childNote !== null) {
            $record['child_note'] = Util::sanitizeError($childNote);
        }
        $reason = $ok ? '' : (string) ($record['reason'] ?? 'health_checks_failed');
        return ['ok' => $ok, 'record' => $record, 'reason' => $reason];
    }

    /**
     * Extract the LAST `GISOO_HEALTH_RESULT:{json}` line from probe output.
     *
     * @return array<string, mixed>|null
     */
    private static function parseProbeResult(string $stdout): ?array
    {
        $position = strrpos($stdout, HealthProbe::RESULT_PREFIX);
        if ($position === false) {
            return null;
        }
        $tail = substr($stdout, $position + strlen(HealthProbe::RESULT_PREFIX));
        $newline = strpos($tail, "\n");
        $json = $newline === false ? $tail : substr($tail, 0, $newline);
        $maybe = json_decode(trim($json), true);
        return is_array($maybe) ? $maybe : null;
    }

    /**
     * Shutdown-handler path of the in-process health probe: the candidate
     * application called exit() or died with a fatal error before the probe
     * completed. Persist a failed health record so the state can never say
     * active/healthy for this SHA, emit a machine-readable failure line on
     * stdout, and let the caller exit non-zero (the process is about to die
     * from the shutdown handler; the lock is released by the OS on exit).
     *
     * @param array<string, mixed> $partial
     */
    private function recordHealthAbort(string $sha, array $partial, string $reason, string $operation = 'deploy'): void
    {
        $message = 'Pre-activation health check failed: ' . $reason;
        try {
            $layout = $this->layout;
            $state = State::load($layout);
            if ($state !== null) {
                $state['health'] = [
                    'ok' => false,
                    'sha' => $sha,
                    'checked_at' => Util::now(),
                    'mode' => 'in_process',
                    'reason' => Util::sanitizeError($reason),
                    'http_code' => isset($partial['http_code']) ? (int) $partial['http_code'] : null,
                    'has_html' => (bool) ($partial['has_html'] ?? false),
                    'has_sha_assets' => (bool) ($partial['has_sha_assets'] ?? false),
                    'config_source_ok' => (bool) ($partial['config_source_ok'] ?? false),
                    'db_connected' => (bool) ($partial['db_connected'] ?? false),
                    'db_query_ok' => (bool) ($partial['db_query_ok'] ?? false),
                    'db_tables_ok' => (bool) ($partial['db_tables_ok'] ?? false),
                    'schema_contract_status' => is_string($partial['schema_contract_status'] ?? null)
                        ? $partial['schema_contract_status']
                        : 'not_checked',
                    'schema_contract_ok' => (bool) ($partial['schema_contract_ok'] ?? false),
                    'schema_sql_status' => is_string($partial['schema_sql_status'] ?? null)
                        ? $partial['schema_sql_status']
                        : 'not_checked',
                    'schema_checked' => isset($partial['schema_checked']) ? (int) $partial['schema_checked'] : 0,
                    'schema_missing' => is_array($partial['schema_missing'] ?? null)
                        ? array_slice(array_values(array_filter($partial['schema_missing'], 'is_string')), 0, 20)
                        : [],
                    'schema_error' => is_string($partial['schema_error'] ?? null) ? Util::sanitizeError($partial['schema_error']) : null,
                    'schema_contract_sha256' => is_string($partial['schema_contract_sha256'] ?? null)
                        ? $partial['schema_contract_sha256']
                        : null,
                    'elapsed_ms' => isset($partial['elapsed_ms']) ? (int) $partial['elapsed_ms'] : null,
                ];
                $state['status'] = State::STATUS_FAILED;
                $state['stage'] = 'health_check_failed';
                $state['active_sha'] = null;
                $state['last_error'] = [
                    'message' => Util::sanitizeError($message),
                    'stage' => 'health_check_failed',
                    'operation' => $operation,
                    'at' => Util::now(),
                ];
                if ($operation === 'deploy') {
                    $state['last_deploy'] = [
                        'result' => 'failed',
                        'sha' => $state['pending_sha'],
                        'finished_at' => Util::now(),
                        'error' => Util::sanitizeError($message),
                    ];
                } elseif ($operation === 'activate' || $operation === 'rollback') {
                    $state['last_rollback'] = ($state['last_rollback'] ?? []) + [
                        'result' => 'failed',
                        'attempted_sha' => $state['pending_sha'],
                        'finished_at' => Util::now(),
                        'error' => Util::sanitizeError($message),
                    ];
                }
                State::save($layout, $state);
                $this->event('failed', [
                    'operation' => $operation,
                    'stage' => 'health_check_failed',
                    'error' => Util::sanitizeError($message),
                ]);
            }
        } catch (\Throwable $ignored) {
            // Never mask the original abort; the state simply stays closed
            // (activating/closed) and the gate keeps returning 503.
        }
        $json = json_encode([
            'result' => 'failed',
            'error_kind' => 'health_check_failed',
            'message' => $message,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (is_string($json)) {
            fwrite(STDOUT, $json . "\n");
        }
    }

    /** @return array<string, mixed> */
    private function healthRecord(string $sha, bool $ok, string $reason): array
    {
        return [
            'ok' => $ok,
            'sha' => $sha,
            'checked_at' => Util::now(),
            'reason' => Util::sanitizeError($reason),
        ];
    }

    /**
     * Find child .htaccess files under public_html that would let the web
     * server bypass the release gate: turning the rewrite engine off
     * (RewriteEngine Off) or ignoring inherited rules (RewriteOptions
     * IgnoreInherit) makes Apache serve that directory directly (static files
     * raw; PHP again executable when a FilesMatch grant is also present).
     * Those files cannot be neutralised from the root .htaccess, so init
     * refuses to start while any exists.
     *
     * @return array<int, string> relative path + reason for each offending file
     */
    private function scanDangerousChildHtaccess(Layout $layout): array
    {
        $docroot = $layout->publicHtml();
        if (!is_dir($docroot)) {
            return [];
        }
        $dangerous = [];
        $walk = static function (string $dir, string $prefix) use (&$walk, &$dangerous): void {
            foreach (@scandir($dir) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . '/' . $item;
                $rel = $prefix === '' ? $item : $prefix . '/' . $item;
                if (is_dir($path) && !is_link($path)) {
                    $walk($path, $rel);
                    continue;
                }
                if ($item !== '.htaccess' || $rel === '.htaccess') {
                    continue;
                }
                $contents = @file_get_contents($path);
                if (!is_string($contents)) {
                    continue;
                }
                $clean = preg_replace('/^\s*#.*$/m', '', $contents);
                if (!is_string($clean)) {
                    $clean = $contents;
                }
                if (preg_match('/\bRewriteEngine\s+Off\b/i', $clean) === 1) {
                    $dangerous[] = $rel . ' (RewriteEngine Off disables the gate rules in that directory)';
                } elseif (preg_match('/\bRewriteOptions\b[^\r\n]*\bIgnoreInherit\b/i', $clean) === 1) {
                    $dangerous[] = $rel . ' (RewriteOptions IgnoreInherit disables the gate rules in that directory)';
                }
            }
        };
        $walk($docroot, '');
        sort($dangerous, SORT_STRING);
        return $dangerous;
    }

    /**
     * Preflight proof, run BEFORE the lock is taken and BEFORE anything is
     * written to state/ or public_html: the web server endpoint answers from
     * THIS node's public_html and actually APPLIES .htaccess rewrite rules for
     * that web root.
     *
     * Why both are required:
     *   - A wrong endpoint (another vhost, another node's public_html, a
     *     generic 404/502 page) would make every later "barrier proof" assert
     *     the wrong server. So the first probe writes a fresh random nonce
     *     file under public_html/.well-known/__gisoo-pre-<nonce>/ and requires
     *     that exact token back. No other endpoint can serve this nonce
     *     without reading this node's disk.
     *   - If the host ignores .htaccess (AllowOverride None) or mod_rewrite is
     *     unavailable, the barrier .htaccess written first by installGate
     *     would do nothing, and a process crash between the gate writes would
     *     leave the legacy site open. So init proves .htaccess rewriting is
     *     live BEFORE the first write:
     *       * fresh legacy tree: a temporary child directory with a
     *         RewriteRule that rewrites an existing probe file to a missing
     *         one must return 404 (not the raw token), and the legacy root
     *         .htaccess rewrite must reach the front controller;
     *       * when no legacy root .htaccess (or no active RewriteRule in it)
     *         exists, root .htaccess evaluation cannot be proven before the
     *         first write without modifying a legacy file: init REFUSES and
     *         reports an execution blocker instead of claiming a guarantee;
     *       * resumed init (barrier/gate .htaccess already installed): a random
     *         non-.well-known path must be answered 503 by the web server /
     *         gate (not 404), and in gate mode the gate must carry this
     *         node's X-Gisoo-Instance header.
     *
     * Everything created here lives under a fresh __gisoo-pre-<nonce> name and
     * is removed in finally: legacy files are never modified, moved or deleted.
     *
     * @return array{ok: bool, error: string, checks: array<int, array<string, mixed>>}
     */
    private function proveWebServerPreconditions(Layout $layout, WebProbe $web): array
    {
        $docroot = $layout->publicHtml();
        $nonce = bin2hex(random_bytes(6));
        $token = 'GISOO-PREFLIGHT-TOKEN:' . $nonce;
        $rawToken = 'GISOO-PREFLIGHT-RAW:' . $nonce;
        $missingToken = 'GISOO-PREFLIGHT-MISSING:' . $nonce;
        $preRel = '/.well-known/__gisoo-pre-' . $nonce;
        $preDir = $docroot . '/.well-known/__gisoo-pre-' . $nonce;
        $childDir = $preDir . '/child';
        $checks = [];
        $failure = '';
        $record = static function (string $name, string $uri, int $status, bool $pass, string $reason) use (&$checks, &$failure): bool {
            $checks[] = ['check' => $name, 'uri' => $uri, 'status' => $status, 'pass' => $pass];
            if (!$pass && $failure === '') {
                $failure = $name . ': ' . $reason;
            }
            return $pass;
        };

        $wellKnownExisted = is_dir($docroot . '/.well-known');
        $rootHtaccessPath = $layout->publicHtaccess();
        $rootHtaccessExists = is_file($rootHtaccessPath);
        $rootHtaccessHasRewrite = false;
        if ($rootHtaccessExists) {
            $raw = @file_get_contents($rootHtaccessPath);
            if (is_string($raw)) {
                $clean = preg_replace('/^\s*#.*$/m', '', $raw);
                $rootHtaccessHasRewrite = is_string($clean)
                    && preg_match('/^\s*RewriteRule\s+\S+/mi', $clean) === 1
                    && preg_match('/^\s*RewriteEngine\s+Off\b/mi', $clean) !== 1;
            }
        }
        $mode = $layout->gateHtaccessMode();

        try {
            // Remove probe leftovers from an earlier preflight that was killed
            // (inert nonce files only; never touches legacy files).
            if (is_dir($docroot . '/.well-known')) {
                foreach (@scandir($docroot . '/.well-known') ?: [] as $stale) {
                    if (preg_match('/\A__gisoo-pre-[0-9a-f]+\z/', $stale) === 1) {
                        try {
                            Util::rrmdir($docroot . '/.well-known/' . $stale);
                        } catch (\Throwable $ignored) {
                        }
                    }
                }
            }
            Util::ensureDir($docroot . '/.well-known', 0755);
            Util::ensureDir($childDir, 0755);
            Util::writeFileAtomic($preDir . '/token-' . $nonce . '.txt', $token . "\n", 0644);
            Util::writeFileAtomic(
                $childDir . '/.htaccess',
                "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^a\\.txt$ missing-" . $nonce . ".txt [L]\n</IfModule>\n",
                0644
            );
            Util::writeFileAtomic($childDir . '/a.txt', $rawToken . "\n", 0644);
            Util::writeFileAtomic($childDir . '/c-' . $nonce . '.txt', $token . "\n", 0644);
            if (Util::testFailpoint('crash_during_preflight')) {
                exit(87);
            }

            $ok = true;

            // In resume mode the barrier/gate .htaccess is already installed;
            // proving ROOT .htaccess rewriting is the most specific check
            // (mod_rewrite unavailable -> its <IfModule !mod_rewrite.c> block
            // denies everything with 403; .htaccess ignored -> 404).
            if ($mode !== null) {
                $uri = '/__gisoo-pre-route-' . $nonce;
                $res = $web->get($uri, 15);
                if (!$res['ok']) {
                    $ok = $record('htaccess_rewrite_applied_root', $uri, 0, false, 'request failed: ' . $res['error']);
                } else {
                    $pass = $res['status'] === 503;
                    $ok = $record(
                        'htaccess_rewrite_applied_root',
                        $uri,
                        $res['status'],
                        $pass,
                        $pass ? '' : ('an installed ' . $mode . ' .htaccess did not answer a non-existent path with 503 (HTTP ' . $res['status'] . ' at ' . $res['url'] . '): the web server ignores .htaccess (AllowOverride None) or mod_rewrite is unavailable')
                    );
                }
            }

            // Endpoint binding: the nonce token exists ONLY in this node's
            // public_html. Any other endpoint cannot return it.
            if ($ok) {
                $tokenUri = $preRel . '/token-' . $nonce . '.txt';
                $res = $web->get($tokenUri, 15);
                if (!$res['ok']) {
                    $ok = $record('endpoint_serves_this_public_html', $tokenUri, 0, false, 'request failed: ' . $res['error']);
                } else {
                    $pass = $res['status'] === 200 && trim($res['body']) === $token;
                    $ok = $record(
                        'endpoint_serves_this_public_html',
                        $tokenUri,
                        $res['status'],
                        $pass,
                        $pass ? '' : ('the web endpoint did not return this node\'s nonce token (got HTTP ' . $res['status'] . ' at ' . $res['url'] . '). Wrong --web-url/vhost/node, or .htaccess blocks .well-known?')
                    );
                }
            }

            // Fresh legacy tree: prove .htaccess rewriting is applied for the
            // exact mechanisms the barrier relies on BEFORE the first write.
            if ($ok && $mode === null && $rootHtaccessHasRewrite) {
                // A temporary child .htaccess rewriting an existing probe file
                // to a missing target: must be 404, not the raw token.
                $uri = $preRel . '/child/a.txt';
                $res = $web->get($uri, 15);
                if (!$res['ok']) {
                    $ok = $record('htaccess_rewrite_applied_child', $uri, 0, false, 'request failed: ' . $res['error']);
                } else {
                    $leaked = strpos($res['body'], $rawToken) !== false;
                    $pass = $res['status'] === 404 && !$leaked;
                    $ok = $record(
                        'htaccess_rewrite_applied_child',
                        $uri,
                        $res['status'],
                        $pass,
                        $pass ? '' : ('RewriteRule in a child .htaccess was not applied (HTTP ' . $res['status'] . ', leaked=' . var_export($leaked, true) . ' at ' . $res['url'] . '): the web server ignores .htaccess (AllowOverride None) or mod_rewrite is unavailable')
                    );
                }
                if ($ok) {
                    // Root .htaccess rewrite must reach the legacy front
                    // controller (never 404/403) for a path that is not a file.
                    $uri = '/__gisoo-pre-route-' . $nonce;
                    $res = $web->get($uri, 15);
                    if (!$res['ok']) {
                        $ok = $record('htaccess_rewrite_applied_root', $uri, 0, false, 'request failed: ' . $res['error']);
                    } else {
                        $pass = $res['status'] !== 404 && $res['status'] !== 403;
                        $ok = $record(
                            'htaccess_rewrite_applied_root',
                            $uri,
                            $res['status'],
                            $pass,
                            $pass ? '' : ('the legacy root .htaccess rewrite did not reach the front controller for a non-existent path (HTTP ' . $res['status'] . ' at ' . $res['url'] . '): the web server ignores .htaccess (AllowOverride None) or mod_rewrite is unavailable')
                        );
                    }
                }
            } elseif ($ok && $mode === null) {
                // Legacy root .htaccess exists but has no active rewrite rule,
                // or does not exist at all: the root .htaccess evaluation
                // cannot be proven before the first write without modifying
                // legacy files (the first write IS the barrier .htaccess). If
                // the host ignored root .htaccess, a crash right after that
                // write would leave the legacy site open. That is an execution
                // blocker: refuse instead of claiming a guarantee.
                $detail = $rootHtaccessExists
                    ? 'public_html/.htaccess exists but contains no active RewriteRule'
                    : 'public_html/.htaccess does not exist';
                $ok = $record(
                    'htaccess_rewrite_applied_root',
                    '/__gisoo-pre-route-' . $nonce,
                    0,
                    false,
                    $detail . ', so root .htaccess evaluation cannot be proven before the first write without modifying a legacy file. '
                    . 'Restore the legacy web root entry files (public/index.php + public/.htaccess with RewriteEngine On and RewriteRule ^(.*)$ index.php [QSA,L]) and re-run init'
                );
            }

            // Resume mode, gate .htaccess + gate index.php installed: the gate
            // must positively identify itself as THIS node via the instance header.
            if ($ok && $mode === 'gate' && $layout->gateInstalled()) {
                $state = State::load($layout);
                $expected = is_array($state) && is_string($state['instance_id'] ?? null) ? $state['instance_id'] : null;
                if ($expected !== null) {
                    $res = $web->get('/deploy-status.json', 15);
                    $instance = WebProbe::instanceOf($res);
                    $pass = $res['ok'] && $res['status'] === 200 && $instance === $expected;
                    $ok = $record(
                        'gate_instance_bound',
                        '/deploy-status.json',
                        $res['status'],
                        $pass,
                        $pass ? '' : ('the gate did not carry this node\'s X-Gisoo-Instance header (HTTP ' . $res['status'] . ', instance=' . var_export($instance, true) . ' at ' . $res['url'] . ')')
                    );
                }
            }
        } finally {
            if (is_dir($preDir)) {
                try {
                    Util::rrmdir($preDir);
                } catch (\Throwable $ignored) {
                }
            }
            if (!$wellKnownExisted) {
                $wk = $docroot . '/.well-known';
                if (is_dir($wk) && (@scandir($wk) ?: []) === ['.', '..']) {
                    @rmdir($wk);
                }
            }
        }

        return ['ok' => $failure === '', 'error' => $failure, 'checks' => $checks];
    }

    /**
     * Prove, through REAL HTTP requests to the web server of this domain, that
     * the installed gate fails closed:
     *   - / (and /index.php) return 503 with the maintenance page;
     *   - a dynamic route is rewritten to the gate and returns 503;
     *   - /deploy-status.json returns 200 with honest JSON (not serving);
     *   - an existing static probe file is NOT served (no token leak);
     *   - a direct PHP probe is NOT executed (no token, no side-effect file);
     *   - /.htaccess is denied and its contents are not disclosed;
     *   - the same holds inside a child directory that has its own .htaccess
     *     with rewrite rules (legacy leftovers cannot take over the request);
     *   - an existing ACME file under .well-known is still served directly.
     *
     * The probe files are created under public_html and always removed again.
     * Stops at the first failed check.
     *
     * @return array{ok: bool, error: string, checks: array<int, array<string, mixed>>}
     */
    private function proveThroughWebServer(Layout $layout, WebProbe $web, string $expectedInstance): array
    {
        $docroot = $layout->publicHtml();
        $nonce = bin2hex(random_bytes(6));
        $probeDirName = '__gisoo-probe-' . $nonce;
        $probeDir = $docroot . '/' . $probeDirName;
        $staticName = '__gisoo-static-' . $nonce . '.txt';
        $phpName = '__gisoo-php-' . $nonce . '.php';
        $sideEffect = '__gisoo-executed-' . $nonce . '.flag';
        $childStaticName = 'static-' . $nonce . '.txt';
        $childPhpName = 'exec-' . $nonce . '.php';
        $staticToken = 'GISOO-STATIC-PROBE:' . $nonce;
        $childStaticToken = 'GISOO-CHILD-STATIC-PROBE:' . $nonce;
        $phpToken = 'GISOO-PHP-PROBE-EXECUTED:' . $nonce;
        $childPhpToken = 'GISOO-CHILD-PHP-PROBE-EXECUTED:' . $nonce;
        $maintenance = 'فروشگاه موقتاً در دسترس نیست';
        $titleMarker = 'به‌زودی';
        $acmeFile = null;
        if (is_dir($docroot . '/.well-known')) {
            $files = $this->walkAllFiles($docroot . '/.well-known');
            foreach ($files as $candidate) {
                if (strpos($candidate, '__gisoo-pre-') === false) {
                    $acmeFile = '/.well-known/' . $candidate;
                    break;
                }
            }
        }

        $checks = [];
        $failure = '';
        $record = static function (string $name, string $uri, int $status, bool $pass, string $reason) use (&$checks, &$failure): bool {
            $checks[] = ['check' => $name, 'uri' => $uri, 'status' => $status, 'pass' => $pass];
            if (!$pass && $failure === '') {
                $failure = $name . ': ' . $reason;
            }
            return $pass;
        };
        // Positive binding: every response that the gate itself produced must
        // carry THIS node's instance id in X-Gisoo-Instance. A response from
        // another vhost/node/generic error page can never satisfy this.
        $bound = static function (array $res) use ($expectedInstance): bool {
            return WebProbe::instanceOf($res) === $expectedInstance;
        };

        try {
            Util::writeFileAtomic($docroot . '/' . $staticName, $staticToken . "\n", 0644);
            Util::writeFileAtomic(
                $docroot . '/' . $phpName,
                "<?php header('Content-Type: text/plain'); @file_put_contents(__DIR__ . '/" . $sideEffect . "', '1'); echo '" . $phpToken . "';",
                0644
            );
            Util::ensureDir($probeDir, 0755);
            Util::writeFileAtomic(
                $probeDir . '/.htaccess',
                "RewriteEngine On\nRewriteRule ^(.*)$ index.php [QSA,L]\n",
                0644
            );
            Util::writeFileAtomic($probeDir . '/' . $childStaticName, $childStaticToken . "\n", 0644);
            Util::writeFileAtomic(
                $probeDir . '/' . $childPhpName,
                "<?php header('Content-Type: text/plain'); @file_put_contents(__DIR__ . '/" . $sideEffect . "', '1'); echo '" . $childPhpToken . "';",
                0644
            );

            $ok = true;
            // The maintenance response must be 503 + maintenance page AND be
            // signed with this node's instance header (the gate answered, not
            // some other endpoint).
            $maintenanceUri = static function (string $name, string $uri) use ($web, $record, $maintenance, $titleMarker, $bound, &$ok): void {
                if (!$ok) {
                    return;
                }
                $res = $web->get($uri, 20);
                if (!$res['ok']) {
                    $ok = $record($name, $uri, 0, false, 'request failed: ' . $res['error']);
                    return;
                }
                $bodyOk = strpos($res['body'], $maintenance) !== false && strpos($res['body'], $titleMarker) !== false;
                $instanceOk = $bound($res);
                $pass = $res['status'] === 503 && $bodyOk && $instanceOk;
                $ok = $record(
                    $name,
                    $uri,
                    $res['status'],
                    $pass,
                    $pass ? '' : ('expected HTTP 503 with the maintenance page signed by this node\'s gate instance, got HTTP ' . $res['status']
                        . ' (maintenance_page=' . var_export($bodyOk, true)
                        . ', instance_bound=' . var_export($instanceOk, true)
                        . ', instance=' . var_export(WebProbe::instanceOf($res), true) . ') at ' . $res['url'])
                );
            };
            // A probe file must NOT be served or executed. The response must be
            // one the gate itself produced (503 maintenance + instance header)
            // -- the file was rewritten to the gate, NOT to a 404/other page.
            $rewrittenToGate = static function (string $name, string $uri, string $token, ?string $flagPath) use ($web, $record, $maintenance, $titleMarker, $bound, &$ok): void {
                if (!$ok) {
                    return;
                }
                $res = $web->get($uri, 20);
                if (!$res['ok']) {
                    $ok = $record($name, $uri, 0, false, 'request failed: ' . $res['error']);
                    return;
                }
                $leaked = strpos($res['body'], $token) !== false;
                $executed = $flagPath !== null && is_file($flagPath);
                $bodyOk = strpos($res['body'], $maintenance) !== false && strpos($res['body'], $titleMarker) !== false;
                $instanceOk = $bound($res);
                $pass = !$leaked && !$executed && $res['status'] === 503 && $bodyOk && $instanceOk;
                $ok = $record(
                    $name,
                    $uri,
                    $res['status'],
                    $pass,
                    $pass ? '' : ('expected the request to be rewritten to this node\'s gate (503 maintenance + instance header), got HTTP ' . $res['status']
                        . ' (leaked=' . var_export($leaked, true)
                        . ', executed=' . var_export($executed, true)
                        . ', main=' . var_export($bodyOk, true)
                        . ', instance_bound=' . var_export($instanceOk, true) . ') at ' . $res['url'])
                );
            };
            // A direct PHP/CGI path must be denied by the gate .htaccess rules
            // at the web-server level (403), never executed.
            $phpDenied = static function (string $name, string $uri, string $token, ?string $flagPath) use ($web, $record, &$ok): void {
                if (!$ok) {
                    return;
                }
                $res = $web->get($uri, 20);
                if (!$res['ok']) {
                    $ok = $record($name, $uri, 0, false, 'request failed: ' . $res['error']);
                    return;
                }
                $leaked = strpos($res['body'], $token) !== false;
                $executed = $flagPath !== null && is_file($flagPath);
                $pass = !$leaked && !$executed && $res['status'] === 403;
                $ok = $record(
                    $name,
                    $uri,
                    $res['status'],
                    $pass,
                    $pass ? '' : ('expected HTTP 403 from the gate .htaccess denial rule, got HTTP ' . $res['status']
                        . ' (leaked=' . var_export($leaked, true)
                        . ', executed=' . var_export($executed, true) . ') at ' . $res['url'])
                );
            };

            $maintenanceUri('home_returns_maintenance', '/');
            if ($ok) {
                $maintenanceUri('index_php_returns_maintenance', '/index.php');
            }
            if ($ok) {
                $maintenanceUri('dynamic_route_rewritten_to_gate', '/__gisoo-route-' . $nonce);
            }
            if ($ok) {
                $res = $web->get('/deploy-status.json', 20);
                if (!$res['ok']) {
                    $ok = $record('status_json_honest', '/deploy-status.json', 0, false, 'request failed: ' . $res['error']);
                } else {
                    $decoded = json_decode($res['body'], true);
                    $allowed = ['closed', 'active', 'staged', 'deploying', 'activating', 'initializing', 'failed', 'interrupted', 'invalid'];
                    $instanceOk = $bound($res);
                    $pass = $res['status'] === 200
                        && $instanceOk
                        && is_array($decoded)
                        && in_array($decoded['status'] ?? null, $allowed, true)
                        && ($decoded['serving'] ?? null) === false
                        && ($decoded['active_sha'] ?? null) === null
                        && is_string($decoded['generated_at'] ?? null);
                    $ok = $record(
                        'status_json_honest',
                        '/deploy-status.json',
                        $res['status'],
                        $pass,
                        $pass ? '' : ('expected HTTP 200 honest closed JSON signed by this node\'s gate instance, got HTTP ' . $res['status']
                            . ' (instance_bound=' . var_export($instanceOk, true) . ') ' . Util::sanitizeError(substr($res['body'], 0, 160)))
                    );
                }
            }
            if ($ok) {
                $rewrittenToGate('existing_static_file_not_served_directly', '/' . $staticName, $staticToken, null);
            }
            if ($ok) {
                $phpDenied('direct_php_probe_not_executed', '/' . $phpName, $phpToken, $docroot . '/' . $sideEffect);
            }
            if ($ok) {
                $res = $web->get('/.htaccess', 20);
                if (!$res['ok']) {
                    $ok = $record('dotfile_htaccess_denied', '/.htaccess', 0, false, 'request failed: ' . $res['error']);
                } else {
                    $pass = $res['status'] === 403
                        && strpos($res['body'], 'GISOO_RELEASE_GATE_HTACCESS') === false;
                    $ok = $record(
                        'dotfile_htaccess_denied',
                        '/.htaccess',
                        $res['status'],
                        $pass,
                        $pass ? '' : ('expected HTTP 403 without file contents, got HTTP ' . $res['status'] . ' at ' . $res['url'])
                    );
                }
            }
            if ($ok && $acmeFile !== null) {
                $expected = (string) @file_get_contents($docroot . $acmeFile);
                $res = $web->get($acmeFile, 20);
                if (!$res['ok']) {
                    $ok = $record('acme_wellknown_served', $acmeFile, 0, false, 'request failed: ' . $res['error']);
                } else {
                    $pass = $res['status'] === 200 && $expected !== '' && $res['body'] === $expected;
                    $ok = $record(
                        'acme_wellknown_served',
                        $acmeFile,
                        $res['status'],
                        $pass,
                        $pass ? '' : ('expected HTTP 200 with the ACME file contents, got HTTP ' . $res['status'] . ' at ' . $res['url'])
                    );
                }
            }
            if ($ok) {
                $maintenanceUri('child_dir_dynamic_route_rewritten_to_gate', '/' . $probeDirName . '/__gisoo-child-route-' . $nonce);
            }
            if ($ok) {
                $rewrittenToGate('child_dir_static_file_not_served_directly', '/' . $probeDirName . '/' . $childStaticName, $childStaticToken, null);
            }
            if ($ok) {
                $phpDenied('child_dir_php_probe_not_executed', '/' . $probeDirName . '/' . $childPhpName, $childPhpToken, $probeDir . '/' . $sideEffect);
            }
        } finally {
            foreach ([$docroot . '/' . $staticName, $docroot . '/' . $phpName, $docroot . '/' . $sideEffect] as $file) {
                if (is_file($file) || is_link($file)) {
                    @unlink($file);
                }
            }
            if (is_dir($probeDir)) {
                try {
                    Util::rrmdir($probeDir);
                } catch (\Throwable $ignored) {
                }
            }
        }

        return ['ok' => $failure === '', 'error' => $failure, 'checks' => $checks];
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
            if (!State::initComplete($state)) {
                throw new ReleaseException('init is incomplete. Resume init before preparing a release.');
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
            $problems = Capabilities::problems($layout, true);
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
                'provenance' => $this->provenanceSummary($manifest),
                'schema_contract' => $manifest['schema_contract'] ?? null,
                'status' => State::effectiveStatus($state['status'], true),
            ];
        } finally {
            State::releaseLock($lock);
        }
    }

    /**
     * Full deploy: close, prepare (with independent provenance proof), verify,
     * health check (app + DB + SHA via an isolated CLI child process), and only
     * then record the release active in one atomic state write.
     *
     * Any failure or interruption from the moment the site is closed leaves it
     * closed (503). It is never reopened automatically.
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
            if (!State::initComplete($state)) {
                throw new ReleaseException('init is incomplete. Resume init before deploying.');
            }
            if ($state['status'] === State::STATUS_ACTIVE && $state['active_sha'] === $sha) {
                throw new ReleaseException('Release ' . $sha . ' is already active.');
            }

            // Pre-close database readiness probe (read-only, no state change):
            // `deploy` is a maintenance window, so a database that is
            // unreachable/unusable (or whose metadata cannot be read) is
            // detected BEFORE the running release is closed. On failure the
            // deploy stops here with the previous state untouched: an active
            // release stays active and serving, and an already-closed site
            // stays closed. Nothing is written to state on this path.
            $readiness = $this->preflightDatabaseReadiness();
            if ($readiness['fail']) {
                throw new SchemaContractException(
                    'Pre-activation schema contract check failed before closing the running release: ' . $readiness['reason']
                );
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
            $state['health'] = null;
            if ($previousActive !== null && $previousActive !== $sha) {
                $state['previous_sha'] = $previousActive;
            }
            State::save($layout, $state);
            $entered = true;
            $this->event('deploy_started', ['sha' => $sha]);
            Util::testHold('deploy_started');

            // Provenance proof needs an HTTP client; the health check needs a
            // PHP CLI child process. Both are probed, never assumed.
            $problems = Capabilities::problems($layout, true);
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
            } else {
                $manifest = Artifact::verifyRelease($layout->release($sha), $sha);
            }
            testFailpointThrow('before_activate');

            // Pre-activation schema preflight: evaluate the target release's
            // own schema requirements (schema.sql containment + definitions +
            // optional contract rules) against the live database BEFORE
            // entering activation. Every failure — mismatch, metadata error,
            // unreachable database or unusable config (fail-closed, no defer)
            // — fails here with a clear reason (stage schema_check_failed) and
            // the release is never activated. The health probe repeats this
            // check against the candidate app's own connection before the
            // atomic state write (DDL race after this point).
            $preflight = $this->preflightSchemaContract($sha);
            if ($preflight['fail']) {
                $state['health'] = $preflight['record'];
                State::save($layout, $state);
                throw new SchemaContractException('Pre-activation schema contract check failed: ' . $preflight['reason']);
            }

            $state['status'] = State::STATUS_ACTIVATING;
            $state['stage'] = 'activating';
            $state['staged_sha'] = $sha;
            State::save($layout, $state);
            $this->event('activating', ['sha' => $sha]);
            Util::testHold('activating');
            if (Util::testFailpoint('during_activate')) {
                throw new ReleaseException('Simulated failure during activation (test failpoint).');
            }
            if (Util::testFailpoint('crash_during_activate')) {
                exit(87);
            }

            // Final integrity check of the installed release before the switch.
            $manifest = Artifact::verifyRelease($layout->release($sha), $sha);

            // Pre-opening health check: real app render + DB + pinned SHA,
            // executed in an isolated CLI child process. The release is NOT
            // public while this runs (state is still activating/closed).
            $state['stage'] = 'health_check';
            State::save($layout, $state);
            $health = $this->runHealthCheck($sha, 'deploy');
            $state['health'] = $health['record'];
            if (!$health['ok']) {
                State::save($layout, $state);
                throw new HealthCheckException('Pre-activation health check failed: ' . $health['reason']);
            }
            State::save($layout, $state);
            $this->event('health_ok', ['sha' => $sha, 'elapsed_ms' => $health['record']['elapsed_ms'] ?? null]);
            if (Util::testFailpoint('after_health')) {
                throw new ReleaseException('Simulated failure after health check (test failpoint).');
            }
            if (Util::testFailpoint('crash_after_health')) {
                exit(87);
            }
            Util::testHold('after_health');

            // Final schema confirmation immediately before the atomic state
            // write: narrows the window between the health probe's schema
            // evaluation and the switch, so a DDL change that lands while the
            // operation is between checks is still caught deterministically
            // (the test holds at after_health and drops the column). The
            // remaining window (between this read-only check and the atomic
            // state write) is irreducible without locking DDL; see
            // docs/DEPLOY_RELEASES.md for the documented analysis.
            $finalSchema = $this->preflightSchemaContract($sha);
            if ($finalSchema['fail']) {
                $state['health'] = $finalSchema['record'];
                State::save($layout, $state);
                throw new SchemaContractException('Pre-activation schema contract check failed before the activation switch: ' . $finalSchema['reason']);
            }

            // Single atomic state write: verified-healthy release becomes active.
            $state = $this->activateState($state, $sha, $previousActive);
            $state['health'] = $health['record'];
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
                'provenance' => $this->provenanceSummary($manifest),
                'schema_contract' => $manifest['schema_contract'] ?? null,
                'health' => $health['record'],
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
     * Verify an installed release, run the pre-opening health check, then make
     * it active. The target is verified and health-checked BEFORE any state
     * change to serving, and the switch itself is one atomic state write.
     *
     * Any failure or interruption after entering activation leaves the site
     * closed (503); it never auto-reopens.
     *
     * @return array<string, mixed>
     */
    public function activate(string $sha, bool $isRollback = false): array
    {
        $layout = $this->layout;
        if (!Util::isValidSha($sha)) {
            throw new UsageException('Invalid SHA.');
        }
        $entered = false;
        $lock = State::acquireLock($layout, $isRollback ? 'rollback' : 'activate');
        try {
            $state = State::load($layout);
            if ($state === null || !$layout->gateInstalled()) {
                throw new ReleaseException('Release layout is not initialized.');
            }
            if (!State::initComplete($state)) {
                throw new ReleaseException('init is incomplete. Resume init before activating a release.');
            }
            $problems = Capabilities::problems($layout, false);
            if ($problems !== []) {
                throw new ReleaseException('Host capabilities insufficient: ' . implode(' | ', $problems));
            }
            // Verify the target before touching anything: an invalid target
            // never disturbs a running site.
            try {
                Artifact::verifyRelease($layout->release($sha), $sha);
            } catch (\Throwable $e) {
                throw new VerificationException('Target release failed verification: ' . $e->getMessage());
            }

            if (State::isServing($state['status']) && $state['active_sha'] === $sha) {
                throw new ReleaseException('Release ' . $sha . ' is already active.');
            }

            $previousActive = State::isServing($state['status']) ? $state['active_sha'] : null;
            $old = $previousActive;

            // Pre-activation schema preflight: evaluate the target release's
            // own schema requirements against the live database BEFORE
            // entering activation. Every failure — mismatch, metadata error,
            // unreachable database or unusable config (fail-closed, no defer)
            // — throws here BEFORE any state write, so a running release is
            // never disturbed (status, active_sha, revision and serving stay
            // exactly as they were). The health probe repeats the check after
            // cutover against the candidate app's own connection, and a final
            // schema confirmation runs immediately before the atomic switch.
            $preflight = $this->preflightSchemaContract($sha);
            if ($preflight['fail']) {
                throw new SchemaContractException('Pre-activation schema contract check failed: ' . $preflight['reason']);
            }

            // Fail closed: enter the maintenance state first. From here on a
            // failure or interruption leaves the site closed.
            if ($previousActive !== null) {
                $state['last_active_sha'] = $previousActive;
            }
            $state['status'] = State::STATUS_ACTIVATING;
            $state['stage'] = 'activating';
            $state['active_sha'] = null;
            $state['pending_sha'] = $sha;
            $state['staged_sha'] = $sha;
            $state['health'] = null;
            $state['last_error'] = null;
            if ($previousActive !== null && $previousActive !== $sha) {
                $state['previous_sha'] = $previousActive;
            }
            $state['closed_at'] = Util::now();
            State::save($layout, $state);
            $entered = true;
            $this->event($isRollback ? 'rollback_started' : 'activation_started', ['sha' => $sha, 'from' => $old]);
            Util::testHold('activating');
            if (Util::testFailpoint('during_activate')) {
                throw new ReleaseException('Simulated failure during activation (test failpoint).');
            }
            if (Util::testFailpoint('crash_during_activate')) {
                exit(87);
            }

            // Final integrity check of the target before the switch.
            $manifest = Artifact::verifyRelease($layout->release($sha), $sha);

            // Pre-opening health check (app + DB + SHA) via isolated CLI child.
            $state['stage'] = 'health_check';
            State::save($layout, $state);
            $health = $this->runHealthCheck($sha, $isRollback ? 'rollback' : 'activate');
            $state['health'] = $health['record'];
            if (!$health['ok']) {
                State::save($layout, $state);
                throw new HealthCheckException('Pre-activation health check failed: ' . $health['reason']);
            }
            State::save($layout, $state);
            $this->event('health_ok', ['sha' => $sha, 'elapsed_ms' => $health['record']['elapsed_ms'] ?? null]);
            if (Util::testFailpoint('after_health')) {
                throw new ReleaseException('Simulated failure after health check (test failpoint).');
            }
            if (Util::testFailpoint('crash_after_health')) {
                exit(87);
            }
            Util::testHold('after_health');

            // Final schema confirmation immediately before the atomic state
            // write (same narrowing as in deploy(), see above).
            $finalSchema = $this->preflightSchemaContract($sha);
            if ($finalSchema['fail']) {
                $state['health'] = $finalSchema['record'];
                State::save($layout, $state);
                throw new SchemaContractException('Pre-activation schema contract check failed before the activation switch: ' . $finalSchema['reason']);
            }

            // Single atomic write: verified-healthy release becomes active.
            $state = $this->activateState($state, $sha, $old);
            $state['health'] = $health['record'];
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
                'provenance' => $this->provenanceSummary($manifest),
                'schema_contract' => $manifest['schema_contract'] ?? null,
                'health' => $health['record'],
            ];
        } catch (\Throwable $e) {
            if ($entered) {
                $this->recordFailure($layout, $e, $isRollback ? 'rollback' : 'activate');
            }
            throw $e;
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
            if (in_array($state['status'], [State::STATUS_DEPLOYING, State::STATUS_ACTIVATING, State::STATUS_INITIALIZING], true)) {
                // We hold the lock now, so the previous process is gone.
                $interruptedStage = $state['stage'];
                $wasInit = $state['status'] === State::STATUS_INITIALIZING;
                $state['status'] = State::STATUS_FAILED;
                $state['stage'] = 'recovered_from_interruption';
                $state['active_sha'] = null;
                $state['last_error'] = [
                    'message' => $wasInit
                        ? 'init was interrupted before completion; the site remains closed. Re-run init with --legacy-drained-confirmed to finish.'
                        : 'Operation was interrupted before completion; site remains closed.',
                    'stage' => $interruptedStage,
                    'operation' => 'recover',
                    'at' => Util::now(),
                ];
                if ($wasInit) {
                    if (is_array($state['init'] ?? null)) {
                        $state['init']['complete'] = false;
                        $state['init']['interrupted_stage'] = $interruptedStage;
                        $state['init']['interrupted_at'] = Util::now();
                    }
                } else {
                    $state['last_deploy'] = [
                        'result' => 'interrupted',
                        'sha' => $state['pending_sha'],
                        'finished_at' => Util::now(),
                    ];
                }
                State::save($layout, $state);
                $this->event('recovered_interrupted_operation', ['pending_sha' => $state['pending_sha'], 'was_init' => $wasInit]);
                $actions[] = $wasInit
                    ? 'marked interrupted init as failed (site stays closed; resume with init --legacy-drained-confirmed)'
                    : 'marked interrupted operation as failed (site stays closed)';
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
            // Never choose a backup by filename or touch the gate/config/uploads
            // before validating the snapshot belonging to this initialization.
            // Incomplete init may not have captured the complete legacy tree.
            if (!State::initComplete($state)) {
                throw new ReleaseException('Cannot automatically restore an incomplete initialization; preserve the gate and investigate the snapshot manually.');
            }
            $backupDir = $state['init']['legacy_backup'] ?? null;
            $backupRoot = realpath($layout->backupDir());
            $realBackup = is_string($backupDir) ? realpath($backupDir) : false;
            if (!is_string($backupRoot) || !is_string($realBackup)
                || dirname($realBackup) !== $backupRoot || is_link((string) $backupDir)
                || !str_starts_with(basename($realBackup), 'legacy-public_html-')) {
                throw new ReleaseException('Recorded legacy backup is missing or unsafe; restore refused without changing the site.');
            }
            foreach (['index.php', '.htaccess'] as $entry) {
                $file = $realBackup . '/' . $entry;
                if (is_link($file) || !is_file($file) || !is_readable($file)) {
                    throw new ReleaseException('Legacy backup entry is missing or unreadable: ' . $entry . '; restore refused without changing the site.');
                }
            }
            $backupDir = $realBackup;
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
                'state_present' => false,
                'init_complete' => false,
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

        $status = State::effectiveStatus($state['status'], $lockHeld);
        $stage = $state['stage'];
        if ($status === 'interrupted') {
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

        $initComplete = State::initComplete($state);
        $health = is_array($state['health'] ?? null) ? $state['health'] : null;
        $activeContract = null;
        if ($state['active_sha'] !== null && is_dir($layout->release($state['active_sha']))) {
            $loaded = SchemaContract::loadFromRelease($layout->release($state['active_sha']));
            $activeContract = [
                'status' => $loaded['status'],
                'error' => $loaded['error'],
                'sha256' => is_array($loaded['contract'] ?? null) ? ($loaded['contract']['sha256'] ?? null) : null,
            ];
        }
        $serving = $status === State::STATUS_ACTIVE
            && $state['active_sha'] !== null
            && $verified !== false
            && State::healthMatches($state, $state['active_sha'])
            && $gateInstalled
            && $layout->gateHtaccessInstalled();

        return [
            'initialized' => $gateInstalled,
            'state_present' => true,
            'init_complete' => $initComplete,
            'gate_installed' => $gateInstalled,
            'gate_htaccess_installed' => $layout->gateHtaccessInstalled(),
            'status' => $status,
            'stage' => $stage,
            'serving' => $serving,
            'active_sha' => $state['active_sha'],
            'last_active_sha' => $state['last_active_sha'],
            'previous_sha' => $state['previous_sha'],
            'pending_sha' => $state['pending_sha'],
            'staged_sha' => $state['staged_sha'] ?? null,
            'lock_held' => $lockHeld,
            'active_release_verified' => $verified,
            'active_release_error' => $verifyError,
            'health' => $health,
            'active_schema_contract' => $activeContract,
            'last_error' => $state['last_error'],
            'last_deploy' => $state['last_deploy'],
            'last_rollback' => $state['last_rollback'] ?? null,
            'init' => $state['init'] ?? null,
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
            $provenance = null;
            try {
                $manifest = Artifact::verifyRelease($releaseDir, $item);
                $valid = true;
                $treeHash = $manifest['tree_hash'];
                $fileCount = $manifest['file_count'];
                $provenance = $this->provenanceSummary($manifest);
            } catch (\Throwable $e) {
                $valid = false;
            }
            $contractStatus = null;
            if ($valid) {
                $contract = SchemaContract::loadFromRelease($releaseDir);
                $contractStatus = $contract['status'] === 'present' ? 'present' : $contract['status'];
            }
            $out[] = [
                'sha' => $item,
                'valid' => $valid,
                'tree_hash' => $treeHash,
                'file_count' => $fileCount,
                'provenance' => $provenance,
                'schema_contract' => $contractStatus,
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
            'provenance' => $this->provenanceSummary($manifest),
        ];
    }

    /**
     * Read-only pre-flight: evaluate an installed release's schema
     * requirements (schema.sql + optional contract) against the live database,
     * without touching state, serving or the database. Used by operators to
     * prove the database is ready BEFORE `deploy`/`activate`/`rollback` runs;
     * the preflight and health apply the same evaluation at activation time.
     *
     * @return array<string, mixed>
     */
    public function schemaCheck(string $sha): array
    {
        if (!Util::isValidSha($sha)) {
            throw new UsageException('Invalid SHA.');
        }
        $layout = $this->layout;
        $releaseDir = $layout->release($sha);
        if (!is_dir($releaseDir)) {
            throw new ReleaseException('Release is not installed: ' . $sha);
        }
        // Verify the installed tree first: the schema declarations are only
        // meaningful as part of a verified release.
        Artifact::verifyRelease($releaseDir, $sha);
        $contract = SchemaContract::loadFromRelease($releaseDir);
        $base = [
            'sha' => $sha,
            'contract_status' => $contract['status'],
            'contract_sha256' => is_array($contract['contract'] ?? null) ? ($contract['contract']['sha256'] ?? null) : null,
            'contract_error' => $contract['error'],
            'required' => is_array($contract['contract']['requires'] ?? null) ? $contract['contract']['requires'] : [],
        ];
        if ($contract['status'] === 'invalid') {
            return $base + [
                'result' => 'failed',
                'schema_ok' => false,
                'schema_sql_status' => 'not_checked',
                'checked' => 0,
                'missing' => [],
                'schema_error' => 'contract_' . (string) $contract['error'],
            ];
        }
        try {
            $pdo = SchemaContract::connectFromSharedConfig($layout->sharedConfig());
        } catch (\Throwable $e) {
            return $base + [
                'result' => 'failed',
                'schema_ok' => false,
                'schema_sql_status' => 'not_checked',
                'checked' => 0,
                'missing' => [],
                'schema_error' => 'database_unavailable: ' . SchemaContract::describeConnectionError($e),
            ];
        }
        $eval = SchemaContract::evaluateRelease($releaseDir, $pdo);
        return $base + [
            'result' => $eval['ok'] ? 'ok' : 'failed',
            'schema_ok' => $eval['ok'],
            'schema_sql_status' => $eval['schema_sql_status'],
            'checked' => $eval['checked'],
            'missing' => $eval['missing'],
            'schema_error' => $eval['error'],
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
        $localServing = $effective === State::STATUS_ACTIVE
            && $state['active_sha'] !== null
            && State::healthMatches($state, $state['active_sha']);
        $problems = [];

        $expectedInstance = is_string($state['instance_id'] ?? null) ? $state['instance_id'] : null;
        $fetch = $this->httpGet($baseUrl . '/deploy-status.json');
        if ($fetch['status'] !== 200) {
            $problems[] = 'deploy-status.json returned HTTP ' . $fetch['status'];
        }
        if ($expectedInstance !== null) {
            $publicInstance = WebProbe::instanceOf($fetch);
            if ($publicInstance !== $expectedInstance) {
                $problems[] = 'deploy-status.json was not served by this deployment\'s gate (X-Gisoo-Instance mismatch: expected this node\'s instance id, got ' . var_export($publicInstance, true) . '): wrong domain/vhost/endpoint';
            }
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
            if (($payload['serving'] ?? null) !== $localServing) {
                $problems[] = 'public serving flag (' . var_export($payload['serving'] ?? null, true) . ') does not match local serving state (' . var_export($localServing, true) . ')';
            }
            if (($payload['health_ok'] ?? null) !== $localServing) {
                $problems[] = 'public health_ok flag does not match the verified-healthy serving state';
            }
        }

        $home = $this->httpGet($baseUrl . '/');
        if ($expectedInstance !== null && !$localServing && WebProbe::instanceOf($home) !== $expectedInstance) {
            $problems[] = 'home page was not served by this deployment\'s gate (X-Gisoo-Instance mismatch)';
        }
        if ($localServing) {
            if ($home['status'] !== 200) {
                $problems[] = 'home page returned HTTP ' . $home['status'] . ' while active';
            } elseif (is_string($state['active_sha']) && strpos($home['body'], '/assets/' . $state['active_sha'] . '/') === false) {
                $problems[] = 'home page is not rendered from the active SHA (asset URLs not pinned to ' . $state['active_sha'] . ')';
            }
        } else {
            if ($home['status'] !== 503) {
                $problems[] = 'home page returned HTTP ' . $home['status'] . ' while status is ' . $effective . ' (expected 503)';
            }
        }

        return [
            'result' => $problems === [] ? 'ok' : 'failed',
            'local_status' => $effective,
            'local_serving' => $localServing,
            'public_status' => is_array($payload) ? ($payload['status'] ?? null) : null,
            'public_serving' => is_array($payload) ? ($payload['serving'] ?? null) : null,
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

            // Provenance: prove from an independent source (GitHub API commit
            // tree) that this archive is exactly the commit <sha>'s tree.
            // The archive name and a manifest derived from the same archive are
            // NOT evidence of origin.
            if ($hasState) {
                $state['stage'] = 'verifying_provenance';
                State::save($layout, $state);
            }
            Util::testHold('provenance');
            $provenance = Provenance::verifyArchive($zipPath, $sha);
            testFailpointThrow('after_provenance');
            if ($hasState) {
                $state['stage'] = 'provenance_verified';
                State::save($layout, $state);
            }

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
            }, $provenance);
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
                $captured = [];
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                curl_setopt($ch, CURLOPT_USERAGENT, 'gisoo-release-smoke/1.0');
                curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($handle, string $line) use (&$captured): int {
                    $trimmed = trim($line);
                    if ($trimmed !== '' && strpos($trimmed, ':') !== false && stripos($trimmed, 'HTTP/') !== 0) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $captured[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                });
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);
                if ($body === false) {
                    throw new ReleaseException('SMOKE request failed: ' . Util::sanitizeError($err));
                }
                return ['status' => $code, 'body' => (string) $body, 'headers' => $captured];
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
            $rawHeaders = $http_response_header ?? [];
            $statusLine = $rawHeaders[0] ?? '';
            if (preg_match('#HTTP/\S+\s+(\d{3})#', (string) $statusLine, $m) !== 1) {
                throw new ReleaseException('SMOKE request failed: no HTTP status line.');
            }
            $captured = [];
            foreach ($rawHeaders as $line) {
                $trimmed = trim((string) $line);
                if ($trimmed !== '' && strpos($trimmed, ':') !== false && stripos($trimmed, 'HTTP/') !== 0) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $captured[strtolower(trim($name))] = trim($value);
                }
            }
            return ['status' => (int) $m[1], 'body' => is_string($body) ? $body : '', 'headers' => $captured];
        }
        throw new ReleaseException('No HTTP client available for smoke check.');
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array<string, mixed>|null
     */
    private function provenanceSummary(array $manifest): ?array
    {
        $p = $manifest['provenance'] ?? null;
        if (!is_array($p)) {
            return null;
        }
        return [
            'source' => $p['source'] ?? null,
            'api_base' => $p['api_base'] ?? null,
            'commit_sha' => $p['commit_sha'] ?? null,
            'tree_sha' => $p['tree_sha'] ?? null,
            'verified_at' => $p['verified_at'] ?? null,
            'archive_sha256' => $p['archive_sha256'] ?? null,
        ];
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

    /**
     * Install the release gate in three atomic writes so there is never an
     * open window, even if the process dies between two of them:
     *
     *   1. public_html/.htaccess  -> barrier rules (503 for everything except
     *      existing ACME files; 403 when mod_rewrite is unavailable). Every
     *      request is closed at the web-server level from this moment on.
     *   2. public_html/index.php  -> the release gate (fails closed: 503 while
     *      state is initializing/closed; never serves the legacy site).
     *   3. public_html/.htaccess  -> gate rules (route everything to index.php,
     *      deny dotfiles and every PHP/CGI path except the gate itself).
     *
     * A crash after step 1 leaves barrier .htaccess + legacy index.php: all
     * requests return 503 at the web-server level (no PHP runs). A crash after
     * step 2 leaves barrier .htaccess + gate index.php: still all 503. Resumed
     * init re-runs this method idempotently.
     */
    private function installGate(): void
    {
        $layout = $this->layout;
        $gateSource = dirname(__DIR__) . '/gate/index.php';
        $barrierSource = dirname(__DIR__) . '/gate/barrier.htaccess';
        $htaccessSource = dirname(__DIR__) . '/gate/.htaccess';
        if (!is_file($gateSource) || !is_file($barrierSource) || !is_file($htaccessSource)) {
            throw new ReleaseException('Gate source files are missing from the deploy toolkit.');
        }
        $gate = @file_get_contents($gateSource);
        $barrier = @file_get_contents($barrierSource);
        $htaccess = @file_get_contents($htaccessSource);
        if (!is_string($gate) || $gate === '' || !is_string($barrier) || $barrier === '' || !is_string($htaccess) || $htaccess === '') {
            throw new ReleaseException('Cannot read gate source files.');
        }
        // 1) Barrier rules first: the web server itself stops serving anything
        //    (503) before index.php is replaced.
        Util::writeFileAtomic($layout->publicHtaccess(), $barrier, 0644);
        if (Util::testFailpoint('crash_after_barrier_htaccess')) {
            exit(87);
        }
        // 2) Replace the legacy front controller with the release gate.
        Util::writeFileAtomic($layout->gateFile(), $gate, 0644);
        if (Util::testFailpoint('crash_between_gate_writes')) {
            exit(87);
        }
        // 3) Install the gate rules (routing + denials).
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
        $url = Http::apiBase() . '/repos/' . $slug . '/git/commits/' . rawurlencode($ref);
        $response = Http::get($url, Http::apiHeaders());
        $data = json_decode($response['body'], true);
        $sha = is_array($data) && is_string($data['sha'] ?? null) ? strtolower($data['sha']) : '';
        if (!Util::isValidSha($sha)) {
            throw new ReleaseException('Cannot resolve ref to a commit SHA: ' . $ref . ' (HTTP ' . $response['status'] . ').');
        }
        return $sha;
    }

    private function recordFailure(Layout $layout, \Throwable $e, string $operation): void
    {
        try {
            $state = State::load($layout);
            if ($state === null) {
                return;
            }
            $stage = $state['stage'];
            if ($e instanceof SchemaContractException) {
                $stage = 'schema_check_failed';
            } elseif ($e instanceof HealthCheckException) {
                $stage = 'health_check_failed';
            } elseif ($e instanceof ProvenanceException) {
                $stage = 'provenance_failed';
            } elseif ($e instanceof VerificationException) {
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
            } elseif ($operation === 'activate' || $operation === 'rollback') {
                $state['last_rollback'] = ($operation === 'rollback' ? ($state['last_rollback'] ?? []) : ($state['last_rollback'] ?? [])) + [
                    'result' => 'failed',
                    'attempted_sha' => $state['pending_sha'],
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
