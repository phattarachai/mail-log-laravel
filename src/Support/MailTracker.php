<?php

declare(strict_types=1);

namespace Phattarachai\MailLogLaravel\Support;

use Phattarachai\MailLogLaravel\Models\MailLog;
use Symfony\Component\Mime\Email;

/**
 * see README.md — "Open and click tracking"
 */
final class MailTracker
{
    public static function enabled(): bool
    {
        return filter_var(config('mail-log.tracking.enabled', false), FILTER_VALIDATE_BOOL);
    }

    public function track(Email $message, MailLog $row): void
    {
        $html = $message->getHtmlBody();

        if (is_resource($html)) {
            $html = (string) stream_get_contents($html, offset: 0);
        }

        if (! is_string($html) || $html === '') {
            return;
        }

        $token = bin2hex(random_bytes(16));
        $row->forceFill(['tracking_token' => $token])->save();

        if (filter_var(config('mail-log.tracking.clicks', true), FILTER_VALIDATE_BOOL)) {
            $html = $this->rewriteLinks($html, $token);
        }

        if (filter_var(config('mail-log.tracking.opens', true), FILTER_VALIDATE_BOOL)) {
            $html = $this->addPixel($html, $token);
        }

        $message->html($html, $message->getHtmlCharset() ?? 'utf-8');
    }

    public static function signature(string $token, string $url): string
    {
        return substr(hash_hmac('sha256', $token.'|'.$url, (string) config('app.key')), 0, 32);
    }

    public static function url(string $route, array $parameters): string
    {
        $base = config('mail-log.tracking.url');

        if (is_string($base) && $base !== '') {
            return rtrim($base, '/').route($route, $parameters, absolute: false);
        }

        return route($route, $parameters);
    }

    private function rewriteLinks(string $html, string $token): string
    {
        $openUrl = self::url('mail-log.track.open', ['token' => $token]);
        $clickBase = self::url('mail-log.track.click', ['token' => $token]);

        return (string) preg_replace_callback(
            '/<a\b([^>]*?)\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\2([^>]*)>/i',
            function (array $match) use ($token, $clickBase, $openUrl): string {
                [$whole, $before, $quote, $href, $after] = $match;

                if (str_contains($before.$after, 'data-mail-log-untracked') || str_starts_with($href, $clickBase) || $href === $openUrl) {
                    return $whole;
                }

                $target = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
                $tracked = $clickBase.'?'.http_build_query(['u' => $target, 's' => self::signature($token, $target)]);

                return '<a'.$before.'href='.$quote.htmlspecialchars($tracked, ENT_QUOTES).$quote.$after.'>';
            },
            $html,
        );
    }

    private function addPixel(string $html, string $token): string
    {
        $pixel = '<img src="'.htmlspecialchars(self::url('mail-log.track.open', ['token' => $token]), ENT_QUOTES)
            .'" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;overflow:hidden">';

        $position = strripos($html, '</body>');

        return $position === false
            ? $html.$pixel
            : substr($html, 0, $position).$pixel.substr($html, $position);
    }
}
