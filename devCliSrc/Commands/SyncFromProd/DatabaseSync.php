<?php

declare(strict_types=1);

namespace Cli\Commands\SyncFromProd;

use Cli\CliSrcPath;
use Cli\StreamCommand;
use RuntimeException;
use Symfony\Component\Console\Output\ConsoleOutputInterface;

use function basename;
use function escapeshellarg;
use function file_exists;
use function implode;
use function is_dir;
use function mkdir;
use function strlen;
use function substr;
use function unlink;

readonly class DatabaseSync
{
    private const string LOCAL_DB_CONTAINER = 'stmark-db';
    private const string DB_ROOT_USER       = 'root';
    private const string DB_ROOT_PASSWORD   = 'root';

    /** @var list<DatabaseDumpMapping> */
    private array $mappings;

    public function __construct(
        private CliSrcPath $cliSrcPath,
        private StreamCommand $streamCommand,
        private ConsoleOutputInterface $output,
        private DatabaseUserProvisioner $databaseUserProvisioner,
    ) {
        $this->mappings = [
            new DatabaseDumpMapping(
                sourceFile: 'databases/smrc_api.sql.gz',
                targetDatabase: 'smrc_api',
                appContainer: 'stmark-api',
                userEnvVar: 'SMRC_API_DB_USER',
                passwordEnvVar: 'SMRC_API_DB_PASSWORD',
            ),
            new DatabaseDumpMapping(
                sourceFile: 'databases/smrc_auth.sql.gz',
                targetDatabase: 'smrc_auth',
                appContainer: 'stmark-auth',
                userEnvVar: 'SMRC_AUTH_DB_USER',
                passwordEnvVar: 'SMRC_AUTH_DB_PASSWORD',
            ),
        ];
    }

    public function run(IvyBackup $backup): void
    {
        $stagingPath = $this->ensureStagingDir($backup);

        foreach ($this->mappings as $mapping) {
            $this->syncOne($backup, $mapping, $stagingPath);
        }
    }

    private function ensureStagingDir(IvyBackup $backup): string
    {
        $path = $this->cliSrcPath->dockerEphemeralStoragePath(
            'prod-sync/' . $backup->timestamp,
        );

        if (! is_dir($path)) {
            mkdir($path, 0777, true);
        }

        return $path;
    }

    private function syncOne(
        IvyBackup $backup,
        DatabaseDumpMapping $mapping,
        string $stagingPath,
    ): void {
        $this->output->writeln(
            '<fg=cyan>Downloading dump for '
            . $mapping->targetDatabase
            . '…</>',
        );

        $localGzipPath = $stagingPath . '/' . basename($mapping->sourceFile);
        $localDumpPath = substr($localGzipPath, 0, -strlen('.gz'));

        foreach ([$localGzipPath, $localDumpPath] as $stalePath) {
            if (! file_exists($stalePath)) {
                continue;
            }

            unlink($stalePath);
        }

        $this->streamCommand->stream([
            'scp',
            $backup->sourceFor($mapping->sourceFile),
            $localGzipPath,
        ]);

        // Decompress as its own step, rather than piping into the import,
        // so a corrupt dump stops the sync instead of importing part of it
        $this->streamCommand->stream(['gunzip', $localGzipPath]);

        if (! file_exists($localDumpPath)) {
            throw new RuntimeException(
                'Dump file was not downloaded and decompressed to '
                . $localDumpPath,
            );
        }

        $this->output->writeln(
            '<fg=cyan>Resetting '
            . $mapping->targetDatabase
            . ' and importing dump…</>',
        );

        $this->resetDatabase($mapping->targetDatabase);

        $this->databaseUserProvisioner->ensureUser(
            mapping: $mapping,
            dbContainer: self::LOCAL_DB_CONTAINER,
            rootUser: self::DB_ROOT_USER,
            rootPassword: self::DB_ROOT_PASSWORD,
        );

        $this->importDump(
            mapping: $mapping,
            localDumpPath: $localDumpPath,
        );

        $this->output->writeln(
            '<fg=green>Imported ' . $mapping->targetDatabase . '.</>',
        );
    }

    private function resetDatabase(string $targetDatabase): void
    {
        $sql = implode(' ', [
            'DROP DATABASE IF EXISTS `' . $targetDatabase . '`;',
            'CREATE DATABASE `' . $targetDatabase
                . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;',
        ]);

        $this->streamCommand->stream([
            'docker',
            'exec',
            self::LOCAL_DB_CONTAINER,
            'mariadb',
            '-u' . self::DB_ROOT_USER,
            '-p' . self::DB_ROOT_PASSWORD,
            '-e',
            $sql,
        ]);
    }

    private function importDump(
        DatabaseDumpMapping $mapping,
        string $localDumpPath,
    ): void {
        // Pipe the dump file into `docker exec -i mariadb` via the shell
        // so MariaDB reads the script from stdin in the container.
        $command = implode(' ', [
            'docker exec -i',
            self::LOCAL_DB_CONTAINER,
            'mariadb',
            '-u' . self::DB_ROOT_USER,
            '-p' . self::DB_ROOT_PASSWORD,
            $mapping->targetDatabase,
            '<',
            escapeshellarg($localDumpPath),
        ]);

        $this->streamCommand->stream($command);
    }
}
