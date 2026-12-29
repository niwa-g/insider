<?php

namespace App\Domains\Crm\Services;

use App\Domains\Crm\Models\Client;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Identity\Models\Organization;

class GreetingPagePresenter
{
    public function __construct(private GreetingYearStory $yearStory) {}

    /**
     * @return array<string, mixed>
     */
    public function present(
        ClientGreeting $greeting,
        bool $preview = false,
        bool $revealed = false,
        bool $showPersonalMessage = true,
    ): array {
        $client = Client::withoutGlobalScopes()->find($greeting->client_id);
        $organization = Organization::query()->find($greeting->organization_id);

        $closedReason = null;
        if (! $preview) {
            if ($greeting->statusValue() === 'disabled') {
                $closedReason = 'disabled';
            } elseif ($greeting->isExpired()) {
                $closedReason = 'expired';
            } elseif ($greeting->statusValue() !== 'published') {
                $closedReason = 'unavailable';
            }
        }

        $yearStory = ($greeting->show_year_together && $client)
            ? $this->yearStory->for($client, $greeting->year)
            : null;

        $recipient = $client ? $this->yearStory->displayName($client) : null;

        return [
            'preview' => $preview,
            'revealed' => $preview ? true : $revealed,
            'closedReason' => $closedReason,
            'token' => $preview ? null : $greeting->token,
            'greeting' => [
                'occasion' => $greeting->occasionValue(),
                'year' => $greeting->year,
                'headline' => $greeting->headline,
                'recipient' => $recipient,
                'company' => $client?->company_name,
                'personal_message' => $showPersonalMessage ? $greeting->personal_message : null,
                'signature' => $greeting->signature,
                'hide_message_after_open' => $greeting->hide_message_after_open,
            ],
            'yearStory' => $yearStory,
            'brand' => [
                'name' => $organization?->name,
                'tagline' => $organization?->tagline,
                'logo_url' => asset('brand/logo-block.png'),
                'primary_color' => $organization?->primary_color ?: '#1a5cff',
                'website' => $organization?->website,
            ],
        ];
    }
}
