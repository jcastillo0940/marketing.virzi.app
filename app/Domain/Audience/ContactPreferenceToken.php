<?php

namespace App\Domain\Audience;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ContactPreferenceToken
{
    public function forContact(int $contactId): string
    {
        $row = DB::table('contact_preference_tokens')->where('contact_id', $contactId)->first();
        if ($row === null) {
            $token = Str::random(64);
            DB::table('contact_preference_tokens')->insertOrIgnore([
                'contact_id' => $contactId,
                'token_hash' => hash('sha256', $token),
                'token_encrypted' => Crypt::encryptString($token),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = DB::table('contact_preference_tokens')->where('contact_id', $contactId)->first();
        }

        return Crypt::decryptString($row->token_encrypted);
    }
}
