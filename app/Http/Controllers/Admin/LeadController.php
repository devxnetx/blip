<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\Resend\OutboundMail;
use App\Support\LeadPhoto;
use App\Support\MailHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class LeadController extends Controller
{
    public function index(): View
    {
        return view('admin.leads.index', [
            'leads' => Lead::query()->orderBy('name')->paginate(40),
        ]);
    }

    public function create(): View
    {
        return view('admin.leads.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $lead = Lead::query()->create($this->fields($request));
        $this->storeImage($request, $lead);

        return redirect()
            ->route('admin.leads')
            ->with('status', 'Лийдът е добавен.');
    }

    public function edit(Lead $lead): View
    {
        return view('admin.leads.edit', [
            'lead' => $lead,
        ]);
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $lead->fill($this->fields($request, $lead))->save();

        if ($request->boolean('remove_image')) {
            LeadPhoto::delete($lead->image_path);
            $lead->forceFill(['image_path' => null])->save();
        }

        $this->storeImage($request, $lead);

        return redirect()
            ->route('admin.leads')
            ->with('status', 'Лийдът е запазен.');
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        LeadPhoto::delete($lead->image_path);
        $lead->delete();

        return redirect()
            ->route('admin.leads')
            ->with('status', 'Лийдът е изтрит.');
    }

    public function compose(): View
    {
        return view('admin.leads.send', [
            'leads' => Lead::query()->orderBy('name')->get(),
        ]);
    }

    public function send(Request $request, OutboundMail $mail): RedirectResponse
    {
        $data = $request->validate([
            'cc' => ['array'],
            'cc.*' => ['integer', 'distinct', 'exists:leads,id'],
            'bcc' => ['array'],
            'bcc.*' => ['integer', 'distinct', 'exists:leads,id'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:30000'],
        ], [
            'subject.required' => 'Напиши тема.',
            'body.required' => 'Напиши текста на писмото.',
        ]);

        $ccIds = array_map('intval', $data['cc'] ?? []);
        $bccIds = array_map('intval', $data['bcc'] ?? []);

        if ($ccIds === [] && $bccIds === []) {
            return back()->withInput()->withErrors(['cc' => 'Избери поне един човек в CC или BCC.']);
        }

        if (array_intersect($ccIds, $bccIds) !== []) {
            return back()->withInput()->withErrors(['cc' => 'Един човек не може да е едновременно в CC и BCC.']);
        }

        if (count($ccIds) + count($bccIds) > 50) {
            return back()->withInput()->withErrors(['cc' => 'Най-много 50 получатели наведнъж.']);
        }

        $html = MailHtml::clean($data['body']);

        if (MailHtml::isEmpty($html)) {
            return back()->withInput()->withErrors(['body' => 'Напиши текста на писмото.']);
        }

        $leads = Lead::query()->whereIn('id', [...$ccIds, ...$bccIds])->get()->keyBy('id');
        $cc = $leads->only($ccIds)->pluck('email')->values()->all();
        $bcc = $leads->only($bccIds)->pluck('email')->values()->all();
        $admin = $request->user();
        $to = (string) $admin?->email;
        $cc = array_values(array_filter($cc, fn (string $email) => strcasecmp($email, $to) !== 0));
        $bcc = array_values(array_filter($bcc, fn (string $email) => strcasecmp($email, $to) !== 0));
        sort($cc);
        sort($bcc);

        if ($cc === [] && $bcc === []) {
            return back()->withInput()->withErrors(['cc' => 'Избери поне един човек в CC или BCC.']);
        }

        try {
            $mail->send(
                $to,
                $cc,
                $bcc,
                trim($data['subject']),
                view('mail.lead', ['body' => $html])->render(),
                trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                $to,
            );
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage() === 'missing-key'
                ? 'Изпращането още не е включено на сървъра.'
                : 'Писмото не тръгна. Провери домейна и опитай отново.';

            return back()->withInput()->withErrors(['body' => $message]);
        } catch (Throwable) {
            return back()->withInput()->withErrors(['body' => 'Писмото не тръгна. Провери домейна и опитай отново.']);
        }

        $count = count($cc) + count($bcc);

        return redirect()
            ->route('admin.leads')
            ->with('status', 'Писмото е изпратено до '.$count.' '.($count === 1 ? 'човек' : 'души').'.');
    }

    /**
     * @return array{name: string, email: string, phone: ?string, website: ?string, socials: ?string, info: ?string}
     */
    private function fields(Request $request, ?Lead $lead = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:leads,email'.($lead ? ','.$lead->id : '')],
            'phone' => ['nullable', 'string', 'max:200'],
            'website' => ['nullable', 'string', 'max:255'],
            'socials' => ['nullable', 'string', 'max:2000'],
            'info' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:5120'],
        ], [
            'name.required' => 'Името е задължително.',
            'email.required' => 'Имейлът е задължителен.',
            'email.email' => 'Имейлът не е валиден.',
            'email.unique' => 'Този имейл вече е в списъка.',
            'image.image' => 'Снимката не е валидна.',
            'image.max' => 'Снимката е над 5 MB.',
        ]);

        return [
            'name' => trim($data['name']),
            'email' => trim($data['email']),
            'phone' => $this->blank($data['phone'] ?? null),
            'website' => $this->blank($data['website'] ?? null),
            'socials' => $this->blank($data['socials'] ?? null),
            'info' => $this->blank($data['info'] ?? null),
        ];
    }

    private function storeImage(Request $request, Lead $lead): void
    {
        if (! $request->hasFile('image')) {
            return;
        }

        $path = LeadPhoto::store($request->file('image'));
        LeadPhoto::delete($lead->image_path);
        $lead->forceFill(['image_path' => $path])->save();
    }

    private function blank(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
