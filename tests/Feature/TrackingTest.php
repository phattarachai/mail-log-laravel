<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Phattarachai\MailLogLaravel\Models\MailLog;
use Phattarachai\MailLogLaravel\Support\MailTracker;

beforeEach(function (): void {
    config()->set('mail.default', 'array');
    config()->set('mail.mailers.array', ['transport' => 'array']);
    config()->set('mail.from', ['address' => 'app@example.com', 'name' => 'App']);
});

function enableTracking(): void
{
    config()->set('mail-log.tracking.enabled', true);
    Route::group([], __DIR__.'/../../routes/tracking.php');
    app('router')->getRoutes()->refreshNameLookups();
}

function sentHtml(): string
{
    return (string) app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();
}

function sendTrackedMail(string $html = '<html><body><a href="https://shop.example.com/setup?a=1&amp;b=2">Set up</a> <a href="mailto:help@example.com">Mail us</a> <a data-mail-log-untracked href="https://example.com/raw">Raw</a></body></html>'): MailLog
{
    Mail::html($html, fn ($message) => $message->to('owner@example.com')->subject('Tracked'));

    return MailLog::query()->latest('id')->firstOrFail();
}

it('sends the mail untouched while tracking is off', function (): void {
    $send = sendTrackedMail();

    expect($send->tracking_token)->toBeNull()
        ->and(sentHtml())->not->toContain('mail-log/t/');
});

it('adds an open pixel and routes web links through a signed redirect', function (): void {
    enableTracking();

    $send = sendTrackedMail();
    $html = sentHtml();

    expect($send->tracking_token)->toMatch('/^[a-f0-9]{32}$/')
        ->and($html)->toContain("/mail-log/t/{$send->tracking_token}/open.gif")
        ->and($html)->toContain("/mail-log/t/{$send->tracking_token}/click?u=")
        ->and($html)->toContain('href="mailto:help@example.com"')
        ->and($html)->toContain('href="https://example.com/raw"')
        ->and($send->group->html_body)->not->toContain('mail-log/t/');

    preg_match('/href="([^"]*\/click\?[^"]*)"/', $html, $link);

    $this->get(html_entity_decode($link[1]))->assertRedirect('https://shop.example.com/setup?a=1&b=2');
});

it('counts opens and clicks, and a click counts as an open', function (): void {
    enableTracking();

    $send = sendTrackedMail();
    $target = 'https://shop.example.com/setup?a=1&b=2';
    $signature = MailTracker::signature($send->tracking_token, $target);

    $this->get(route('mail-log.track.click', ['token' => $send->tracking_token, 'u' => $target, 's' => $signature]))
        ->assertRedirect($target);
    $this->get(route('mail-log.track.open', ['token' => $send->tracking_token]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/gif');

    $send->refresh();

    expect($send->clicks_count)->toBe(1)
        ->and($send->last_clicked_url)->toBe($target)
        ->and($send->first_clicked_at)->not->toBeNull()
        ->and($send->opens_count)->toBe(2)
        ->and($send->first_opened_at)->not->toBeNull();
});

it('refuses a click link whose target was not in the mail', function (): void {
    enableTracking();

    $send = sendTrackedMail();
    $signature = MailTracker::signature($send->tracking_token, 'https://shop.example.com/setup?a=1&b=2');

    $this->get(route('mail-log.track.click', ['token' => $send->tracking_token, 'u' => 'https://evil.example.com', 's' => $signature]))
        ->assertNotFound();
    $this->get(route('mail-log.track.click', ['token' => $send->tracking_token, 'u' => 'javascript:alert(1)', 's' => MailTracker::signature($send->tracking_token, 'javascript:alert(1)')]))
        ->assertNotFound();

    expect($send->refresh()->clicks_count)->toBe(0);
});

it('serves the pixel for an unknown token without counting anything', function (): void {
    enableTracking();

    $this->get(route('mail-log.track.open', ['token' => str_repeat('a', 32)]))->assertOk();

    expect(MailLog::query()->sum('opens_count'))->toBe(0);
});

it('builds tracking links on the configured host', function (): void {
    config()->set('mail-log.tracking.url', 'https://mail.example.com/');
    enableTracking();

    $send = sendTrackedMail();

    expect(sentHtml())->toContain("https://mail.example.com/mail-log/t/{$send->tracking_token}/open.gif");
});

it('shows opens and clicks on the group page', function (): void {
    enableTracking();
    Phattarachai\MailLogLaravel\MailLog::auth(fn (): bool => true);

    $send = sendTrackedMail();
    $send->recordClick('https://shop.example.com/setup');

    $this->get(route('mail-log.show', $send->group_id))
        ->assertOk()
        ->assertSee('Opened')
        ->assertSee('1 click');
});

it('leaves a send untracked when it asks to, and never sends the header out', function (): void {
    enableTracking();

    Mail::html('<html><body><a href="https://shop.example.com/reset?token=abc">Reset</a></body></html>', function ($message): void {
        $message->to('owner@example.com')->subject('Reset');
        $message->getHeaders()->addTextHeader('X-Mail-Log-Untracked', '1');
    });

    $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect(MailLog::query()->sole()->tracking_token)->toBeNull()
        ->and($sent->getHtmlBody())->toContain('href="https://shop.example.com/reset?token=abc"')
        ->and($sent->getHeaders()->has('X-Mail-Log-Untracked'))->toBeFalse();
});
