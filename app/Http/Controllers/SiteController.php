<?php

namespace App\Http\Controllers;

use App\Models\ChangelogEntry;
use App\Models\ContactMessage;
use App\Support\BrandKit;
use App\Support\ContactCheck;
use App\Support\LinkPreview;
use App\Support\PartnerEvents;
use App\Support\PinPage;
use App\Support\SiteLinks;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function changelog(): View
    {
        return view('changelog', [
            'entries' => ChangelogEntry::query()
                ->whereNotNull('published_at')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->get(),
            'preview' => $this->preview(
                'Changelog — Kostaa',
                'Какво се промени в Kostaa.',
                '/changelog',
            ),
        ]);
    }

    public function how(): View
    {
        return view('how', [
            'soon' => PinPage::soonest(PinPage::directory(), 4),
            'preview' => $this->preview(
                'Как работи — Kostaa',
                'Как да намериш какво се случва в града ти, и как да оставиш бележка на картата.',
                '/how',
            ),
        ]);
    }

    public function contact(): View
    {
        return view('contact', [
            'social' => array_values(array_filter(SiteLinks::social(), fn (array $row): bool => $row['url'] !== null)),
            'reasons' => ContactMessage::REASONS,
            'check' => ContactCheck::current(),
            'preview' => $this->preview(
                'Контакт — Kostaa',
                'Пиши ни за събитие, за грешка на картата или за партньорство.',
                '/contact',
            ),
        ]);
    }

    public function storeContact(Request $request): RedirectResponse
    {
        if (trim((string) $request->input('company')) !== '') {
            return redirect()
                ->route('contact')
                ->with('status', 'Съобщението е изпратено. Ще ти отговорим на имейла.');
        }

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => trim((string) $request->input('email')),
            'message' => trim((string) $request->input('message')),
            'check' => trim((string) $request->input('check')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:160'],
            'reason' => ['required', 'string', Rule::in(array_keys(ContactMessage::REASONS))],
            'message' => ['required', 'string', 'max:2000'],
            'check' => ['required', 'string', 'max:8'],
            'check_token' => ['required', 'string', 'max:40'],
        ], [
            'name.required' => 'Напиши име.',
            'name.max' => 'Името може да е до 80 знака.',
            'email.required' => 'Напиши имейл.',
            'email.email' => 'Имейлът не изглежда верен.',
            'email.max' => 'Имейлът е твърде дълъг.',
            'reason.required' => 'Избери причина.',
            'reason.in' => 'Избери причина.',
            'message.required' => 'Напиши съобщение.',
            'message.max' => 'Съобщението може да е до 2000 знака.',
            'check.required' => 'Реши задачата.',
            'check_token.required' => 'Зареди страницата отново и реши задачата.',
        ]);

        if (! ContactCheck::passes($data['check_token'], $data['check'])) {
            return redirect()
                ->route('contact')
                ->withInput()
                ->withErrors(['check' => 'Отговорът не е верен.']);
        }

        ContactCheck::forget();

        ContactMessage::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'reason' => $data['reason'],
            'message' => $data['message'],
        ]);

        return redirect()
            ->route('contact')
            ->with('status', 'Съобщението е изпратено. Ще ти отговорим на имейла.');
    }

    public function api(): View
    {
        $sofia = collect(PartnerEvents::cities())->firstWhere('name', 'София');
        $event = [
            'id' => 481,
            'title' => 'Галена',
            'description' => 'Клубна вечер.',
            'type' => 'event',
            'city' => $sofia['slug'] ?? 'sofiia',
            'city_name' => 'София',
            'latitude' => 42.6977,
            'longitude' => 23.3219,
            'starts_at' => '2026-11-27T22:00:00+00:00',
            'ends_at' => '2026-11-28T01:00:00+00:00',
            'image_url' => null,
            'thumb_url' => null,
            'url' => url('/pins/'.($sofia['slug'] ?? 'sofiia').'/galena-481'),
            'updated_at' => '2026-11-20T05:00:00+00:00',
        ];

        return view('api', [
            'base' => url('/api/v1'),
            'exampleCity' => $sofia['slug'] ?? 'sofiia',
            'cities' => PartnerEvents::cities(),
            'types' => PartnerEvents::types(),
            'times' => PartnerEvents::times(),
            'citiesJson' => $this->json(['cities' => array_slice(PartnerEvents::cities(), 0, 1)]),
            'typesJson' => $this->json(['types' => array_slice(PartnerEvents::types(), 0, 2)]),
            'timesJson' => $this->json(['times' => array_slice(PartnerEvents::times(), 0, 1)]),
            'eventsJson' => $this->json([
                'data' => [$event],
                'page' => 1,
                'pages' => 1,
                'limit' => 50,
                'total' => 1,
                'next' => null,
            ]),
            'preview' => $this->preview(
                'API — Kostaa',
                'Събитията в България в JSON: по град, вид, ден, дума и място. Документация с примери.',
                '/api',
            ),
        ]);
    }

    public function karta(): View
    {
        return view('karta', [
            'groups' => PinPage::guide(),
            'preview' => $this->preview(
                'Карта — Kostaa',
                'Всички страници и градове в Kostaa.',
                '/sitemap',
            ),
        ]);
    }

    public function media(): View
    {
        return view('media', [
            'sections' => BrandKit::sections(),
            'preview' => $this->preview(
                'Медиа — Kostaa',
                'Иконата, логото и банерите на Kostaa за сваляне.',
                '/media',
            ),
        ]);
    }

    public function privacy(): View
    {
        return view('privacy', [
            'preview' => $this->preview(
                'Поверителност — Kostaa',
                'Какво пази Kostaa, когато пускаш пин, пишеш ни или отваряш картата.',
                '/privacy',
            ),
        ]);
    }

    public function terms(): View
    {
        return view('terms', [
            'preview' => $this->preview(
                'Условия за ползване — Kostaa',
                'Правилата за картата, пиновете и събитията в Kostaa.',
                '/terms',
            ),
        ]);
    }

    /**
     * @return array{title: string, description: string, image: string, image_type: string, url: string}
     */
    private function json(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }

    private function preview(string $title, string $description, string $path): array
    {
        return LinkPreview::page(
            $title,
            $description,
            rtrim(request()->getSchemeAndHttpHost(), '/').$path,
        );
    }
}
