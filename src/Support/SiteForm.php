<?php

namespace MisterChameleon\Statamic\Support;

/**
 * What of a submitted Statamic form goes to the platform: the address, a name
 * and a company, with the form's title (its handle when it has none) and the
 * page path. Nothing else.
 *
 * Pure, so it is easy to check: no request, no config.
 */
class SiteForm
{
    /**
     * The body for POST /api/v1/form, or null without a visitor or an address.
     *
     * @param  array<string,mixed>  $values  handle => value
     * @param  array<string,string>  $types  handle => field type ('email' for an email field)
     * @param  array<string,mixed>|null  $consent  what Consent::of() says
     * @param  array<string,string>  $labels  handle => the label shown on the form
     */
    public static function payload(array $values, array $types, string $form, string $url, ?string $visitor, ?array $consent, array $labels = []): ?array
    {
        if ($visitor === null) {
            return null;
        }
        $found = self::extract($values, $types, $labels);
        if ($found['email'] === '') {
            return null;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);

        return array_filter([
            'visitorId' => $visitor,
            'form' => trim($form) !== '' ? mb_substr(trim($form), 0, 80) : 'site_form',
            'path' => $path !== '' ? $path : '/',
            'email' => $found['email'],
            'name' => $found['name'],
            'company' => $found['company'],
        ], fn ($v) => $v !== '') + ['consent' => $consent];
    }

    /**
     * The name of the form as the platform gets it: the title, as the WordPress
     * plugin sends it, so a flow that filters on the form's name works the same
     * on both. The handle when there is no title.
     */
    public static function formName(string $title, string $handle): string
    {
        return trim($title) !== '' ? trim($title) : trim($handle);
    }

    /**
     * The address, a name and a company. A field of type email wins over a handle
     * or label that says email, which wins over any value that is an address.
     * Handles and labels in English and Dutch.
     *
     * @param  array<string,string>  $types  handle => field type
     * @param  array<string,string>  $labels  handle => the label shown on the form
     * @return array{email:string,name:string,company:string}
     */
    public static function extract(array $values, array $types = [], array $labels = []): array
    {
        $typed = $email = $any = $name = $first = $last = $company = '';
        $labels = array_change_key_case($labels, CASE_LOWER);
        foreach ($values as $handle => $value) {
            $handle = strtolower((string) $handle);
            // The handle and the label, both matched: "your_name" or "Je naam".
            $label = strtolower(trim((string) ($labels[$handle] ?? '')));
            $label = (string) preg_replace('/[\s*:]+$/', '', $label);
            $names = $label !== '' && $label !== $handle ? [$handle, $label] : [$handle];
            $value = is_array($value) ? implode(' ', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : '');
            $value = trim((string) preg_replace('/\s+/', ' ', $value));
            if ($value === '') {
                continue;
            }
            $isEmail = (bool) filter_var($value, FILTER_VALIDATE_EMAIL);
            if ($isEmail) {
                if ($typed === '' && ($types[$handle] ?? '') === 'email') {
                    $typed = $value;
                } elseif ($email === '' && self::matches('/e-?mail/', $names)) {
                    $email = $value;
                } elseif ($any === '') {
                    $any = $value;
                }
            } elseif ($first === '' && self::matches('/first.?name|voornaam/', $names)) {
                $first = $value;
            } elseif ($last === '' && self::matches('/last.?name|achternaam|surname/', $names)) {
                $last = $value;
            } elseif ($name === '' && self::matches('/^((your|je|uw)[\s_-]*)?(name|naam)$|full.?name|volledige.?naam/', $names)) {
                $name = $value;
            } elseif ($company === '' && self::matches('/company|bedrijf|organi[sz]ation|organisatie|firma/', $names)) {
                $company = $value;
            }
        }

        return [
            'email' => strtolower($typed !== '' ? $typed : ($email !== '' ? $email : $any)),
            'name' => mb_substr($name !== '' ? $name : trim("$first $last"), 0, 120),
            'company' => mb_substr($company, 0, 120),
        ];
    }

    /** Whether the pattern matches one of the names (handle, label). */
    private static function matches(string $pattern, array $names): bool
    {
        foreach ($names as $n) {
            if (preg_match($pattern, $n)) {
                return true;
            }
        }

        return false;
    }
}
