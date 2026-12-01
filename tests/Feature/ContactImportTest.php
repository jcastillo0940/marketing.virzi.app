<?php

namespace Tests\Feature;

use App\Domain\Audience\ArchivedTagException;
use App\Domain\Audience\ContactXlsx;
use App\Jobs\ImportContacts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $temporaryUploads = [];

    public function test_csv_preview_requires_confirmation_and_import_does_not_subscribe(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $file = UploadedFile::fake()->createWithContent('qa.csv', "\xEF\xBB\xBFemail;first_name\nQA@example.test;Prueba\nqa@example.test;Duplicado\ninvalid;Error\n");
        $this->post('/imports', ['file' => $file])->assertRedirect();
        $this->assertDatabaseCount('contacts', 0);
        $id = DB::table('imports')->value('id');
        $this->mapImport((int) $id, ['email' => 'email', 'first_name' => 'first_name']);
        $this->assertDatabaseHas('imports', ['id' => $id, 'valid_count' => 1, 'invalid_count' => 1, 'duplicate_count' => 1]);

        $this->post("/imports/{$id}/confirm")->assertRedirect("/imports/{$id}");
        $this->post("/imports/{$id}/confirm")->assertRedirect("/imports/{$id}");
        $this->assertDatabaseHas('contacts', ['email_key' => 'qa@example.test', 'first_name' => 'Prueba']);
        $this->assertDatabaseCount('contacts', 1);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'completed', 'created_count' => 1]);
        $this->assertDatabaseHas('imports', ['id' => $id, 'rows' => null, 'headers' => null, 'mapping' => null]);
    }

    public function test_marketing_user_cannot_access_another_users_import(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('qa.csv', "email\nqa@example.test\n")])->assertRedirect();
        $id = DB::table('imports')->value('id');
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post("/imports/{$id}/confirm")->assertNotFound();
    }

    public function test_import_can_be_cancelled_before_processing_and_discards_preview_pii(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('qa.csv', "email\nqa@example.test\n")])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');

        $this->post("/imports/{$id}/cancel")->assertRedirect("/imports/{$id}");
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'cancelled', 'rows' => null, 'processed_count' => 0]);
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_csv_import_preserves_optional_contact_attributes_without_subscribing(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $csv = "email,first_name,phone,date_of_birth,province,contact_type,company,origin\n"
            ."attributes@example.test,Test,+507 6000-1234,1990-05-12,Panamá,company,Comercial Test,Formulario web\n";

        $this->post('/imports', [
            'file' => UploadedFile::fake()->createWithContent('attributes.csv', $csv),
        ])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, [
            'email' => 'email', 'first_name' => 'first_name', 'phone' => 'phone',
            'date_of_birth' => 'date_of_birth', 'province' => 'province',
            'contact_type' => 'contact_type', 'company' => 'company', 'origin' => 'origin',
        ]);
        $this->post("/imports/{$id}/confirm")->assertRedirect();

        $this->assertDatabaseHas('contacts', [
            'email_key' => 'attributes@example.test',
            'phone' => '+507 6000-1234',
            'date_of_birth' => '1990-05-12',
            'province' => 'Panamá',
            'contact_type' => 'company',
            'company' => 'Comercial Test',
            'origin' => 'Formulario web',
        ]);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_xlsx_import_requires_mapping_and_creates_only_after_confirmation(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $file = $this->xlsxFile([
            ['Correo de contacto', 'Nombre completo'],
            ['xlsx@example.test', 'Contacto XLSX'],
        ]);

        $this->post('/imports', ['file' => $file])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'mapping']);
        $this->assertDatabaseCount('contacts', 0);
        $this->get("/imports/{$id}")->assertInertia(fn ($page) => $page
            ->where('selected.status', 'mapping')
            ->where('selected.headers.0', 'Correo de contacto')
            ->where('selected.mapping.email', 'Correo de contacto'));

        $this->post("/imports/{$id}/map", ['mapping' => [
            'email' => 'Correo de contacto', 'first_name' => 'Nombre completo',
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'preview', 'valid_count' => 1]);
        $this->assertDatabaseCount('contacts', 0);

        $this->post("/imports/{$id}/confirm")->assertRedirect();
        $this->assertDatabaseHas('contacts', [
            'email_key' => 'xlsx@example.test', 'first_name' => 'Contacto XLSX',
        ]);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_xlsx_import_rejects_macro_workbooks(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->from('/imports')->post('/imports', [
                'file' => $this->xlsxFile([['email'], ['unsafe@example.test']], macro: true),
            ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('imports', 0);
    }

    public function test_custom_csv_mapping_imports_tags_without_granting_consent(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
                'custom.csv', "Dirección,Nombre completo,Segmentos\ncustom@example.test,Contacto Custom,VIP|Frecuentes\n",
            )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'mapping']);

        $this->post("/imports/{$id}/map", ['mapping' => [
            'email' => 'Dirección', 'first_name' => 'Nombre completo', 'tags' => 'Segmentos',
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/imports/{$id}/confirm")->assertRedirect();

        $contactId = (int) DB::table('contacts')->where('email_key', 'custom@example.test')->value('id');
        $this->assertDatabaseCount('contact_tags', 2);
        $this->assertDatabaseHas('contact_tags', ['contact_id' => $contactId]);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_imported_tags_do_not_modify_existing_contacts(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        DB::table('contacts')->insert([
            'email' => 'existing@example.test', 'email_key' => 'existing@example.test',
            'first_name' => 'Original', 'last_name' => null, 'phone' => null,
            'date_of_birth' => null, 'province' => null, 'contact_type' => null,
            'company' => null, 'origin' => null, 'archived' => false, 'gender' => 'unspecified',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
            'existing.csv', "email,first_name,tags\nexisting@example.test,Changed,VIP\n",
        )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, ['email' => 'email', 'first_name' => 'first_name', 'tags' => 'tags']);
        $this->post("/imports/{$id}/confirm")->assertRedirect();

        $this->assertDatabaseHas('contacts', ['email_key' => 'existing@example.test', 'first_name' => 'Original']);
        $this->assertDatabaseCount('contact_tags', 0);
        $this->assertDatabaseHas('imports', ['id' => $id, 'created_count' => 0, 'skipped_count' => 1]);
    }

    public function test_mapping_discards_raw_source_rows_before_confirmation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
                'custom.csv', "Correo no estándar,Nombre\nprivate@example.test,Persona\n",
            )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');

        $this->post("/imports/{$id}/map", ['mapping' => [
            'email' => 'Correo no estándar', 'first_name' => 'Nombre',
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $record = DB::table('imports')->where('id', $id)->first();
        $this->assertNull($record->headers);
        $this->assertStringNotContainsString('Correo no estándar', $record->rows);
        $this->assertStringContainsString('private@example.test', $record->rows);
    }

    public function test_import_mapping_rejects_an_archived_tag_instead_of_assigning_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        DB::table('tags')->insert([
            'name' => 'Retirada', 'tag_key' => 'retirada', 'archived_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
            'archived-tag.csv', "email,tags\nnew@example.test,Retirada\n",
        )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');

        $this->post("/imports/{$id}/map", ['mapping' => ['email' => 'email', 'tags' => 'tags']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'preview', 'valid_count' => 0, 'invalid_count' => 1]);
        $this->post("/imports/{$id}/confirm")->assertRedirect();
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_import_worker_rolls_back_chunk_if_a_tag_is_archived_after_preview(): void
    {
        Queue::fake();
        DB::table('tags')->insert([
            'name' => 'VIP', 'tag_key' => 'vip', 'archived_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
                'race.csv', "email,tags\nrace@example.test,VIP\n",
            )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, ['email' => 'email', 'tags' => 'tags']);
        $tagId = (int) DB::table('tags')->where('tag_key', 'vip')->value('id');
        $this->post("/imports/{$id}/confirm")->assertRedirect();
        DB::table('tags')->where('id', $tagId)->update(['archived_at' => now()]);

        try {
            (new ImportContacts($id))->handle();
            $this->fail('The worker must reject an archived tag and roll back its chunk.');
        } catch (ArchivedTagException) {
            // Expected: restoring the label is required before resuming the import.
        }

        $this->assertDatabaseCount('contacts', 0);
        $this->assertDatabaseHas('imports', ['id' => $id, 'processed_count' => 0]);
    }

    public function test_invalid_mapping_does_not_advance_or_create_contacts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
                'custom.csv', "Correo libre,Texto\ninvalid-map@example.test,Nombre\n",
            )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');

        $this->from("/imports/{$id}")->post("/imports/{$id}/map", ['mapping' => [
            'email' => 'Correo libre', 'first_name' => 'Correo libre',
        ]])->assertSessionHasErrors('mapping');

        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'mapping']);
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_expiring_unmapped_import_discards_temporary_source_rows(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
                'custom.csv', "Correo,Nombre\nprivate@example.test,Prueba\n",
            )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        DB::table('imports')->where('id', $id)->update(['updated_at' => now()->subDay()->subMinute()]);

        $this->artisan('imports:expire')->assertSuccessful();

        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'expired', 'rows' => null, 'headers' => null, 'mapping' => null]);
    }

    public function test_row_errors_are_owner_scoped_formula_safe_and_audited_on_export(): void
    {
        $owner = User::factory()->create(['role' => 'marketing']);
        $this->actingAs($owner)->post('/imports', ['file' => UploadedFile::fake()->createWithContent(
            'invalid.csv', "email\n=bad@example.test\n",
        )])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, ['email' => 'email']);

        $response = $this->get("/imports/{$id}/errors.csv")->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $contents = (string) $response->streamedContent();
        $this->assertStringContainsString('fila,problema', $contents);
        $this->assertStringNotContainsString('=bad@example.test', $contents);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $owner->id, 'action' => 'contact_import.errors_exported',
            'subject_type' => 'import', 'subject_id' => $id,
        ]);
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->get("/imports/{$id}/errors.csv")->assertNotFound();
    }

    public function test_downloadable_csv_and_xlsx_templates_share_canonical_headers(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $csv = $this->get('/imports/template/csv')->assertOk();
        $this->assertStringContainsString('email,first_name,last_name', (string) $csv->getContent());

        $xlsx = $this->get('/imports/template/xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsx->headers->get('Content-Type'));
        $path = tempnam(sys_get_temp_dir(), 'template-xlsx-');
        file_put_contents($path, $xlsx->getContent());
        $parsed = app(ContactXlsx::class)->inspect(
            new UploadedFile($path, 'template.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        );
        $this->assertSame('email', $parsed['headers'][0]);
        $this->assertContains('date_of_birth', $parsed['headers']);
        @unlink($path);
    }

    public function test_xlsx_import_rejects_formula_cells_and_zip_bombs(): void
    {
        $user = User::factory()->create(['role' => 'marketing']);
        foreach ([
            $this->xlsxFile([['email'], ['formula@example.test']], formula: true),
            $this->xlsxFile([['email'], ['zip@example.test']], zipBomb: true),
        ] as $file) {
            $this->actingAs($user)->from('/imports')->post('/imports', ['file' => $file])->assertSessionHasErrors('file');
        }

        $this->assertDatabaseCount('imports', 0);
    }

    public function test_xlsx_date_style_is_normalized_to_iso_before_contact_validation(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', ['file' => $this->xlsxFile([
                ['email', 'date_of_birth'], ['date@example.test', 'SERIAL:2024-05-16'],
            ], dateStyle: true)])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, ['email' => 'email', 'date_of_birth' => 'date_of_birth']);
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'preview', 'valid_count' => 1]);

        $this->post("/imports/{$id}/confirm")->assertRedirect();
        $this->assertDatabaseHas('contacts', [
            'email_key' => 'date@example.test', 'date_of_birth' => '2024-05-16',
        ]);
    }

    public function test_import_runs_in_resumable_chunks_and_cancellation_keeps_only_completed_rows(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $csv = "email\n";
        for ($index = 1; $index <= 205; $index++) {
            $csv .= "person{$index}@example.test\n";
        }
        $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent('batch.csv', $csv)])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, ['email' => 'email']);
        $this->post("/imports/{$id}/confirm")->assertRedirect();
        Queue::assertPushed(ImportContacts::class, 1);

        (new ImportContacts($id))->handle();
        $this->assertDatabaseHas('imports', ['id' => $id, 'status' => 'processing', 'processed_count' => 100, 'created_count' => 100]);

        $this->post("/imports/{$id}/cancel")->assertRedirect();
        (new ImportContacts($id))->handle();
        $this->assertDatabaseHas('imports', [
            'id' => $id, 'status' => 'cancelled', 'processed_count' => 100,
            'created_count' => 100, 'skipped_count' => 0, 'rows' => null,
        ]);
        $this->assertDatabaseCount('contacts', 100);
    }

    public function test_import_confirmation_is_idempotent_and_owner_scoped_cancellation_is_enforced(): void
    {
        Queue::fake();
        $owner = User::factory()->create(['role' => 'marketing']);
        $this->actingAs($owner)->post('/imports', [
            'file' => UploadedFile::fake()->createWithContent('qa.csv', "email\nqa@example.test\n"),
        ])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $this->mapImport($id, ['email' => 'email']);
        $this->post("/imports/{$id}/confirm")->assertRedirect();
        $this->post("/imports/{$id}/confirm")->assertRedirect();
        Queue::assertPushed(ImportContacts::class, 1);

        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post("/imports/{$id}/cancel")->assertNotFound();
    }

    public function test_stale_processing_import_is_recovered_after_worker_restart(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/imports', [
                'file' => UploadedFile::fake()->createWithContent('qa.csv', "email\nqa@example.test\n"),
            ])->assertRedirect();
        $id = (int) DB::table('imports')->value('id');
        $stale = now()->subMinutes(6);
        DB::table('imports')->where('id', $id)->update([
            'status' => 'processing', 'updated_at' => $stale,
        ]);

        $this->artisan('imports:recover')->assertSuccessful();
        Queue::assertPushed(ImportContacts::class, 1);
        $this->assertSame('processing', DB::table('imports')->where('id', $id)->value('status'));
        $this->assertNotSame($stale->toDateTimeString(), DB::table('imports')->where('id', $id)->value('updated_at'));
    }

    /** @param list<list<string>> $rows */
    private function xlsxFile(array $rows, bool $macro = false, bool $formula = false, bool $zipBomb = false, bool $dateStyle = false): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'contact-xlsx-');
        $this->temporaryUploads[] = $path;
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->xlsxSheet($rows, $formula));
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Contactos" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"/></Relationships>');
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        if ($macro) {
            $zip->addFromString('xl/vbaProject.bin', 'macro');
        }
        if ($zipBomb) {
            $zip->addFromString('xl/media/payload.bin', str_repeat('A', 20_000));
        }
        if ($dateStyle) {
            $zip->addFromString('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd"/></numFmts><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="164"/></cellXfs></styleSheet>');
        }
        $zip->close();

        return new UploadedFile($path, 'contacts.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** @param list<list<string>> $rows */
    private function xlsxSheet(array $rows, bool $formula = false): string
    {
        $xmlRows = [];
        foreach ($rows as $rowIndex => $row) {
            $cells = [];
            foreach ($row as $columnIndex => $value) {
                $column = '';
                for ($number = $columnIndex + 1; $number > 0; $number = intdiv($number - 1, 26)) {
                    $column = chr(65 + (($number - 1) % 26)).$column;
                }
                $cell = $formula && $rowIndex === 1 && $columnIndex === 0
                    ? '<c r="'.$column.($rowIndex + 1).'"><f>1+1</f><v>2</v></c>'
                    : (str_starts_with($value, 'SERIAL:')
                        ? '<c r="'.$column.($rowIndex + 1).'" s="1"><v>'.(new \DateTimeImmutable(substr($value, 7).' UTC'))->diff(new \DateTimeImmutable('1899-12-30 UTC'))->days.'</v></c>'
                        : '<c r="'.$column.($rowIndex + 1).'" t="inlineStr"><is><t>'.htmlspecialchars($value, ENT_XML1).'</t></is></c>');
                $cells[] = $cell;
            }
            $xmlRows[] = '<row r="'.($rowIndex + 1).'">'.implode('', $cells).'</row>';
        }

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.implode('', $xmlRows).'</sheetData></worksheet>';
    }

    /** @param array<string, string> $mapping */
    private function mapImport(int $id, array $mapping): void
    {
        $this->post("/imports/{$id}/map", ['mapping' => $mapping])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryUploads as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }
}
