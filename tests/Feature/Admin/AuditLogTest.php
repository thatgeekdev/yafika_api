<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('records who did what, to which record, with before and after', function () {
    $actor = User::factory()->create();
    $target = User::factory()->create();

    $log = app(AuditLogger::class)->record('user.suspended', $target, ['status' => 'active'], ['status' => 'suspended'], $actor);

    expect($log->actor_id)->toBe($actor->id)
        ->and($log->action)->toBe('user.suspended')
        ->and($log->subject_type)->toBe($target->getMorphClass())
        ->and($log->subject_id)->toBe($target->id)
        ->and($log->before)->toBe(['status' => 'active'])
        ->and($log->after)->toBe(['status' => 'suspended'])
        ->and($log->created_at)->not->toBeNull();
});

it('never stores secrets or document paths in the before and after', function () {
    $log = app(AuditLogger::class)->record('x.changed', null, [
        'password' => 'segredo',
        'document_path' => 'courier-documents/1/a.jpg',
        'name' => 'Maria',
    ], ['token' => 'abc', 'face_path' => 'p', 'name' => 'Maria J.']);

    expect($log->before)->toBe(['name' => 'Maria'])
        ->and($log->after)->toBe(['name' => 'Maria J.']);
});

it('refuses to change or delete a record, in code and in the database', function () {
    $log = app(AuditLogger::class)->record('x.done');

    expect(fn () => $log->update(['action' => 'x.other']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);

    // Mesmo saltando o modelo, a base de dados recusa.
    // (Cada tentativa corre num savepoint para não abortar a transacção do teste.)
    expect(fn () => DB::transaction(fn () => DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'x.other'])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('audit_logs')->where('id', $log->id)->delete()))
        ->toThrow(QueryException::class);

    expect(AuditLog::query()->find($log->id)?->action)->toBe('x.done');
});
