<?php

namespace MisterChameleon\Statamic\Support;

/**
 * What of a submitted Statamic form goes to the platform: the address, a name
 * and a company, with the form's handle and the page path. Nothing else.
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
     */
    public static function payload(array $values, array $types, string $form, string $url, ?string $visitor, ?array $consent): ?array
    {
        if ($visitor === null) {
            return null;
        }
        $found = self::extract($values, $types);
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
     * The address, a name and a company. An email field wins over a handle that
     * says so, which wins over any value that is an address. Handles in English
     * and Dutch.
     *
     * @return array{email:string,name:string,company:string}
     */
    public static function extract(array $values, array $types = []): array
    {
        $email = $any = $name = $first = $last = $company = '';
        foreach ($values as $handle => $value) {
            $handle = strtolower((string) $handle);
            $value = is_array($value) ? implode(' ', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : '');
            $value = trim((string) preg_replace('/\s+/', ' ', $value));
            if ($value === '') {
                continue;
            }
            $isEmail = (bool) filter_var($value, FILTER_VALIDATE_EMAIL);
            if ($email === '' && $isEmail && (($types[$handle] ?? '') === 'email' || preg_match('/e-?mail/', $handle))) {
                $email = $value;
            } elseif ($any === '' && $isEmail) {
                $any = $value;
            } elseif ($first === '' && preg_match('/first.?name|voornaam/', $handle)) {
                $first = $value;
            } elseif ($last === '' && preg_match('/last.?name|achternaam|surname/', $handle)) {
                $last = $value;
            } elseif ($name === '' && preg_match('/^(name|naam)$|full.?name|volledige.?naam/', $handle)) {
                $name = $value;
            } elseif ($company === '' && preg_match('/company|bedrijf|organi[sz]ation|organisatie|firma/', $handle)) {
                $company = $value;
            }
        }

        return [
            'email' => strtolower($email !== '' ? $email : $any),
            'name' => mb_substr($name !== '' ? $name : trim("$first $last"), 0, 120),
            'company' => mb_substr($company, 0, 120),
        ];
    }
}
