<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\Resend\OutboundMail;
use App\Support\LeadPhoto;
use App\Support\MailHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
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
        $fields = $this->fields($request);
        $image = $this->newImage($request);
        $lead = Lead::query()->create($fields);
        $this->useImage($lead, $image);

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
        $fields = $this->fields($request, $lead);
        $image = $this->newImage($request);
        $lead->fill($fields)->save();

        if ($request->boolean('remove_image')) {
            LeadPhoto::delete($lead->image_path);
            $lead->forceFill(['image_path' => null])->save();
        }

        $this->useImage($lead, $image);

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
            'to' => ['array'],
            'to.*' => ['integer', 'distinct', 'exists:leads,id'],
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

        $toIds = array_map('intval', $data['to'] ?? []);
        $ccIds = array_map('intval', $data['cc'] ?? []);
        $bccIds = array_map('intval', $data['bcc'] ?? []);
        $chosen = [...$toIds, ...$ccIds, ...$bccIds];

        if ($chosen === []) {
            return back()->withInput()->withErrors(['to' => 'Избери поне един получател.']);
        }

        if (count($chosen) !== count(array_unique($chosen))) {
            return back()->withInput()->withErrors(['to' => 'Един човек може да е само на едно място: До, копие или скрито копие.']);
        }

        if (count($chosen) > 50) {
            return back()->withInput()->withErrors(['to' => 'Най-много 50 получатели наведнъж.']);
        }

        $html = MailHtml::clean($data['body']);

        if (MailHtml::isEmpty($html)) {
            return back()->withInput()->withErrors(['body' => 'Напиши текста на писмото.']);
        }

        $leads = Lead::query()->whereIn('id', $chosen)->get()->keyBy('id');
        $adminEmail = OutboundMail::replyAddress($request->user()?->email);
        $dropAdmin = fn (string $email) => strcasecmp($email, $adminEmail) !== 0;
        $to = $this->emails($leads, $toIds);
        $cc = array_values(array_filter($this->emails($leads, $ccIds), $dropAdmin));
        $bcc = array_values(array_filter($this->emails($leads, $bccIds), $dropAdmin));

        if ([...$to, ...$cc, ...$bcc] === []) {
            return back()->withInput()->withErrors(['to' => 'Избери поне един получател.']);
        }

        if ($to === []) {
            $to = [$adminEmail];
        }

        try {
            $mail->send(
                $to,
                $cc,
                $bcc,
                trim($data['subject']),
                view('mail.lead', ['body' => $html])->render(),
                trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                $adminEmail,
            );
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage() === 'missing-key'
                ? 'Изпращането още не е включено на сървъра.'
                : 'Писмото не тръгна. Провери домейна и опитай отново.';

            return back()->withInput()->withErrors(['body' => $message]);
        } catch (Throwable) {
            return back()->withInput()->withErrors(['body' => 'Писмото не тръгна. Провери домейна и опитай отново.']);
        }

        $count = ($toIds === [] ? 0 : count($to)) + count($cc) + count($bcc);

        return redirect()
            ->route('admin.leads')
            ->with('status', 'Писмото е изпратено до '.$count.' '.($count === 1 ? 'човек' : 'души').'.');
    }

    /**
     * @param  Collection<int, Lead>  $leads
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function emails($leads, array $ids): array
    {
        $emails = [];

        foreach ($ids as $id) {
            $lead = $leads->get($id);

            if ($lead) {
                $emails[] = $lead->email;
            }
        }

        sort($emails);

        return $emails;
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
            'image' => ['bail', 'nullable', 'image', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
        ], [
            'name.required' => 'Името е задължително.',
            'email.required' => 'Имейлът е задължителен.',
            'email.email' => 'Имейлът не е валиден.',
            'email.unique' => 'Този имейл вече е в списъка.',
            'image.image' => 'Снимката не е валидна.',
            'image.max' => 'Снимката е над 5 MB.',
            'image.dimensions' => 'Снимката е твърде голяма.',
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

    /** The photo is read before the lead is saved, so a broken file leaves nothing half done. */
    private function newImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        try {
            return LeadPhoto::store($request->file('image'));
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['image' => 'Снимката не може да се прочете. Опитай с друга.']);
        }
    }

    private function useImage(Lead $lead, ?string $path): void
    {
        if ($path === null) {
            return;
        }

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
