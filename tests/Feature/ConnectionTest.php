<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Phattarachai\MailLogLaravel\Enums\MailLogStatus;
use Phattarachai\MailLogLaravel\Models\MailLog;
use Phattarachai\MailLogLaravel\Models\MailLogGroup;

beforeEach(function (): void {
    config()->set('database.connections.mail_log', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
    config()->set('mail-log.connection', 'mail_log');
    config()->set('mail.default', 'array');
    config()->set('mail.mailers.array', ['transport' => 'array']);
    config()->set('mail.from', ['address' => 'app@example.com', 'name' => 'App']);

    $this->artisan('migrate', ['--database' => 'mail_log', '--path' => realpath(__DIR__.'/../migrations'), '--realpath' => true])->assertSuccessful();
    $this->artisan('migrate', ['--database' => 'mail_log', '--path' => realpath(__DIR__.'/../../database/migrations'), '--realpath' => true])->assertSuccessful();
});

it('keeps the log on its own connection whatever the default connection is', function (): void {
    Mail::raw('Hello', fn ($message) => $message->to('a@example.com')->subject('Kept apart'));

    $event = MailLog::query()->sole();

    expect($event->getConnectionName())->toBe('mail_log')
        ->and($event->status)->toBe(MailLogStatus::Sent)
        ->and(MailLogGroup::query()->sole()->sent_count)->toBe(1)
        ->and(DB::connection('mail_log')->table('mail_logs')->count())->toBe(1)
        ->and(DB::connection('testing')->table('mail_logs')->count())->toBe(0);
});

it('runs its migrations on that connection', function (): void {
    expect(DB::connection('mail_log')->getSchemaBuilder()->hasTable('mail_log_groups'))->toBeTrue();
});
