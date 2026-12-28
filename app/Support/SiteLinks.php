<?php

namespace App\Support;

use App\Models\Setting;

class SiteLinks
{
    public const DISCORD = 'https://discord.com/channels/1574875809603133562';

    /**
     * @var array<string, string>
     */
    public const SOCIAL = [
        'social_instagram' => 'Instagram',
        'social_facebook' => 'Facebook',
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [
            'social_instagram',
            'social_facebook',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $rules = [];

        foreach (array_keys(self::SOCIAL) as $key) {
            $rules[$key] = ['nullable', 'string', 'max:255', 'url:http,https'];
        }


        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $messages = [];

        foreach (self::SOCIAL as $key => $label) {
            $messages[$key.'.url'] = $label.' трябва да е пълна връзка с https://.';
            $messages[$key.'.max'] = 'Връзката е твърде дълга.';
        }


        return $messages;
    }

    /**
     * @return list<array{id: string, label: string, url: ?string}>
     */
    public static function social(): array
    {
        $rows = [];

        foreach (self::SOCIAL as $key => $label) {
            $rows[] = [
                'id' => substr($key, strlen('social_')),
                'label' => $label,
                'url' => self::httpUrl(Setting::get($key)),
            ];
        }

        $rows[] = [
            'id' => 'discord',
            'label' => 'Discord',
            'url' => self::DISCORD,
        ];

        return $rows;
    }

    public static function raw(string $key): string
    {
        return Setting::get($key) ?? '';
    }

    private static function httpUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $value;
    }
}
