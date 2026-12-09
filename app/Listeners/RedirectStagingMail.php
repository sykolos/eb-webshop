<?php

namespace App\Listeners;

use App\Support\LogMask;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;

class RedirectStagingMail
{
    public function handle(MessageSending $event)
    {
        if (!config('staging.enabled')) {
            return;
        }

        $original = array_map(
            fn ($address) => LogMask::email($address->getAddress()),
            array_merge($event->message->getTo(), $event->message->getCc(), $event->message->getBcc())
        );
        $subject = mb_substr((string) $event->message->getSubject(), 0, 150);

        $recipient = (string) config('staging.mail_to');
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Staging mail dropped: STAGING_MAIL_TO is not a valid address.', [
                'subject' => $subject,
                'original_recipients' => $original,
            ]);

            // Fail closed for every Laravel mailer, including named/queued mailers.
            return false;
        }

        $event->message->to($recipient);
        $event->message->cc();
        $event->message->bcc();

        Log::info('Staging mail redirected.', [
            'subject' => $subject,
            'original_recipients' => $original,
            'redirected_to' => LogMask::email($recipient),
        ]);
    }
}
