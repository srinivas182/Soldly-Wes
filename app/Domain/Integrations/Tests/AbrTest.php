<?php

namespace App\Domain\Integrations\Tests;

use App\Models\User;
use Illuminate\Support\Facades\Http;

/** Looks up the Australian Taxation Office's own ABN with the GUID. */
class AbrTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $guid = (string) config('services.abr.guid');
        if ($guid === '') {
            return ['ok' => false, 'message' => 'Add the GUID first, and save.'];
        }
        $response = Http::timeout(10)->get('https://abr.business.gov.au/json/AbnDetails.aspx', ['abn' => '51824753556', 'guid' => $guid, 'callback' => 'c']);
        $json = json_decode((string) preg_replace('/^c\((.*)\)\s*;?$/s', '$1', $response->body()), true);
        $message = is_array($json) ? (string) ($json['Message'] ?? '') : '';
        $name = is_array($json) ? (string) ($json['EntityName'] ?? '') : '';

        return $name !== '' && $message === ''
            ? ['ok' => true, 'message' => "The GUID works: ABN 51 824 753 556 is {$name}."]
            : ['ok' => false, 'message' => 'The ABN Lookup did not accept the GUID'.($message !== '' ? ": {$message}" : '.')];
    }
}
