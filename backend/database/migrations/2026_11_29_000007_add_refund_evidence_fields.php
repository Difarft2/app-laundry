<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Evidence attached to expired-funds refunds and the Owner verification
     * that must precede payment. All columns are nullable and additive.
     */
    public function up(): void
    {
        // Sebagian database sudah memiliki kolom ini karena drift historis
        // (kolom ada tetapi migration belum tercatat). Tambahkan hanya kolom
        // yang benar-benar belum ada agar batch migration tidak gagal dengan
        // "Duplicate column name" dan tidak ada data yang disentuh.
        Schema::table('refunds', function (Blueprint $table): void {
            if (! Schema::hasColumn('refunds', 'evidence_type')) {
                $table->string('evidence_type', 50)->nullable()->after('alasan');
            }

            if (! Schema::hasColumn('refunds', 'evidence_reference')) {
                $table->string('evidence_reference', 100)->nullable()->after('evidence_type');
            }

            if (! Schema::hasColumn('refunds', 'evidence_detail')) {
                $table->text('evidence_detail')->nullable()->after('evidence_reference');
            }

            if (! Schema::hasColumn('refunds', 'verified_amount')) {
                $table->decimal('verified_amount', 15, 2)->nullable()->after('evidence_detail');
            }

            if (! Schema::hasColumn('refunds', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_amount');
            }

            if (! Schema::hasColumn('refunds', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')->nullable()->after('verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropColumn([
                'verified_by',
                'verified_at',
                'verified_amount',
                'evidence_detail',
                'evidence_reference',
                'evidence_type',
            ]);
        });
    }
};
