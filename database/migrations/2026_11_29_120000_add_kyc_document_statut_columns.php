<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kyc', function (Blueprint $table) {
            if (! Schema::hasColumn('kyc', 'piece_identite_statut')) {
                $table->text('piece_identite_statut')->nullable()->after('piece_identite');
            }
            if (! Schema::hasColumn('kyc', 'justificatif_domicile_statut')) {
                $table->text('justificatif_domicile_statut')->nullable()->after('justificatif_domicile');
            }
            if (! Schema::hasColumn('kyc', 'piece_identite_motif')) {
                $table->text('piece_identite_motif')->nullable()->after('piece_identite_statut');
            }
            if (! Schema::hasColumn('kyc', 'justificatif_domicile_motif')) {
                $table->text('justificatif_domicile_motif')->nullable()->after('justificatif_domicile_statut');
            }
        });
    }

    public function down(): void
    {
        Schema::table('kyc', function (Blueprint $table) {
            $table->dropColumn([
                'piece_identite_statut',
                'justificatif_domicile_statut',
                'piece_identite_motif',
                'justificatif_domicile_motif',
            ]);
        });
    }
};
