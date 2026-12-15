<?php

namespace Tests\Concurrency;

use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Corre funções em processos filhos (pcntl_fork) ao mesmo tempo, contra a base de
 * dados real, para provar o comportamento sob concorrência. Cada filho abre a sua
 * própria ligação e espera por um instante comum para arrancarem juntos.
 *
 * Os dados ficam gravados de verdade (nada de transacção de teste), por isso
 * `cleanDatabase()` esvazia todas as tabelas no início e no fim.
 */
final class Parallel
{
    public static function available(): bool
    {
        return function_exists('pcntl_fork') && function_exists('posix_kill');
    }

    /**
     * @param  list<Closure(): mixed>  $jobs
     * @return list<array{ok: bool, value: mixed, error: ?string, class: ?string, code: ?string}>
     */
    public static function run(array $jobs): array
    {
        $start = microtime(true) + 0.6;
        $pids = [];
        $files = [];

        // Ninguém partilha a ligação do pai.
        DB::disconnect();

        foreach ($jobs as $index => $job) {
            $file = tempnam(sys_get_temp_dir(), 'par');
            $files[$index] = $file;

            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Não foi possível criar o processo filho.');
            }

            if ($pid === 0) {
                // Filho: liga-se de novo, espera pelo arranque comum, corre e escreve o resultado.
                DB::purge();
                while (microtime(true) < $start) {
                    usleep(200);
                }

                try {
                    $result = ['ok' => true, 'value' => $job(), 'error' => null, 'class' => null, 'code' => null];
                } catch (\Throwable $e) {
                    $result = [
                        'ok' => false, 'value' => null, 'error' => $e->getMessage(), 'class' => $e::class,
                        'code' => property_exists($e, 'errorCode') ? $e->errorCode : null,
                    ];
                }

                file_put_contents($file, serialize($result));
                // Sai sem correr os encerramentos do Pest nem fechar a ligação do pai.
                posix_kill(posix_getpid(), SIGKILL);
            }

            $pids[$index] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        DB::purge();

        $results = [];
        foreach ($files as $index => $file) {
            $raw = (string) file_get_contents($file);
            @unlink($file);
            $results[$index] = $raw === ''
                ? ['ok' => false, 'value' => null, 'error' => 'O processo filho não devolveu resultado.', 'class' => null, 'code' => null]
                : unserialize($raw, ['allowed_classes' => false]);
        }

        return $results;
    }

    /**
     * Esvazia todas as tabelas (menos as migrações) e reinicia as sequências.
     */
    public static function cleanDatabase(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        $tables = collect(DB::select("select tablename from pg_tables where schemaname = 'public' and tablename <> 'migrations'"))
            ->map(fn ($row) => '"'.$row->tablename.'"')
            ->implode(', ');

        // Algumas tabelas (auditoria, histórico) recusam alterações por trigger, até TRUNCATE.
        // Só na limpeza de testes, e só nesta transacção, desligam-se os triggers (precisa de superutilizador).
        DB::transaction(function () use ($tables): void {
            DB::statement('SET LOCAL session_replication_role = replica');
            DB::statement("TRUNCATE TABLE {$tables} RESTART IDENTITY CASCADE");
        });
    }
}
