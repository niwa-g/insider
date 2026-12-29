<?php

namespace App\Http\Controllers\Crm;

use App\Domains\Crm\Actions\RecordGreetingOpen;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Crm\Services\GreetingPagePresenter;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PublicGreetingController extends Controller
{
    public function show(Request $request, string $token, GreetingPagePresenter $presenter): Response|HttpResponse
    {
        $greeting = $this->findByToken($token);

        if ($greeting->statusValue() === 'draft') {
            abort(404);
        }

        $revealed = (bool) $request->session()->get($this->revealKey($token), false);
        $showMessage = ! $greeting->shouldHidePersonalMessage()
            || (bool) $request->session()->get($this->messageKey($token), false);

        return Inertia::render('Public/Greeting', $presenter->present(
            $greeting,
            preview: false,
            revealed: $revealed,
            showPersonalMessage: $showMessage,
        ));
    }

    public function open(Request $request, string $token, RecordGreetingOpen $action): RedirectResponse
    {
        $greeting = $this->findByToken($token);

        abort_unless($greeting->isPubliclyOpen(), 404);

        $firstReveal = $greeting->first_opened_at === null;
        $action->handle($greeting);

        $request->session()->put($this->revealKey($token), true);

        if ($firstReveal || ! $greeting->hide_message_after_open) {
            $request->session()->flash($this->messageKey($token), true);
        }

        return redirect()->route('greetings.public.show', $token);
    }

    private function findByToken(string $token): ClientGreeting
    {
        return ClientGreeting::withoutGlobalScopes()
            ->where('token', $token)
            ->firstOrFail();
    }

    private function revealKey(string $token): string
    {
        return 'greeting.revealed.'.$token;
    }

    private function messageKey(string $token): string
    {
        return 'greeting.message.'.$token;
    }
}
