<?php

namespace App\Domain\Audience;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

class EligibleRecipients
{
    /** @return Builder<Contact> */
    public function forList(int $listId): Builder
    {
        return Contact::query()
            ->where('contacts.archived', false)
            ->whereExists(fn ($query) => $query->from('subscriptions')
                ->whereColumn('subscriptions.contact_id', 'contacts.id')
                ->whereColumn('subscriptions.email_key', 'contacts.email_key')
                ->where('subscriptions.list_id', $listId)
                ->where('subscriptions.status', 'subscribed'))
            ->whereNotExists(fn ($query) => $query->from('suppression_entries')
                ->whereColumn('suppression_entries.email_key', 'contacts.email_key'));
    }
}
