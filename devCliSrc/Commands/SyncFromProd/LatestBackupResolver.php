<?php

declare(strict_types=1);

namespace Cli\Commands\SyncFromProd;

use RuntimeException;
use Symfony\Component\Process\Process;

use function array_filter;
use function array_values;
use function escapeshellarg;
use function explode;
use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function rsort;
use function scandir;
use function str_starts_with;
use function trim;

/**
 * Finds the newest complete snapshot of the stmarkreformed.com Hive backup
 * job on Ivy. Hive writes a manifest.json into each snapshot and marks it
 * complete when the backup finishes, so snapshots still in progress or that
 * failed are skipped.
 */
readonly class LatestBackupResolver
{
    public const string SSH_HOST     = 'Ivy';
    public const string BACKUPS_PATH = '/Volumes/Hive/Hive/smrc-hetzner-docker 1ac81d07/stmarkreformed-com backups 060c997f';

    public function resolve(): IvyBackup
    {
        // When the backups are on this machine's file system, we're on Ivy,
        // so read them directly instead of going over SSH
        $isLocal = is_dir(self::BACKUPS_PATH);

        $snapshots = $isLocal
            ? $this->localSnapshots()
            : $this->remoteSnapshots();

        // Snapshot names are UTC timestamps, so newest sorts first
        rsort($snapshots);

        foreach ($snapshots as $snapshot) {
            $manifest = $isLocal
                ? $this->localManifest($snapshot)
                : $this->remoteManifest($snapshot);

            if (! $this->isComplete($manifest)) {
                continue;
            }

            return new IvyBackup(
                sshHost: $isLocal ? null : self::SSH_HOST,
                backupPath: self::BACKUPS_PATH . '/' . $snapshot,
                timestamp: $snapshot,
            );
        }

        throw new RuntimeException(
            'No complete backups found at '
            . self::BACKUPS_PATH
            . ' on '
            . self::SSH_HOST,
        );
    }

    /** @return list<string> */
    private function localSnapshots(): array
    {
        $entries = scandir(self::BACKUPS_PATH);

        if ($entries === false) {
            throw new RuntimeException(
                'Failed to list backups at ' . self::BACKUPS_PATH,
            );
        }

        return $this->withoutHiddenEntries($entries);
    }

    /** @return list<string> */
    private function remoteSnapshots(): array
    {
        $process = $this->runOnIvy(
            '/bin/ls -1 ' . escapeshellarg(self::BACKUPS_PATH),
        );

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'Failed to list backups on '
                . self::SSH_HOST
                . ': '
                . trim($process->getErrorOutput()),
            );
        }

        return $this->withoutHiddenEntries(
            explode("\n", trim($process->getOutput())),
        );
    }

    private function localManifest(string $snapshot): string
    {
        $path = $this->manifestPath($snapshot);

        if (! is_file($path)) {
            return '';
        }

        return (string) file_get_contents($path);
    }

    /** Returns an empty string when the snapshot has no manifest yet */
    private function remoteManifest(string $snapshot): string
    {
        $process = $this->runOnIvy(
            '/bin/cat ' . escapeshellarg($this->manifestPath($snapshot)),
        );

        if (! $process->isSuccessful()) {
            return '';
        }

        return $process->getOutput();
    }

    private function manifestPath(string $snapshot): string
    {
        return self::BACKUPS_PATH . '/' . $snapshot . '/manifest.json';
    }

    private function isComplete(string $manifest): bool
    {
        $decoded = json_decode($manifest, true);

        return is_array($decoded) && ($decoded['complete'] ?? false) === true;
    }

    private function runOnIvy(string $remoteCommand): Process
    {
        $process = new Process(
            command: ['ssh', self::SSH_HOST, $remoteCommand],
            timeout: 60,
        );

        $process->run();

        return $process;
    }

    /**
     * @param array<string> $entries
     *
     * @return list<string>
     */
    private function withoutHiddenEntries(array $entries): array
    {
        return array_values(array_filter(
            $entries,
            static fn (string $entry) => $entry !== ''
                && ! str_starts_with($entry, '.'),
        ));
    }
}
