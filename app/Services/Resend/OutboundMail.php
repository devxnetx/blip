<?php

namespace App\Services\Resend;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OutboundMail
{
    /**
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    public function send(string $to, array $cc, array $bcc, string $subject, string $html, string $text, ?string $replyTo = null): void
    {
        $key = config('services.resend.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('missing-key');
        }

        $from = config('services.resend.from');

        if (! is_string($from) || $from === '') {
            throw new RuntimeException('missing-from');
        }

        $payload = [
            'from' => $from,
            'to' => [$to],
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
