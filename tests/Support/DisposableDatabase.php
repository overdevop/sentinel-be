<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use Symfony\Component\Process\Process;

/** Base SQLite temporal que hace de base externa. Nunca apunta a una base existente. */
final class DisposableDatabase
{
    public readonly string $directory;

    public readonly string $path;

    public function __construct()
    {
        $this->directory = sys_get_temp_dir().'/sentinel-'.bin2hex(random_bytes(8));
        $this->path = $this->directory.'/externa.sqlite';
        mkdir($this->directory, 0700);

        $database = $this->connect();
        $database->exec('create table datos (valor text)');
        $database->exec("insert into datos values ('conservar')");
        // Con esta tabla, migrate:fresh borra todo lo que encuentra.
        $database->exec('create table migrations (id integer primary key, migration text, batch integer)');
    }

    public function __destruct()
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        rmdir($this->directory);
    }

    /**
     * Ejecuta la prueba destructiva en otro proceso.
     *
     * @param  array<string, string>  $environment
     */
    public function runProbe(string $runner, array $environment): Process
    {
        $process = Process::fromShellCommandline(
            escapeshellarg(PHP_BINARY)." {$runner} tests/Support/RefreshDatabaseProbe.php",
            dirname(__DIR__, 2),
            $environment,
            timeout: 60,
        );
        $process->run();

        return $process;
    }

    public function isUntouched(): bool
    {
        return $this->column("select name from sqlite_master where type = 'table' order by name") === ['datos', 'migrations']
            && $this->column('select valor from datos') === ['conservar'];
    }

    /** @return array<mixed> */
    private function column(string $sql): array
    {
        $statement = $this->connect()->query($sql);

        return $statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    private function connect(): PDO
    {
        return new PDO('sqlite:'.$this->path);
    }
}
