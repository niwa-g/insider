<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Crm\Models\ClientGreeting;

class RecordGreetingOpen
{
    public function handle(ClientGreeting $greeting): ClientGreeting
    {
        $greeting->open_count = $greeting->open_count + 1;
        $greeting->last_opened_at = now();
        $greeting->first_opened_at ??= now();

        if ($greeting->hide_message_after_open && $greeting->message_consumed_at === null) {
            $greeting->message_consumed_at = now();
        }

        $greeting->save();

        return $greeting;
    }
}
