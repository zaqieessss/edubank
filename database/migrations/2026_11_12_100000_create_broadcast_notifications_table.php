<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('broadcast_notifications')) {
            Schema::create('broadcast_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title');
                $table->text('message');
                $table->string('type', 50)->default('info'); // info, announcement, warning, event
                $table->string('target_role', 50)->default('all_savers');
                $table->timestamps();
            });
        }

        // Pastikan setting default status bank operasional tersedia
        if (Schema::hasTable('settings')) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'bank_status'],
                [
                    'value'       => 'open',
                    'label'       => 'Status Operasional Loket Bank',
                    'type'        => 'select',
                    'group'       => 'banking',
                    'description' => 'Status buka/tutup layanan loket perbankan harian bagi nasabah.',
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]
            );

            DB::table('settings')->updateOrInsert(
                ['key' => 'bank_status_note'],
                [
                    'value'       => 'Loket kasir siap melayani transaksi setoran dan penarikan tabungan.',
                    'label'       => 'Catatan Jam Operasional Bank',
                    'type'        => 'text',
                    'group'       => 'banking',
                    'description' => 'Pesan pengumuman status loket yang tampil di dashboard nasabah.',
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('broadcast_notifications');
    }
};
