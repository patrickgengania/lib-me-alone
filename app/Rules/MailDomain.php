<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MailDomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->canReceiveMail(substr(strrchr($value, '@'), 1))) {
            $fail('Enter an email address with a domain that can receive mail.');
        }
    }

    public function canReceiveMail(string $domain): bool
    {
        if (function_exists('idn_to_ascii')) {
            $domain = idn_to_ascii($domain) ?: '';
        }
        if (! str_contains($domain, '.') || ! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return false;
        }

        $records = @dns_get_record($domain.'.', DNS_MX | DNS_A | DNS_AAAA);
        if (! is_array($records)) {
            return false;
        }

        $mx = array_filter($records, fn (array $record) => $record['type'] === 'MX');
        foreach ($mx ?: $records as $record) {
            if ($mx ? trim($record['target'], '.') !== '' : in_array($record['type'], ['A', 'AAAA'], true)) {
                return true;
            }
        }

        return false;
    }
}
