<?php

namespace Tests\Feature;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AudienceBulkConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_documented_consent_for_tagged_contacts_and_skips_suppressed_or_unsubscribed(): void
    {
        $list = DB::table('lists')->insertGetId(['name' => 'Clientes']);
        $tag = DB::table('tags')->insertGetId(['name' => 'Último pedido 2023', 'tag_key' => 'ultimo pedido 2023', 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        foreach (['ok@example.test', 'baja@example.test', 'suprimido@example.test', 'sin-etiqueta@example.test'] as $email) {
            $ids[$email] = Contact::create(['email' => $email, 'email_key' => $email])->id;
        }
        foreach (['ok@example.test', 'baja@example.test', 'suprimido@example.test'] as $email) {
            DB::table('contact_tags')->insert(['contact_id' => $ids[$email], 'tag_id' => $tag]);
        }
        DB::table('subscriptions')->insert(['list_id' => $list, 'contact_id' => $ids['baja@example.test'], 'email_key' => 'baja@example.test', 'status' => 'unsubscribed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('suppression_entries')->insert(['email_key' => 'suprimido@example.test', 'reason' => 'manual', 'created_at' => now()]);
        $args = ['list' => $list, '--tag' => ['Último pedido 2023'], '--source' => 'Checkout', '--evidence' => 'Casilla de promociones aceptada en el checkout', '--notice' => 'tyc-2023'];

        $this->artisan('audience:record-consent', $args + ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('contact_consents', 0);

        $this->artisan('audience:record-consent', $args)->assertSuccessful();
        $this->assertDatabaseHas('subscriptions', ['contact_id' => $ids['ok@example.test'], 'status' => 'subscribed']);
        $this->assertDatabaseHas('contact_consents', ['contact_id' => $ids['ok@example.test'], 'source' => 'Checkout', 'notice_version' => 'tyc-2023']);
        $this->assertDatabaseHas('subscriptions', ['contact_id' => $ids['baja@example.test'], 'status' => 'unsubscribed']);
        $this->assertDatabaseMissing('subscriptions', ['contact_id' => $ids['suprimido@example.test']]);
        $this->assertDatabaseMissing('subscriptions', ['contact_id' => $ids['sin-etiqueta@example.test']]);
        $this->assertDatabaseCount('contact_consents', 1);

        $this->artisan('audience:record-consent', $args)->assertSuccessful();
        $this->assertDatabaseCount('contact_consents', 1);
    }

    public function test_refuses_to_run_without_evidence(): void
    {
        $list = DB::table('lists')->insertGetId(['name' => 'Clientes']);

        $this->artisan('audience:record-consent', ['list' => $list, '--all' => true, '--source' => 'X', '--notice' => 'v1'])->assertFailed();
    }
}
