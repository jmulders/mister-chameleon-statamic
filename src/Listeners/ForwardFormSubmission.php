<?php

namespace MisterChameleon\Statamic\Listeners;

use Illuminate\Support\Facades\Log;
use MisterChameleon\Statamic\Support\Consent;
use MisterChameleon\Statamic\Support\PlatformClient;
use MisterChameleon\Statamic\Support\SiteForm;
use MisterChameleon\Statamic\Support\VisitorContext;
use Statamic\Events\SubmissionCreated;

/**
 * A Statamic form was sent on this site. Pass the address, a name and a company
 * on to the platform, so the visitor is a known lead from the next page on and
 * flows that start on a form run, as with a form of Mister Chameleon itself.
 *
 * Listens on SubmissionCreated, not FormSubmitted. FormSubmitted fires before
 * the submission is accepted: a later listener (a spam or captcha check) can
 * still reject it by returning false, and the forward would already be out.
 * SubmissionCreated fires only for an accepted submission: after it is saved,
 * or, for a form that does not store submissions, at the same point. A honeypot
 * hit never gets there (Statamic 5), or is marked as spam (Statamic 6 with
 * "mark as spam"), and a spam submission is skipped here. A form with more
 * pages fires it once, when the last page is sent.
 *
 * Only with the server key, for a visitor with the `mc_vid` cookie (set after a
 * yes to personalisation, by this add-on or by the browser script), and never
 * after a no in the cookie banner. The platform checks consent once more. Sent
 * after the response, so nobody waits. Never stops the form: any failure is
 * swallowed.
 */
class ForwardFormSubmission
{
    public function handle(SubmissionCreated $event): void
    {
        try {
            if (! config('mister_chameleon.tenant_key') || ! config('mister_chameleon.server_key')) {
                return;
            }
            $submission = $event->submission;
            if (self::isSpam($submission)) {
                return;
            }
            $request = request();
            $consent = Consent::of($request);
            if (($consent['personalization'] ?? null) === false) {
                return;
            }

            $form = $submission->form();
            $values = $submission->data()->all();
            $types = $labels = [];
            foreach ($form->blueprint()->fields()->all() as $handle => $field) {
                $key = strtolower((string) $handle);
                $types[$key] = $field->get('input_type') === 'email' ? 'email' : (string) $field->type();
                $labels[$key] = (string) $field->display();
            }

            $payload = SiteForm::payload(
                $values,
                $types,
                SiteForm::formName((string) $form->title(), (string) $form->handle()),
                (string) $request->headers->get('referer', ''),
                VisitorContext::cookieId($request),
                $consent,
                $labels,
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

    /** Statamic 6 marks spam on the submission (a honeypot or a spam listener); 5 has no such mark. */
    public static function isSpam(mixed $submission): bool
    {
        return is_object($submission) && method_exists($submission, 'isSpam') && $submission->isSpam() === true;
    }
}
