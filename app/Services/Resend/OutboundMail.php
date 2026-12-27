<?php

namespace App\Services\Resend;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OutboundMail
{
    /**
     * A real inbox for answers. Admin logins use made-up @admins.kostaa addresses that receive nothing.
     */
    public static function replyAddress(?string $adminEmail): string
    {
        $adminEmail = trim((string) $adminEmail);

        if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && ! str_ends_with(strtolower($adminEmail), '.kostaa')) {
            return $adminEmail;
        }

        $configured = trim((string) config('services.resend.reply_to'));

        if ($configured !== '') {
            return $configured;
        }

        $from = (string) config('services.resend.from');

        return preg_match('/<([^<>]+)>/', $from, $match) === 1 ? trim($match[1]) : trim($from);
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    public function send(array $to, array $cc, array $bcc, string $subject, string $html, string $text, ?string $replyTo = null): void
    {
        $key = config('services.resend.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('missing-key');
        }

        $from = config('services.resend.from');

        if (! is_string($from) || $from === '') {
            throw new RuntimeException('missing-from');
        }

        $to = array_values(array_filter($to, fn (string $email) => $email !== ''));

        if ($to === []) {
            throw new RuntimeException('missing-to');
        }

        $payload = [
            'from' => $from,
            'to' => $to,
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];

        if ($cc !== []) {
            $payload['cc'] = array_values($cc);
        }

        if ($bcc !== []) {
            $payload['bcc'] = array_values($bcc);
        }

        if (is_string($replyTo) && $replyTo !== '') {
            $payload['reply_to'] = $replyTo;
        }

        $response = Http::withToken($key)
            ->acceptJson()
            ->timeout(20)
            ->post('https://api.resend.com/emails', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('refused');
        }
    }
}
