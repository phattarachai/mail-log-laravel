<?php

declare(strict_types=1);

namespace Phattarachai\MailLogLaravel\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Phattarachai\MailLogLaravel\Models\MailLog;
use Phattarachai\MailLogLaravel\Support\MailTracker;

class TrackingController
{
    private const string PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function open(string $token): Response
    {
        $this->sendFor($token)?->recordOpen();

        return response((string) base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public function click(Request $request, string $token): RedirectResponse
    {
        $url = $request->query('u');
        $signature = $request->query('s');

        abort_unless(
            is_string($url) && is_string($signature) && preg_match('#^https?://#i', $url) === 1
                && hash_equals(MailTracker::signature($token, $url), $signature),
            404,
        );

        $this->sendFor($token)?->recordClick($url);

        return redirect()->away($url);
    }

    private function sendFor(string $token): ?MailLog
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            return null;
        }

        return MailLog::query()->where('tracking_token', $token)->first();
    }
}
