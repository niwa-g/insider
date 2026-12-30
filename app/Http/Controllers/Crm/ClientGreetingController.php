<?php

namespace App\Http\Controllers\Crm;

use App\Domains\Crm\Actions\DeleteClientGreeting;
use App\Domains\Crm\Actions\DisableClientGreeting;
use App\Domains\Crm\Actions\PublishClientGreeting;
use App\Domains\Crm\Actions\UpsertClientGreeting;
use App\Domains\Crm\Enums\GreetingOccasion;
use App\Domains\Crm\Enums\GreetingStatus;
use App\Domains\Crm\Models\Client;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Crm\Models\Contact;
use App\Domains\Crm\Services\GreetingEngagement;
use App\Domains\Crm\Services\GreetingPagePresenter;
use App\Domains\Crm\Services\GreetingQrCode;
use App\Domains\Identity\Models\Organization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\UpsertClientGreetingRequest;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientGreetingController extends Controller
{
    public function index(Request $request, GreetingEngagement $engagement): Response
    {
        $this->authorize('viewAny', ClientGreeting::class);

        $greetings = ClientGreeting::query()
            ->with(['client:id,company_name', 'contact:id,name'])
            ->when($request->string('search')->toString(), function ($query, string $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('headline', 'ilike', "%{$search}%")
                        ->orWhereHas('client', fn ($client) => $client->where('company_name', 'ilike', "%{$search}%"));
                });
            })
            ->when($request->string('status')->toString(), fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Crm/Greetings/Index', [
            'greetings' => $greetings,
            'summary' => $engagement->summary(),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $request->string('status')->toString(),
            ],
            'statuses' => GreetingStatus::options(),
            'can' => [
                'create' => $request->user()?->can('greetings.create') ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', ClientGreeting::class);

        return Inertia::render('Crm/Greetings/Form', $this->formProps(
            $request,
            null,
            $request->string('client_id')->toString() ?: null,
        ));
    }

    public function store(UpsertClientGreetingRequest $request, UpsertClientGreeting $action): RedirectResponse
    {
        $data = $this->payload($request);
        $data['organization_id'] = $request->user()->organization_id;
        $data['created_by'] = $request->user()->id;
        $data['status'] = GreetingStatus::Draft->value;

        $greeting = $action->handle(null, $data);

        return redirect()
            ->route('greetings.show', $greeting)
            ->with('success', 'Greeting saved as draft.');
    }

    public function show(Request $request, ClientGreeting $greeting, GreetingQrCode $qrCode): Response
    {
        $this->authorize('view', $greeting);

        $greeting->load(['client:id,company_name', 'contact:id,name', 'creator:id,name']);

        return Inertia::render('Crm/Greetings/Show', [
            'greeting' => [
                ...$greeting->toArray(),
                'status' => $greeting->statusValue(),
                'occasion' => $greeting->occasionValue(),
                'public_url' => $greeting->publicUrl(),
                'expired' => $greeting->isExpired(),
                'qr_svg' => $qrCode->svg($greeting->publicUrl()),
            ],
            'can' => [
                'update' => $request->user()?->can('update', $greeting) ?? false,
                'delete' => $request->user()?->can('delete', $greeting) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, ClientGreeting $greeting): Response
    {
        $this->authorize('update', $greeting);

        return Inertia::render('Crm/Greetings/Form', $this->formProps($request, $greeting, $greeting->client_id));
    }

    public function update(UpsertClientGreetingRequest $request, ClientGreeting $greeting, UpsertClientGreeting $action): RedirectResponse
    {
        $action->handle($greeting, $this->payload($request));

        return redirect()
            ->route('greetings.show', $greeting)
            ->with('success', 'Greeting updated.');
    }

    public function destroy(ClientGreeting $greeting, DeleteClientGreeting $action): RedirectResponse
    {
        $this->authorize('delete', $greeting);
        $action->handle($greeting);

        return redirect()
            ->route('greetings.index')
            ->with('success', 'Greeting deleted.');
    }

    public function publish(ClientGreeting $greeting, PublishClientGreeting $action): RedirectResponse
    {
        $this->authorize('update', $greeting);
        $action->handle($greeting);

        return back()->with('success', 'Greeting published. Copy the link or QR to send.');
    }

    public function disable(ClientGreeting $greeting, DisableClientGreeting $action): RedirectResponse
    {
        $this->authorize('update', $greeting);
        $action->handle($greeting);

        return back()->with('success', 'Greeting disabled.');
    }

    public function preview(ClientGreeting $greeting, GreetingPagePresenter $presenter): Response
    {
        $this->authorize('view', $greeting);

        return Inertia::render('Public/Greeting', $presenter->present(
            $greeting,
            preview: true,
            revealed: true,
            showPersonalMessage: true,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request, ?ClientGreeting $greeting, ?string $clientId): array
    {
        $organization = Organization::query()->find($request->user()?->organization_id);
        $year = now()->month === 12 ? now()->year + 1 : now()->year;
        $client = $clientId ? Client::query()->find($clientId) : null;

        return [
            'greeting' => $greeting ? [
                'id' => $greeting->id,
                'client_id' => $greeting->client_id,
                'contact_id' => $greeting->contact_id,
                'occasion' => $greeting->occasionValue(),
                'year' => $greeting->year,
                'headline' => $greeting->headline,
                'personal_message' => $greeting->personal_message,
                'signature' => $greeting->signature,
                'expires_at' => $greeting->expiresOn(),
                'hide_message_after_open' => $greeting->hide_message_after_open,
                'show_year_together' => $greeting->show_year_together,
                'status' => $greeting->statusValue(),
            ] : null,
            'defaults' => [
                'client_id' => $clientId ?? '',
                'year' => $year,
                'headline' => 'A new year, with you',
                'personal_message' => $client
                    ? 'Thank you for trusting us with '.$client->company_name.'. Wishing you a bright, steady '.$year.'.'
                    : 'Thank you for trusting us with your digital world. Wishing you a bright, steady '.$year.'.',
                'signature' => $organization->name ?? '',
                'expires_at' => Carbon::create($year, 1, 31)->toDateString(),
                'hide_message_after_open' => false,
                'show_year_together' => true,
            ],
            'clients' => Client::query()->orderBy('company_name')->get(['id', 'company_name']),
            'contacts' => Contact::query()->orderBy('name')->get(['id', 'client_id', 'name']),
            'occasions' => GreetingOccasion::options(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(UpsertClientGreetingRequest $request): array
    {
        $data = $request->safe()->only([
            'client_id',
            'contact_id',
            'year',
            'headline',
            'personal_message',
            'signature',
            'hide_message_after_open',
            'show_year_together',
        ]);
        $data['occasion'] = GreetingOccasion::NewYear->value;

        if ($request->filled('expires_at')) {
            $timezone = Organization::query()->find($request->user()?->organization_id)?->timezone ?: 'UTC';
            $data['expires_at'] = Carbon::parse($request->string('expires_at')->toString(), $timezone)
                ->endOfDay()
                ->utc();
        } else {
            $data['expires_at'] = null;
        }

        return $data;
    }
}
