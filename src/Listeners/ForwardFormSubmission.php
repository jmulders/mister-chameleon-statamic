<?php

namespace MisterChameleon\Statamic\Listeners;

use Illuminate\Support\Facades\Log;
use MisterChameleon\Statamic\Support\Consent;
use MisterChameleon\Statamic\Support\PlatformClient;
use MisterChameleon\Statamic\Support\SiteForm;
use MisterChameleon\Statamic\Support\VisitorContext;
use Statamic\Events\FormSubmitted;

/**
 * A Statamic form was sent on this site. Pass the address, a name and a company
 * on to the platform, so the visitor is a known lead from the next page on and
 * flows that start on a form run, as with a form of Mister Chameleon itself.
 *
 * Only with the server key, for a visitor with the `mc_vid` cookie (set after a
 * yes to personalisation, by this add-on or by the browser script), and never
 * after a no in the cookie banner. The platform checks consent once more. Sent
 * after the response, so nobody waits. Never stops the form: this listener
 * returns nothing, and a FormSubmitted listener only stops one with false.
 */
class ForwardFormSubmission
{
    public function handle(FormSubmitted $event): void
    {
        try {
            if (! config('mister_chameleon.tenant_key') || ! config('mister_chameleon.server_key')) {
                return;
            }
            $request = request();
            $consent = Consent::of($request);
            if (($consent['personalization'] ?? null) === false) {
                return;
            }

            $submission = $event->submission;
            $form = $submission->form();
            $values = $submission->data()->all();
            $types = [];
            foreach ($form->blueprint()->fields()->all() as $handle => $field) {
                $types[strtolower((string) $handle)] = $field->get('input_type') === 'email' ? 'email' : (string) $field->type();
            }

            $payload = SiteForm::payload(
                $values,
                $types,
                (string) $form->handle(),
                (string) $request->headers->get('referer', ''),
                VisitorContext::cookieId($request),
                $consent,
            );
            if ($payload === null) {
                return;
            }

            app()->terminating(fn () => app(PlatformClient::class)->submitForm($payload));
        } catch (\Throwable $e) {
            // The form goes on. No details: they could hold an address.
            Log::debug('[mister-chameleon] form not passed on');
        }
    }
}
