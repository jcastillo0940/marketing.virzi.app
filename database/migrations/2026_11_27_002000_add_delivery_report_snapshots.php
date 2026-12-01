<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->string('gender_snapshot', 24)->default('unspecified');
            $table->timestamp('unsubscribed_at')->nullable();
        });

        Schema::create('newsletter_delivery_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained('newsletter_deliveries')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('branch_code', 32)->nullable();
            $table->string('branch_name', 150);
            $table->unique(['delivery_id', 'branch_id']);
            $table->index(['branch_id', 'delivery_id']);
        });

        DB::table('newsletter_deliveries')->whereIn('contact_id', DB::table('contacts')->select('id'))
            ->update(['gender_snapshot' => DB::raw('(select gender from contacts where contacts.id = newsletter_deliveries.contact_id)')]);

        DB::table('newsletter_deliveries')
            ->join('contact_branches', 'contact_branches.contact_id', '=', 'newsletter_deliveries.contact_id')
            ->join('branches', 'branches.id', '=', 'contact_branches.branch_id')
            ->orderBy('newsletter_deliveries.id')
            ->select([
                'newsletter_deliveries.id as delivery_id', 'branches.id as branch_id',
                'branches.code as branch_code', 'branches.name as branch_name',
            ])->chunk(500, function ($rows): void {
                DB::table('newsletter_delivery_branches')->insert($rows->map(fn (object $row): array => (array) $row)->all());
            });

        DB::table('newsletter_deliveries as deliveries')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('contact_branches')
                ->whereColumn('contact_branches.contact_id', 'deliveries.contact_id'))
            ->orderBy('deliveries.id')->chunkById(500, function ($rows): void {
                DB::table('newsletter_delivery_branches')->insert($rows->map(fn (object $row): array => [
                    'delivery_id' => $row->id,
                    'branch_id' => null,
                    'branch_code' => null,
                    'branch_name' => 'Sin sucursal',
                ])->all());
            }, 'deliveries.id', 'id');

        DB::table('contact_consents')->where('source', 'email_one_click')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $consent) {
                if (preg_match('/\bcampaña\s+(\d+)\b/u', $consent->evidence, $matches) !== 1) {
                    continue;
                }
                DB::table('newsletter_deliveries')->where([
                    'newsletter_run_id' => (int) $matches[1],
                    'contact_id' => $consent->contact_id,
                    'email_key' => $consent->email_key,
                ])->whereNull('unsubscribed_at')->update(['unsubscribed_at' => $consent->created_at]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_delivery_branches');
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->dropColumn(['gender_snapshot', 'unsubscribed_at']);
        });
    }
};
